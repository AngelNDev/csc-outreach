const { app, BrowserWindow, dialog, shell } = require('electron');
const path = require('path');
const fs = require('fs');
const http = require('http');
const { spawn, spawnSync } = require('child_process');

const DEFAULT_PORT = 8091;
const HOST = '127.0.0.1';
let phpProcess = null;
let serverPort = null;
let quitting = false;

function log(...args) {
  const line = `[desktop] ${args.join(' ')}`;
  console.log(line);
}

function getAppRoot() {
  // Allow explicit override (useful for dev/testing).
  const envRoot = process.env.CSC_APP_ROOT;
  if (envRoot && fs.existsSync(envRoot)) return path.resolve(envRoot);

  if (app.isPackaged) {
    // electron-builder extraResources copies the PHP app to resources/app
    const packaged = path.join(process.resourcesPath, 'app');
    if (fs.existsSync(path.join(packaged, 'index.php'))) return packaged;
  }

  // Development: desktop/ sits next to the PHP app root.
  const devRoot = path.resolve(__dirname, '..');
  if (fs.existsSync(path.join(devRoot, 'index.php'))) return devRoot;

  // Fallback: current working dir
  return process.cwd();
}

function canRun(command, args = ['-v']) {
  try {
    const r = spawnSync(command, args, { stdio: 'ignore', shell: process.platform === 'win32' });
    return r.status === 0;
  } catch {
    return false;
  }
}

function findPhp() {
  const fromEnv = process.env.PHP_PATH || process.env.PHP;
  if (fromEnv && fs.existsSync(fromEnv)) return fromEnv;

  // Try PATH
  const which = process.platform === 'win32' ? 'where' : 'which';
  try {
    const r = spawnSync(which, ['php'], { encoding: 'utf8', shell: process.platform === 'win32' });
    if (r.status === 0) {
      const lines = String(r.stdout || '').split(/\r?\n/).map(s => s.trim()).filter(Boolean);
      for (const line of lines) {
        if (line.toLowerCase().endsWith('php.exe') || line.toLowerCase().endsWith('php')) {
          if (fs.existsSync(line)) return line;
        }
      }
      // On some systems `where php` returns just `php` or a shim
      if (canRun('php', ['-v'])) return 'php';
    }
  } catch {
    // ignore
  }

  if (canRun('php', ['-v'])) return 'php';

  const candidates = process.platform === 'win32'
    ? [
        'C:\\php\\php.exe',
        'C:\\php8\\php.exe',
        'C:\\xampp\\php\\php.exe',
        'C:\\laragon\\bin\\php\\php.exe',
        'C:\\Program Files\\php\\php.exe',
        'C:\\Program Files\\PHP\\php.exe',
      ]
    : [
        '/usr/bin/php',
        '/usr/local/bin/php',
        '/opt/homebrew/bin/php',
      ];

  for (const c of candidates) {
    if (fs.existsSync(c)) return c;
  }
  return null;
}

function isPortFree(port) {
  return new Promise((resolve) => {
    const server = http.createServer();
    server.once('error', () => resolve(false));
    server.once('listening', () => {
      server.close(() => resolve(true));
    });
    server.listen(port, HOST);
  });
}

async function pickPort() {
  if (await isPortFree(DEFAULT_PORT)) return DEFAULT_PORT;
  // Fall back to an OS-assigned free port.
  return await new Promise((resolve, reject) => {
    const server = http.createServer();
    server.once('error', reject);
    server.listen(0, HOST, () => {
      const addr = server.address();
      const port = typeof addr === 'object' && addr ? addr.port : DEFAULT_PORT + 1;
      server.close(() => resolve(port));
    });
  });
}

function waitForServer(url, timeoutMs = 20000) {
  const started = Date.now();
  return new Promise((resolve, reject) => {
    const tick = () => {
      const req = http.get(url, (res) => {
        res.resume();
        if (res.statusCode && res.statusCode >= 200 && res.statusCode < 500) {
          resolve();
        } else if (Date.now() - started > timeoutMs) {
          reject(new Error(`Server responded with status ${res.statusCode}`));
        } else {
          setTimeout(tick, 300);
        }
      });
      req.on('error', () => {
        if (Date.now() - started > timeoutMs) {
          reject(new Error('Timed out waiting for PHP server to start.'));
        } else {
          setTimeout(tick, 300);
        }
      });
      req.setTimeout(2000, () => {
        req.destroy(new Error('timeout'));
      });
    };
    tick();
  });
}

