const { contextBridge } = require('electron');

contextBridge.exposeInMainWorld('desktopApp', {
  name: 'CSC Outreach Desktop',
  platform: process.platform,
  versions: {
    electron: process.versions.electron,
    chrome: process.versions.chrome,
    node: process.versions.node,
  },
});
