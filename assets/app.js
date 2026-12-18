/* ---------- Icons ---------- */
var ICON_CHECK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>';
var ICON_ERR = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M15 9l-6 6M9 9l6 6"/></svg>';

/* ---------- Toasts ---------- */
function showToast(msg, type) {
    var wrap = document.getElementById('toasts');
    var el = document.createElement('div');
    el.className = 'toast' + (type === 'err' ? ' toast-err' : '');
    var ic = document.createElement('span');
    ic.className = 't-ic';
    ic.innerHTML = type === 'err' ? ICON_ERR : ICON_CHECK;
    var tx = document.createElement('span');
    tx.textContent = msg;
    el.appendChild(ic); el.appendChild(tx);
    wrap.appendChild(el);
    requestAnimationFrame(function(){ el.classList.add('in'); });
    setTimeout(function(){
        el.classList.remove('in');
        setTimeout(function(){ if (el.parentNode) el.parentNode.removeChild(el); }, 280);
    }, 3200);
}

/* ---------- Modal manager ---------- */
var modalStack = [];

function openModal(id) {
    var el = document.getElementById(id);
    if (!el || el.classList.contains('open')) return;
    el.classList.add('open');
    modalStack.push(el);
    var f = el.querySelector('[data-focus]')
         || el.querySelector('.mf [data-close]')
         || el.querySelector('.mf .btn')
         || el.querySelector('button');
    if (f) setTimeout(function(){ f.focus(); }, 40);
}
function closeModal(id) {
    var el = typeof id === 'string' ? document.getElementById(id) : id;
    if (!el) return;
    el.classList.remove('open');
    modalStack = modalStack.filter(function(m){ return m !== el; });
    if (el._onClose) { var cb = el._onClose; el._onClose = null; cb(); }
}
document.addEventListener('click', function(e) {
    var c = e.target.closest('[data-close]');
    if (c) { closeModal(c.getAttribute('data-close')); return; }
    if (e.target.classList && e.target.classList.contains('modal-bg')) closeModal(e.target);
});
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && modalStack.length) { e.preventDefault(); closeModal(modalStack[modalStack.length - 1]); return; }
    if (/^(INPUT|TEXTAREA|SELECT)$/.test((document.activeElement || {}).tagName || '')) return;
    if (e.key === '/') {
        e.preventDefault();
        var s = document.getElementById('searchInput');
        if (s) { s.focus(); s.select(); }
    }
    if (e.key === 'm' || e.key === 'M') {
        e.preventDefault();
        toggleMap();
    }
    if (e.key === '?') {
        e.preventDefault();
        showHelp();
    }
});

function confirmDialog(title, message, okText, danger) {
    return new Promise(function(resolve) {
        var el = document.getElementById('cfmModal');
        var ok = document.getElementById('cfmOk');
        var cancel = document.getElementById('cfmCancel');
        var settled = false;

        function onOk(){ finish(true); }
        function onCancel(){ finish(false); }
        function cleanup() {
            ok.removeEventListener('click', onOk);
            cancel.removeEventListener('click', onCancel);
            el._onClose = null;
        }
        function finish(v) {
            if (settled) return;
            settled = true;
            cleanup();
            closeModal(el);
            resolve(v);
        }

        document.getElementById('cfmTitle').textContent = title;
        document.getElementById('cfmMsg').textContent = message;
        ok.textContent = okText || 'Confirm';
        ok.className = 'btn ' + (danger ? 'btn-danger' : 'btn-primary');
        el._onClose = function(){ finish(false); };
        openModal('cfmModal');
        ok.addEventListener('click', onOk);
        cancel.addEventListener('click', onCancel);
    });
}

/* ---------- API ---------- */
function api(action, method, data) {
    var url = 'api.php?action=' + action;
    var opts = { method: method || 'GET' };
    if (method === 'POST' && data) {
        if (data instanceof FormData) { opts.body = data; }
        else { opts.headers = {'Content-Type':'application/json'}; opts.body = JSON.stringify(data); }
    }
    var controller = new AbortController();
    var timeoutId = setTimeout(function(){ controller.abort(); }, 60000);
    opts.signal = controller.signal;
    return fetch(url, opts).then(function(r){
        clearTimeout(timeoutId);
        return r.json();
    }).catch(function(err){
        clearTimeout(timeoutId);
        if (err.name === 'AbortError') {
            throw new Error('Request timed out after 60s. The server may be slow or unreachable.');
        }
        throw err;
    });
}

/* ---------- Button loading ---------- */
function setLoading(btn, on) {
    if (!btn) return;
    if (on) {
        if (!btn.dataset.label) btn.dataset.label = btn.innerHTML;
        btn.dataset.prevDisabled = btn.disabled ? '1' : '0';
        btn.classList.add('is-loading');
        btn.disabled = true;
    } else {
        btn.classList.remove('is-loading');
        btn.disabled = btn.dataset.prevDisabled === '1';
        if (btn.dataset.label) btn.innerHTML = btn.dataset.label;
    }
}

/* ---------- Card state updates ---------- */
function setBadge(card, cls, text) {
    var b = card.querySelector('.bdg');
    if (!b) return;
    b.className = 'bdg ' + cls;
    b.textContent = text;
}
function todayStr() {
    var d = new Date();
    var m = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    return d.getDate() + ' ' + m[d.getMonth()] + ' ' + d.getFullYear();
}
function setMeta(card, text, icon) {
    var el = card.querySelector('.card-meta span');
    if (el) el.textContent = text;
}
function bumpStat(id, delta) {
    var el = document.getElementById(id);
    if (!el) return;
    var n = parseInt(el.textContent, 10);
    if (isNaN(n)) return;
    el.textContent = Math.max(0, n + delta);
}
function refreshProgress() {
    var totalEl = document.getElementById('statTotal');
    var sentEl = document.getElementById('statSent');
    var total = totalEl ? parseInt(totalEl.textContent, 10) || 0 : 0;
    var sent = sentEl ? parseInt(sentEl.textContent, 10) || 0 : 0;
    var pct = total > 0 ? Math.round(sent / total * 100) : 0;
    var pctEl = document.querySelector('.side-prog-top b');
    if (pctEl) pctEl.textContent = pct + '%';
    var fill = document.querySelector('.side-prog-track i');
    if (fill) fill.style.width = pct + '%';
    var sub = document.querySelector('.side-prog-sub');
    if (sub) sub.textContent = sub.textContent.replace(/^\d+ emailed/, sent + ' emailed');
}
function refreshQuotaStat() {
    var el = document.getElementById('statQuota');
    if (!el) return;
    var limit = typeof EMAIL_QUOTA !== 'undefined' ? EMAIL_QUOTA : 300;
    var used = typeof SENT_COUNT !== 'undefined' ? SENT_COUNT : 0;
    el.textContent = Math.max(0, limit - used);
    var tile = el.closest('.st-quota');
    if (tile) tile.title = used + ' of ' + limit + ' sent today';
}
function bumpTargetCount(btnId, delta) {
    var el = document.querySelector('#' + btnId + ' .btn-n');
    if (!el) return;
    var n = parseInt(el.textContent, 10);
    if (isNaN(n)) return;
    var next = Math.max(0, n + delta);
    el.textContent = next;
    var btn = document.getElementById(btnId);
    if (btn && next === 0) btn.disabled = true;
}
function markSent(card) {
    card.dataset.state = 'sent';
    card.dataset.sent = '1';
    setBadge(card, 'bdg-s', 'Sent');
    var send = card.querySelector('[data-act="send"]');
    if (send) { send.textContent = 'Sent'; send.disabled = true; }
    card.querySelectorAll('[data-act="previewFup"],[data-act="sendFup"]').forEach(function(b){ b.hidden = false; });
    var fup = card.querySelector('[data-act="sendFup"]');
    if (fup) fup.disabled = card.dataset.email !== '1';
    setMeta(card, 'Initial email sent ' + todayStr());
    bumpStat('statSent', 1); bumpStat('statPending', -1); bumpStat('statFup', 1);
    if (typeof SENT_COUNT !== 'undefined') SENT_COUNT++;
    bumpTargetCount('sendAllBtn', -1);
    refreshProgress();
    refreshQuotaStat();
}
function markFollowup(card) {
    card.dataset.state = 'followup';
    card.dataset.fup = '1';
    setBadge(card, 'bdg-f', 'Follow-up sent');
    card.querySelectorAll('[data-act="previewFup"],[data-act="sendFup"]').forEach(function(b){ b.hidden = true; });
    setMeta(card, 'Follow-up sent ' + todayStr());
    bumpStat('statFup', -1);
    bumpTargetCount('sendFupAllBtn', -1);
    refreshProgress();
}

