/**
 * Report abuse (3.6.3) – on the compose page, attaches the original message (.eml) to the
 * report when the user asked for it. It reuses the normal attachment picker: the file is put
 * on the #attachments input and a "change" event is dispatched, so removal / sending work
 * exactly as for a manually added file.
 */
(function () {
    'use strict';
    var holder = document.getElementById('report-abuse-attach');
    var input = document.getElementById('attachments');
    if (!holder || !input) return;

    var list = document.getElementById('attachment-list');
    function fail() {
        if (!list) return;
        var s = document.createElement('span');
        s.style.cssText = 'font-size:.8rem;color:var(--wm-danger)';
        s.textContent = 'The original message could not be attached automatically. Use "Export" and attach it manually.';
        list.appendChild(s);
    }

    fetch(holder.getAttribute('data-url'), { credentials: 'same-origin' })
        .then(function (r) {
            if (!r.ok) throw new Error('http ' + r.status);
            return r.blob();
        })
        .then(function (blob) {
            var file = new File([blob], 'original-message.eml', { type: 'message/rfc822' });
            var dt = new DataTransfer();
            Array.prototype.forEach.call(input.files || [], function (f) { dt.items.add(f); });
            dt.items.add(file);
            input.files = dt.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        })
        .catch(fail);
})();
