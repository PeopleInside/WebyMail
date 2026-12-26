<?php
/**
 * Email view template
 * @var array  $message    parsed message array from ImapClient::getMessage()
 * @var string $folder
 * @var bool   $hasExternal  true if email body contains external URLs
 */
$folder          = $folder ?? 'INBOX';
$folderEnc       = urlencode($folder);
$msgNo           = (int) ($message['msg_no'] ?? 0);
$hasHtml         = !empty($message['body_html']);
$isInbox         = strtoupper($folder) === 'INBOX';
$activeSessAccId = (int) ($session['account_id'] ?? 0);
$targetAccountId = (int) ($targetAccountId ?? $activeSessAccId);
$fromUnified     = (string) ($fromUnified ?? '');
$accountParam    = ($targetAccountId > 0 && ($targetAccountId !== $activeSessAccId || $fromUnified !== ''))
    ? '&account_id=' . $targetAccountId
    : '';
$unifiedParam    = $fromUnified !== '' ? '&from_unified=' . urlencode($fromUnified) : '';
$mailFilter      = $mailFilter ?? 'all';
$filterParam     = $mailFilter !== 'all' ? '&filter=' . urlencode($mailFilter) : '';
$backUrl         = ($fromUnified !== '' ? '?action=unified&ufolder=' . urlencode($fromUnified) : '?action=inbox&folder=' . $folderEnc) . $filterParam;
$moveActionUrl   = '?action=move&folder=' . rawurlencode($folder) . '&msg=' . rawurlencode((string) $msgNo) . $accountParam . $unifiedParam . $filterParam;
$copyActionUrl   = '?action=copy&folder=' . rawurlencode($folder) . '&msg=' . rawurlencode((string) $msgNo) . $accountParam . $unifiedParam . $filterParam;
$moveTargets     = array_values(array_filter($targetFolders ?? $folders ?? [], static function (array $item) use ($folder): bool {
    return ($item['name'] ?? '') !== $folder;
}));
?>