/* ---------- Send actions ---------- */
function setBatchUi(opts) {
    opts = opts || {};
    if (opts.text !== undefined) { var t = document.getElementById('batchText'); if (t) t.textContent = opts.text; }
    if (opts.sub !== undefined) { var s = document.getElementById('batchStats'); if (s) s.textContent = opts.sub; }
    if (opts.pill !== undefined) { var p = document.getElementById('batchPill'); if (p) { p.textContent = opts.pill; p.className = 'batch-pill' + (opts.pillClass ? ' ' + opts.pillClass : ''); } }
    if (opts.pct !== undefined) {
        var r = document.getElementById('batchPct'); if (r) r.textContent = Math.round(opts.pct) + '%';
        var f = document.getElementById('batchFill'); if (f) f.style.width = Math.max(0, Math.min(100, opts.pct)) + '%';
    }
    if (opts.sent !== undefined) { var b1 = document.getElementById('batchSent'); if (b1) b1.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>' + Number(opts.sent) + ' sent'; }
    if (opts.failed !== undefined) { var b2 = document.getElementById('batchFail'); if (b2) b2.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18M6 6l12 12"/></svg>' + Number(opts.failed) + ' failed'; }
    if (opts.left !== undefined) { var b3 = document.getElementById('batchLeft'); if (b3) b3.textContent = Number(opts.left) + ' left'; }
}

function appendBatchLog(name, message, ok) {
    var log = document.getElementById('batchLog');
    if (!log) return;
    var row = document.createElement('div');
    row.className = 'batch-row ' + (ok ? 'batch-row--ok' : 'batch-row--err');
    var safeName = (name || '(unknown)').replace(/[<>&]/g, function(c){ return ({'<':'&lt;','>':'&gt;','&':'&amp;'}[c]); });
    var safeMsg = (message || (ok ? 'Sent' : 'Failed')).replace(/[<>&]/g, function(c){ return ({'<':'&lt;','>':'&gt;','&':'&amp;'}[c]); });
    row.innerHTML =
        '<div class="br-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" width="13" height="13">' +
            (ok ? '<path d="M20 6 9 17l-5-5"/>' : '<path d="M18 6 6 18M6 6l12 12"/>') +
        '</svg></div>' +
        '<div class="br-name">' + safeName + '</div>' +
        '<div class="br-msg">' + safeMsg + '</div>';
    log.appendChild(row);
    log.scrollTop = log.scrollHeight;
    var cnt = document.getElementById('batchLogCount');
    if (cnt) cnt.textContent = String((log.children.length | 0));
}

function clearBatchLog() {
    var log = document.getElementById('batchLog');
    if (log) log.innerHTML = '';
    var cnt = document.getElementById('batchLogCount');
    if (cnt) cnt.textContent = '0';
}

function dismissBatchBar() {
    if (typeof batchRunning !== 'undefined' && batchRunning) { stopBatch(); return; }
    var bar = document.getElementById('batchBar');
    if (bar) bar.style.display = 'none';
}

var singleBarTimer = null;
var singleBarStart = 0;
var singleBarElapsed = null;
var singleLastMessage = '';

function showSingleBar(name) {
    if (batchRunning) return;
    var bar = document.getElementById('batchBar');
    if (!bar) return;
    if (singleBarTimer) { clearInterval(singleBarTimer); singleBarTimer = null; }
    bar.style.display = 'block';
    clearBatchLog();
    singleLastMessage = '';
    setBatchUi({ text: 'Sending 1/1', sub: name || '', pill: 'Live', pillClass: '', pct: 2, sent: 0, failed: 0, left: 1 });
    singleBarStart = Date.now();
    singleBarElapsed = setInterval(function() {
        var sec = Math.round((Date.now() - singleBarStart) / 1000);
        var stats = document.getElementById('batchStats');
        if (stats) stats.textContent = (name || '') + '  (' + sec + 's)';
    }, 1000);
}

function finishSingleBar(ok, message, name) {
    if (batchRunning) return;
    if (singleBarElapsed) { clearInterval(singleBarElapsed); singleBarElapsed = null; }
    singleLastMessage = message || '';
    var text = document.getElementById('batchText');
    var stats = document.getElementById('batchStats');
    var fill = document.getElementById('batchFill');
    var bar = document.getElementById('batchBar');
    if (text) text.textContent = ok ? 'Message sent' : 'Send failed';
    if (stats) stats.textContent = ok ? 'Delivered to ' + (name || '') : (message || 'Error');
    setBatchUi({ pill: ok ? 'Done' : 'Failed', pillClass: ok ? 'done' : 'failed', pct: 100, sent: ok ? 1 : 0, failed: ok ? 0 : 1, left: 0 });
    appendBatchLog(name, (message || (ok ? 'Delivered' : 'Failed')), ok);
    singleBarTimer = setTimeout(function() {
        singleBarTimer = null;
        if (batchRunning) return;
        if (bar) bar.style.display = 'none';
    }, 2500);
}

function doSend(id, card, btn, action, successMsg, markFn, retryCount) {
    retryCount = retryCount || 0;
    var name = card ? (card.dataset.name || '') : '';
    showSingleBar(name);
    setLoading(btn, true);
    api(action, 'POST', (function(){ var fd = new FormData(); fd.append('id', id); return fd; })())
        .then(function(r) {
            setLoading(btn, false);
            if (r.ok) {
                markFn(card);
                if (r.fallback) {
                    showToast(successMsg + ' (sent via ' + r.sender + ')', 'ok');
                } else {
                    showToast(successMsg, 'ok');
                }
                finishSingleBar(true, successMsg, name);
            } else {
                showToast('Failed: ' + (r.error || 'Unknown error'), 'err');
                card.dataset.state = 'error';
                setBadge(card, 'bdg-e', 'Error');
                setMeta(card, 'Error: ' + ((r.error || '').slice(0, 70)));
                finishSingleBar(false, r.error || 'Unknown error', name);
            }
        })
        .catch(function(err) {
            setLoading(btn, false);
            var errMsg = (err && err.message) ? err.message : 'Network error';
            if (retryCount < 1) {
                showToast('Retrying… ' + errMsg, 'err');
                setTimeout(function(){ doSend(id, card, btn, action, successMsg, markFn, retryCount + 1); }, 1500);
                return;
            }
            showToast('Failed: ' + errMsg + ' — is the server running?', 'err');
            card.dataset.state = 'error';
            setBadge(card, 'bdg-e', 'Error');
            setMeta(card, 'Error: ' + errMsg.slice(0, 70));
            finishSingleBar(false, errMsg, name);
        });
}

function sendOne(id, name, card, btn) {
    confirmDialog('Send initial email', 'Send the outreach email to ' + name + '?', 'Send email')
        .then(function(ok){ if (ok) doSend(id, card, btn, 'send', 'Sent to ' + name, markSent); });
}
function sendFup(id, name, card, btn) {
    confirmDialog('Send follow-up', 'Send the follow-up email to ' + name + '?', 'Send follow-up')
        .then(function(ok){ if (ok) doSend(id, card, btn, 'send_followup', 'Follow-up sent to ' + name, markFollowup); });
}

document.addEventListener('click', function(e) {
    var b = e.target.closest('[data-act]');
    if (!b || b.disabled || b.hidden) return;
    var card = b.closest('.card');
    if (!card) return;
    var id = card.dataset.id, name = card.dataset.name;
    switch (b.dataset.act) {
        case 'preview': preview(id, b); break;
        case 'send': sendOne(id, name, card, b); break;
        case 'previewFup': previewFup(id, b); break;
        case 'sendFup': sendFup(id, name, card, b); break;
    }
});

/* ---------- Copy email / focus on map ---------- */
document.addEventListener('click', function(e) {
    var c = e.target.closest('[data-copy]');
    if (c) {
        var text = c.getAttribute('data-copy');
        function done() { showToast('Email copied', 'ok'); }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done).catch(function(){ showToast('Could not copy', 'err'); });
        } else {
            var ta = document.createElement('textarea');
            ta.value = text; document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); done(); } catch (err) { showToast('Could not copy', 'err'); }
            document.body.removeChild(ta);
        }
        return;
    }
    var p = e.target.closest('[data-uni-focus]');
    if (p) {
        openMap();
        focusUni(p.getAttribute('data-uni-focus'));
    }
});

function renderAttach(elId, list, emptyText) {
    var el = document.getElementById(elId);
    if (!el) return;
    el.innerHTML = '';
    var files = Array.isArray(list) ? list : [];
    if (!files.length) {
        var none = document.createElement('span');
        none.className = 'a-none';
        none.textContent = emptyText || 'No files in csc_email_attachments/';
        el.appendChild(none);
        return;
    }
    files.forEach(function(f) {
        var chip = document.createElement('span');
        chip.className = 'a-chip';
        chip.title = f;
        chip.textContent = f;
        el.appendChild(chip);
    });
}

/* ---------- Previews ---------- */
function preview(id, btn) {
    setLoading(btn, true);
    var fd = new FormData(); fd.append('id', id);
    api('preview', 'POST', fd).then(function(r) {
        setLoading(btn, false);
        if (!r.ok) { showToast(r.error || 'Preview failed', 'err'); return; }
        document.getElementById('prevSubj').textContent = r.subject;
        document.getElementById('prevBody').textContent = r.body;
        renderAttach('prevAttach', r.attachments, 'No files in csc_email_attachments/');
        var card = btn.closest('.card');
        var sendBtn = document.getElementById('prevSendBtn');
        var cardSend = card ? card.querySelector('[data-act="send"]') : null;
        var canSend = !!cardSend && !cardSend.disabled;
        sendBtn.style.display = canSend ? '' : 'none';
        openModal('prevModal');
        sendBtn.onclick = function() {
            closeModal('prevModal');
            if (!canSend) return;
            doSend(id, card, cardSend, 'send', 'Email sent!', markSent);
        };
    }).catch(function(){ setLoading(btn, false); showToast('Network error', 'err'); });
}

function previewFup(id, btn) {
    setLoading(btn, true);
    var fd = new FormData(); fd.append('id', id);
    api('preview_followup', 'POST', fd).then(function(r) {
        setLoading(btn, false);
        if (!r.ok) { showToast(r.error || 'Preview failed', 'err'); return; }
        document.getElementById('fupSubj').textContent = r.subject;
        document.getElementById('fupBody').textContent = r.body;
        renderAttach('fupAttach', r.attachments, 'None — follow-up emails are sent without attachments.');
        var card = btn.closest('.card');
        var sendBtn = document.getElementById('fupSendBtn');
        var cardSend = card ? card.querySelector('[data-act="sendFup"]') : null;
        var canSend = !!cardSend && !cardSend.disabled && !cardSend.hidden;
        sendBtn.style.display = canSend ? '' : 'none';
        openModal('fupModal');
        sendBtn.onclick = function() {
            closeModal('fupModal');
            if (!canSend) return;
            doSend(id, card, cardSend, 'send_followup', 'Follow-up sent!', markFollowup);
        };
    }).catch(function(){ setLoading(btn, false); showToast('Network error', 'err'); });
}

/* ---------- Pagination / lazy loading ---------- */
var gridCards = [];
var loadedCount = 0;
var queryTotal = 0;
var curFilter = 'all';
var curSearch = '';
var curUni = '';
var curSort = '';
var isLoadingCards = false;
var loadObserver = null;
var sentinelEl = null;
var fetchSeq = 0;