function startPhpServer(phpPath, appRoot, port) {
  return new Promise((resolve, reject) => {
    const args = [
      '-d', 'memory_limit=1024M',
      '-S', `${HOST}:${port}`,
      '-t', appRoot,
    ];

    log(`Starting PHP: ${phpPath} ${args.join(' ')}`);
    log(`App root: ${appRoot}`);

    const child = spawn(phpPath, args, {
      cwd: appRoot,
      stdio: ['ignore', 'pipe', 'pipe'],
      windowsHide: true,
    });

    phpProcess = child;
    let settled = false;
    let stderrBuf = '';

    child.stdout.on('data', (d) => {
      const text = d.toString();
      text.split(/\r?\n/).filter(Boolean).forEach(line => log(`[php] ${line}`));
    });

    child.stderr.on('data', (d) => {
      const text = d.toString();
      stderrBuf += text;
      if (stderrBuf.length > 8000) stderrBuf = stderrBuf.slice(-8000);
      text.split(/\r?\n/).filter(Boolean).forEach(line => log(`[php:err] ${line}`));
    });

    child.on('error', (err) => {
      if (!settled) {
        settled = true;
        reject(err);
      }
    });

    child.on('exit', (code, signal) => {
      log(`PHP process exited (code=${code}, signal=${signal})`);
      phpProcess = null;
      if (!settled && !quitting) {
        settled = true;
        reject(new Error(`PHP server exited before it was ready (code=${code}). ${stderrBuf.trim()}`));
      }
    });

    // Resolve once HTTP is actually responding.
    const url = `http://${HOST}:${port}/index.php`;
    waitForServer(url, 20000)
      .then(() => {
        if (!settled) {
          settled = true;
          resolve({ port, url: `http://${HOST}:${port}/` });
        }
      })
      .catch((err) => {
        if (!settled) {
          settled = true;
          const detail = stderrBuf.trim();
          reject(new Error(`${err.message}${detail ? `\n\nPHP output:\n${detail}` : ''}`));
        }
      });
  });
}

function stopPhpServer() {
  if (!phpProcess) return;
  const child = phpProcess;
  phpProcess = null;

  try {
    if (process.platform === 'win32') {
      // Kill the process tree on Windows.
      spawnSync('taskkill', ['/pid', String(child.pid), '/T', '/F'], { stdio: 'ignore', windowsHide: true });
    } else {
      child.kill('SIGTERM');
      setTimeout(() => {
        try { child.kill('SIGKILL'); } catch { /* ignore */ }
      }, 1500).unref?.();
    }
  } catch (e) {
    log('Failed to stop PHP server:', e.message);
  }
}

function createWindow(startUrl, appRoot) {
  const win = new BrowserWindow({
    width: 1500,
    height: 960,
    minWidth: 1100,
    minHeight: 700,
    title: 'CSC Outreach',
    backgroundColor: '#0f172a',
    autoHideMenuBar: true,
    webPreferences: {
      preload: path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: true,
    },
  });

  win.webContents.setWindowOpenHandler(({ url }) => {
    // Open external links in the user's default browser.
    if (/^https?:\/\//i.test(url) && !url.startsWith(`http://${HOST}:${serverPort}`)) {
      shell.openExternal(url);
      return { action: 'deny' };
    }
    return { action: 'allow' };
  });

  win.webContents.on('did-fail-load', (_event, code, desc, validatedURL) => {
    log(`Failed to load ${validatedURL}: ${code} ${desc}`);
  });

  win.loadURL(startUrl);

  // Helpful for local debugging.
  if (process.env.CSC_DESKTOP_DEVTOOLS === '1') {
    win.webContents.openDevTools({ mode: 'detach' });
  }

  return win;
}

async function bootstrap() {
  const appRoot = getAppRoot();
  const indexFile = path.join(appRoot, 'index.php');
  const dbFile = path.join(appRoot, 'data', 'app.db');

  if (!fs.existsSync(indexFile)) {
    throw new Error(`index.php not found in app root: ${appRoot}`);
  }
  if (!fs.existsSync(dbFile)) {
    // Not fatal (app may still show an error), but warn in logs.
    log(`Warning: SQLite DB not found at ${dbFile}`);
  }

  const phpPath = findPhp();
  if (!phpPath) {
    throw new Error(
      'PHP was not found.\n\n' +
      'Install PHP 8.x and make sure `php` is on PATH, or set the PHP_PATH environment variable to php.exe.\n\n' +
      'Examples:\n' +
      '  setx PHP_PATH "C:\\php\\php.exe"\n' +
      '  (then restart the app)'
    );
  }

  // Show version in logs (best effort).
  try {
    const v = spawnSync(phpPath, ['-v'], { encoding: 'utf8', shell: process.platform === 'win32' });
    const first = String(v.stdout || '').split(/\r?\n/).find(Boolean);
    if (first) log(first);
  } catch { /* ignore */ }

  serverPort = await pickPort();
  const { url } = await startPhpServer(phpPath, appRoot, serverPort);
  createWindow(url, appRoot);
}

// Single instance lock so double-clicking doesn't spawn multiple PHP servers.
const gotLock = app.requestSingleInstanceLock();
if (!gotLock) {
  app.quit();
} else {
  app.on('second-instance', () => {
    const win = BrowserWindow.getAllWindows()[0];
    if (win) {
      if (win.isMinimized()) win.restore();
      win.focus();
    }
  });

  app.whenReady().then(async () => {
    try {
      await bootstrap();
    } catch (err) {
      log('Startup error:', err && err.stack ? err.stack : err);
      dialog.showErrorBox(
        'CSC Outreach - Desktop Startup Error',
        String(err && err.message ? err.message : err)
      );
      stopPhpServer();
      app.quit();
    }
  });
}

app.on('window-all-closed', () => {
  if (process.platform !== 'darwin') {
    app.quit();
  }
});

app.on('before-quit', () => {
  quitting = true;
  stopPhpServer();
});

app.on('activate', () => {
  if (BrowserWindow.getAllWindows().length === 0 && serverPort) {
    createWindow(`http://${HOST}:${serverPort}/`, getAppRoot());
  }
});

process.on('exit', stopPhpServer);
process.on('SIGINT', () => { stopPhpServer(); process.exit(0); });
process.on('SIGTERM', () => { stopPhpServer(); process.exit(0); });