<!-- Toolbar -->
<div class="wm-toolbar">
    <div class="wm-toolbar-content">
    <a href="<?= htmlspecialchars($backUrl) ?>" class="btn btn-ghost btn-sm" target="_self">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"/></svg>
        Back
    </a>

    <?php if ($isDraft ?? false): ?>
    <a href="?action=compose&edit_draft=<?= $msgNo ?>&folder=<?= $folderEnc ?><?= $accountParam ?><?= $unifiedParam ?>" class="btn btn-primary btn-sm" title="Resume Draft" target="_self">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
        Resume
    </a>
    <?php else: ?>
    <a href="?action=compose&reply=<?= $msgNo ?>&folder=<?= $folderEnc ?><?= $accountParam ?><?= $unifiedParam ?>" class="btn btn-outline btn-sm" title="Reply" target="_self">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 17 4 12 9 7"/><path d="M20 18v-2a4 4 0 00-4-4H4"/></svg>
        Reply
    </a>
    <a href="?action=compose&reply_all=<?= $msgNo ?>&folder=<?= $folderEnc ?><?= $accountParam ?><?= $unifiedParam ?>" class="btn btn-outline btn-sm" title="Reply All" target="_self">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="7 17 2 12 7 7"/><polyline points="12 17 7 12 12 7"/><path d="M22 18v-2a4 4 0 00-4-4H2"/></svg>
        Reply All
    </a>
    <a href="?action=compose&forward=<?= $msgNo ?>&folder=<?= $folderEnc ?><?= $accountParam ?><?= $unifiedParam ?>" class="btn btn-outline btn-sm" title="Forward" target="_self">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 17 20 12 15 7"/><path d="M4 18v-2a4 4 0 014-4h12"/></svg>
        Forward
    </a>
    <?php endif; ?>

    <a href="?action=export_eml&folder=<?= $folderEnc ?>&msg=<?= $msgNo ?><?= $accountParam ?>" class="btn btn-outline btn-sm" title="Download as .eml">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
        Export
    </a>

    <div class="wm-toolbar-actions">
        <button class="btn btn-ghost btn-sm" id="show-headers-btn" title="View original headers">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
            Headers
        </button>
        
        <?php if (!empty($moveTargets)): ?>
        <form method="post" action="<?= htmlspecialchars($moveActionUrl) ?>" style="display:inline-flex;align-items:center;gap:.35rem" id="move-msg-form">
            <?= csrfInput() ?>
            <select name="destination" class="btn btn-outline btn-sm" style="max-width:180px" id="move-dest-select">
                <option value="">Folder…</option>
                <?php foreach ($moveTargets as $target): ?>
                <option value="<?= htmlspecialchars($target['name']) ?>"><?= htmlspecialchars($target['display'] ?? $target['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-ghost btn-sm" type="submit" title="Move message">Move</button>
            <button class="btn btn-ghost btn-sm" type="submit" title="Copy message" formaction="<?= htmlspecialchars($copyActionUrl) ?>">Copy</button>
        </form>
        <?php endif; ?>

        <?php if ($isInbox): ?>
    <form method="post" action="?action=spam&folder=<?= $folderEnc ?>&msg=<?= $msgNo ?><?= $accountParam ?><?= $unifiedParam ?><?= htmlspecialchars($filterParam) ?>" style="display:inline">
        <?= csrfInput() ?>
        <button class="btn btn-ghost btn-sm text-danger" title="Mark as spam">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
            Spam
        </button>
    </form>
    <?php endif; ?>

    <button type="button" class="btn btn-ghost btn-sm report-abuse-trigger" id="report-abuse-btn" title="Report this message to the sender's ISP (abuse contact)"
            data-folder="<?= htmlspecialchars($folder) ?>" data-msg="<?= $msgNo ?>" data-account="<?= $targetAccountId ?>" data-unified="<?= htmlspecialchars($fromUnified) ?>">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="#d92d20" stroke="none"><circle cx="12" cy="12" r="11"/><rect x="10.6" y="5.5" width="2.8" height="9" rx="1.4" fill="#fff"/><circle cx="12" cy="18" r="1.7" fill="#fff"/></svg>
        Report
    </button>

    <form method="post" action="?action=delete&folder=<?= $folderEnc ?>&msg=<?= $msgNo ?><?= $accountParam ?><?= $unifiedParam ?><?= htmlspecialchars($filterParam) ?>" style="display:inline" id="delete-msg-form">
        <?= csrfInput() ?>
        <button class="btn btn-ghost btn-sm text-danger" title="Delete">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/></svg>
            Delete
        </button>
    </form>
</div>
</div>
</div>

<!-- External image protection banner -->
<?php if ($hasExternal ?? false): ?>
<div class="wm-img-banner" id="img-protection-banner">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
    <span>External images have been blocked to protect your privacy.</span>
    <button class="btn btn-outline btn-sm" id="show-images-btn" style="margin-left:auto">Show images</button>
</div>
<?php endif; ?>

<!-- Read receipt request alert -->
<?php if (!empty($message['read_receipt_to'])): ?>
<div class="wm-img-banner wm-read-receipt-banner">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
    <span>The sender has requested a read receipt.</span>
    <a href="?action=compose&reply=<?= $msgNo ?>&folder=<?= $folderEnc ?><?= $accountParam ?><?= $unifiedParam ?>" class="btn btn-primary btn-sm" style="margin-left:auto" target="_self">Send a reply</a>
</div>
<?php endif; ?>

<!-- Email authentication / anti-spoofing warning banner -->
<?php
$authStatus = $message['auth_status'] ?? ['has_auth' => false, 'banner_level' => 'none', 'checks' => []];
if (!empty($authStatus['has_auth']) && in_array($authStatus['banner_level'] ?? 'none', ['danger', 'warning'], true)):
    $bannerCls = ($authStatus['banner_level'] === 'danger') ? 'wm-auth-banner-danger' : 'wm-auth-banner-warning';
?>
<div class="wm-auth-banner <?= $bannerCls ?>" role="alert">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <div>
        <div style="font-weight:700"><?= htmlspecialchars((string) ($authStatus['banner_title'] ?? 'Authentication Warning')) ?></div>
        <div class="wm-auth-banner-text"><?= htmlspecialchars((string) ($authStatus['banner_description'] ?? '')) ?></div>
    </div>
</div>
<?php endif; ?>

<!-- Message header -->
<div class="wm-view-header">
    <div class="wm-view-subject">
        <?php if (($message['priority'] ?? 'normal') === 'high'): ?>
        <span title="High Priority" style="color:var(--wm-danger);margin-right:8px;font-weight:bold;font-size:1.4rem;line-height:1">!</span>
        <?php elseif (($message['priority'] ?? 'normal') === 'low'): ?>
        <span title="Low Priority" style="color:var(--wm-primary);margin-right:8px;font-weight:bold;font-size:1.4rem;line-height:1">↓</span>
        <?php endif; ?>
        <?= htmlspecialchars($message['subject'] ?? '(no subject)') ?>
    </div>
    <div class="wm-view-meta">
        <?php if (($fromUnified !== '' || $targetAccountId !== $activeSessAccId) && !empty($targetAccount)): ?>
        <span><strong>Account:</strong> <?= htmlspecialchars(($targetAccount['label'] ?: $targetAccount['email']) . ' (' . $targetAccount['email'] . ')') ?></span>
        <?php endif; ?>
        <span><strong>From:</strong> <?= htmlspecialchars($message['from'] ?? '') ?></span>
        <span><strong>To:</strong> <?= htmlspecialchars($message['to'] ?? '') ?></span>
        <?php if (!empty($message['cc'])): ?>
        <span><strong>Cc:</strong> <?= htmlspecialchars($message['cc']) ?></span>
        <?php endif; ?>
        <?php if (!empty($message['reply_to']) && $message['reply_to'] !== $message['from']): ?>
        <span><strong>Reply-To:</strong> <?= htmlspecialchars($message['reply_to']) ?></span>
        <?php endif; ?>
        <span><strong>Date:</strong> <?= htmlspecialchars($message['date'] ?? '') ?></span>
        <?php if (!empty($authStatus['checks'])): ?>
        <span class="wm-auth-badge" aria-label="Email authentication checks">
            <?php foreach (['spf', 'dkim', 'dmarc'] as $mechKey):
                if (empty($authStatus['checks'][$mechKey])) continue;
                $chk = $authStatus['checks'][$mechKey];
                $chipCls = match ($chk['status'] ?? 'warn') {
                    'pass' => 'is-pass',
                    'fail' => 'is-fail',
                    default => 'is-warn',
                };
                $detailText = (string) ($chk['detail'] ?? '');
            ?>
            <span class="wm-auth-chip <?= $chipCls ?>"
                  tabindex="0"
                  data-tooltip="<?= htmlspecialchars($detailText) ?>"
                  aria-label="<?= htmlspecialchars(($chk['text'] ?? strtoupper($mechKey)) . ($detailText !== '' ? ': ' . $detailText : '')) ?>">
                <span class="wm-auth-chip-dot" aria-hidden="true"></span>
                <?= htmlspecialchars((string) ($chk['text'] ?? strtoupper($mechKey))) ?>
            </span>
            <?php endforeach; ?>
        </span>
        <?php endif; ?>
    </div>
</div>

<!-- Message body -->
<div class="wm-view-content-layout">
    <div class="wm-view-main">
        <?php if ($hasHtml): ?>
        <div class="wm-email-container">
            <div id="email-loading" class="wm-email-loading">
                <div class="spinner"></div>
                <span>Loading message content...</span>
            </div>
            <iframe id="email-frame"
                    class="wm-email-frame"
                    sandbox="allow-popups allow-popups-to-escape-sandbox"
                    referrerpolicy="no-referrer"
                    style="display:none"
                    title="Email content"></iframe>
            <div id="email-error" style="display:none;padding:2rem;text-align:center;color:var(--wm-danger)"></div>
        </div>
        <?php else: ?>
        <div class="wm-email-container plain-text">
            <pre><?= htmlspecialchars($message['body_text'] ?? '') ?></pre>
        </div>
        <?php endif; ?>
    </div>

    <!-- Attachments Sidebar/Section -->
    <?php if (!empty($message['attachments'])): ?>
    <div class="wm-view-attachments">
        <div class="wm-attachments-header">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.44 11.05l-9.19 9.19a6 6 0 01-8.49-8.49l9.19-9.19a4 4 0 015.66 5.66l-9.2 9.19a2 2 0 01-2.83-2.83l8.49-8.48"/></svg>
            <span>Attachments (<?= count($message['attachments']) ?>)</span>
            <a href="?action=download_all&folder=<?= $folderEnc ?>&msg=<?= $msgNo ?><?= $accountParam ?>" class="btn btn-ghost btn-xs" title="Download all as ZIP">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
            </a>
        </div>
        <div class="wm-attachments-list">
            <?php foreach ($message['attachments'] as $att): ?>
            <div class="wm-attachment-item">
                <div class="wm-attachment-icon">
                    <?php 
                    $ext = strtolower(pathinfo($att['filename'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])): ?>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                    <?php elseif ($ext === 'pdf'): ?>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                    <?php elseif ($ext === 'eml'): ?>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                    <?php else: ?>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V9z"/><polyline points="13 2 13 9 20 9"/></svg>
                    <?php endif; ?>
                </div>
                <div class="wm-attachment-info">
                    <div class="wm-attachment-name" title="<?= htmlspecialchars($att['filename']) ?>"><?= htmlspecialchars($att['filename']) ?></div>
                    <div class="wm-attachment-size"><?= number_format($att['size'] / 1024, 1) ?> KB</div>
                </div>
                <div style="display:flex;align-items:center;gap:.35rem;flex-wrap:wrap">
                    <?php if ($ext === 'eml'): ?>
                    <button type="button" class="btn btn-primary btn-xs preview-eml-btn" 
                            data-folder="<?= $folderEnc ?>" 
                            data-msg="<?= $msgNo ?>" 
                            data-section="<?= urlencode($att['section']) ?>" 
                            data-name="<?= htmlspecialchars($att['filename']) ?>"
                            data-account="<?= $targetAccountId ?>"
                            data-unified="<?= htmlspecialchars($fromUnified) ?>"
                            style="display:inline-flex;align-items:center;gap:.3rem"
                            title="Preview this email without downloading">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        Preview
                    </button>
                    <a href="?action=compose&reply_eml=1&folder=<?= $folderEnc ?>&msg=<?= $msgNo ?>&section=<?= urlencode($att['section']) ?>&images=1<?= $accountParam ?><?= $unifiedParam ?>"
                       class="btn btn-outline btn-xs eml-reply-link"
                       target="_self"
                       style="display:inline-flex;align-items:center;gap:.3rem"
                       title="Reply directly to this attached email">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><polyline points="9 17 4 12 9 7"/><path d="M20 18v-2a4 4 0 00-4-4H4"/></svg>
                        Reply
                    </a>
                    <?php endif; ?>
                    <a href="?action=attachment&folder=<?= $folderEnc ?>&msg=<?= $msgNo ?>&section=<?= urlencode($att['section']) ?>&name=<?= urlencode($att['filename']) ?><?= $accountParam ?>" 
                       class="wm-attachment-download" download title="Download">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Headers modal -->
<div id="headers-modal" style="display:none;position:fixed;inset:0;z-index:1010;background:rgba(0,0,0,.5);align-items:center;justify-content:center">
    <div style="background:var(--wm-surface);border:1px solid var(--wm-border);border-radius:10px;box-shadow:var(--wm-shadow);width:min(720px,96vw);max-height:80vh;display:flex;flex-direction:column">
        <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1rem;border-bottom:1px solid var(--wm-border)">
            <span id="headers-modal-title" style="font-weight:600;font-size:.95rem">Original Email Headers</span>
            <div style="display:flex;align-items:center;gap:.5rem">
                <button id="copy-headers-btn" class="btn btn-ghost btn-sm" title="Copy headers to clipboard">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                    <span>Copy</span>
                </button>
                <button id="headers-modal-close" class="btn btn-ghost btn-icon" title="Close">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
        </div>
        <div style="overflow:auto;padding:1rem">
            <pre id="headers-content" aria-live="polite" aria-busy="true" style="font-family:monospace;font-size:.8rem;line-height:1.6;white-space:pre-wrap;word-break:break-all;margin:0;color:var(--wm-text)">Loading…</pre>
        </div>
    </div>
</div>

<!-- Report abuse modal (3.6.3) -->
<?php include __DIR__ . '/report_abuse_modal.php'; ?>

<!-- EML Preview Modal (In-browser viewer without downloading) -->
<div id="eml-preview-modal" style="display:none;position:fixed;inset:0;z-index:1000;background:rgba(0,0,0,.6);backdrop-filter:blur(3px);align-items:center;justify-content:center;padding:1rem">
    <div style="background:var(--wm-surface);border:1px solid var(--wm-border);border-radius:12px;box-shadow:var(--wm-shadow);width:min(900px,96vw);max-height:88vh;display:flex;flex-direction:column;overflow:hidden">
        <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1.25rem;border-bottom:1px solid var(--wm-border);background:var(--wm-surface-2)">
            <div style="display:flex;align-items:center;gap:.6rem;overflow:hidden">
                <span class="badge badge-primary" style="font-size:.72rem;padding:.2rem .5rem">.EML PREVIEW</span>
                <span id="eml-modal-filename" style="font-weight:600;font-size:.95rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">message.eml</span>
            </div>
            <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap;justify-content:flex-end">
                <a id="eml-modal-reply" href="#" target="_self" class="btn btn-primary btn-sm" title="Reply to attached email">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="9 17 4 12 9 7"/><path d="M20 18v-2a4 4 0 00-4-4H4"/></svg>
                    <span>Reply</span>
                </a>
                <a id="eml-modal-reply-all" href="#" target="_self" class="btn btn-outline btn-sm" title="Reply All to attached email">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="7 17 2 12 7 7"/><polyline points="12 17 7 12 12 7"/><path d="M22 18v-2a4 4 0 00-4-4H2"/></svg>
                    <span>Reply All</span>
                </a>
                <a id="eml-modal-forward" href="#" target="_self" class="btn btn-outline btn-sm" title="Forward attached email">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="15 17 20 12 15 7"/><path d="M4 18v-2a4 4 0 014-4h12"/></svg>
                    <span>Forward</span>
                </a>
                <button type="button" id="eml-modal-headers-btn" class="btn btn-ghost btn-sm" title="View .eml email headers" disabled>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                    <span>Headers</span>
                </button>
                <button type="button" class="btn btn-ghost btn-sm report-abuse-trigger" id="eml-modal-report-btn" data-from-eml-modal="1" title="Report this attached email to the sender's ISP (abuse contact)">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="#d92d20" stroke="none"><circle cx="12" cy="12" r="11"/><rect x="10.6" y="5.5" width="2.8" height="9" rx="1.4" fill="#fff"/><circle cx="12" cy="18" r="1.7" fill="#fff"/></svg>
                    <span>Report</span>
                </button>
                <a id="eml-modal-newtab" href="#" target="_blank" rel="noopener noreferrer" class="btn btn-ghost btn-sm" title="Open in new window">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    <span>Full Tab</span>
                </a>
                <a id="eml-modal-download" href="#" class="btn btn-ghost btn-sm" download title="Download .eml">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    <span>Download</span>
                </a>
                <button type="button" id="eml-modal-close" class="btn btn-ghost btn-icon" title="Close">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
        </div>
        <div id="eml-modal-meta" style="padding:.9rem 1.25rem;border-bottom:1px solid var(--wm-border);background:var(--wm-surface)">
            <h2 id="eml-modal-subject" style="font-size:1.15rem;font-weight:700;margin:0 0 .5rem;line-height:1.3">Loading...</h2>
            <div style="display:grid;grid-template-columns:auto 1fr;gap:.3rem .85rem;font-size:.825rem;color:var(--wm-text)">
                <span style="color:var(--wm-text-muted);font-weight:600">From:</span>
                <span id="eml-modal-from">-</span>
                <span style="color:var(--wm-text-muted);font-weight:600">To:</span>
                <span id="eml-modal-to">-</span>
                <span id="eml-modal-cc-label" style="color:var(--wm-text-muted);font-weight:600;display:none">Cc:</span>
                <span id="eml-modal-cc" style="display:none">-</span>
                <span style="color:var(--wm-text-muted);font-weight:600">Date:</span>
                <span id="eml-modal-date">-</span>
                <span id="eml-modal-auth-label" style="color:var(--wm-text-muted);font-weight:600;display:none">Auth:</span>
                <span id="eml-modal-auth" class="wm-auth-badge" style="display:none"></span>
            </div>
        </div>
        <div id="eml-modal-auth-banner" class="wm-auth-banner is-compact" style="display:none" role="alert"></div>
        <div id="eml-modal-img-banner" class="wm-img-banner wm-img-banner-compact" style="display:none" role="status">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            <span>External images have been blocked to protect your privacy.</span>
            <button type="button" class="btn btn-outline btn-sm" id="eml-modal-show-images-btn" style="margin-left:auto">Show images</button>
        </div>
        <div id="eml-modal-nested-att" style="display:none;padding:.6rem 1.25rem;background:var(--wm-bg);border-bottom:1px solid var(--wm-border);font-size:.8rem;gap:.5rem;align-items:center;flex-wrap:wrap">
            <span style="font-weight:600;color:var(--wm-text-muted)">Nested attachments:</span>
            <div id="eml-modal-nested-list" style="display:inline-flex;gap:.4rem;flex-wrap:wrap"></div>
        </div>
        <div style="flex:1;overflow:auto;padding:1.25rem;background:var(--wm-surface);position:relative">
            <div id="eml-modal-loading" style="display:flex;align-items:center;justify-content:center;gap:.75rem;padding:3rem;color:var(--wm-text-muted)">
                <div class="spinner"></div>
                <span>Parsing and loading .eml content...</span>
            </div>
            <div id="eml-modal-body" style="line-height:1.6"></div>
        </div>
    </div>
</div>

<script nonce="<?= $cspNonce ?>">
(function() {
    const deleteForm = document.getElementById('delete-msg-form');
    if (deleteForm) {
        deleteForm.addEventListener('submit', function(e) {
            const msg = '<?= ($isTrash ?? false) ? "Permanently delete this message? This action cannot be undone." : "Move this message to trash?" ?>';
            if (!confirm(msg)) e.preventDefault();
        });
    }

    const moveForm = document.getElementById('move-msg-form');
    if (moveForm) {
        moveForm.addEventListener('submit', function(e) {
            const destination = this.querySelector('select[name="destination"]');
            if (!destination || !destination.value) {
                e.preventDefault();
                alert('Select a destination folder.');
                return;
            }
            
            const btn = e.submitter;
            const actionLabel = (btn && btn.textContent === 'Copy') ? 'Copy' : 'Move';
            if (!confirm(actionLabel + ' this message to folder "' + destination.options[destination.selectedIndex].text + '"?')) {
                e.preventDefault();
            }
        });
    }

    // Headers modal logic
    var btn          = document.getElementById('show-headers-btn');
    var modal        = document.getElementById('headers-modal');
    var close        = document.getElementById('headers-modal-close');
    var pre          = document.getElementById('headers-content');
    var headersTitle = document.getElementById('headers-modal-title');
    var mainHeadersText = null;
    var lastEmailHtml = null;
    var lastEmlHtml = null;
    var activeEmlFrame = null;

    function getResolvedTheme() {
        var theme = document.documentElement.getAttribute('data-theme') || 'system';
        if (theme === 'system') {
            theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        }
        return theme;
    }

    function applyThemeToEmailHtml(html, theme) {
        if (!html) return html;
        var safeTheme = (theme === 'dark') ? 'dark' : 'light';
        return html
            .replace(/<html([^>]*?)\sdata-theme=["'][^"']*["']/i, '<html$1 data-theme="' + safeTheme + '"')
            .replace(/(<div[^>]*\sid=["']wm-shadow-wrapper["'][^>]*?)\sdata-theme=["'][^"']*["']/i, '$1 data-theme="' + safeTheme + '"');
    }

    if (btn && modal) {
        btn.addEventListener('click', function() {
            if (headersTitle) headersTitle.textContent = 'Original Email Headers';
            modal.style.display = 'flex';
            if (mainHeadersText !== null) {
                pre.setAttribute('aria-busy', 'false');
                pre.textContent = mainHeadersText;
                return;
            }
            pre.setAttribute('aria-busy', 'true');
            pre.textContent = 'Loading…';
            fetch('?action=email_headers&folder=' + <?= json_encode($folderEnc) ?> + '&msg=<?= $msgNo ?>' + <?= json_encode($accountParam) ?>, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                mainHeadersText = data.ok ? data.headers : ('Error: ' + (data.error || 'Unknown error'));
                pre.setAttribute('aria-busy', 'false');
                pre.textContent = mainHeadersText;
            })
            .catch(function() {
                mainHeadersText = 'Failed to load headers.';
                pre.setAttribute('aria-busy', 'false');
                pre.textContent = mainHeadersText;
            });
        });

        close.addEventListener('click', function() { modal.style.display = 'none'; });
        modal.addEventListener('click', function(e) { if (e.target === modal) modal.style.display = 'none'; });

        var copyHeadersBtn = document.getElementById('copy-headers-btn');
        if (copyHeadersBtn) {
            copyHeadersBtn.addEventListener('click', function() {
                var text = pre ? pre.textContent : '';
                if (!text || text === 'Loading…') return;
                var updateFeedback = function() {
                    var span = copyHeadersBtn.querySelector('span');
                    if (span) {
                        var orig = span.textContent;
                        span.textContent = 'Copied!';
                        setTimeout(function() { span.textContent = orig; }, 2000);
                    }
                };

                var safeText = text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
                var htmlContent = '<pre style="background: transparent !important; background-color: transparent !important; color: inherit !important; font-family: monospace, monospace; font-size: 13px; line-height: 1.5; white-space: pre-wrap !important; word-break: break-all; margin: 0; padding: 0;">' + safeText.replace(/\r?\n/g, '<br>') + '</pre>';

                if (navigator.clipboard && typeof navigator.clipboard.write === 'function' && typeof ClipboardItem !== 'undefined') {
                    try {
                        var blobText = new Blob([text], { type: 'text/plain' });
                        var blobHtml = new Blob([htmlContent], { type: 'text/html' });
                        var item = new ClipboardItem({
                            'text/plain': blobText,
                            'text/html': blobHtml
                        });
                        navigator.clipboard.write([item]).then(updateFeedback).catch(function() {
                            execCopy();
                        });
                    } catch (err) {
                        execCopy();
                    }
                } else {
                    execCopy();
                }

                function execCopy() {
                    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                        navigator.clipboard.writeText(text).then(updateFeedback).catch(function() {
                            selectAndCopy();
                        });
                    } else {
                        selectAndCopy();
                    }
                }

                function selectAndCopy() {
                    var range = document.createRange();
                    range.selectNodeContents(pre);
                    var sel = window.getSelection();
                    sel.removeAllRanges();
                    sel.addRange(range);
                    document.execCommand('copy');
                    sel.removeAllRanges();
                    updateFeedback();
                }
            });
        }
    }

    // Sandboxed iframe Email Body logic (opaque origin, no scripts, no same-origin)
    var emailFrame       = document.getElementById('email-frame');
    var emailLoading     = document.getElementById('email-loading');
    var emailError       = document.getElementById('email-error');
    var bodyLoadSeq      = 0;
    var bodyLoadAbort    = null;
    var currentBodyImages = false;

    function createSandboxedFrame(id, className, title) {
        var f = document.createElement('iframe');
        if (id) f.id = id;
        f.className = className;
        f.setAttribute('sandbox', 'allow-popups allow-popups-to-escape-sandbox');
        f.setAttribute('referrerpolicy', 'no-referrer');
        f.setAttribute('title', title);
        return f;
    }

    function syncEmailFramesTheme() {
        var theme = getResolvedTheme();
        if (emailFrame && lastEmailHtml !== null) {
            emailFrame.srcdoc = applyThemeToEmailHtml(lastEmailHtml, theme);
        }
        if (activeEmlFrame && lastEmlHtml !== null) {
            activeEmlFrame.srcdoc = applyThemeToEmailHtml(lastEmlHtml, theme);
        }
    }

    var themeObserver = new MutationObserver(syncEmailFramesTheme);
    themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    if (window.matchMedia) {
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', syncEmailFramesTheme);
    }

    if (emailFrame && <?php echo $hasHtml ? 'true' : 'false'; ?>) {
        var showImagesBtn = document.getElementById('show-images-btn');
        var banner        = document.getElementById('img-protection-banner');
        var bannerText    = banner ? banner.querySelector('span') : null;
        var defaultBannerText = bannerText ? bannerText.textContent : 'External images have been blocked to protect your privacy.';
        var emailContainer = emailFrame.parentNode;

        function setShowImagesState(loading, errText) {
            if (!showImagesBtn) return;
            showImagesBtn.disabled = !!loading;
            if (loading) {
                showImagesBtn.textContent = 'Loading…';
                if (bannerText) bannerText.textContent = 'Loading external images…';
            } else if (errText) {
                showImagesBtn.textContent = 'Retry images';
                if (bannerText) bannerText.textContent = errText;
            } else {
                showImagesBtn.textContent = 'Show images';
                if (bannerText) bannerText.textContent = defaultBannerText;
            }
        }

        function showEmailError(msg, retryWithImages) {
            if (!emailError) return;
            emailError.textContent = '';
            var p = document.createElement('p');
            p.style.margin = '0 0 1rem';
            p.textContent = msg;
            var retryBtn = document.createElement('button');
            retryBtn.type = 'button';
            retryBtn.className = 'btn btn-outline btn-sm';
            retryBtn.textContent = 'Retry';
            retryBtn.addEventListener('click', function() {
                loadEmailBody(retryWithImages);
            });
            emailError.appendChild(p);
            emailError.appendChild(retryBtn);
            emailError.style.display = 'block';
        }

        function updateComposeLinksWithImages() {
            document.querySelectorAll('a[href*="action=compose"]').forEach(function(a) {
                var rawHref = a.getAttribute('href');
                if (!rawHref) return;
                try {
                    var u = new URL(rawHref, window.location.href);
                    u.searchParams.set('images', '1');
                    a.setAttribute('href', u.pathname + u.search + u.hash);
                } catch (err) {
                    if (rawHref.indexOf('images=') === -1) {
                        a.setAttribute('href', rawHref + (rawHref.indexOf('?') === -1 ? '?' : '&') + 'images=1');
                    }
                }
            });
        }

        function mountNewEmailFrame(html, mySeq, showImages) {
            var nextFrame = createSandboxedFrame('email-frame', 'wm-email-frame', 'Email content');
            nextFrame.style.display = 'none';
            var revealed = false;

            function finalizeMount() {
                if (revealed) return;
                revealed = true;
                if (mySeq !== bodyLoadSeq) {
                    if (nextFrame.parentNode) nextFrame.parentNode.removeChild(nextFrame);
                    return;
                }
                if (emailFrame && emailFrame !== nextFrame && emailFrame.parentNode) {
                    emailFrame.parentNode.removeChild(emailFrame);
                }
                emailFrame = nextFrame;
                emailFrame.style.display = 'block';
                if (emailLoading) emailLoading.style.display = 'none';
                if (emailError) emailError.style.display = 'none';
                currentBodyImages = !!showImages;
                if (showImages) {
                    if (banner) banner.style.display = 'none';
                    updateComposeLinksWithImages();
                } else {
                    setShowImagesState(false, null);
                }
            }

            nextFrame.addEventListener('load', finalizeMount, { once: true });
            // Insert before loading finishes so the browser creates a fresh browsing context & CSP
            if (emailContainer) {
                if (emailFrame && emailFrame.parentNode === emailContainer) {
                    emailContainer.insertBefore(nextFrame, emailFrame);
                } else if (emailError && emailError.parentNode === emailContainer) {
                    emailContainer.insertBefore(nextFrame, emailError);
                } else {
                    emailContainer.appendChild(nextFrame);
                }
            }
            nextFrame.srcdoc = applyThemeToEmailHtml(html, getResolvedTheme());
            // Fallback in case a browser omits load event on srcdoc replacement
            setTimeout(finalizeMount, 600);
        }

        function loadEmailBody(showImages) {
            var mySeq = ++bodyLoadSeq;
            if (bodyLoadAbort && typeof bodyLoadAbort.abort === 'function') {
                bodyLoadAbort.abort();
            }
            bodyLoadAbort = (typeof AbortController !== 'undefined') ? new AbortController() : null;

            var url = '?action=email_body&folder=' + <?= json_encode(rawurlencode($folder)) ?>
                + '&msg=<?= (int) $msgNo ?>'
                + '&images=' + (showImages ? '1' : '0')
                + <?= json_encode($accountParam) ?>;

            if (emailError) emailError.style.display = 'none';
            if (showImages) {
                setShowImagesState(true, null);
            }
            // Only show the full loading spinner when we do not yet have rendered content
            if (lastEmailHtml === null) {
                if (emailLoading) emailLoading.style.display = 'flex';
                if (emailFrame) emailFrame.style.display = 'none';
            }

            var fetchOpts = {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store'
            };
            if (bodyLoadAbort) {
                fetchOpts.signal = bodyLoadAbort.signal;
            }

            fetch(url, fetchOpts)
                .then(function(r) {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.text();
                })
                .then(function(html) {
                    if (mySeq !== bodyLoadSeq) return;
                    if (!html || !html.trim()) {
                        throw new Error('Empty body');
                    }
                    lastEmailHtml = html;
                    mountNewEmailFrame(html, mySeq, showImages);
                })
                .catch(function(err) {
                    if (err && err.name === 'AbortError') return;
                    if (mySeq !== bodyLoadSeq) return;
                    if (emailLoading) emailLoading.style.display = 'none';

                    if (showImages && lastEmailHtml !== null && emailFrame) {
                        // Keep the already loaded message visible and allow retrying images cleanly
                        emailFrame.style.display = 'block';
                        if (banner) banner.style.display = 'flex';
                        setShowImagesState(false, 'Could not load external images. Please try again.');
                    } else {
                        if (emailFrame) emailFrame.style.display = 'none';
                        setShowImagesState(false, null);
                        showEmailError('Failed to load message content.', showImages);
                    }
                });
        }

        // Initial load
        loadEmailBody(false);

        // Image protection button
        if (showImagesBtn) {
            showImagesBtn.addEventListener('click', function() {
                if (currentBodyImages || showImagesBtn.disabled) return;
                loadEmailBody(true);
            });
        }
    }

    // EML Preview Modal logic
    var emlModal = document.getElementById('eml-preview-modal');
    var emlClose = document.getElementById('eml-modal-close');
    var emlBtns  = document.querySelectorAll('.preview-eml-btn');
    var emlLoading = document.getElementById('eml-modal-loading');
    var emlBody = document.getElementById('eml-modal-body');
    var emlSubject = document.getElementById('eml-modal-subject');
    var emlFrom = document.getElementById('eml-modal-from');
    var emlTo = document.getElementById('eml-modal-to');
    var emlCc = document.getElementById('eml-modal-cc');
    var emlCcLabel = document.getElementById('eml-modal-cc-label');
    var emlDate = document.getElementById('eml-modal-date');
    var emlFilename = document.getElementById('eml-modal-filename');
    var emlNewTab = document.getElementById('eml-modal-newtab');
    var emlDownload = document.getElementById('eml-modal-download');
    var emlReply = document.getElementById('eml-modal-reply');
    var emlReplyAll = document.getElementById('eml-modal-reply-all');
    var emlForward = document.getElementById('eml-modal-forward');
    var emlHeadersBtn = document.getElementById('eml-modal-headers-btn');
    var emlAuthLabel = document.getElementById('eml-modal-auth-label');
    var emlAuth = document.getElementById('eml-modal-auth');
    var emlAuthBanner = document.getElementById('eml-modal-auth-banner');
    var emlNestedAtt = document.getElementById('eml-modal-nested-att');
    var emlNestedList = document.getElementById('eml-modal-nested-list');
    var emlImgBanner = document.getElementById('eml-modal-img-banner');
    var emlShowImagesBtn = document.getElementById('eml-modal-show-images-btn');
    var currentEmlBaseParams = '';
    var currentEmlCoreParams = '';
    var currentEmlExtraUni = '';
    var currentEmlImagesAllowed = false;
    var emlImagesSeq = 0;
    var emlImagesAbort = null;

    // Reply / Reply all / Forward links: remote images are only kept in the quoted body
    // when the user explicitly accepted them (same behaviour as the normal message view).
    function updateEmlComposeLinks() {
        var img = currentEmlImagesAllowed ? '1' : '0';
        if (emlReply) emlReply.href = '?action=compose&reply_eml=1&' + currentEmlCoreParams + '&images=' + img + currentEmlExtraUni;
        if (emlReplyAll) emlReplyAll.href = '?action=compose&reply_eml=1&reply_all=1&' + currentEmlCoreParams + '&images=' + img + currentEmlExtraUni;
        if (emlForward) emlForward.href = '?action=compose&forward_eml=1&' + currentEmlCoreParams + '&images=' + img + currentEmlExtraUni;
    }

    function setEmlImgBanner(visible) {
        if (!emlImgBanner) return;
        emlImgBanner.style.display = visible ? 'flex' : 'none';
        if (emlShowImagesBtn) {
            emlShowImagesBtn.disabled = false;
            emlShowImagesBtn.textContent = 'Show images';
        }
    }

    if (emlShowImagesBtn) {
        emlShowImagesBtn.addEventListener('click', function() {
            if (!currentEmlBaseParams || !activeEmlFrame) return;
            var prevFrame = activeEmlFrame;
            var myEmlSeq = ++emlImagesSeq;
            if (emlImagesAbort && typeof emlImagesAbort.abort === 'function') {
                emlImagesAbort.abort();
            }
            emlImagesAbort = (typeof AbortController !== 'undefined') ? new AbortController() : null;

            emlShowImagesBtn.disabled = true;
            emlShowImagesBtn.textContent = 'Loading…';

            var fetchOpts = {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store'
            };
            if (emlImagesAbort) {
                fetchOpts.signal = emlImagesAbort.signal;
            }

            fetch('?action=preview_eml&' + currentEmlBaseParams + '&json=1&images=1', fetchOpts)
            .then(function(r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(function(res) {
                if (myEmlSeq !== emlImagesSeq) return;
                if (!res.ok || !res.eml || !res.eml.body_html) throw new Error('load failed');
                if (prevFrame !== activeEmlFrame || !prevFrame.parentNode) return; // another .eml was opened meanwhile

                lastEmlHtml = String(res.eml.body_html);
                var freshFrame = createSandboxedFrame('', 'wm-eml-modal-frame', 'Attached email preview');
                freshFrame.srcdoc = applyThemeToEmailHtml(lastEmlHtml, getResolvedTheme());
                prevFrame.parentNode.replaceChild(freshFrame, prevFrame);
                activeEmlFrame = freshFrame;
                currentEmlImagesAllowed = true;
                updateEmlComposeLinks();
                setEmlImgBanner(false);
            })
            .catch(function(err) {
                if (err && err.name === 'AbortError') return;
                if (myEmlSeq !== emlImagesSeq) return;
                emlShowImagesBtn.disabled = false;
                emlShowImagesBtn.textContent = 'Retry images';
            });
        });
    }
    var currentEmlHeaders = '';
    var currentEmlFilename = '';

    function renderEmlAuthStatus(auth) {
        if (!emlAuth || !emlAuthLabel || !emlAuthBanner) return;
        emlAuth.innerHTML = '';
        emlAuth.style.display = 'none';
        emlAuthLabel.style.display = 'none';
        emlAuthBanner.innerHTML = '';
        emlAuthBanner.className = 'wm-auth-banner is-compact';
        emlAuthBanner.style.display = 'none';

        if (!auth || !auth.checks) return;

        ['spf', 'dkim', 'dmarc'].forEach(function(key) {
            var chk = auth.checks[key];
            if (!chk) return;
            var chip = document.createElement('span');
            var statusCls = chk.status === 'pass' ? 'is-pass' : (chk.status === 'fail' ? 'is-fail' : 'is-warn');
            var detailText = chk.detail || '';
            chip.className = 'wm-auth-chip ' + statusCls;
            chip.setAttribute('tabindex', '0');
            if (detailText) {
                chip.setAttribute('data-tooltip', detailText);
            }
            chip.setAttribute('aria-label', (chk.text || key.toUpperCase()) + (detailText ? ': ' + detailText : ''));
            var dot = document.createElement('span');
            dot.className = 'wm-auth-chip-dot';
            dot.setAttribute('aria-hidden', 'true');
            chip.appendChild(dot);
            chip.appendChild(document.createTextNode(chk.text || key.toUpperCase()));
            emlAuth.appendChild(chip);
        });
        emlAuthLabel.style.display = 'inline';
        emlAuth.style.display = 'inline-flex';

        if (auth.banner_level === 'danger' || auth.banner_level === 'warning') {
            emlAuthBanner.classList.add(auth.banner_level === 'danger' ? 'wm-auth-banner-danger' : 'wm-auth-banner-warning');
            var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('width', '17');
            svg.setAttribute('height', '17');
            svg.setAttribute('viewBox', '0 0 24 24');
            svg.setAttribute('fill', 'none');
            svg.setAttribute('stroke', 'currentColor');
            svg.setAttribute('stroke-width', '2.2');
            var p1 = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            p1.setAttribute('d', 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z');
            var l1 = document.createElementNS('http://www.w3.org/2000/svg', 'line');
            l1.setAttribute('x1', '12'); l1.setAttribute('y1', '8'); l1.setAttribute('x2', '12'); l1.setAttribute('y2', '12');
            var l2 = document.createElementNS('http://www.w3.org/2000/svg', 'line');
            l2.setAttribute('x1', '12'); l2.setAttribute('y1', '16'); l2.setAttribute('x2', '12.01'); l2.setAttribute('y2', '16');
            svg.appendChild(p1); svg.appendChild(l1); svg.appendChild(l2);

            var wrap = document.createElement('div');
            var titleEl = document.createElement('div');
            titleEl.style.fontWeight = '700';
            titleEl.textContent = auth.banner_title || 'Authentication Warning';
            var descEl = document.createElement('div');
            descEl.className = 'wm-auth-banner-text';
            descEl.textContent = auth.banner_description || '';
            wrap.appendChild(titleEl);
            wrap.appendChild(descEl);

            emlAuthBanner.appendChild(svg);
            emlAuthBanner.appendChild(wrap);
            emlAuthBanner.style.display = 'flex';
        }
    }

    if (emlModal && emlClose) {
        emlClose.addEventListener('click', function() { emlModal.style.display = 'none'; });
        emlModal.addEventListener('click', function(e) { if (e.target === emlModal) emlModal.style.display = 'none'; });
        document.addEventListener('keydown', function(e) {
            if (e.key !== 'Escape') return;
            if (modal && modal.style.display === 'flex') {
                modal.style.display = 'none';
                return;
            }
            if (emlModal.style.display === 'flex') {
                emlModal.style.display = 'none';
            }
        });
    }

    if (emlHeadersBtn && modal && pre) {
        emlHeadersBtn.addEventListener('click', function() {
            if (headersTitle) {
                headersTitle.textContent = currentEmlFilename
                    ? ('Attached Email Headers — ' + currentEmlFilename)
                    : 'Attached Email Headers';
            }
            pre.setAttribute('aria-busy', 'false');
            pre.textContent = currentEmlHeaders !== ''
                ? currentEmlHeaders
                : 'No headers found in this .eml attachment.';
            modal.style.display = 'flex';
        });
    }

    emlBtns.forEach(function(b) {
        b.addEventListener('click', function() {
            var f = b.getAttribute('data-folder');
            var m = b.getAttribute('data-msg');
            var s = b.getAttribute('data-section');
            var name = b.getAttribute('data-name') || 'attachment.eml';
            var acc = b.getAttribute('data-account') || '';
            var uni = b.getAttribute('data-unified') || '';

            currentEmlFilename = name;
            currentEmlHeaders = '';
            if (emlHeadersBtn) emlHeadersBtn.disabled = true;

            emlFilename.textContent = name;
            emlSubject.textContent = 'Loading...';
            emlFrom.textContent = '-';
            emlTo.textContent = '-';
            emlDate.textContent = '-';
            if (emlCc) emlCc.style.display = 'none';
            if (emlCcLabel) emlCcLabel.style.display = 'none';
            renderEmlAuthStatus(null);
            setEmlImgBanner(false);
            currentEmlImagesAllowed = false;
            emlBody.textContent = '';
            lastEmlHtml = null;
            activeEmlFrame = null;
            emlNestedAtt.style.display = 'none';
            emlNestedList.innerHTML = '';
            emlLoading.style.display = 'flex';

            var extraAcc = acc ? '&account_id=' + encodeURIComponent(acc) : '';
            var extraUni = uni ? '&from_unified=' + encodeURIComponent(uni) : '';
            var coreParams = 'folder=' + f + '&msg=' + m + '&section=' + s + extraAcc;
            var baseParams = coreParams + '&name=' + encodeURIComponent(name);

            emlNewTab.href = '?action=preview_eml&' + baseParams + extraUni;
            emlDownload.href = '?action=attachment&' + baseParams;
            currentEmlBaseParams = baseParams;
            currentEmlCoreParams = coreParams;
            currentEmlExtraUni = extraUni;
            updateEmlComposeLinks();

            emlModal.style.display = 'flex';

            fetch('?action=preview_eml&' + baseParams + '&json=1', {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                emlLoading.style.display = 'none';
                if (!res.ok || !res.eml) {
                    var errDiv = document.createElement('div');
                    errDiv.style.color = 'var(--wm-danger)';
                    errDiv.style.padding = '1rem';
                    errDiv.textContent = 'Failed to load .eml: ' + (res.error || 'Unknown error');
                    emlBody.appendChild(errDiv);
                    return;
                }
                var eml = res.eml;
                currentEmlHeaders = typeof eml.raw_headers === 'string' ? eml.raw_headers : '';
                if (emlHeadersBtn) emlHeadersBtn.disabled = false;

                emlSubject.textContent = eml.subject || '(No subject)';
                emlFrom.textContent = eml.from || 'Unknown';
                emlTo.textContent = eml.to || 'Unknown';
                emlDate.textContent = eml.date || '';

                if (eml.cc) {
                    emlCc.textContent = eml.cc;
                    emlCc.style.display = 'inline';
                    emlCcLabel.style.display = 'inline';
                }

                renderEmlAuthStatus(eml.auth_status || null);

                if (eml.has_html && eml.body_html) {
                    var emlFrame = document.createElement('iframe');
                    emlFrame.className = 'wm-eml-modal-frame';
                    emlFrame.setAttribute('sandbox', 'allow-popups allow-popups-to-escape-sandbox');
                    emlFrame.setAttribute('referrerpolicy', 'no-referrer');
                    emlFrame.setAttribute('title', 'Attached email preview');
                    lastEmlHtml = String(eml.body_html);
                    activeEmlFrame = emlFrame;
                    emlFrame.srcdoc = applyThemeToEmailHtml(lastEmlHtml, getResolvedTheme());
                    emlBody.appendChild(emlFrame);
                    setEmlImgBanner(!!eml.has_remote_images && !eml.images_allowed);
                } else if (eml.body_text) {
                    var p = document.createElement('pre');
                    p.style.whiteSpace = 'pre-wrap';
                    p.style.fontFamily = 'inherit';
                    p.style.fontSize = '.9rem';
                    p.textContent = eml.body_text;
                    emlBody.appendChild(p);
                } else {
                    var emptyDiv = document.createElement('div');
                    emptyDiv.style.color = 'var(--wm-text-muted)';
                    emptyDiv.style.fontStyle = 'italic';
                    emptyDiv.textContent = 'Empty email content';
                    emlBody.appendChild(emptyDiv);
                }

                // Nested attachments (downloadable)
                if (eml.attachments && eml.attachments.length > 0) {
                    emlNestedList.innerHTML = '';
                    eml.attachments.forEach(function(att, idx) {
                        var attIdx = (typeof att.index === 'number') ? att.index : idx;
                        var link = document.createElement('a');
                        link.className = 'badge badge-neutral wm-nested-att-link';
                        link.href = '?action=eml_attachment&' + coreParams + '&att_index=' + encodeURIComponent(String(attIdx));
                        link.setAttribute('download', att.filename || 'attachment');
                        link.title = 'Download ' + (att.filename || 'attachment');

                        var dlIcon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                        dlIcon.setAttribute('width', '12');
                        dlIcon.setAttribute('height', '12');
                        dlIcon.setAttribute('viewBox', '0 0 24 24');
                        dlIcon.setAttribute('fill', 'none');
                        dlIcon.setAttribute('stroke', 'currentColor');
                        dlIcon.setAttribute('stroke-width', '2.2');
                        var pPath = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                        pPath.setAttribute('d', 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4');
                        var poly = document.createElementNS('http://www.w3.org/2000/svg', 'polyline');
                        poly.setAttribute('points', '7 10 12 15 17 10');
                        var line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
                        line.setAttribute('x1', '12'); line.setAttribute('y1', '15'); line.setAttribute('x2', '12'); line.setAttribute('y2', '3');
                        dlIcon.appendChild(pPath); dlIcon.appendChild(poly); dlIcon.appendChild(line);

                        link.appendChild(dlIcon);
                        link.appendChild(document.createTextNode(att.filename + ' (' + (Math.round(att.size / 102.4) / 10) + ' KB)'));
                        emlNestedList.appendChild(link);
                    });
                    emlNestedAtt.style.display = 'flex';
                }
            })
            .catch(function(err) {
                emlLoading.style.display = 'none';
                var errDiv = document.createElement('div');
                errDiv.style.color = 'var(--wm-danger)';
                errDiv.style.padding = '1rem';
                errDiv.textContent = 'Failed to preview email: ' + (err && err.message ? err.message : 'Unknown error');
                emlBody.appendChild(errDiv);
            });
        });
    });
})();
</script>