function getSentinel() {
    if (!sentinelEl) sentinelEl = document.getElementById('loadSentinel');
    return sentinelEl;
}
function getGrid() {
    var grid = document.getElementById('grid');
    if (grid) return grid;
    // The initial render may have shown the empty state instead of a grid.
    grid = document.createElement('div');
    grid.className = 'grid';
    grid.id = 'grid';
    var anchor = getSentinel() || document.getElementById('moreWrap');
    if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(grid, anchor);
    else document.body.appendChild(grid);
    sentinelEl = null;
    return grid;
}
function updateLoadUI() {
    var wrap = document.getElementById('moreWrap');
    var more = document.getElementById('moreBtn');
    var mr = document.getElementById('moreRest');
    var status = document.getElementById('loadStatus');
    var sentinel = getSentinel();
    var hasMore = loadedCount < queryTotal;
    if (wrap) { wrap.hidden = !hasMore; wrap.style.display = ''; }
    if (more) { more.disabled = isLoadingCards; more.classList.toggle('is-loading', isLoadingCards); }
    if (mr) mr.textContent = Math.max(0, queryTotal - loadedCount);
    if (status) status.textContent = isLoadingCards ? 'Loading more professors…' : '';
    if (sentinel) sentinel.hidden = !hasMore || isLoadingCards;
}
function initGrid() {
    gridCards = Array.prototype.slice.call(document.querySelectorAll('#grid .card'));
    loadedCount = gridCards.length;
    var grid = document.getElementById('grid');
    var totalAttr = grid ? parseInt(grid.getAttribute('data-total'), 10) : NaN;
    var mr = document.getElementById('moreRest');
    queryTotal = isNaN(totalAttr) ? loadedCount + (parseInt((mr && mr.textContent) || '0', 10) || 0) : totalAttr;
    if (queryTotal < loadedCount) queryTotal = loadedCount;
    applyVisibility(PAGE_SIZE);
    armLazyLoader();
}
function applyVisibility(visibleCount) {
    var n = Math.min(visibleCount, gridCards.length);
    gridCards.forEach(function(c, i){ c.classList.toggle('card--visible', i < n); });
    updateLoadUI();
}
function cardsEndpoint(offset) {
    var params = 'action=cards&filter=' + encodeURIComponent(curFilter) + '&sort=' + encodeURIComponent(curSort) + '&offset=' + offset;
    if (curSearch) params += '&search=' + encodeURIComponent(curSearch);
    if (curUni) params += '&uni=' + encodeURIComponent(curUni);
    params += '&region=' + encodeURIComponent(currentRegion || 'all');
    params += '&country=' + encodeURIComponent(currentCountry || 'all');
    return 'api.php?' + params;
}
function fetchCards(offset, replace) {
    // A filter/search/sort change (replace) must always go through, even while a
    // lazy-load page is in flight. The sequence guard below discards stale results.
    if (isLoadingCards && !replace) return Promise.resolve(null);
    var seq = ++fetchSeq;
    isLoadingCards = true;
    updateLoadUI();
    return fetch(cardsEndpoint(offset)).then(function(r){ return r.json(); }).then(function(r){
        if (seq !== fetchSeq) return null; // a newer request superseded this one
        if (!r.ok) { throw new Error(r.error || 'Failed to load cards'); }
        var grid = getGrid();
        var holder = document.createElement('div');
        holder.innerHTML = r.html || '';
        var frag = document.createDocumentFragment();
        while (holder.firstChild) frag.appendChild(holder.firstChild);
        if (replace) { grid.innerHTML = ''; }
        grid.appendChild(frag);
        gridCards = Array.prototype.slice.call(grid.querySelectorAll('.card'));
        loadedCount = gridCards.length;
        queryTotal = r.total || 0;
        // If the API returned no rows, stop asking for more.
        if ((r.loaded || 0) === 0) queryTotal = loadedCount;
        isLoadingCards = false;
        applyVisibility(loadedCount);
        armLazyLoader();
        return r;
    }).catch(function(err){
        if (seq !== fetchSeq) return null;
        isLoadingCards = false;
        updateLoadUI();
        if (typeof showToast === 'function') {
            showToast('Could not load professors: ' + ((err && err.message) || 'network error'), 'err');
        }
        return { ok: false, total: queryTotal, loaded: 0 };
    });
}
function showMore() {
    if (isLoadingCards || loadedCount >= queryTotal) return Promise.resolve(null);
    return fetchCards(loadedCount);
}
/* Infinite scroll: fetch the next page when the sentinel approaches the viewport.
   A plain scroll listener below acts as a fallback for browsers without IO. */
function armLazyLoader() {
    var sentinel = getSentinel();
    if (!sentinel) return;
    if (typeof IntersectionObserver === 'function') {
        if (loadObserver) loadObserver.disconnect();
        loadObserver = new IntersectionObserver(function(entries) {
            for (var i = 0; i < entries.length; i++) {
                if (entries[i].isIntersecting && !isLoadingCards && loadedCount < queryTotal) {
                    showMore();
                    break;
                }
            }
        }, { root: null, rootMargin: '500px 0px', threshold: 0 });
        loadObserver.observe(sentinel);
    }
}
window.addEventListener('scroll', function() {
    if (isLoadingCards || loadedCount >= queryTotal) return;
    var sentinel = getSentinel();
    if (!sentinel || sentinel.hidden) return;
    var rect = sentinel.getBoundingClientRect();
    if (rect.top < window.innerHeight + 500) showMore();
}, { passive: true });
window.showMore = showMore;

/* ---------- Sorting ---------- */
function applySort() {
    var sel = document.getElementById('sortSel');
    if (!sel) return;
    curSort = sel.value;
    return fetchCards(0, true);
}

function setRecordView(view) {
    var grid = document.getElementById('grid');
    if (!grid) return;
    var mode = view === 'list' ? 'list' : 'grid';
    grid.classList.toggle('is-list', mode === 'list');
    document.querySelectorAll('#viewSwitch .view-btn').forEach(function(btn) {
        btn.classList.toggle('on', btn.dataset.view === mode);
    });
    try { localStorage.setItem('csc-record-view', mode); } catch (e) {}
}
function initRecordView() {
    var saved = 'grid';
    try { saved = localStorage.getItem('csc-record-view') || 'grid'; } catch (e) {}
    setRecordView(saved);
    document.querySelectorAll('#viewSwitch .view-btn').forEach(function(btn) {
        btn.addEventListener('click', function(){ setRecordView(btn.dataset.view); });
    });
}

/* ---------- Sidebar university filter ---------- */
function initUniFilter() {
    var input = document.getElementById('uniSearch');
    if (!input) return;
    var rows = Array.prototype.slice.call(document.querySelectorAll('#uniList .su'));
    var timer = null;
    function geoMatch() {
        var region = currentRegion || 'all';
        var country = currentCountry || 'all';
        return function(el) {
            if (country !== 'all') {
                return String((el.dataset.country || '')).toLowerCase() === country;
            }
            if (region !== 'all') {
                // use the same matching as the map
                return matchesMapRegion(el.dataset.country, region);
            }
            return true;
        };
    }
    function apply(q) {
        var geo = geoMatch();
        var shown = 0;
        for (var i = 0; i < rows.length; i++) {
            var el = rows[i];
            var hay = ((el.dataset.uni || '') + ' ' + (el.dataset.country || '')).toLowerCase();
            var hit = q === '' || hay.indexOf(q) !== -1;
            el.hidden = !(hit && geo(el));
            if (el.hidden) continue;
            if (el.offsetParent !== null || true) shown++;
        }
        var none = document.getElementById('uniNone');
        var any = document.querySelectorAll('#uniList .su:not([hidden])').length;
        if (none) none.hidden = (q === '' || any > 0);
    }
    input.addEventListener('input', function() {
        if (timer) clearTimeout(timer);
        timer = setTimeout(function() {
            apply(input.value.trim().toLowerCase());
        }, 120);
    });
    // Re-run geo filter when region/country changes.
    var applyAll = function() { apply(input.value.trim().toLowerCase()); };
    window.applyUniGeoFilter = applyAll;
}

/* ---------- University photo hero (top-right) ----------
   Shows the selected university's photos. Selection comes from the sidebar
   university list AND from map pins / map popups (see notifyUniSelected). */
var uniPhotosCache = {};
var uniPhotoActive = {};

