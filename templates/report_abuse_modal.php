<?php
/**
 * "Report abuse" modal (added in 3.6.3) – shared by view.php and view_eml.php.
 * Opened by assets/js/report-abuse.js; submits to ?action=report_abuse_prepare, which
 * pre-fills the normal compose page (no mail is sent without the user pressing Send).
 */
?>
<div id="report-abuse-modal" style="display:none;position:fixed;inset:0;z-index:1020;background:rgba(0,0,0,.5);align-items:center;justify-content:center;padding:1rem" role="dialog" aria-modal="true" aria-labelledby="report-abuse-title">
    <form id="report-abuse-form" method="post" action="?action=report_abuse_prepare" autocomplete="off"
          style="background:var(--wm-surface);border:1px solid var(--wm-border);border-radius:12px;box-shadow:var(--wm-shadow);width:min(480px,96vw);max-height:90vh;overflow:auto">
        <?= csrfInput() ?>
        <input type="hidden" name="folder" id="report-abuse-folder" value="">
        <input type="hidden" name="msg" id="report-abuse-msg" value="">
        <input type="hidden" name="section" id="report-abuse-section" value="">
        <input type="hidden" name="account_id" id="report-abuse-account" value="">
        <input type="hidden" name="from_unified" id="report-abuse-unified" value="">

        <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1.1rem;border-bottom:1px solid var(--wm-border)">
            <span id="report-abuse-title" style="font-weight:600;font-size:.95rem;display:flex;align-items:center;gap:.45rem">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="#d92d20" stroke="none"><circle cx="12" cy="12" r="11"/><rect x="10.6" y="5.5" width="2.8" height="9" rx="1.4" fill="#fff"/><circle cx="12" cy="18" r="1.7" fill="#fff"/></svg>
                Report abuse
            </span>
            <button type="button" id="report-abuse-close" class="btn btn-ghost btn-icon" title="Close">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>

        <div style="padding:1rem 1.1rem;display:flex;flex-direction:column;gap:.75rem">
            <div>
                <label for="report-abuse-type" style="display:block;font-size:.8rem;font-weight:600;margin-bottom:.25rem">Report type</label>
                <select name="type" id="report-abuse-type" class="form-control">
                    <?php foreach (AbuseReport::TYPES as $typeKey => $typeDef): ?>
                    <option value="<?= htmlspecialchars($typeKey) ?>"><?= htmlspecialchars($typeDef['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label for="report-abuse-ip" style="display:block;font-size:.8rem;font-weight:600;margin-bottom:.25rem">IP address to report</label>
                <input type="text" name="ip" id="report-abuse-ip" class="form-control" list="report-abuse-cands" autocomplete="off" spellcheck="false" placeholder="Analysing headers…">
                <datalist id="report-abuse-cands"></datalist>
                <div id="report-abuse-source" style="font-size:.75rem;color:var(--wm-text-muted);margin-top:.25rem"></div>
            </div>

            <div style="font-size:.8rem">
                <div><span style="font-weight:600">Abuse contact:</span> <span id="report-abuse-contacts" style="color:var(--wm-text-muted)">-</span></div>
                <div style="margin-top:.2rem"><span style="font-weight:600">Sent from account:</span> <span id="report-abuse-sender" style="color:var(--wm-text-muted)">-</span></div>
            </div>

            <label style="display:flex;align-items:center;gap:.5rem;font-size:.85rem;cursor:pointer">
                <input type="checkbox" name="attach" value="1" id="report-abuse-attach" checked style="width:14px;height:14px">
                Attach the original email (.eml)
            </label>

            <label style="display:flex;align-items:center;gap:.5rem;font-size:.85rem;cursor:pointer">
                <input type="checkbox" name="html_format" value="1" id="report-abuse-html" style="width:14px;height:14px">
                Elegant HTML format (styled layout)
            </label>

            <label id="report-abuse-left-row" style="display:flex;align-items:center;gap:.5rem;font-size:.85rem;cursor:pointer;margin-left:1.35rem;opacity:.5">
                <input type="checkbox" name="html_left" value="1" id="report-abuse-left" disabled style="width:14px;height:14px">
                Align left (instead of centered)
            </label>

            <div id="report-abuse-status" role="status" style="font-size:.78rem;color:var(--wm-text-muted);min-height:1.1em"></div>
        </div>

        <div style="display:flex;justify-content:flex-end;gap:.5rem;padding:.75rem 1.1rem;border-top:1px solid var(--wm-border)">
            <button type="button" id="report-abuse-cancel" class="btn btn-ghost btn-sm">Cancel</button>
            <button type="submit" id="report-abuse-submit" class="btn btn-danger btn-sm" disabled>Prepare report</button>
        </div>
    </form>
</div>
<script nonce="<?= $cspNonce ?>" src="assets/js/report-abuse.js?v=<?= urlencode(Config::VERSION) ?>" defer></script>
