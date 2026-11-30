/**
 * Report abuse (3.6.3) – modal logic shared by the message view, the .eml preview modal
 * and the standalone .eml preview. Any element with class "report-abuse-trigger" opens it.
 *
 * Trigger data attributes: data-folder, data-msg, data-account, data-unified and (for an
 * attached .eml) data-section. The trigger inside the .eml preview modal has no data of its
 * own: it uses the last "Preview" button that was clicked (".preview-eml-btn").
 */
(function () {
    'use strict';

    var modal = document.getElementById('report-abuse-modal');
    if (!modal) return;

    var $ = function (id) { return document.getElementById(id); };
    var ipInput = $('report-abuse-ip');
    var cands = $('report-abuse-cands');
    var sourceEl = $('report-abuse-source');
    var contactsEl = $('report-abuse-contacts');
    var senderEl = $('report-abuse-sender');
    var statusEl = $('report-abuse-status');
    var submitBtn = $('report-abuse-submit');
    var current = null;     // context of the open modal
    var lastEml = null;     // last attached .eml opened with "Preview"
    var token = 0;          // guards against out-of-order responses
    var sources = {};       // ip -> source label
    var lookupTimer = null;

    function safeDecode(v) {
        try { return decodeURIComponent(v || ''); } catch (e) { return v || ''; }
    }

    function setStatus(text, isError) {
        statusEl.textContent = text || '';
        statusEl.style.color = isError ? 'var(--wm-danger)' : 'var(--wm-text-muted)';
    }

    function getJson(url) {
        return fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); });
    }

    function ctxQuery(ctx) {
        var q = 'folder=' + encodeURIComponent(ctx.folder) + '&msg=' + encodeURIComponent(ctx.msg);
        if (ctx.section) q += '&section=' + encodeURIComponent(ctx.section);
        if (ctx.account) q += '&account_id=' + encodeURIComponent(ctx.account);
        return q;
    }

    function showSource() {
        var ip = ipInput.value.trim();
        sourceEl.textContent = sources[ip] ? 'Detected from: ' + sources[ip] : (ip ? 'Entered manually.' : '');
    }

    function lookupContacts() {
        var ip = ipInput.value.trim();
        showSource();
        if (!ip) { contactsEl.textContent = '-'; return; }
        var my = ++token;
        contactsEl.textContent = 'Looking up on RIPEstat…';
        getJson('?action=report_abuse_analyze&ip=' + encodeURIComponent(ip))
            .then(function (res) {
                if (my !== token) return;
                if (!res.ok) { contactsEl.textContent = res.error || 'Invalid IP address.'; return; }
                contactsEl.textContent = (res.contacts && res.contacts.length)
                    ? res.contacts.join(', ')
                    : (res.warning || 'none found (you will add it manually)');
            })
            .catch(function () { if (my === token) contactsEl.textContent = 'Lookup failed.'; });
    }

    function open(ctx) {
        if (!ctx || !ctx.msg) return;
        current = ctx;
        sources = {};
        cands.innerHTML = '';
        ipInput.value = '';
        ipInput.placeholder = 'Analysing headers…';
        sourceEl.textContent = '';
        contactsEl.textContent = '-';
        senderEl.textContent = '-';
        submitBtn.disabled = true;
        setStatus('Analysing headers…');

        $('report-abuse-folder').value = ctx.folder;
        $('report-abuse-msg').value = ctx.msg;
        $('report-abuse-section').value = ctx.section || '';
        $('report-abuse-account').value = ctx.account || '';
        $('report-abuse-unified').value = ctx.unified || '';
        modal.style.display = 'flex';

        var my = ++token;
        getJson('?action=report_abuse_analyze&' + ctxQuery(ctx))
            .then(function (res) {
                if (current !== ctx) return;
                if (!res.ok) {
                    ipInput.placeholder = 'Enter the IP address';
                    setStatus(res.error || 'Could not analyse the message.', true);
                    submitBtn.disabled = false;
                    return;
                }
                (res.candidates || []).forEach(function (c) {
                    sources[c.ip] = c.source;
                    var o = document.createElement('option');
                    o.value = c.ip;
                    o.label = c.source;
                    cands.appendChild(o);
                });
                senderEl.textContent = res.sender_account
                    ? res.sender_account + (res.sender_exact ? '' : ' (no exact match - please check)')
                    : '-';
                ipInput.placeholder = 'Enter the IP address';
                if (res.candidates && res.candidates.length) {
                    ipInput.value = res.candidates[0].ip;
                    setStatus('Check the detected IP before continuing.');
                } else {
                    setStatus('No public IP found in the headers: enter it manually.', true);
                }
                submitBtn.disabled = false;
                if (my === token) lookupContacts();
            })
            .catch(function () {
                if (current !== ctx) return;
                ipInput.placeholder = 'Enter the IP address';
                setStatus('Could not analyse the message.', true);
                submitBtn.disabled = false;
            });
    }

    function close() {
        modal.style.display = 'none';
        current = null;
    }

    ipInput.addEventListener('input', function () {
        showSource();
        clearTimeout(lookupTimer);
        lookupTimer = setTimeout(lookupContacts, 600);
    });
    ipInput.addEventListener('change', lookupContacts);

    $('report-abuse-form').addEventListener('submit', function (e) {
        if (!ipInput.value.trim()) {
            e.preventDefault();
            setStatus('Enter the IP address to report.', true);
            return;
        }
        submitBtn.disabled = true;
        setStatus('Preparing the report…');
    });

    // "Align left" only makes sense with the elegant HTML format
    var htmlBox = $('report-abuse-html'), leftBox = $('report-abuse-left'), leftRow = $('report-abuse-left-row');
    function syncLeft() {
        leftBox.disabled = !htmlBox.checked;
        if (!htmlBox.checked) leftBox.checked = false;
        leftRow.style.opacity = htmlBox.checked ? '1' : '.5';
    }
    htmlBox.addEventListener('change', syncLeft);
    syncLeft();

    $('report-abuse-close').addEventListener('click', close);
    $('report-abuse-cancel').addEventListener('click', close);
    modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.style.display === 'flex') close();
    });

    // Remember which attached .eml was opened in the preview modal (view.php)
    document.addEventListener('click', function (e) {
        var b = e.target.closest ? e.target.closest('.preview-eml-btn') : null;
        if (!b) return;
        lastEml = {
            folder: safeDecode(b.getAttribute('data-folder')),
            msg: b.getAttribute('data-msg') || '',
            section: safeDecode(b.getAttribute('data-section')),
            account: b.getAttribute('data-account') || '',
            unified: b.getAttribute('data-unified') || ''
        };
    }, true);

    document.addEventListener('click', function (e) {
        var t = e.target.closest ? e.target.closest('.report-abuse-trigger') : null;
        if (!t || t.disabled) return;
        e.preventDefault();
        if (t.getAttribute('data-from-eml-modal') === '1') {
            open(lastEml);
            return;
        }
        open({
            folder: t.getAttribute('data-folder') || 'INBOX',
            msg: t.getAttribute('data-msg') || '',
            section: t.getAttribute('data-section') || '',
            account: t.getAttribute('data-account') || '',
            unified: t.getAttribute('data-unified') || ''
        });
    });
})();