function uniInitials(name) {
    var words = String(name || '').replace(/[^A-Za-z0-9 ]/g, ' ').split(/\s+/).filter(Boolean);
    if (!words.length) return '?';
    if (words.length === 1) return words[0].slice(0, 2).toUpperCase();
    return (words[0][0] + words[1][0]).toUpperCase();
}
function uniPlaceFor(name) {
    var g = (typeof uniIndex !== 'undefined' && uniIndex[name]) ? uniIndex[name] : null;
    if (g) return [g.city, g.country].filter(Boolean).join(', ');
    var link = document.querySelector('#uniList a.su[data-uni="' + (window.CSS && CSS.escape ? CSS.escape(name) : name.replace(/"/g, '\\"')) + '"]');
    return link ? (link.dataset.country || '') : '';
}
function renderUniPhotos(name) {
    var hero = document.getElementById('uniHero');
    if (!hero) return;
    if (!name) { hero.hidden = true; return; }
    hero.hidden = false;
    var photos = uniPhotosCache[name] || [];
    var img = document.getElementById('uniHeroImg');
    var nameEl = document.getElementById('uniHeroName');
    var placeEl = document.getElementById('uniHeroPlace');
    var srcEl = document.getElementById('uniHeroSource');
    var gal = document.getElementById('uniGal');
    var glink = document.getElementById('uniHeroGoogle');
    var stage = img ? img.parentNode : null;

    if (nameEl) nameEl.textContent = name;
    var place = uniPlaceFor(name);
    if (placeEl) { placeEl.textContent = place; placeEl.hidden = !place; }
    if (glink) {
        glink.href = 'https://www.google.com/search?tbm=isch&q=' + encodeURIComponent(name + ' university campus');
        glink.setAttribute('aria-label', 'Open Google Images for ' + name);
    }
    // Clear previous placeholder
    if (stage) {
        var oldPh = stage.querySelector('.uni-hero-ph');
        if (oldPh) oldPh.remove();
    }
    // Choose photo (remember last clicked thumb for this university)
    var idx = uniPhotoActive[name] || 0;
    var chosen = photos[idx] || photos[0] || null;
    if (chosen && img) {
        img.classList.remove('on');
        img.onload = function() { img.classList.add('on'); };
        img.onerror = function() {
            // bad thumbnail URL — try the next photo, then fall back to initials
            if (photos.length > idx + 1) {
                idx++; uniPhotoActive[name] = idx; renderUniPhotos(name);
            } else { showPlaceholder(stage, name); }
        };
        img.src = chosen.src;
        if (img.complete && img.naturalWidth > 0) img.classList.add('on');
        if (srcEl) { srcEl.textContent = chosen.source || 'Wikimedia'; srcEl.hidden = false; }
    } else {
        if (img) { img.classList.remove('on'); img.removeAttribute('src'); }
        showPlaceholder(stage, name);
        if (srcEl) srcEl.hidden = true;
    }
    // Thumbnails
    if (gal) {
        gal.textContent = '';
        photos.slice(0, 5).forEach(function(p, i) {
            if (!p || !p.src) return;
            var t = document.createElement('img');
            t.className = 'ug-thumb' + (i === idx ? ' on' : '');
            t.src = p.src;
            t.alt = p.title || name;
            t.title = p.title || name;
            t.loading = 'lazy';
            t.addEventListener('click', function() {
                uniPhotoActive[name] = i;
                renderUniPhotos(name);
            });
            gal.appendChild(t);
        });
    }
}
function showPlaceholder(stage, name) {
    if (!stage) return;
    var ph = document.createElement('div');
    ph.className = 'uni-hero-ph';
    ph.innerHTML = '<div class="uni-hero-ph-mark" aria-hidden="true">'
        + '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">'
        + '<path d="M3 21h18M5 21V9l7-5 7 5v12M9 21v-6h6v6M9 11h.01M15 11h.01"/></svg></div>'
        + '<span class="uni-hero-ph-initials">' + (name ? uniInitials(name) : '?') + '</span>'
        + '<span class="uni-hero-ph-txt">' + (name ? 'Loading university photo…' : 'Select a university') + '</span>';
    stage.appendChild(ph);
}
function fetchUniPhotos(name) {
    var hero = document.getElementById('uniHero');
    if (!hero) return;
    hero.setAttribute('data-uni', name || '');
    if (!name) { hero.hidden = true; return; }
    // Show the card + placeholder immediately while photos load.
    renderUniPhotos(name);
    if (uniPhotosCache[name]) { renderUniPhotos(name); return; }
    fetch('api.php?action=uni_photos&uni=' + encodeURIComponent(name))
        .then(function(r) { return r.json(); })
        .then(function(d) {
            // user may have selected another university while fetching
            if (hero.getAttribute('data-uni') !== name) return;
            uniPhotosCache[name] = (d && d.photos) ? d.photos : [];
            renderUniPhotos(name);
        })
        .catch(function() {
            if (hero.getAttribute('data-uni') === name) renderUniPhotos(name);
        });
}
/** Single entry point used by sidebar, map pins and map popups. */
function notifyUniSelected(name) {
    name = String(name || '').trim();
    if (!name) return;
    // Keep the sidebar selection visual state in sync.
    document.querySelectorAll('#uniList a.su').forEach(function(x) {
        x.classList.toggle('a', (x.dataset.uni || '') === name);
    });
    // The photo card lives at the top of the right-hand map panel — make sure
    // that panel is visible when a university is picked from the sidebar.
    if (typeof openMap === 'function') openMap();
    fetchUniPhotos(name);
}
function initUniGal() {
    var list = document.getElementById('uniList');
    if (list) {
        list.addEventListener('click', function(e) {
            var a = e.target.closest ? e.target.closest('a.su[data-uni]') : null;
            if (!a) return;
            var name = a.dataset.uni || '';
            if (!name) return; // let "All universities" navigate normally
            // A real navigation keeps the directory, selected-university panel,
            // chips and photo card all in sync with the clicked university.
            // The photo is restored from the API on load (fetchUniPhotos below).
            e.preventDefault();
            window.location.href = a.getAttribute('href');
        });
    }
    // Also catch university links rendered inside Leaflet map popups.
    document.addEventListener('click', function(e) {
        var a = e.target.closest ? e.target.closest('a[data-uni-pop]') : null;
        if (!a) return;
        // Let the popup link navigate normally so the whole page updates.
        notifyUniSelected(a.getAttribute('data-uni-pop') || '');
    });
    var initial = (typeof CURRENT_UNI !== 'undefined' && CURRENT_UNI) ? CURRENT_UNI : '';
    if (!initial && list) {
        var cur = list.querySelector('a.su.a[data-uni]');
        initial = cur ? (cur.dataset.uni || '') : '';
    }
    if (initial) fetchUniPhotos(initial);
}

/* ---------- Batch sending ---------- */
var batchRunning = false;
var batchStopFlag = false;
var batchBtn = null;

function runBatch(action, targets, label, btn) {
    if (batchRunning) return;
    if (action === 'send') {
        var remaining = (typeof EMAIL_QUOTA !== 'undefined' ? EMAIL_QUOTA : 300) - (typeof SENT_COUNT !== 'undefined' ? SENT_COUNT : 0);
        if (remaining <= 0) { showToast('Email quota reached — no more professors can be emailed.', 'err'); return; }
        if (targets.length > remaining) {
            targets = targets.slice(0, remaining);
            showToast('Quota allows ' + remaining + ' more email(s); sending first ' + remaining + '.', 'ok');
        }
    }
    if (targets.length === 0) { showToast('Nothing to send — no matching professors', 'err'); return; }

    confirmDialog('Send ' + label, 'Send ' + label + ' to ' + targets.length + ' professor(s)? Emails will be sent one at a time from your primary Gmail account.', 'Start sending')
        .then(function(ok) {
            if (!ok) return;
            startBatch(action, targets, label, btn);
        });
}

function findCard(id) {
    var cards = document.querySelectorAll('#grid .card');
    for (var i = 0; i < cards.length; i++) {
        if (String(cards[i].dataset.id) === String(id)) return cards[i];
    }
    return null;
}

function startBatch(action, targets, label, btn) {
    batchRunning = true;
    batchStopFlag = false;
    batchBtn = btn || null;
    if (batchBtn) batchBtn.style.display = 'none';
    var stop = document.getElementById('stopBtn');
    if (stop) stop.style.display = 'inline-flex';
    var bar = document.getElementById('batchBar');
    if (bar) bar.style.display = 'block';
    var log = document.getElementById('batchLog');
    clearBatchLog();
    var stats = document.getElementById('batchStats');
    if (stats) stats.textContent = label || 'Preparing…';
    setBatchUi({ text: label || 'Sending', sub: 'Preparing…', pill: 'Live', pillClass: '', pct: 0, sent: 0, failed: 0, left: targets.length });

    var sent = 0, failed = 0, idx = 0;

    function finish() {
        setBatchUi({ text: 'Outreach complete', sub: 'Sent: ' + sent + '  ·  Failed: ' + failed, pill: (sent > 0 && failed === 0) ? 'Done' : (failed > 0 ? 'Issues' : 'Done'), pillClass: (failed > 0 && sent === 0) ? 'failed' : 'done', pct: 100, sent: sent, failed: failed, left: 0 });
        batchRunning = false;
        if (batchBtn) batchBtn.style.display = '';
        if (stop) stop.style.display = 'none';
        showToast('Finished — ' + sent + ' sent, ' + failed + ' failed', sent > 0 ? 'ok' : 'err');
        setTimeout(function(){ location.reload(); }, 1800);
    }

    function logLine(text, ok) {
        var name = String(text || '').split(' — ')[0];
        var msg = String(text || '').split(' — ').slice(1).join(' — ');
        appendBatchLog(name, msg || (ok ? 'Delivered' : 'Failed'), ok);
    }

    function sendNext() {
        if (batchStopFlag || idx >= targets.length) { finish(); return; }
        // Stop cleanly once today's quota is exhausted (server enforces it too).
        if (action === 'send' && typeof EMAIL_QUOTA !== 'undefined' && typeof SENT_COUNT !== 'undefined' && SENT_COUNT >= EMAIL_QUOTA) {
            var qtxt = document.getElementById('batchText'); if (qtxt) qtxt.textContent = 'Quota reached';
            var qst = document.getElementById('batchStats'); if (qst) qst.textContent = 'Daily quota of ' + EMAIL_QUOTA + ' reached — stopping';
            batchStopFlag = true;
            finish();
            return;
        }
        var t = targets[idx];
        setBatchUi({ text: 'Sending ' + (idx + 1) + '/' + targets.length, sub: t.name || 'Preparing…', pill: 'Live', pillClass: '', pct: (idx / Math.max(1, targets.length)) * 100, sent: sent, failed: failed, left: targets.length - sent - failed });

        var endpoint = (action === 'send_followup') ? 'send_followup' : 'send';
        var fd = new FormData();
        fd.append('id', t.id);

        api(endpoint, 'POST', fd).then(function(r){
            if (r && r.ok) {
                sent++;
                var el = t.el || findCard(t.id);
                if (el) (action === 'send_followup' ? markFollowup : markSent)(el);
                logLine((t.name || t.id) + ' — Sent', true);
            } else {
                failed++;
                var el2 = t.el || findCard(t.id);
                if (el2) { el2.dataset.state = 'error'; setBadge(el2, 'bdg-e', 'Error'); }
                logLine((t.name || t.id) + ' — ' + ((r && r.error) ? r.error : 'Failed'), false);
            }
        }).catch(function(err){
            failed++;
            var msg = (err && err.message) ? err.message : 'Network error';
            logLine((t.name || t.id) + ' — ' + msg, false);
        }).finally(function(){
            idx++;
            setBatchUi({ pct: (idx / Math.max(1, targets.length)) * 100, sent: sent, failed: failed, left: Math.max(0, targets.length - idx) });
            if (batchStopFlag || idx >= targets.length) { finish(); return; }
            sendNext();
        });
    }

    sendNext();
}

function hasMapGeoFilter() {
    return (currentRegion && currentRegion !== 'all') || (currentCountry && currentCountry !== 'all');
}
function sendCountsParams() {
    var params = 'action=send_counts&filter=' + encodeURIComponent(curFilter || 'all');
    if (curSearch) params += '&search=' + encodeURIComponent(curSearch);
    // When a map region/country filter is active, scope counts to that region/country
    // (ignore uni-specific page filter which can incorrectly zero counts).
    if (curUni && !hasMapGeoFilter()) params += '&uni=' + encodeURIComponent(curUni);
    params += '&region=' + encodeURIComponent(currentRegion || 'all');
    params += '&country=' + encodeURIComponent(currentCountry || 'all');
    return 'api.php?' + params;
}
function refreshSendCounts() {
    fetch(sendCountsParams()).then(function(r){ return r.json(); }).then(function(r){
        if (!r.ok) return;
        var setCount = function(btnId, n) {
            var el = document.querySelector('#' + btnId + ' .btn-n');
            var btn = document.getElementById(btnId);
            if (el) el.textContent = n;
            if (btn) btn.disabled = !(n > 0);
        };
        setCount('sendAllBtn', parseInt(r.send, 10) || 0);
        setCount('sendFupAllBtn', parseInt(r.send_followup, 10) || 0);
    }).catch(function(){});
}

function sendAllOneByOne() {
    var params = 'api.php?action=send_targets&filter=' + encodeURIComponent(curFilter || 'all');
    if (curSearch) params += '&search=' + encodeURIComponent(curSearch);
    if (curUni && !hasMapGeoFilter()) params += '&uni=' + encodeURIComponent(curUni);
    params += '&region=' + encodeURIComponent(currentRegion || 'all');
    params += '&country=' + encodeURIComponent(currentCountry || 'all');
    fetch(params).then(function(r){ return r.json(); }).then(function(r) {
        if (!r.ok) { showToast(r.error || 'Failed to load send targets', 'err'); return; }
        var targets = (r.targets || []).map(function(t) { return { id: String(t.id), name: t.name || '' }; });
        runBatch('send', targets, 'initial emails', document.getElementById('sendAllBtn'));
    }).catch(function(err) { showToast('Failed: ' + ((err && err.message) ? err.message : 'Network error'), 'err'); });
}
function sendAllFollowups() {
    var params = 'api.php?action=send_followup_targets&filter=' + encodeURIComponent(curFilter || 'all');
    if (curSearch) params += '&search=' + encodeURIComponent(curSearch);
    if (curUni && !hasMapGeoFilter()) params += '&uni=' + encodeURIComponent(curUni);
    params += '&region=' + encodeURIComponent(currentRegion || 'all');
    params += '&country=' + encodeURIComponent(currentCountry || 'all');
    fetch(params).then(function(r){ return r.json(); }).then(function(r) {
        if (!r.ok) { showToast(r.error || 'Failed to load follow-up targets', 'err'); return; }
        var targets = (r.targets || []).map(function(t) { return { id: String(t.id), name: t.name || '' }; });
        runBatch('send_followup', targets, 'follow-ups', document.getElementById('sendFupAllBtn'));
    }).catch(function(err) { showToast('Failed: ' + ((err && err.message) ? err.message : 'Network error'), 'err'); });
}
function stopBatch() {
    batchStopFlag = true;
    setBatchUi({ text: 'Stopping…', sub: 'Finishing current email and stopping', pill: 'Stopping', pillClass: 'failed' });
}

/* ---------- Misc UI ---------- */
function testSend() {
    confirmDialog('Send test email', 'Send a test email to ' + (SMTP_USER_JS || 'your account') + '?', 'Send test')
        .then(function(ok) {
            if (!ok) return;
            api('test_send', 'POST').then(function(r) {
                r.ok ? showToast('Test email sent!', 'ok') : showToast('Failed: ' + (r.error || ''), 'err');
            });
        });
}

function showSettings() { openModal('setModal'); }
function showHelp() { openModal('helpModal'); }

function openProvenance() {
    var frame = document.getElementById('provFrame');
    if (frame && (frame.getAttribute('src') === 'about:blank' || !frame.getAttribute('src'))) {
        frame.setAttribute('src', 'documents.php');
    }
    openModal('provModal');
}

function saveSet() {
    var btn = document.getElementById('saveBtn');
    setLoading(btn, true);
    var data = {
        gmail: {
            smtp_host: document.getElementById('setHost').value,
            smtp_port: parseInt(document.getElementById('setPort').value, 10),
            from_name: document.getElementById('setName').value
        },
        quota: {
            limit: parseInt(document.getElementById('setQuota').value, 10) || 250
        },
        timezone: (document.getElementById('setTz').value || '').trim() || 'Asia/Karachi'
    };
    api('save_settings', 'POST', data).then(function(r) {
        setLoading(btn, false);
        if (r.ok) { showToast('Settings saved', 'ok'); closeModal('setModal'); setTimeout(function(){ location.reload(); }, 600); }
        else showToast('Could not save settings', 'err');
    }).catch(function(){ setLoading(btn, false); showToast('Network error', 'err'); });
}

/* Reset the current quota day: clears today's send counter so the full daily
   quota is available again. Records sent on earlier days keep their state. */
function resetTodayQuota() {
    var btn = document.getElementById('resetQuotaBtn');
    confirmDialog(
        "Reset today's quota",
        "Clear the send counter for today's quota day so the full daily quota (" + (typeof EMAIL_QUOTA !== 'undefined' ? EMAIL_QUOTA : 250) + " emails) is available again? Professors emailed earlier today will be contactable again.",
        'Reset quota',
        true
    ).then(function(ok) {
        if (!ok) return;
        setLoading(btn, true);
        api('reset_quota', 'POST').then(function(r) {
            setLoading(btn, false);
            if (!r.ok) { showToast('Reset failed: ' + (r.error || 'unknown error'), 'err'); return; }
            showToast('Quota day ' + (r.day || '') + ' reset — ' + (r.cleared || 0) + " record(s) cleared, " + (r.left || 0) + ' slot(s) left', 'ok');
            if (typeof SENT_COUNT !== 'undefined') SENT_COUNT = 0;
            refreshQuotaStat();
            setTimeout(function(){ location.reload(); }, 900);
        }).catch(function(){ setLoading(btn, false); showToast('Network error', 'err'); });
    });
}

function testSmtp() {
    var btn = document.getElementById('smtpBtn');
    setLoading(btn, true);
    api('test_smtp', 'POST').then(function(r) {
        setLoading(btn, false);
        r.ok ? showToast(r.message || 'SMTP OK', 'ok') : showToast('SMTP error: ' + (r.error || ''), 'err');
    }).catch(function(){ setLoading(btn, false); showToast('Network error', 'err'); });
}

function toggleTheme() {
    var cur = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', cur);
    try { localStorage.setItem('csc-theme', cur); } catch (e) {}
    paintThemeBtn();
    refreshMarkerColors();
}
function paintThemeBtn() {
    var b = document.getElementById('themeBtn');
    if (!b) return;
    var dark = document.documentElement.getAttribute('data-theme') === 'dark';
    b.innerHTML = dark
        ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>'
        : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"/></svg>';
    b.title = dark ? 'Switch to light mode' : 'Switch to dark mode';
}

function toggleSide() {
    var side = document.getElementById('side');
    var bd = document.getElementById('sideBackdrop');
    var open = side.classList.toggle('open');
    bd.classList.toggle('on', open);
}

/* ---------- Map (OpenStreetMap / Leaflet) ---------- */
var map = null, markerLayer = null, mapMarkers = [], activeMarker = null, currentRegion = 'all', currentCountry = 'all';
var uniIndex = {};
var EUROPE_COUNTRIES = ['albania','andorra','austria','belarus','belgium','bosnia and herzegovina','bulgaria','croatia','cyprus','czechia','czech republic','denmark','estonia','finland','france','germany','greece','hungary','iceland','ireland','italy','kosovo','latvia','liechtenstein','lithuania','luxembourg','malta','moldova','monaco','montenegro','netherlands','north macedonia','norway','poland','portugal','romania','san marino','serbia','slovakia','slovenia','spain','sweden','switzerland','turkey','ukraine','united kingdom','vatican city'];

function mapColors() {
    var cs = getComputedStyle(document.documentElement);
    function v(n) { return cs.getPropertyValue(n).trim(); }
    return { pending: v('--map-pending'), progress: v('--map-progress'), done: v('--map-done'), accepted: v('--map-accepted') };
}
function groupColor(g) {
    var c = mapColors();
    if (g.acc > 0) return c.accepted;
    if (g.sent >= g.total) return c.done;
    if (g.sent > 0) return c.progress;
    return c.pending;
}
function markerRadius(total) {
    return 4 + Math.min(10, Math.sqrt(Math.max(total, 1)) * 1.25);
}
function matchRegion(g) {
    var c = (g.country || '').toLowerCase();
    if (currentCountry !== 'all') return c === currentCountry;
    return matchesMapRegion(g.country, currentRegion);
}
function matchCountry(g) {
    return currentCountry === 'all' || (g.country || '').toLowerCase() === currentCountry;
}
function buildPopup(g) {
    var wrap = document.createElement('div');
    wrap.className = 'mp-pop';
    var h = document.createElement('h4');
    h.textContent = g.c;
    wrap.appendChild(h);
    var sub = document.createElement('div');
    sub.className = 'mp-pop-sub';
    sub.textContent = [g.city, g.country].filter(Boolean).join(', ');
    wrap.appendChild(sub);
    var pct = g.total > 0 ? Math.round(g.sent / g.total * 100) : 0;
    var bar = document.createElement('div');
    bar.className = 'mp-pop-bar';
    var fill = document.createElement('i');
    fill.style.width = pct + '%';
    bar.appendChild(fill);
    wrap.appendChild(bar);
    var stat = document.createElement('div');
    stat.className = 'mp-pop-stat';
    stat.textContent = g.sent + ' of ' + g.total + ' professors emailed' + (g.acc ? ' · ' + g.acc + ' accepted' : '');
    wrap.appendChild(stat);

    var links = document.createElement('div');
    links.className = 'mp-pop-links';
    var names = g.names.slice().sort(function(a, b){ return b.total - a.total; });
    names.forEach(function(m) {
        var a = document.createElement('a');
        var params = ['filter=' + encodeURIComponent(CURRENT_FILTER)];
        if (CURRENT_SEARCH) params.push('search=' + encodeURIComponent(CURRENT_SEARCH));
        params.push('uni=' + encodeURIComponent(m.n));
        a.href = '?' + params.join('&');
        a.setAttribute('data-uni-pop', m.n);
        a.textContent = m.n + ' · ' + m.sent + '/' + m.total;
        links.appendChild(a);
    });
    wrap.appendChild(links);

    // Admission timeline (Master's)
    var tl = resolveAdmissionTimeline(g);
    if (tl) {
        var adm = document.createElement('div');
        adm.className = 'mp-pop-adm';
        var lbl = document.createElement('div');
        lbl.className = 'mp-pop-adm-lbl';
        lbl.textContent = "Admission (Master's)";
        adm.appendChild(lbl);
        var txt = document.createElement('div');
        txt.className = 'mp-pop-adm-txt';
        txt.textContent = tl.masters || '';
        adm.appendChild(txt);
        wrap.appendChild(adm);
    }

    // Free Google Maps link (no API key needed)
    var gm = document.createElement('a');
    gm.className = 'mp-pop-gm';
    gm.href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(g.lat + ',' + g.lon);
    gm.target = '_blank';
    gm.rel = 'noopener';
    gm.textContent = 'Open in Google Maps ↗';
    wrap.appendChild(gm);
    return wrap;
}

function resolveAdmissionTimeline(g) {
    var data = (typeof ADM_TIMELINES !== 'undefined' && ADM_TIMELINES) ? ADM_TIMELINES : null;
    if (!data) return null;
    var byU = data.byUniversity || {};
    var byC = data.byCountry || {};
    function norm(s){ return String(s || '').trim().toLowerCase(); }
    var keys = [];
    if (g && g.c) keys.push(g.c);
    if (g && g.names) { g.names.forEach(function(m){ if (m && m.n) keys.push(m.n); }); }
    var found = null;
    // exact
    for (var i = 0; i < keys.length; i++) { if (keys[i] && byU[keys[i]]) { found = byU[keys[i]]; break; } }
    // case-insensitive
    if (!found) {
        var map = {};
        Object.keys(byU).forEach(function(k){ map[norm(k)] = byU[k]; });
        for (var j = 0; j < keys.length; j++) { var nk = norm(keys[j]); if (nk && map[nk]) { found = map[nk]; break; } }
    }
    if (found) {
        return { masters: found.masters || '', approx: !!found.approx, source: found.source || '', intake: found.intake || '', based_on: found.based_on || '', note: found.note || '' };
    }
    var country = (g && g.country) ? String(g.country) : '';
    var ctext = byC[country] || '';
    if (!ctext) {
        var cn = norm(country);
        Object.keys(byC).forEach(function(k){ if (norm(k) === cn) ctext = byC[k]; });
    }
    if (ctext) {
        return { masters: ctext, approx: true, source: '', intake: '', based_on: country ? (country + ' typical cycle (approx.)') : '', note: 'Country/general guidance; confirm on official university admissions page.' };
    }
    return { masters: "Admission timeline not found. Check the university's official graduate admissions page for current Master's deadlines (previous-year cycles can be used as an approximate guide).", approx: true, source: '', intake: '', based_on: '', note: '' };
}
var mapDataPromise = null;
var mapInitStarted = false;
function ensureMapData() {
    if (Array.isArray(UNI_GEO)) return Promise.resolve(UNI_GEO);
    if (mapDataPromise) return mapDataPromise;
    var url = (typeof UNI_GEO_URL !== 'undefined' && UNI_GEO_URL) ? UNI_GEO_URL : 'api.php?action=map_groups';
    mapDataPromise = fetch(url, {credentials:'same-origin'})
        .then(function(r){ return r.json(); })
        .then(function(d){ UNI_GEO = (d && d.ok && Array.isArray(d.groups)) ? d.groups : []; return UNI_GEO; })
        .catch(function(){ UNI_GEO = []; return UNI_GEO; });
    return mapDataPromise;
}
function initMap(force) {
    var box = document.getElementById('map');
    if (!box || mapInitStarted || map) return;
    var needsOpen = !!(CURRENT_UNI);
    if (needsOpen) openMap();
    var shouldRun = force || needsOpen || !document.documentElement.classList.contains('no-map');
    if (!shouldRun) return; // map hidden; will init when toggled open
    mapInitStarted = true;
    var run = function() {
        if (typeof L === 'undefined') {
            var tries = 0;
            var t = setInterval(function(){
                tries++;
                if (typeof L !== 'undefined') { clearInterval(t); ensureMapData().then(function(){ initMapBody(box); }); }
                else if (tries > 40) { clearInterval(t); mapInitStarted = false; box.innerHTML = '<div class="map-fallback">Map library unavailable.</div>'; }
            }, 100);
            return;
        }
        ensureMapData().then(function(){ initMapBody(box); });
    };
    if (needsOpen) { setTimeout(run, 250); }
    else if (force) { run(); }
    else if ('requestIdleCallback' in window) { requestIdleCallback(run, {timeout: 2500}); }
    else { setTimeout(run, 900); }
}

function initMapBody(box) {
    if (map) return;
    if (!Array.isArray(UNI_GEO)) UNI_GEO = [];
    map = L.map(box, { zoomControl: true, attributionControl: true, worldCopyJump: true, minZoom: 2 });
    var tileLayer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
    }).addTo(map);
    markerLayer = L.layerGroup().addTo(map);

    // Tile-error fallback: if tiles fail to load (gray screen), retry invalidateSize + reload.
    var tileRetryCount = 0;
    tileLayer.on('tileerror', function(err) {
        if (tileRetryCount < 5) {
            tileRetryCount++;
            setTimeout(function() {
                if (map) {
                    map.invalidateSize(true);
                    tileLayer.redraw();
                }
            }, 300 * tileRetryCount);
        }
    });

    // Self-test: count loaded tile images and report in console.
    var tilesLoaded = 0;
    tileLayer.on('tileload', function() { tilesLoaded++; });
    setTimeout(function() {
        var tileImgs = box.querySelectorAll('img.leaflet-tile');
        var loaded = 0;
        for (var i = 0; i < tileImgs.length; i++) {
            if (tileImgs[i].complete && tileImgs[i].naturalWidth > 0) loaded++;
        }
        console.log('[map self-test] container=' + box.offsetWidth + 'x' + box.offsetHeight +
            ' tileImgs=' + tileImgs.length + ' loaded=' + loaded +
            ' (tileload events=' + tilesLoaded + ')');
        if (tileImgs.length > 0 && loaded === 0) {
            // Gray screen detected — force reload.
            if (map) { map.invalidateSize(true); tileLayer.redraw(); }
        }
    }, 2000);

    UNI_GEO.forEach(function(g) {
        g.names.forEach(function(m){ uniIndex[m.n] = g; });
        var m = L.circleMarker([g.lat, g.lon], {
            radius: markerRadius(g.total),
            color: '#ffffff',
            weight: 1.5,
            fillColor: groupColor(g),
            fillOpacity: 0.92
        });
        m._group = g;
        m.bindPopup(function(){ return buildPopup(g); }, { minWidth: 200, maxWidth: 250, autoPanPadding: [16, 16] });
        m.on('click', function(){
            highlight(m);
            if (g.names && g.names.length === 1) {
                if (typeof notifyUniSelected === 'function') notifyUniSelected(g.names[0].n);
                filterByUni(g.names[0].n);
            } else { try { m.openPopup(); } catch (e) {} }
        });
        markerLayer.addLayer(m);
        mapMarkers.push(m);
    });
    var countryList = document.getElementById('mapCountries');
    if (countryList) {
        var countries = {};
        UNI_GEO.forEach(function(g) {
            if (g.country) countries[g.country] = true;
        });
        Object.keys(countries).sort().forEach(function(country) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'seg-b';
            button.dataset.country = country.toLowerCase();
            button.textContent = country;
            button.addEventListener('click', function() { setCountry(country.toLowerCase()); });
            countryList.appendChild(button);
        });
    }
    // Attach click handlers to region buttons too.
    document.querySelectorAll('#mapSeg .seg-b').forEach(function(btn) {
        btn.addEventListener('click', function() { setRegion(btn.dataset.region); });
    });
    initMapSearch();
    if (map) map.invalidateSize(true);
    if (CURRENT_UNI && uniIndex[CURRENT_UNI]) {
        var g = uniIndex[CURRENT_UNI];
        if (!matchRegion(g)) setRegion('all');
        // Force the panel visible and sized before any viewport change.
        openMap();
        // Read offsetWidth to force a synchronous reflow.
        void box.offsetWidth;
        map.invalidateSize(true);
        map.setView([g.lat, g.lon], 11, { animate: false });
        map.invalidateSize(true);
        var found = null;
        mapMarkers.forEach(function(mk){ if (mk._group === g) found = mk; });
        if (found) {
            highlight(found);
            setTimeout(function(){ if (map) { map.invalidateSize(true); found.openPopup(); } }, 200);
            setTimeout(function(){ if (map) map.invalidateSize(true); }, 600);
        }
    } else {
        setRegion('all');
    }
    // ResizeObserver: re-invalidate whenever the container changes size (fixes gray tiles).
    if (typeof ResizeObserver !== 'undefined' && box) {
        var ro = new ResizeObserver(function() {
            if (map) map.invalidateSize(true);
        });
        ro.observe(box);
    }
    // Also listen for window resize.
    window.addEventListener('resize', function(){ if (map) map.invalidateSize(true); });
}
function highlight(marker) {
    if (activeMarker && activeMarker !== marker) {
        activeMarker.setStyle({ color: '#ffffff', weight: 1.5 });
    }
    activeMarker = marker;
    if (marker) marker.setStyle({ color: mapColors().accepted, weight: 3.5 });
}
function filterByUni(name) {
    if (!name) return;
    var params = ['filter=' + encodeURIComponent(CURRENT_FILTER || 'all')];
    if (CURRENT_SEARCH) params.push('search=' + encodeURIComponent(CURRENT_SEARCH));
    params.push('uni=' + encodeURIComponent(name));
    window.location.href = '?' + params.join('&');
}
var LIVE_UNIVERSITIES = (typeof TOTAL_UNIVERSITIES === 'number') ? TOTAL_UNIVERSITIES : 0;
var LIVE_TOTAL = 0;
function refreshLiveStats() {
    fetch('api.php?action=stats&_=' + Date.now(), { cache: 'no-store' })
        .then(function(r){ return r.json(); })
        .then(function(d){
            if (!d || !d.ok) return;
            if (typeof d.universities === 'number') {
                LIVE_UNIVERSITIES = d.universities;
                var el = document.getElementById('statUnis'); if (el) el.textContent = d.universities;
                var side = document.querySelector('.side-count'); if (side) side.textContent = d.universities;
                var uc = document.getElementById('uniCount'); if (uc) uc.textContent = d.universities;
                if (typeof updateRegionStats === 'function') updateRegionStats();
            }
            if (typeof d.total === 'number') {
                LIVE_TOTAL = d.total;
                var tc = document.getElementById('totalCount'); if (tc) tc.textContent = d.total;
            }
        })
        .catch(function(){});
}
function updateRegionStats() {
    if (!Array.isArray(UNI_GEO)) { return; }
    var visibleGroups = UNI_GEO.filter(function(g){ return matchRegion(g) && matchCountry(g); });
    var mappedUnis = 0;
    visibleGroups.forEach(function(g){ mappedUnis += (g.names && g.names.length) ? g.names.length : 1; });
    // The "Universities" overview count must come from the full database,
    // not from the subset of universities that happen to have map coordinates.
    var el;
    el = document.getElementById('statUnis');
    if (el) el.textContent = (typeof LIVE_UNIVERSITIES === 'number') ? LIVE_UNIVERSITIES : ((typeof TOTAL_UNIVERSITIES === 'number') ? TOTAL_UNIVERSITIES : (el.textContent || '0'));
    el = document.getElementById('statPinned'); if (el) el.textContent = mappedUnis;
    // Map panel title
    var titleP = document.querySelector('.mp-title p');
    if (titleP) titleP.innerHTML = '<b>' + mappedUnis + '</b> universities pinned · <b>' + visibleGroups.length + '</b> locations';
}
function focusUni(name, initial) {
    var g = uniIndex[name];
    if (!g || !map) return;
    openMap();
    var box = document.getElementById('map');
    if (box) void box.offsetWidth;
    setTimeout(function(){ if (map) map.invalidateSize(true); }, 60);
    if (!matchRegion(g)) setRegion('all');
    if (initial) {
        map.setView([g.lat, g.lon], 11, { animate: false });
    } else {
        map.flyTo([g.lat, g.lon], 12, { duration: 0.8 });
    }
    map.invalidateSize(true);
    var found = null;
    mapMarkers.forEach(function(mk){ if (mk._group === g) found = mk; });
    if (found) {
        highlight(found);
        setTimeout(function(){ if (map) { map.invalidateSize(true); found.openPopup(); } }, initial ? 250 : 700);
        setTimeout(function(){ if (map) map.invalidateSize(true); }, 600);
    }
}
function setRegion(region) {
    currentRegion = region;
    currentCountry = 'all';
    document.querySelectorAll('#mapCountries .seg-b').forEach(function(b){ b.classList.remove('on'); });
    document.querySelectorAll('#mapSeg .seg-b').forEach(function(b){
        b.classList.toggle('on', b.dataset.region === region);
    });
    var _in = document.getElementById('regionCountrySearch');
    if (_in && region === 'all') { var _pp = _in.parentElement.querySelector('.map-sg-pill'); if (_pp) _pp.remove(); }
    if (map) {
        mapMarkers.forEach(function(mk) {
            var on = matchRegion(mk._group);
            mk.setStyle({ fillOpacity: on ? 0.92 : 0.1, opacity: on ? 1 : 0.12 });
        });
        fitMap();
    }
    updateRegionStats();
    refreshSendCounts();
    fetchCards(0, true);
    if (typeof window.applyUniGeoFilter === 'function') window.applyUniGeoFilter();
}
function setCountry(country) {
    currentCountry = country;
    currentRegion = 'all';
    document.querySelectorAll('#mapSeg .seg-b').forEach(function(b){
        b.classList.toggle('on', b.dataset.region === 'all');
    });
    document.querySelectorAll('#mapCountries .seg-b').forEach(function(b){
        b.classList.toggle('on', b.dataset.country === country);
    });
    if (map) {
        mapMarkers.forEach(function(mk) {
            var on = matchRegion(mk._group) && matchCountry(mk._group);
            mk.setStyle({ fillOpacity: on ? 0.92 : 0.1, opacity: on ? 1 : 0.12 });
        });
        fitMap();
    }
    updateRegionStats();
    refreshSendCounts();
    fetchCards(0, true);
    if (typeof window.applyUniGeoFilter === 'function') window.applyUniGeoFilter();
}
function initMapSearch() {
    var input = document.getElementById('regionCountrySearch');
    var box = document.getElementById('regionCountrySuggest');
    if (!input || !box) return;
    var regions = [
        { type: 'region', value: 'all', label: 'All' },
        { type: 'region', value: 'china', label: 'China' },
        { type: 'region', value: 'europe', label: 'Europe' },
        { type: 'region', value: 'russia', label: 'Russia' },
        { type: 'region', value: 'asia', label: 'Asia' },
        { type: 'region', value: 'central-asia', label: 'Central Asia' },
        { type: 'region', value: 'us', label: 'United States' }
    ];
    var countries = {};
    (UNI_GEO || []).forEach(function(g){ if (g.country) countries[g.country] = true; });
    var countryItems = Object.keys(countries).sort().map(function(c){ return { type: 'country', value: c.toLowerCase(), label: c }; });
    function close() { box.hidden = true; input.setAttribute('aria-expanded', 'false'); }
    function open() { box.hidden = false; input.setAttribute('aria-expanded', 'true'); }
    function select(item) {
        if (!item) return;
        if (item.type === 'region') setRegion(item.value); else setCountry(item.value);
        input.value = item.label;
        renderPill(item);
        close();
    }
    function renderPill(item) {
        var wrap = input.parentElement;
        var pill = wrap.querySelector('.map-sg-pill');
        if (!pill) {
            pill = document.createElement('span');
            pill.className = 'map-sg-pill';
            var x = document.createElement('button');
            x.type = 'button';
            x.className = 'map-sg-pill-x';
            x.setAttribute('aria-label', 'Clear filter');
            x.textContent = '×';
            x.addEventListener('click', function(e) {
                e.stopPropagation();
                setRegion('all');
                input.value = '';
                var pp = wrap.querySelector('.map-sg-pill'); if (pp) pp.remove();
            });
            pill.appendChild(x);
            wrap.insertBefore(pill, input);
        }
        var label = pill.querySelector('.map-sg-pill-label') || (function() { var s = document.createElement('span'); s.className = 'map-sg-pill-label'; pill.insertBefore(s, pill.firstChild); return s; })();
        label.textContent = item.label;
        pill.dataset.type = item.type;
        pill.dataset.value = item.value;
    }
    function render(q) {
        var needle = String(q || '').trim().toLowerCase();
        var r = regions.filter(function(it){ return !needle || it.label.toLowerCase().indexOf(needle) !== -1 || it.value.indexOf(needle) !== -1; });
        var c = countryItems.filter(function(it){ return !needle || it.label.toLowerCase().indexOf(needle) !== -1; });
        box.innerHTML = '';
        if (!r.length && !c.length) { box.innerHTML = '<div class="map-sg-empty">No matches</div>'; open(); return; }
        function addGroup(title, items) {
            if (!items.length) return;
            var g = document.createElement('div'); g.className = 'map-sg-group'; g.textContent = title; box.appendChild(g);
            items.slice(0, needle ? 12 : 8).forEach(function(it){
                var b = document.createElement('button'); b.type = 'button'; b.className = 'map-sg-item'; b.setAttribute('role','option');
                b.textContent = it.label;
                b.addEventListener('mousedown', function(e){ e.preventDefault(); select(it); });
                b.addEventListener('click', function(){ select(it); });
                box.appendChild(b);
            });
        }
        addGroup('Regions', r);
        addGroup('Countries', c);
        open();
    }
    input.addEventListener('focus', function(){ render(input.value); });
    input.addEventListener('input', function(){ 
        if (!input.value.trim()) {
            var pp = input.parentElement.querySelector('.map-sg-pill'); if (pp) pp.remove();
        }
        render(input.value); 
    });
    input.addEventListener('keydown', function(e){ if (e.key === 'Escape') { close(); input.blur(); } if (e.key === 'Enter') { var first = box.querySelector('.map-sg-item'); if (first) { e.preventDefault(); first.dispatchEvent(new MouseEvent('click',{bubbles:true})); } } });
    input.addEventListener('blur', function(){ setTimeout(close, 120); });
    document.addEventListener('click', function(e){ if (!input.contains(e.target) && !box.contains(e.target)) close(); });
}
function fitMap() {
    if (!map) return;
    var pts = [];
    mapMarkers.forEach(function(mk) {
        if (matchRegion(mk._group) && matchCountry(mk._group)) pts.push([mk._group.lat, mk._group.lon]);
    });
    if (!pts.length) { map.setView([30, 110], 4); return; }
    map.fitBounds(L.latLngBounds(pts), { padding: [34, 34], maxZoom: 12 });
}
function refreshMarkerColors() {
    mapMarkers.forEach(function(mk) {
        var on = matchRegion(mk._group) && matchCountry(mk._group);
        mk.setStyle({ fillColor: groupColor(mk._group), fillOpacity: on ? 0.92 : 0.1, opacity: on ? 1 : 0.12 });
        if (mk === activeMarker) mk.setStyle({ color: mapColors().accepted, weight: 3.5 });
        else mk.setStyle({ color: '#ffffff', weight: 1.5 });
    });
}
function isNarrow() { return window.matchMedia('(max-width: 1240px)').matches; }
function openMap() {
    if (isNarrow()) {
        document.documentElement.classList.remove('no-map');
        document.documentElement.classList.add('map-open');
        try { localStorage.setItem('csc-map', '1'); } catch (e) {}
        setTimeout(function(){ if (map) map.invalidateSize(true); }, 260);
        setTimeout(function(){ if (map) map.invalidateSize(true); }, 420);
    } else if (document.documentElement.classList.contains('no-map')) {
        document.documentElement.classList.remove('no-map');
        try { localStorage.setItem('csc-map', '1'); } catch (e) {}
        setTimeout(function(){ if (map) map.invalidateSize(true); }, 80);
    }
}
function toggleMap() {
    var bd = document.getElementById('mapBackdrop');
    if (isNarrow()) {
        var open = document.documentElement.classList.toggle('map-open');
        if (bd) bd.classList.toggle('on', open);
        if (open) { if (!map) initMap(true); setTimeout(function(){ if (map) map.invalidateSize(true); }, 260); }
    } else {
        var hidden = document.documentElement.classList.toggle('no-map');
        try { localStorage.setItem('csc-map', hidden ? '0' : '1'); } catch (e) {}
        if (!hidden) { if (!map) initMap(true); setTimeout(function(){ if (map) map.invalidateSize(true); }, 80); }
    }
}
document.addEventListener('click', function(e) {
    var bd = document.getElementById('mapBackdrop');
    if (bd && e.target === bd) {
        document.documentElement.classList.remove('map-open');
        bd.classList.remove('on');
    }
    // Region/country buttons now have direct handlers; only handle backdrop + countryNext here.
    if (e.target.closest('#countryNext')) {
        var countryList = document.getElementById('mapCountries');
        if (countryList) countryList.scrollBy({ left: Math.max(180, countryList.clientWidth * 0.7), behavior: 'smooth' });
    }
});


