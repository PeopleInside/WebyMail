<?php
/**
 * Inbox / mail list view
 * @var array  $mailData   {messages, total, page, pages}
 * @var string $folder     current folder name
 * @var int    $accountId
 */
$messages   = $mailData['messages'] ?? [];
$total      = $mailData['total']    ?? 0;
$page       = $mailData['page']     ?? 1;
$pages      = $mailData['pages']    ?? 1;
$mailFilter = $mailFilter ?? 'all';
$folderEnc  = urlencode($folder ?? 'INBOX');
$filterParam = $mailFilter !== 'all' ? '&filter=' . urlencode($mailFilter) : '';
$folderDisplay = htmlspecialchars($folder ?? 'INBOX');
$folderJs = json_encode($folder ?? 'INBOX', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$exportZipUrl = '?action=export_zip&folder=' . rawurlencode($folder ?? 'INBOX');
$moveTargets = array_values(array_filter($folders ?? [], static function (array $item) use ($folder): bool {
    return ($item['name'] ?? '') !== ($folder ?? 'INBOX');
}));
?>

<div class="wm-toolbar"
     id="inbox-toolbar"
     data-folder="<?= htmlspecialchars($folder ?? 'INBOX') ?>"
     data-filter="<?= htmlspecialchars($mailFilter) ?>"
     data-is-trash="<?= ($isTrash ?? false) ? '1' : '0' ?>"
     data-export-zip-url="<?= htmlspecialchars($exportZipUrl) ?>">
    <!-- Bulk action toggle -->
    <input type="checkbox" id="select-all" title="Select all">

    <div id="bulk-bar" style="display:none;align-items:center;gap:.5rem">
        <button class="btn btn-outline btn-sm" id="bulk-read">Mark read</button>
        <button class="btn btn-outline btn-sm" id="bulk-unread">Mark unread</button>
        <button class="btn btn-outline btn-sm" id="bulk-export">Export ZIP</button>
        <?php if (!empty($moveTargets)): ?>
        <select id="bulk-move-destination" class="btn btn-outline btn-sm" style="max-width:180px">
            <option value="">Folder…</option>
            <?php foreach ($moveTargets as $target): ?>
            <option value="<?= htmlspecialchars($target['name']) ?>"><?= htmlspecialchars($target['display'] ?? $target['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-outline btn-sm" id="bulk-move">Move</button>
        <button class="btn btn-outline btn-sm" id="bulk-copy">Copy</button>
        <?php endif; ?>
        <button class="btn btn-danger btn-sm" id="bulk-delete">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 011-1h4a1 1 0 011 1v2"/></svg>
            Delete
        </button>
    </div>

    <div class="wm-filter-group" role="group" aria-label="Filter messages">
        <a href="?action=inbox&folder=<?= $folderEnc ?>"
           class="wm-filter-btn <?= $mailFilter === 'all' ? 'active' : '' ?>"
           target="_self">All</a>
        <a href="?action=inbox&folder=<?= $folderEnc ?>&filter=unread_first"
           class="wm-filter-btn <?= $mailFilter === 'unread_first' ? 'active' : '' ?>"
           target="_self">Unread first</a>
        <a href="?action=inbox&folder=<?= $folderEnc ?>&filter=unread_only"
           class="wm-filter-btn <?= $mailFilter === 'unread_only' ? 'active' : '' ?>"
           target="_self">Unread only</a>
    </div>

    <span id="inbox-total-count" style="font-size:.78rem;color:var(--wm-text-muted);margin-left:auto"><?= $total ?> <?= $mailFilter === 'unread_only' ? 'unread ' : '' ?>message<?= $total !== 1 ? 's' : '' ?></span>

    <button class="btn btn-ghost btn-icon" title="Refresh" id="refresh-btn">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0114.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0020.49 15"/></svg>
    </button>

    <?php if (!($isTrash ?? false) && $total > 0): ?>
    <form method="post" action="?action=move_all_to_trash" style="margin:0" id="move-all-trash-form" data-folder-name="<?= htmlspecialchars($folder ?? 'INBOX') ?>" data-message-count="<?= (int) $total ?>">
        <?= csrfInput() ?>
        <input type="hidden" name="folder" value="<?= htmlspecialchars($folder ?? 'INBOX') ?>">
        <button type="submit" class="btn btn-outline btn-sm wm-move-all-trash-btn" title="Move all messages in this folder to Trash (Undo available for 1 minute)">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 011-1h4a1 1 0 011 1v2"/></svg>
            Move all to Trash
        </button>
    </form>
    <?php endif; ?>

    <?php if (($isTrash ?? false) || ($isSpam ?? false)): ?>
    <form method="post" action="?action=empty_folder" style="margin:0" id="empty-folder-form">
        <?= csrfInput() ?>
        <input type="hidden" name="folder" value="<?= htmlspecialchars($folder) ?>">
        <button class="btn btn-outline btn-sm" style="color:var(--wm-danger);border-color:var(--wm-danger)">
            Empty <?= ($isTrash ?? false) ? 'Trash' : 'Spam' ?>
        </button>
    </form>
    <?php endif; ?>

    <div style="width:1px;height:20px;background:var(--wm-border);margin:0 .25rem"></div>

    <form id="import-eml-form" method="post" action="?action=import_eml" enctype="multipart/form-data" style="display:none">
        <?= csrfInput() ?>
        <input type="hidden" name="folder" value="<?= htmlspecialchars($folder) ?>">
        <input type="file" name="eml_file" id="eml-file-input" accept=".eml">
    </form>
    <button class="btn btn-ghost btn-icon" title="Import .eml" id="import-eml-btn">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
    </button>
</div>

<div id="inbox-content">
<div class="wm-mail-list" id="mail-list">
    <?php if (empty($messages)): ?>
    <div style="text-align:center;padding:4rem 2rem;color:var(--wm-text-muted)">
        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" style="opacity:.3;display:block;margin:0 auto 1rem">
            <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
            <polyline points="22,6 12,13 2,6"/>
        </svg>
        <?php if ($mailFilter === 'unread_only'): ?>
        <p>No unread messages in <?= $folderDisplay ?></p>
        <p style="margin-top:.75rem">
            <a href="?action=inbox&folder=<?= $folderEnc ?>" class="btn btn-outline btn-sm wm-partial-link" target="_self">Show all messages</a>
        </p>
        <?php else: ?>
        <p>No messages in <?= $folderDisplay ?></p>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <?php foreach ($messages as $msg): ?>
    <?php
        $rowHref = ($isDrafts ?? false)
            ? '?action=compose&folder=' . $folderEnc . '&edit_draft=' . (int)$msg['msg_no'] . $filterParam
            : '?action=view&folder=' . $folderEnc . '&msg=' . (int)$msg['msg_no'] . $filterParam;
    ?>
    <div class="wm-mail-row <?= $msg['is_read'] ? '' : 'unread' ?>"
         data-href="<?= htmlspecialchars($rowHref) ?>">
        <div class="wm-mail-check">
            <input type="checkbox" class="mail-checkbox" data-uid="<?= (int)$msg['uid'] ?>">
        </div>
        <div class="wm-mail-from" style="display:flex;align-items:center;gap:.45rem;min-width:0">
            <?php 
                $senderStr = (string)($msg['from'] ?? '');
                $cleanSender = trim(preg_replace('/<.*?>/', '', $senderStr), " \t\n\r\0\x0B\"'");
                $senderRawChar = function_exists('mb_substr')
                    ? mb_substr($cleanSender !== '' ? $cleanSender : 'M', 0, 1, 'UTF-8')
                    : substr($cleanSender !== '' ? $cleanSender : 'M', 0, 1);
                $senderInitial = function_exists('mb_strtoupper')
                    ? mb_strtoupper($senderRawChar, 'UTF-8')
                    : strtoupper($senderRawChar);
                $avatarColors = ['#2563a8', '#0e7490', '#1d6f8a', '#3b5f8a', '#4f46e5', '#0f766e', '#2c5282', '#336699'];
                $colorIdx = abs(crc32($senderStr)) % count($avatarColors);
                $avatarBg = $avatarColors[$colorIdx];
            ?>
            <div class="wm-sender-avatar" style="width:24px;height:24px;border-radius:50%;background:<?= $avatarBg ?>;color:#ffffff;display:inline-flex;align-items:center;justify-content:center;font-size:.68rem;font-weight:700;flex-shrink:0;box-shadow:0 1px 2px rgba(0,0,0,0.08)">
                <?= htmlspecialchars($senderInitial) ?>
            </div>
            <?php if (!$msg['is_read']): ?>
            <span style="display:inline-block;width:7px;height:7px;background:var(--wm-primary);border-radius:50%;flex-shrink:0" title="Unread"></span>
            <?php endif; ?>
            <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($msg['from']) ?></span>
        </div>
        <div class="wm-mail-date"><?= htmlspecialchars($msg['date']) ?></div>
        <div class="wm-mail-subject">
            <?php if (($msg['priority'] ?? 'normal') === 'high'): ?>
            <span title="High Priority" style="color:var(--wm-danger);margin-right:4px;font-weight:bold;font-size:1.1rem;line-height:1">!</span>
            <?php elseif (($msg['priority'] ?? 'normal') === 'low'): ?>
            <span title="Low Priority" style="color:var(--wm-primary);margin-right:4px;font-weight:bold;font-size:1.1rem;line-height:1">↓</span>
            <?php endif; ?>
            <?php if (!empty($msg['has_attachments'])): ?>
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="margin-right:4px;vertical-align:middle;opacity:.6" title="Has attachments">
                <path d="M21.44 11.05l-9.19 9.19a6 6 0 01-8.49-8.49l9.19-9.19a4 4 0 015.66 5.66l-9.2 9.19a2 2 0 01-2.83-2.83l8.49-8.48"/>
            </svg>
            <?php endif; ?>
            <?php if ($folder === 'Drafts' && ($msg['uid'] ?? -1) === ($_SESSION['last_failed_draft_uid'] ?? -1)): ?>
                <span style="color:var(--wm-danger);font-weight:bold;margin-right:4px" title="Sending this draft failed">⚠️</span>
            <?php endif; ?>
            <?= htmlspecialchars($msg['subject']) ?>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Pagination -->
<?php if ($pages > 1): ?>
<div class="wm-pagination">
    <?php if ($page > 1): ?>
    <a href="?action=inbox&folder=<?= $folderEnc ?><?= $filterParam ?>&page=<?= $page-1 ?>" target="_self">‹</a>
    <?php else: ?>
    <span class="disabled">‹</span>
    <?php endif; ?>

    <?php
    $start = max(1, $page - 2);
    $end   = min($pages, $page + 2);
    if ($start > 1) echo '<span style="border:none;width:auto;padding:0 .25rem;color:var(--wm-text-muted)">…</span>';
    for ($i = $start; $i <= $end; $i++):
    ?>
    <?php if ($i === $page): ?>
    <span class="current"><?= $i ?></span>
    <?php else: ?>
    <a href="?action=inbox&folder=<?= $folderEnc ?><?= $filterParam ?>&page=<?= $i ?>" target="_self"><?= $i ?></a>
    <?php endif; ?>
    <?php endfor; ?>
    <?php if ($end < $pages) echo '<span style="border:none;width:auto;padding:0 .25rem;color:var(--wm-text-muted)">…</span>'; ?>

    <?php if ($page < $pages): ?>
    <a href="?action=inbox&folder=<?= $folderEnc ?><?= $filterParam ?>&page=<?= $page+1 ?>" target="_self">›</a>
    <?php else: ?>
    <span class="disabled">›</span>
    <?php endif; ?>
</div>
<?php endif; ?>
</div>

<?php if ($folder === 'Drafts') unset($_SESSION['last_failed_draft_uid']); ?>