/* ---------- Reactive search ---------- */
var searchTimer = null;
function setUrlParams(){
  try{
    var u=new URL(window.location.href);
    if(curSearch) u.searchParams.set('search', curSearch); else u.searchParams.delete('search');
    if(curFilter && curFilter!=='all') u.searchParams.set('filter', curFilter); else u.searchParams.delete('filter');
    if(curUni) u.searchParams.set('uni', curUni); else u.searchParams.delete('uni');
    if(curSort) u.searchParams.set('sort', curSort); else u.searchParams.delete('sort');
    history.replaceState(null,'',u.pathname + (u.search?u.search:''));
  }catch(e){}
}
function updateSearchUI(total){
  var sc=document.getElementById('showCount');
  if(sc) sc.textContent=String(total);
  var grid=document.getElementById('grid');
  var empty=document.getElementById('emptyState');
  if(grid){
    if(total===0){
      if(!empty){
        var div=document.createElement('div'); div.className='empty'; div.id='emptyState';
        div.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg><h3>No professors found</h3><p>Try a different search term or clear the active filters.</p><div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap;margin-top:8px"><a href="?" class="btn btn-ghost btn-sm" style="display:inline-flex">Clear all filters</a></div>';
        grid.parentNode.insertBefore(div, grid);
      }
      grid.style.display='none';
    } else {
      if(empty) empty.remove();
      grid.style.display='';
    }
    if (typeof updateLoadUI === 'function') updateLoadUI();
  }
}
function runReactiveSearch(immediate){
  var si=document.getElementById('searchInput');
  if(!si) return;
  var val=si.value || '';
  if(val===curSearch && !immediate) return;
  curSearch=val;
  setUrlParams();
  // toggle clear button
  var clear=document.getElementById('searchClear');
  if(clear) clear.style.display = val ? '' : 'none';
  fetchCards(0,true).then(function(r){
    updateSearchUI(r && typeof r.total==='number' ? r.total : 0);
  }).catch(function(){ showToast('Search failed','err'); });
}
function initReactiveSearch(){
  var si=document.getElementById('searchInput');
  if(!si) return;
  si.addEventListener('input', function(){
    if(searchTimer) clearTimeout(searchTimer);
    searchTimer=setTimeout(function(){ runReactiveSearch(false); }, 280);
  });
  si.addEventListener('keydown', function(e){
    if(e.key==='Enter'){
      e.preventDefault();
      if(searchTimer){ clearTimeout(searchTimer); searchTimer=null; }
      runReactiveSearch(true);
    }
  });
}

/* ---------- Back to top ---------- */
window.addEventListener('scroll', function() {
    var btn = document.getElementById('backToTop');
    if (btn) btn.classList.toggle('show', window.scrollY > 400);
}, { passive: true });

/* ---------- Search clear ---------- */
document.addEventListener('click', function(e) {
    var c = e.target.closest('#searchClear');
    if (!c) return;
    var input = document.getElementById('searchInput');
    if (input) { input.value = ''; input.focus(); }
    curSearch = '';
    setUrlParams();
    if (typeof runReactiveSearch === 'function') runReactiveSearch(true); else document.getElementById('searchForm').submit();
});
curFilter = (typeof CURRENT_FILTER !== 'undefined') ? CURRENT_FILTER : 'all';
curSearch = (typeof CURRENT_SEARCH !== 'undefined') ? CURRENT_SEARCH : '';
curUni = (typeof CURRENT_UNI !== 'undefined') ? CURRENT_UNI : '';
initGrid();
initRecordView();
paintThemeBtn();
initUniFilter();
initUniGal();
refreshQuotaStat();
initMap();
var sortSel = document.getElementById('sortSel');
if (sortSel) sortSel.addEventListener('change', applySort);
initReactiveSearch();
refreshLiveStats();
setInterval(refreshLiveStats, 15000);
var si = document.getElementById('searchInput');
var bd = document.getElementById('sideBackdrop');
if (bd) bd.addEventListener('click', function() {
    var side = document.getElementById('side');
    if (side) side.classList.remove('open');
    bd.classList.remove('on');
});





/* ---------- Power tools: copy/export visible ---------- */
function getVisibleCards(){
  var grid=document.getElementById('grid');
  if(!grid) return [];
  return Array.prototype.slice.call(grid.querySelectorAll('.card')).filter(function(c){
    return c.offsetParent !== null || c.classList.contains('card--visible');
  });
}
function copyVisibleEmails(){
  var cards=getVisibleCards();
  var emails=[]; var seen={};
  cards.forEach(function(c){
    var em=(c.getAttribute('data-email-addr')||'').trim();
    if(em && !seen[em.toLowerCase()]){ seen[em.toLowerCase()]=1; emails.push(em); }
  });
  if(!emails.length){ toast('No visible emails to copy','info'); return; }
  var text=emails.join(String.fromCharCode(10));
  if(navigator.clipboard && navigator.clipboard.writeText){
    navigator.clipboard.writeText(text).then(function(){ toast('Copied '+emails.length+' visible email(s)','success'); }, function(){ fallbackCopy(text, emails.length); });
  } else { fallbackCopy(text, emails.length); }
}
function fallbackCopy(text, n){
  var ta=document.createElement('textarea'); ta.value=text; ta.style.position='fixed'; ta.style.opacity='0'; document.body.appendChild(ta); ta.select();
  try{ document.execCommand('copy'); toast('Copied '+n+' visible email(s)','success'); }catch(e){ toast('Copy failed','error'); }
  document.body.removeChild(ta);
}
function exportVisibleCSV(){
  var cards=getVisibleCards();
  if(!cards.length){ toast('No visible records to export','info'); return; }
  function esc(v){ v=(v==null?'':String(v)); if(v.indexOf('"')>-1||v.indexOf(',')>-1||v.indexOf(String.fromCharCode(10))>-1||v.indexOf(String.fromCharCode(13))>-1) return '"'+v.replace(/"/g,'""')+'"'; return v; }
  var rows=[['Name','Email','University','Position','Research','State']];
  cards.forEach(function(c){
    rows.push([
      c.getAttribute('data-name')||'',
      c.getAttribute('data-email-addr')||'',
      c.getAttribute('data-uni')||'',
      c.getAttribute('data-position')||'',
      c.getAttribute('data-research')||'',
      c.getAttribute('data-state')||''
    ]);
  });
  var csv=rows.map(function(r){ return r.map(esc).join(','); }).join(String.fromCharCode(10));
  var blob=new Blob([csv],{type:'text/csv;charset=utf-8;'});
  var url=URL.createObjectURL(blob);
  var a=document.createElement('a'); a.href=url; a.download='outreach_visible_'+new Date().toISOString().slice(0,10)+'.csv';
  document.body.appendChild(a); a.click(); document.body.removeChild(a);
  setTimeout(function(){ URL.revokeObjectURL(url); }, 1000);
  toast('Exported '+cards.length+' record(s) to CSV','success');
}
window.copyVisibleEmails=copyVisibleEmails;
window.exportVisibleCSV=exportVisibleCSV;
