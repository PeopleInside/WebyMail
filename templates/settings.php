<?php
/**
 * Settings page
 * @var string $tab        active tab: profile|security|accounts|appearance
 * @var array  $user       current user row
 * @var array  $accounts   all accounts for user
 * @var array|null $account active account row
 * @var array  $flash
 * @var string $totpSecret  (when enrolling 2FA)
 * @var array  $recoveryCodes (when enrolling 2FA)
 */
$tab = $tab ?? 'profile';
$brandName = function_exists('appName') ? appName() : Config::get('app_name', 'WebyMail');
$activeAccount  = is_array($account ?? null) ? $account : null;
$activeSignature = $activeAccount['signature'] ?? ($user['signature'] ?? '');
$activeSender    = $activeAccount['sender_name'] ?? ($user['display_name'] ?? '');
$activeEmail     = $activeAccount['email'] ?? ($user['email'] ?? 'this account');
?>

<div class="wm-settings-grid">

    <!-- Settings nav -->
    <nav class="wm-settings-nav">
        <a href="?action=settings&tab=profile"    class="<?= $tab==='profile'    ? 'active' : '' ?>" target="_self">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            Profile
        </a>
        <a href="?action=settings&tab=security"   class="<?= $tab==='security'   ? 'active' : '' ?>" target="_self">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/></svg>
            Security & 2FA
        </a>
        <a href="?action=settings&tab=accounts"   class="<?= $tab==='accounts'   ? 'active' : '' ?>" target="_self">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
            Accounts
        </a>
        <a href="?action=settings&tab=appearance" class="<?= $tab==='appearance' ? 'active' : '' ?>" target="_self">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
            Appearance
        </a>
        <a href="?action=settings&tab=system" class="<?= $tab==='system' ? 'active' : '' ?>" target="_self">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-2 2 2 2 0 01-2-2v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83 0 2 2 0 010-2.83l.06-.06a1.65 1.65 0 00.33-1.82 1.65 1.65 0 00-1.51-1H3a2 2 0 01-2-2 2 2 0 012-2h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 010-2.83 2 2 0 012.83 0l.06.06a1.65 1.65 0 001.82.33H9a1.65 1.65 0 001-1.51V3a2 2 0 012-2 2 2 0 012 2v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 0 2 2 0 010 2.83l-.06.06a1.65 1.65 0 00-.33 1.82V9a1.65 1.65 0 001.51 1H21a2 2 0 012 2 2 2 0 01-2 2h-.09a1.65 1.65 0 00-1.51 1z"/></svg>
            System & Maintenance
        </a>
    </nav>

    <!-- Settings content -->
    <div class="wm-settings-content">

        <?php if (!empty($flash)): ?>
        <?php $dismissMs = flashDismissMs($flash['type'] ?? ''); ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>" data-dismiss="<?= (int)$dismissMs ?>">
            <?= htmlspecialchars($flash['message']) ?>
        </div>
        <?php endif; ?>

        <!-- ── Profile ── -->
        <?php if ($tab === 'profile'): ?>
        <h2 style="margin-top:0;font-size:1.1rem">Profile</h2>

        <div class="wm-card" style="margin-bottom:1.5rem">
            <div class="wm-card-header">Display Name (account specific)</div>
            <div class="wm-card-body">
                <form method="post" action="?action=settings_save&tab=profile">
                    <?= csrfInput() ?>
                    <div class="form-group">
                        <label for="display_name">Display name</label>
                        <input type="text" id="display_name" name="display_name" class="form-control"
                               value="<?= htmlspecialchars($activeSender) ?>">
                        <p class="form-hint" style="margin-top:.35rem">
                            Shown as the “From” name for <?= htmlspecialchars($activeEmail) ?>.
                        </p>
                    </div>
                    <button class="btn btn-primary btn-sm">Save</button>
                </form>
            </div>
        </div>

        <!-- HTML Signature (full editor matching Compose) -->
        <div class="wm-card">
            <div class="wm-card-header" style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap">
                <span>Email Signature</span>
                <span style="font-size:.75rem;font-weight:400;color:var(--wm-text-muted)">Applies to <?= htmlspecialchars($activeEmail) ?></span>
            </div>
            <div class="wm-card-body">
                <form method="post" action="?action=settings_save&tab=signature" id="sig-form">
                    <?= csrfInput() ?>
                    <input type="hidden" name="signature" id="sig-hidden">
                    <input type="file" id="sig-image-input" accept="image/png,image/jpeg,image/gif,image/webp" style="display:none">

                    <div id="sig-editor-container" class="wm-sig-editor-shell">
                        <div id="sig-toolbar" class="wm-sig-toolbar">
                            <div class="wm-editor-group">
                                <button type="button" data-sig-cmd="undo" title="Undo" aria-label="Undo">↶</button>
                                <button type="button" data-sig-cmd="redo" title="Redo" aria-label="Redo">↷</button>
                            </div>
                            <div class="wm-editor-group">
                                <label class="wm-editor-label">Font
                                    <select data-sig-cmd="fontName" id="sig-font-select" aria-label="Font family">
                                        <option value="">Default</option>
                                        <option value="Arial, sans-serif">Arial</option>
                                        <option value="Verdana, sans-serif">Verdana</option>
                                        <option value="Georgia, serif">Georgia</option>
                                        <option value="'Times New Roman', serif">Times New Roman</option>
                                        <option value="'Trebuchet MS', sans-serif">Trebuchet MS</option>
                                        <option value="Tahoma, sans-serif">Tahoma</option>
                                        <option value="'Courier New', monospace">Courier New</option>
                                    </select>
                                </label>
                                <label class="wm-editor-label">Size
                                    <select data-sig-cmd="fontSize" id="sig-size-select" aria-label="Font size">
                                        <option value="3">Normal</option>
                                        <option value="2">Small</option>
                                        <option value="4">Large</option>
                                        <option value="5">X-Large</option>
                                    </select>
                                </label>
                            </div>
                            <div class="wm-editor-group">
                                <button type="button" data-sig-cmd="bold" title="Bold"><b>B</b></button>
                                <button type="button" data-sig-cmd="italic" title="Italic"><i>I</i></button>
                                <button type="button" data-sig-cmd="underline" title="Underline"><u>U</u></button>
                                <button type="button" data-sig-cmd="strikeThrough" title="Strike"><s>S</s></button>
                            </div>
                            <div class="wm-editor-group">
                                <label class="wm-editor-label">Color
                                    <input type="color" data-sig-cmd="foreColor" value="#2563a8" id="sig-color-picker" aria-label="Text color">
                                </label>
                                <button type="button" id="sig-apply-color" class="btn btn-outline btn-sm">Apply</button>
                                <label class="wm-editor-label">Highlight
                                    <input type="color" data-sig-cmd="hiliteColor" value="#fef08a" id="sig-highlight-picker" aria-label="Highlight color">
                                </label>
                                <button type="button" id="sig-apply-highlight" class="btn btn-outline btn-sm">Apply</button>
                                <button type="button" data-sig-cmd="clearColor" title="Reset color">Reset</button>
                            </div>
                            <div class="wm-editor-group">
                                <button type="button" data-sig-cmd="insertOrderedList" title="Numbered list">1.</button>
                                <button type="button" data-sig-cmd="insertUnorderedList" title="Bullet list">•</button>
                                <button type="button" data-sig-cmd="outdent" title="Outdent">◀</button>
                                <button type="button" data-sig-cmd="indent" title="Indent">▶</button>
                            </div>
                            <div class="wm-editor-group">
                                <button type="button" data-sig-cmd="justifyLeft" title="Align left" aria-label="Align left">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="17" y1="10" x2="3" y2="10"/><line x1="21" y1="6" x2="3" y2="6"/><line x1="21" y1="14" x2="3" y2="14"/><line x1="17" y1="18" x2="3" y2="18"/></svg>
                                </button>
                                <button type="button" data-sig-cmd="justifyCenter" title="Align center" aria-label="Align center">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="10" x2="6" y2="10"/><line x1="21" y1="6" x2="3" y2="6"/><line x1="21" y1="14" x2="3" y2="14"/><line x1="18" y1="18" x2="6" y2="18"/></svg>
                                </button>
                                <button type="button" data-sig-cmd="justifyRight" title="Align right" aria-label="Align right">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="21" y1="10" x2="7" y2="10"/><line x1="21" y1="6" x2="3" y2="6"/><line x1="21" y1="14" x2="3" y2="14"/><line x1="21" y1="18" x2="7" y2="18"/></svg>
                                </button>
                                <button type="button" data-sig-cmd="justifyFull" title="Justify" aria-label="Justify">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="21" y1="10" x2="3" y2="10"/><line x1="21" y1="6" x2="3" y2="6"/><line x1="21" y1="14" x2="3" y2="14"/><line x1="21" y1="18" x2="3" y2="18"/></svg>
                                </button>
                            </div>
                            <div class="wm-editor-group">
                                <button type="button" data-sig-cmd="createLink" title="Insert or edit link" aria-label="Insert or edit link">🔗 Link</button>
                                <button type="button" data-sig-cmd="insertImage" title="Insert image from URL" aria-label="Insert image from URL">🖼️ URL</button>
                                <button type="button" data-sig-cmd="insertImageUpload" title="Insert image from device (max 2 MB)" aria-label="Insert image from device">🖼️ File</button>
                                <button type="button" data-sig-cmd="insertHorizontalRule" title="Insert divider line" aria-label="Insert divider line">―</button>
                                <button type="button" data-sig-cmd="formatBlock" data-value="blockquote" title="Quote block" aria-label="Quote block">❝</button>
                                <button type="button" data-sig-cmd="removeFormat" title="Clear formatting" aria-label="Clear formatting">✕</button>
                            </div>
                            <div class="wm-editor-group" style="margin-left:auto;margin-right:0">
                                <button type="button" id="sig-toggle-source" title="Toggle HTML source">&lt;/&gt; HTML</button>
                            </div>
                        </div>

                        <div id="sig-editor-notice" style="display:none;padding:.45rem .75rem;font-size:.8rem;color:var(--wm-danger);background:color-mix(in srgb,var(--wm-danger) 8%,var(--wm-surface));border-bottom:1px solid var(--wm-border)"></div>
                        <div id="sig-editor" contenteditable="true" class="wm-sig-editor-area"></div>
                        <textarea id="sig-source" class="wm-sig-source-area" spellcheck="false" style="display:none"></textarea>
                    </div>

                    <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin-top:.75rem;flex-wrap:wrap">
                        <span style="font-size:.76rem;color:var(--wm-text-muted)">Click an inserted image to resize it (drag corners) or press Delete to remove it. Inline images max 2 MB (PNG, JPEG, GIF, WebP).</span>
                        <button type="submit" class="btn btn-primary btn-sm">Save Signature</button>
                    </div>
                </form>
            </div>
        </div>

        <script nonce="<?= $cspNonce ?>">
        (function() {
            var toolbar    = document.getElementById('sig-toolbar');
            var editor     = document.getElementById('sig-editor');
            var source     = document.getElementById('sig-source');
            var toggle     = document.getElementById('sig-toggle-source');
            var imageInput = document.getElementById('sig-image-input');
            var noticeEl   = document.getElementById('sig-editor-notice');
            if (!toolbar || !editor || !source) return;

            var inlineLimit = 2 * 1024 * 1024;
            var defaultColor = '';
            editor.innerHTML = <?= json_encode($activeSignature) ?> || '<p><br></p>';
            defaultColor = getComputedStyle(editor).color;
            try { document.execCommand('enableObjectResizing', false, false); } catch (e) {}

            function showEditorNotice(msg) {
                if (!noticeEl) return;
                if (!msg) {
                    noticeEl.style.display = 'none';
                    noticeEl.textContent = '';
                    return;
                }
                noticeEl.textContent = msg;
                noticeEl.style.display = 'block';
                clearTimeout(showEditorNotice._t);
                showEditorNotice._t = setTimeout(function() {
                    noticeEl.style.display = 'none';
                }, 5000);
            }

            function isSafeUrl(url) {
                var trimmed = String(url || '').trim();
                if (!trimmed) return false;
                if (/^(https?:|mailto:|tel:)/i.test(trimmed)) return true;
                return !/^[a-z][a-z0-9+.-]*:/i.test(trimmed);
            }

            // ── Image resize overlay (matching Compose) ──────────────────────────
            var MIN_IMG_SIZE = 24;
            var resizeDirs = {
                n: {x: 0, y: -1}, s: {x: 0, y: 1}, e: {x: 1, y: 0}, w: {x: -1, y: 0},
                nw: {x: -1, y: -1}, ne: {x: 1, y: -1}, sw: {x: -1, y: 1}, se: {x: 1, y: 1}
            };
            var imgOverlay = document.createElement('div');
            imgOverlay.style.cssText = 'position:absolute;display:none;border:2px solid var(--wm-primary,#2563a8);pointer-events:none;z-index:9998;box-sizing:border-box;';
            Object.keys(resizeDirs).forEach(function(dir) {
                var h = document.createElement('div');
                h.dataset.dir = dir;
                var pos = 'position:absolute;width:10px;height:10px;background:#fff;border:1.5px solid var(--wm-primary,#2563a8);border-radius:2px;pointer-events:auto;box-sizing:border-box;';
                var top = dir.indexOf('n') !== -1 ? '-5px' : (dir.indexOf('s') !== -1 ? 'calc(100% - 5px)' : 'calc(50% - 5px)');
                var left = dir.indexOf('w') !== -1 ? '-5px' : (dir.indexOf('e') !== -1 ? 'calc(100% - 5px)' : 'calc(50% - 5px)');
                var cursor = (dir === 'nw' || dir === 'se') ? 'nwse-resize' : ((dir === 'ne' || dir === 'sw') ? 'nesw-resize' : ((dir === 'n' || dir === 's') ? 'ns-resize' : 'ew-resize'));
                h.style.cssText = pos + 'top:' + top + ';left:' + left + ';cursor:' + cursor + ';';
                imgOverlay.appendChild(h);
            });
            document.body.appendChild(imgOverlay);

            var dragState = null;
            function hideOverlay() {
                imgOverlay.style.display = 'none';
                imgOverlay._target = null;
                dragState = null;
            }
            function showOverlay(target) {
                if (!target) return;
                var rect = target.getBoundingClientRect();
                imgOverlay._target = target;
                imgOverlay.style.display = 'block';
                imgOverlay.style.width = rect.width + 'px';
                imgOverlay.style.height = rect.height + 'px';
                imgOverlay.style.left = (window.scrollX + rect.left) + 'px';
                imgOverlay.style.top = (window.scrollY + rect.top) + 'px';
            }
            function getEventCoords(e) {
                if (e.touches && e.touches.length) return {x: e.touches[0].clientX, y: e.touches[0].clientY};
                if (e.changedTouches && e.changedTouches.length) return {x: e.changedTouches[0].clientX, y: e.changedTouches[0].clientY};
                return {x: e.clientX, y: e.clientY};
            }
            function onMove(e) {
                if (!dragState) return;
                e.preventDefault();
                var coords = getEventCoords(e);
                var dx = coords.x - dragState.startX;
                var dy = coords.y - dragState.startY;
                var dir = dragState.dir;
                var newW = Math.max(MIN_IMG_SIZE, dragState.startW + dx * (dir.x || 0));
                var newH = Math.max(MIN_IMG_SIZE, dragState.startH + dy * (dir.y || 0));
                dragState.target.style.width = Math.round(newW) + 'px';
                dragState.target.style.height = Math.round(newH) + 'px';
                showOverlay(dragState.target);
            }
            function onUp() {
                dragState = null;
                document.removeEventListener('mousemove', onMove);
                document.removeEventListener('mouseup', onUp);
                document.removeEventListener('touchmove', onMove);
                document.removeEventListener('touchend', onUp);
            }
            function startDrag(e, dir) {
                var target = imgOverlay._target;
                if (!target) return;
                e.preventDefault();
                var coords = getEventCoords(e);
                dragState = {
                    target: target,
                    startX: coords.x,
                    startY: coords.y,
                    startW: target.getBoundingClientRect().width,
                    startH: target.getBoundingClientRect().height,
                    dir: dir
                };
                document.addEventListener('mousemove', onMove);
                document.addEventListener('mouseup', onUp);
                document.addEventListener('touchmove', onMove, {passive: false});
                document.addEventListener('touchend', onUp);
            }
            imgOverlay.addEventListener('mousedown', function(e) {
                var dir = resizeDirs[e.target.dataset.dir];
                if (dir) startDrag(e, dir);
            });
            imgOverlay.addEventListener('touchstart', function(e) {
                var dir = resizeDirs[e.target.dataset.dir];
                if (dir) startDrag(e, dir);
            }, {passive: false});
            window.addEventListener('scroll', function() {
                if (imgOverlay._target) showOverlay(imgOverlay._target);
            }, true);

            // ── Link popover ─────────────────────────────────────────────────────
            var linkPopover = document.createElement('div');
            linkPopover.style.cssText = 'position:fixed;z-index:9999;display:none;align-items:center;gap:.4rem;' +
                'background:var(--wm-surface,#fff);border:1px solid var(--wm-border,#ccc);' +
                'border-radius:8px;padding:.35rem .55rem;box-shadow:0 4px 14px rgba(15,35,56,.18);' +
                'font-size:.82rem;max-width:320px;';
            document.body.appendChild(linkPopover);

            var currentAnchor = null;
            function removeLinkNode(a) {
                if (!a || !a.parentNode) return;
                var frag = document.createDocumentFragment();
                while (a.firstChild) frag.appendChild(a.firstChild);
                a.parentNode.replaceChild(frag, a);
            }
            function hideLinkPopover() {
                linkPopover.style.display = 'none';
                currentAnchor = null;
            }
            function showLinkPopover(anchor) {
                currentAnchor = anchor;
                var href = anchor.getAttribute('href') || '';
                var rect = anchor.getBoundingClientRect();
                linkPopover.innerHTML = '';

                var urlSpan = document.createElement('span');
                urlSpan.title = href;
                urlSpan.textContent = href;
                urlSpan.style.cssText = 'overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:150px;color:var(--wm-primary,#2563a8);';
                linkPopover.appendChild(urlSpan);

                var sep = document.createElement('span');
                sep.style.cssText = 'width:1px;height:14px;background:var(--wm-border,#ccc);flex-shrink:0;';
                linkPopover.appendChild(sep);

                var openA = document.createElement('a');
                openA.href = isSafeUrl(href) ? href : '#';
                openA.target = '_blank';
                openA.rel = 'noopener noreferrer';
                openA.title = 'Open in new tab';
                openA.style.cssText = 'display:flex;align-items:center;color:inherit;';
                openA.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>';
                linkPopover.appendChild(openA);

                var editBtn = document.createElement('button');
                editBtn.type = 'button';
                editBtn.title = 'Edit link';
                editBtn.style.cssText = 'border:none;background:none;cursor:pointer;padding:0;display:flex;align-items:center;color:inherit;';
                editBtn.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>';
                editBtn.addEventListener('mousedown', function(e) { e.preventDefault(); });
                editBtn.addEventListener('click', function() {
                    var a = currentAnchor;
                    hideLinkPopover();
                    var newUrl = prompt('Edit URL', a.getAttribute('href') || '');
                    if (newUrl === null) return;
                    newUrl = newUrl.trim();
                    if (newUrl === '') {
                        removeLinkNode(a);
                    } else if (isSafeUrl(newUrl)) {
                        a.href = newUrl;
                    } else {
                        showEditorNotice('Only http, https, mailto, and tel links are allowed.');
                    }
                    editor.focus();
                });
                linkPopover.appendChild(editBtn);

                var removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.title = 'Remove link';
                removeBtn.style.cssText = 'border:none;background:none;cursor:pointer;padding:0;display:flex;align-items:center;color:inherit;';
                removeBtn.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';
                removeBtn.addEventListener('mousedown', function(e) { e.preventDefault(); });
                removeBtn.addEventListener('click', function() {
                    var a = currentAnchor;
                    hideLinkPopover();
                    removeLinkNode(a);
                    editor.focus();
                });
                linkPopover.appendChild(removeBtn);

                linkPopover.style.display = 'flex';
                var left = Math.max(4, Math.min(rect.left, window.innerWidth - 324));
                var top = rect.bottom + 5;
                if (top + 44 > window.innerHeight) top = rect.top - 49;
                linkPopover.style.left = left + 'px';
                linkPopover.style.top = top + 'px';
            }

            editor.addEventListener('click', function(e) {
                if (e.target && e.target.tagName === 'IMG') {
                    hideLinkPopover();
                    showOverlay(e.target);
                    return;
                }
                hideOverlay();
                var node = e.target;
                while (node && node !== editor) {
                    if (node.tagName === 'A') {
                        e.preventDefault();
                        if (linkPopover.style.display !== 'none' && currentAnchor === node) {
                            hideLinkPopover();
                        } else {
                            showLinkPopover(node);
                        }
                        return;
                    }
                    node = node.parentNode;
                }
                hideLinkPopover();
            });

            document.addEventListener('mousedown', function(e) {
                if (linkPopover.style.display !== 'none' &&
                    !linkPopover.contains(e.target) &&
                    !editor.contains(e.target)) {
                    hideLinkPopover();
                }
                if (imgOverlay._target &&
                    !imgOverlay.contains(e.target) &&
                    e.target !== imgOverlay._target &&
                    !toolbar.contains(e.target)) {
                    hideOverlay();
                }
            }, true);

            document.addEventListener('keydown', function(e) {
                if ((e.key === 'Delete' || e.key === 'Backspace') && imgOverlay._target) {
                    var target = imgOverlay._target;
                    hideOverlay();
                    if (target.parentNode) target.parentNode.removeChild(target);
                    editor.focus();
                    e.preventDefault();
                }
            });

            // ── Toolbar commands (Compose parity) ────────────────────────────────
            toolbar.querySelectorAll('button[data-sig-cmd]').forEach(function(btn) {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    hideLinkPopover();
                    showEditorNotice('');
                    var cmd = btn.dataset.sigCmd;
                    var val = btn.dataset.value || null;

                    if (cmd === 'createLink') {
                        var overlayTarget = imgOverlay._target;
                        var existingAnchor = null;
                        var existingUrl = '';
                        if (overlayTarget) {
                            var parentNode = overlayTarget.parentNode;
                            if (parentNode && parentNode.tagName === 'A') {
                                existingUrl = parentNode.getAttribute('href') || '';
                            }
                        } else {
                            var sel = window.getSelection();
                            if (sel && sel.rangeCount > 0) {
                                var container = sel.getRangeAt(0).commonAncestorContainer;
                                var node = container.nodeType === 3 ? container.parentNode : container;
                                while (node && node !== editor) {
                                    if (node.tagName === 'A') {
                                        existingAnchor = node;
                                        existingUrl = node.getAttribute('href') || '';
                                        break;
                                    }
                                    node = node.parentNode;
                                }
                            }
                        }
                        val = prompt('Enter URL (https://, mailto:, tel:)', existingUrl);
                        if (val === null) return;
                        val = val.trim();
                        if (val !== '' && !isSafeUrl(val)) {
                            showEditorNotice('Only http, https, mailto, and tel links are allowed.');
                            return;
                        }
                        if (overlayTarget) {
                            var existing = overlayTarget.parentNode;
                            if (val === '') {
                                if (existing && existing.tagName === 'A') {
                                    existing.parentNode.insertBefore(overlayTarget, existing);
                                    existing.parentNode.removeChild(existing);
                                }
                            } else if (existing && existing.tagName === 'A') {
                                existing.href = val;
                            } else {
                                var a = document.createElement('a');
                                a.href = val;
                                overlayTarget.parentNode.insertBefore(a, overlayTarget);
                                a.appendChild(overlayTarget);
                            }
                            editor.focus();
                            return;
                        }
                        if (existingAnchor) {
                            if (val === '') { removeLinkNode(existingAnchor); } else { existingAnchor.href = val; }
                            editor.focus();
                            return;
                        }
                        if (val === '') {
                            document.execCommand('unlink', false, null);
                            editor.focus();
                            return;
                        }
                    }

                    if (cmd === 'insertImage') {
                        val = prompt('Image URL (https://)');
                        if (!val) return;
                        val = val.trim();
                        if (!/^https?:\/\//i.test(val)) {
                            showEditorNotice('Please enter a valid http:// or https:// image URL.');
                            return;
                        }
                    }

                    if (cmd === 'insertImageUpload' && imageInput) {
                        imageInput.click();
                        return;
                    }

                    if (cmd === 'clearColor') {
                        var currentDefault = getComputedStyle(editor).color || defaultColor;
                        document.execCommand('foreColor', false, currentDefault);
                        document.execCommand('hiliteColor', false, 'transparent');
                        editor.focus();
                        return;
                    }

                    document.execCommand(cmd, false, val);
                    editor.focus();
                });
            });

            toolbar.querySelectorAll('input[data-sig-cmd], select[data-sig-cmd]').forEach(function(el) {
                el.addEventListener('change', function() {
                    var cmd = el.dataset.sigCmd;
                    if (!el.value && cmd === 'fontName') {
                        document.execCommand('removeFormat', false, null);
                    } else if (el.value) {
                        document.execCommand(cmd, false, el.value);
                    }
                    editor.focus();
                });
            });

            document.getElementById('sig-apply-color')?.addEventListener('click', function(e) {
                e.preventDefault();
                var picker = document.getElementById('sig-color-picker');
                if (picker) {
                    document.execCommand('foreColor', false, picker.value);
                    editor.focus();
                }
            });

            document.getElementById('sig-apply-highlight')?.addEventListener('click', function(e) {
                e.preventDefault();
                var picker = document.getElementById('sig-highlight-picker');
                if (picker) {
                    document.execCommand('hiliteColor', false, picker.value);
                    editor.focus();
                }
            });

            if (imageInput) {
                imageInput.addEventListener('change', function() {
                    var file = imageInput.files && imageInput.files[0];
                    if (!file) return;
                    if (!/^image\/(png|jpeg|gif|webp)$/i.test(file.type)) {
                        showEditorNotice('Only PNG, JPEG, GIF, and WebP images are supported.');
                        imageInput.value = '';
                        return;
                    }
                    if (file.size > inlineLimit) {
                        showEditorNotice('Inline signature images are limited to 2 MB.');
                        imageInput.value = '';
                        return;
                    }
                    var reader = new FileReader();
                    reader.onload = function(ev) {
                        var dataUrl = ev.target && ev.target.result;
                        if (dataUrl) {
                            document.execCommand('insertImage', false, dataUrl);
                            editor.focus();
                        }
                    };
                    reader.readAsDataURL(file);
                    imageInput.value = '';
                });
            }

            function syncSourceFromEditor() {
                source.value = editor.innerHTML;
            }
            function syncEditorFromSource() {
                editor.innerHTML = source.value || '<p><br></p>';
            }

            toggle?.addEventListener('click', function() {
                hideOverlay();
                hideLinkPopover();
                if (source.style.display === 'none') {
                    syncSourceFromEditor();
                    source.style.display = 'block';
                    editor.style.display = 'none';
                    toggle.textContent = 'Visual';
                    toggle.title = 'Switch to visual editor';
                } else {
                    syncEditorFromSource();
                    source.style.display = 'none';
                    editor.style.display = 'block';
                    toggle.textContent = '</> HTML';
                    toggle.title = 'Toggle HTML source';
                    editor.focus();
                }
            });

            document.getElementById('sig-form').addEventListener('submit', function() {
                hideOverlay();
                hideLinkPopover();
                if (source.style.display !== 'none') {
                    syncEditorFromSource();
                }
                document.getElementById('sig-hidden').value = editor.innerHTML;
            });
        })();
        </script>

        <!-- ── Security ── -->
        <?php elseif ($tab === 'security'): ?>
        <h2 style="margin-top:0;font-size:1.1rem">Security & Two-Factor Authentication</h2>

        <?php if (!Config::get('2fa_enabled', true)): ?>
        <div class="alert alert-danger" style="display:flex;align-items:center;gap:.75rem">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            <div>
                <strong>2FA is globally disabled.</strong>
                <p style="margin:.25rem 0 0;font-size:.82rem">The administrator has disabled Two-Factor Authentication in the configuration file. Individual settings are currently ignored.</p>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($totpSecret)): ?>
        <!-- Enroll 2FA -->
        <?php
        $qrPayload = (string)($qrUrl ?? '');
        ?>

        <div class="wm-card" style="margin-bottom:1.5rem">
            <div class="wm-card-header">Scan QR code with your authenticator app</div>
            <div class="wm-card-body">
                <div class="wm-qr-box">
                    <div id="qrcode-canvas"></div>
                    <script nonce="<?= $cspNonce ?>" src="assets/js/qrcode.min.js"></script>
                    <script nonce="<?= $cspNonce ?>">
                    (function () {
                        var target = document.getElementById('qrcode-canvas');
                        var payload = <?= json_encode($qrPayload) ?>;
                        if (!target) {
                            return;
                        }
                        if (!payload) {
                            target.textContent = 'QR code could not be rendered. Use the manual code below.';
                            return;
                        }
                        if (typeof QRCode !== 'undefined') {
                            try {
                                new QRCode(target, { text: payload, width: 200, height: 200 });
                                return;
                            } catch (e) {
                                target.textContent = 'QR code could not be rendered. Use the manual code below.';
                                return;
                            }
                        }
                        target.textContent = 'QR code library failed to load. Use the manual code below.';
                    })();
                    </script>
                    <p style="font-size:.78rem;color:var(--wm-text-muted);margin:0">
                        Or enter manually: <code><?= htmlspecialchars($totpSecret) ?></code>
                    </p>
                </div>

                <h4 style="font-size:.9rem;margin:1.25rem 0 .5rem">Recovery Codes</h4>
                <p style="font-size:.82rem;color:var(--wm-text-muted)">
                    Store these in a safe place. Each can only be used once.
                </p>
                <div class="recovery-codes" id="recovery-codes-list">
                    <?php foreach ($recoveryCodes as $code): ?>
                    <div class="recovery-code"><?= htmlspecialchars($code) ?></div>
                    <?php endforeach; ?>
                </div>
                <button class="btn btn-outline btn-sm" data-copy="#recovery-codes-list">Copy codes</button>

                <form method="post" action="?action=settings_save&tab=enable_2fa" style="margin-top:1.25rem">
                    <?= csrfInput() ?>
                    <div class="alert alert-warning" style="margin-bottom:.5rem">
                        Save your recovery codes somewhere safe before continuing. You will not see them again.
                    </div>
                    <div class="alert alert-warning" style="margin-bottom:1rem;display:flex;align-items:flex-start;gap:.5rem;font-size:.82rem">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="margin-top:.1rem;flex-shrink:0"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        <span>After enabling 2FA, you will be logged out immediately and must sign in again. This is a required security measure.</span>
                    </div>
                    <div class="form-group">
                        <label for="verify_code">Enter the 6-digit code from your app to confirm</label>
                        <input type="text" id="verify_code" name="verify_code" class="form-control"
                               inputmode="numeric" maxlength="6" placeholder="000000"
                               style="max-width:160px;text-align:center;letter-spacing:.2em;font-size:1.2rem">
                    </div>
                    <button class="btn btn-primary btn-sm">Enable 2FA</button>
                </form>
            </div>
        </div>

        <?php elseif ((int)($user['totp_enabled'] ?? 0) === 1): ?>
        <!-- 2FA is ON -->
        <div class="wm-card" style="margin-bottom:1.5rem">
            <div class="wm-card-header" style="color:var(--wm-success)">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                Two-Factor Authentication is enabled
            </div>
            <div class="wm-card-body">
                <p style="font-size:.875rem">
                    Your account is protected with TOTP two-factor authentication.
                </p>
                <form method="post" action="?action=settings_save&tab=disable_2fa" id="disable-2fa-form">
                    <?= csrfInput() ?>
                    <button class="btn btn-danger btn-sm">Disable 2FA</button>
                    <button type="button" class="btn btn-outline btn-sm" id="view-recovery-codes-btn" style="margin-left:.5rem">View Recovery Codes</button>
                </form>
            </div>
        </div>

        <!-- View Recovery Codes Modal -->
        <div id="recovery-codes-modal" style="display:none;position:fixed;inset:0;z-index:1000;background:rgba(0,0,0,.5);align-items:center;justify-content:center">
            <div style="background:var(--wm-surface);border:1px solid var(--wm-border);border-radius:10px;box-shadow:var(--wm-shadow);width:min(400px,96vw);display:flex;flex-direction:column">
                <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1rem;border-bottom:1px solid var(--wm-border)">
                    <span style="font-weight:600;font-size:.95rem">Recovery Codes</span>
                    <button id="recovery-codes-modal-close" class="btn btn-ghost btn-icon" title="Close">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                </div>
                <div style="padding:1rem">
                    <div id="password-verify-step">
                        <p style="font-size:.82rem;margin-bottom:1rem">Please enter your account password to view your recovery codes.</p>
                        <div class="form-group">
                            <input type="password" id="verify-password-input" class="form-control" placeholder="Password">
                        </div>
                        <button id="verify-password-btn" class="btn btn-primary btn-sm w-full">Verify Password</button>
                    </div>
                    <div id="codes-display-step" style="display:none">
                        <p style="font-size:.82rem;margin-bottom:1rem">Store these in a safe place. Each can only be used once.</p>
                        <div class="recovery-codes" id="settings-recovery-codes-list" style="margin-bottom:1rem"></div>
                        <button class="btn btn-outline btn-sm w-full" data-copy="#settings-recovery-codes-list">Copy codes</button>
                    </div>
                </div>
            </div>
        </div>

        <script nonce="<?= $cspNonce ?>">
        (function() {
            var btn = document.getElementById('view-recovery-codes-btn');
            var modal = document.getElementById('recovery-codes-modal');
            var close = document.getElementById('recovery-codes-modal-close');
            var verifyStep = document.getElementById('password-verify-step');
            var displayStep = document.getElementById('codes-display-step');
            var passwordInput = document.getElementById('verify-password-input');
            var verifyBtn = document.getElementById('verify-password-btn');
            var codesList = document.getElementById('settings-recovery-codes-list');

            if (btn && modal) {
                btn.addEventListener('click', function() {
                    modal.style.display = 'flex';
                    verifyStep.style.display = 'block';
                    displayStep.style.display = 'none';
                    passwordInput.value = '';
                });
                close.addEventListener('click', function() { modal.style.display = 'none'; });
                modal.addEventListener('click', function(e) { if (e.target === modal) modal.style.display = 'none'; });

                verifyBtn.addEventListener('click', function() {
                    var pass = passwordInput.value;
                    if (!pass) return;
                    verifyBtn.disabled = true;
                    verifyBtn.textContent = 'Verifying…';

                    apiPost('?action=view_recovery_codes', { password: pass })
                    .then(function(res) {
                        verifyBtn.disabled = false;
                        verifyBtn.textContent = 'Verify Password';
                        if (res.ok) {
                            verifyStep.style.display = 'none';
                            displayStep.style.display = 'block';
                            codesList.innerHTML = '';
                            res.codes.forEach(function(code) {
                                var div = document.createElement('div');
                                div.className = 'recovery-code';
                                div.textContent = code;
                                codesList.appendChild(div);
                            });
                        } else {
                            alert(res.error || 'Verification failed.');
                        }
                    })
                    .catch(function() {
                        verifyBtn.disabled = false;
                        verifyBtn.textContent = 'Verify Password';
                        alert('An error occurred.');
                    });
                });
            }
        })();
        </script>

        <?php else: ?>
        <!-- 2FA is OFF -->
        <div class="wm-card">
            <div class="wm-card-header">Enable Two-Factor Authentication</div>
            <div class="wm-card-body">
                <p style="font-size:.875rem;margin-top:0">
                    Protect your account with a time-based one-time password (TOTP) authenticator app
                    such as Google Authenticator, Authy, or Bitwarden.
                </p>
                <form method="post" action="?action=settings&tab=security">
                    <?= csrfInput() ?>
                    <input type="hidden" name="start_2fa" value="1">
                    <button class="btn btn-primary btn-sm">Set up 2FA →</button>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <div class="wm-card" style="margin-bottom:1.5rem">
            <div class="wm-card-header">General Settings</div>
            <div class="wm-card-body">
                <form method="post" action="?action=settings_save&tab=security">
                    <?= csrfInput() ?>
                    <div class="form-group">
                        <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer">
                            <input type="checkbox" name="allow_from_change" value="1" <?= (int)($user['allow_from_change'] ?? 0) === 1 ? 'checked' : '' ?>>
                            Allow choosing "From" account in composer
                        </label>
                        <p class="form-hint">If enabled, you can select which connected account to send from when composing a new message.</p>
                    </div>
                    <button class="btn btn-primary btn-sm">Save settings</button>
                </form>
            </div>
        </div>

        <!-- Active Sessions -->
        <div class="wm-card">
            <div class="wm-card-header">Active Sessions</div>
            <div class="wm-card-body" style="padding:0">
                <div style="padding:1rem 1.25rem;border-bottom:1px solid var(--wm-border)">
                    <p style="font-size:.82rem;color:var(--wm-text-muted);margin:0">
                        Active login sessions remain permanently valid and listed here until their expiration date (up to 6 or 12 months) or until you explicitly revoke them.
                    </p>
                </div>
                <?php foreach ($sessions as $s): ?>
                <?php 
                    $cookieToken     = (string) ($_COOKIE['wm_session'] ?? '');
                    $cookieTokenHash = $cookieToken !== '' ? hash('sha256', $cookieToken) : '';
                    $isCurrent       = $cookieTokenHash !== '' && hash_equals((string) ($s['token'] ?? ''), $cookieTokenHash);
                    $ip = Config::decrypt($s['ip_address']);
                    $ua = $s['user_agent'];
                ?>
                <?php 
                    $remMonths = (int) ($s['remember_me'] ?? 0);
                    $expiresAt = (int) ($s['expires_at'] ?? 0);
                    $diffSec = $expiresAt - time();
                    $daysLeft = max(0, (int) ceil($diffSec / 86400));
                    $hoursLeft = max(0, (int) ceil($diffSec / 3600));
                    $expiryText = ($daysLeft > 1) ? "{$daysLeft} days left" : "{$hoursLeft} hours left";
                    $durationLabel = ($remMonths === 12) ? '12 Months' : (($remMonths === 6 || $remMonths === 1) ? '6 Months' : '24 Hours');
                    $durationBadgeClass = ($remMonths === 12) ? 'badge-info' : (($remMonths === 6 || $remMonths === 1) ? 'badge-primary' : 'badge-neutral');
                ?>
                <div style="display:flex;align-items:center;justify-content:space-between;padding:.85rem 1.25rem;border-bottom:1px solid var(--wm-border);gap:1rem">
                    <div style="flex:1;min-width:0">
                        <div style="font-size:.85rem;font-weight:600;display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
                            <span><?= htmlspecialchars($ip) ?></span>
                            <?php if ($isCurrent): ?>
                            <span class="badge badge-success" style="font-size:.65rem;padding:.15rem .45rem">Current Session</span>
                            <?php endif; ?>
                            <span class="badge <?= $durationBadgeClass ?>" style="font-size:.65rem;padding:.15rem .45rem"><?= $durationLabel ?> (<?= $expiryText ?>)</span>
                        </div>
                        <div style="font-size:.72rem;color:var(--wm-text-muted);margin-top:.25rem;display:flex;gap:.75rem;flex-wrap:wrap">
                            <span>Started: <?= date('M j, Y H:i', (int)$s['created_at']) ?></span>
                            <span>Last active: <?= date('M j, Y H:i', (int)$s['last_seen']) ?></span>
                            <span>Expires: <?= date('M j, Y', $expiresAt) ?></span>
                        </div>
                        <div style="font-size:.7rem;color:var(--wm-text-muted);margin-top:.15rem;max-width:550px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= htmlspecialchars($ua) ?>">
                            💻 <?= htmlspecialchars($ua) ?>
                        </div>
                    </div>
                    <div style="margin-left:1rem">
                        <form method="post" action="?action=settings_save&tab=revoke_session" class="revoke-session-form" data-confirm-msg="<?= $isCurrent ? 'Revoke your current session and sign out?' : 'Revoke this session?' ?>">
                            <?= csrfInput() ?>
                            <input type="hidden" name="token" value="<?= htmlspecialchars($s['token']) ?>">
                            <button class="btn btn-outline btn-xs text-danger" style="display:inline-flex;align-items:center;gap:.25rem" title="<?= $isCurrent ? 'Logout and delete session' : 'Revoke and delete session' ?>">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg>
                                <?= $isCurrent ? 'Logout' : 'Revoke' ?>
                            </button>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
                <div style="padding:1rem 1.25rem">
                    <form method="post" action="?action=settings_save&tab=revoke_sessions" id="revoke-all-sessions-form">
                        <?= csrfInput() ?>
                        <button class="btn btn-danger btn-sm">Revoke all except current session</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ── Accounts ── -->
        <?php elseif ($tab === 'accounts'): ?>
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem">
            <h2 style="margin:0;font-size:1.1rem">Connected Accounts</h2>
            <div style="display:flex;gap:.5rem">
                <a href="?action=settings&tab=accounts&add=1" class="btn btn-primary btn-sm" target="_self">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Add account
                </a>
            </div>
        </div>

        <?php if (!empty($_GET['add'])): ?>
        <!-- Add account form -->
        <div class="wm-card" style="margin-bottom:1.5rem">
            <div class="wm-card-header">Add Email Account</div>
            <div class="wm-card-body">
                <div id="add-account-error" class="alert alert-danger" style="display:none;margin-bottom:1rem"></div>
                <form id="add-account-form" method="post" action="?action=settings_save&tab=add_account">
                    <?= csrfInput() ?>
                    <div class="form-group">
                        <label>Label</label>
                        <input type="text" name="label" class="form-control" placeholder="Work, Personal…" required>
                    </div>
                    <div class="form-group">
                        <label>Email address</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Sender name (From)</label>
                        <input type="text" name="sender_name" class="form-control" placeholder="Shown in recipients' inbox">
                    </div>
                    <div class="form-group">
                        <label>Username (IMAP/SMTP)</label>
                        <input type="text" name="username" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <fieldset style="border:1px solid var(--wm-border);border-radius:8px;padding:1rem;margin-bottom:1rem">
                        <legend style="font-size:.78rem;font-weight:600;color:var(--wm-text-muted);padding:0 .5rem">IMAP</legend>
                        <div style="display:grid;grid-template-columns:1fr 90px;gap:.5rem">
                            <div><label>Host</label><input type="text" name="imap_host" class="form-control" placeholder="mail.example.com" required></div>
                            <div><label>Port</label><input type="number" name="imap_port" class="form-control" value="993"></div>
                        </div>
                        <label style="margin-top:.5rem;display:flex;gap:1.5rem;flex-wrap:wrap;align-items:center">
                            <span><input type="checkbox" name="imap_ssl" value="1" checked> SSL/TLS</span>
                            <label title="Compatibility only: use when the server has an invalid or self-signed certificate." style="cursor:pointer;font-weight:normal;margin:0">
                                <input type="checkbox" name="allow_insecure_imap" value="1">
                                <span style="color:var(--wm-danger);font-size:.78rem">Allow insecure certificate</span>
                            </label>
                        </label>
                    </fieldset>
                    <fieldset style="border:1px solid var(--wm-border);border-radius:8px;padding:1rem;margin-bottom:1rem">
                        <legend style="font-size:.78rem;font-weight:600;color:var(--wm-text-muted);padding:0 .5rem">SMTP</legend>
                        <div style="display:grid;grid-template-columns:1fr 90px;gap:.5rem">
                            <div><label>Host</label><input type="text" name="smtp_host" class="form-control" placeholder="mail.example.com" required></div>
                            <div><label>Port</label><input type="number" name="smtp_port" class="form-control" data-smtp-port value="587"></div>
                        </div>
                        <div style="display:flex;gap:1.5rem;margin-top:.5rem;flex-wrap:wrap;align-items:center">
                            <label style="font-weight:normal"><input type="checkbox" name="smtp_ssl" value="1" data-smtp-ssl checked> SSL</label>
                            <label style="font-weight:normal"><input type="checkbox" name="smtp_starttls" value="1" data-smtp-starttls> STARTTLS</label>
                            <label title="Compatibility only: use when the server has an invalid or self-signed certificate." style="cursor:pointer;font-weight:normal;margin:0">
                                <input type="checkbox" name="allow_insecure_smtp" value="1">
                                <span style="color:var(--wm-danger);font-size:.78rem">Allow insecure certificate</span>
                            </label>
                        </div>
                    </fieldset>
                    <div style="display:flex;gap:.5rem;margin-top:1rem">
                        <button type="submit" class="btn btn-primary btn-sm">Add account</button>
                        <a href="?action=settings&tab=accounts" class="btn btn-outline btn-sm" target="_self">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <?php foreach ($accounts as $acc): ?>
        <?php $isEditing = isset($_GET['edit_account']) && (int)$_GET['edit_account'] === (int)$acc['id']; ?>
        <div class="wm-card" style="margin-bottom:1rem">
            <div class="wm-card-header" style="justify-content:space-between">
                <span>
                    <div class="wm-account-avatar" style="display:inline-flex;margin-right:.4rem">
                        <?= strtoupper(substr($acc['email'], 0, 1)) ?>
                    </div>
                    <?= htmlspecialchars($acc['label']) ?>
                    <?php if ($acc['is_primary']): ?>
                    <span title="Primary account" style="display:inline-flex;align-items:center;gap:.2rem;font-size:.75rem;color:var(--wm-primary)">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" stroke="none"><path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/></svg>
                        <?= htmlspecialchars($acc['email']) ?>
                    </span>
                    <?php endif; ?>
                    <?php
                    $vStatus = $acc['validation_status'] ?? 'pending';
                    $vColor = 'var(--wm-text-muted)';
                    $vLabel = 'Pending';
                    if ($vStatus === 'valid') { $vColor = 'var(--wm-success)'; $vLabel = 'Valid'; }
                    elseif ($vStatus === 'invalid') { $vColor = 'var(--wm-danger)'; $vLabel = 'Invalid'; }
                    elseif ($vStatus === 'checking') { $vColor = 'var(--wm-primary)'; $vLabel = 'Checking...'; }
                    ?>
                    <span class="account-validation-status" data-account-id="<?= (int)$acc['id'] ?>" 
                          style="font-size:.65rem;font-weight:700;color:<?= $vColor ?>;margin-left:.5rem;padding:.1rem .35rem;border-radius:4px;background:<?= $vColor ?>20;text-transform:uppercase">
                        <?= $vLabel ?>
                    </span>
                </span>
                <span style="display:flex;gap:.25rem">
                    <a href="?action=settings&tab=accounts<?= $isEditing ? '' : '&edit_account=' . (int)$acc['id'] ?>"
                       class="btn btn-ghost btn-sm" title="<?= $isEditing ? 'Close' : 'Edit' ?>" target="_self">
                        <?php if ($isEditing): ?>
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                        <?php else: ?>
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        <?php endif; ?>
                    </a>
                    <?php if (!$acc['is_primary']): ?>
                    <form method="post" action="?action=settings_save&tab=delete_account" class="delete-account-form">
                        <?= csrfInput() ?>
                        <input type="hidden" name="account_id" value="<?= (int)$acc['id'] ?>">
                        <button class="btn btn-ghost btn-sm text-danger" title="Remove">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/></svg>
                        </button>
                    </form>
                    <?php endif; ?>
                </span>
            </div>
            <div class="wm-card-body" style="padding:.75rem 1.25rem">
                <?php if ($isEditing): ?>
                <div id="edit-account-error-<?= (int)$acc['id'] ?>" class="alert alert-danger" style="display:none;margin-bottom:1rem"></div>
                <form id="edit-account-form-<?= (int)$acc['id'] ?>" method="post" action="?action=settings_save&tab=edit_account">
                    <?= csrfInput() ?>
                    <input type="hidden" name="account_id" value="<?= (int)$acc['id'] ?>">
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem">
                        <div class="form-group">
                            <label>Label</label>
                            <input type="text" name="label" class="form-control" value="<?= htmlspecialchars($acc['label']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Email address</label>
                            <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($acc['email']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Sender name (From)</label>
                            <input type="text" name="sender_name" class="form-control" value="<?= htmlspecialchars($acc['sender_name'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label>Username (IMAP/SMTP)</label>
                            <input type="text" name="username" class="form-control" value="<?= htmlspecialchars($acc['username'] ?? '') ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Password <small style="color:var(--wm-text-muted)">(leave blank to keep current)</small></label>
                            <input type="password" name="password" class="form-control" placeholder="••••••••">
                        </div>
                    </div>
                    <fieldset style="border:1px solid var(--wm-border);border-radius:8px;padding:1rem;margin-bottom:1rem">
                        <legend style="font-size:.78rem;font-weight:600;color:var(--wm-text-muted);padding:0 .5rem">IMAP</legend>
                        <div style="display:grid;grid-template-columns:1fr 90px;gap:.5rem">
                            <div><label>Host</label><input type="text" name="imap_host" class="form-control" value="<?= htmlspecialchars($acc['imap_host']) ?>" required></div>
                            <div><label>Port</label><input type="number" name="imap_port" class="form-control" value="<?= (int)$acc['imap_port'] ?>"></div>
                        </div>
                        <label style="margin-top:.5rem;display:flex;gap:1.5rem;flex-wrap:wrap;align-items:center">
                            <span><input type="checkbox" name="imap_ssl" value="1" <?= $acc['imap_ssl'] ? 'checked' : '' ?>> SSL/TLS</span>
                            <label title="Compatibility only: use when the server has an invalid or self-signed certificate." style="cursor:pointer;font-weight:normal;margin:0">
                                <input type="checkbox" name="allow_insecure_imap" value="1" <?= ($acc['allow_insecure_imap'] ?? 0) ? 'checked' : '' ?>>
                                <span style="color:var(--wm-danger);font-size:.78rem">Allow insecure certificate</span>
                            </label>
                        </label>
                    </fieldset>
                    <fieldset style="border:1px solid var(--wm-border);border-radius:8px;padding:1rem;margin-bottom:1rem">
                        <legend style="font-size:.78rem;font-weight:600;color:var(--wm-text-muted);padding:0 .5rem">SMTP</legend>
                        <div style="display:grid;grid-template-columns:1fr 90px;gap:.5rem">
                            <div><label>Host</label><input type="text" name="smtp_host" class="form-control" value="<?= htmlspecialchars($acc['smtp_host']) ?>" required></div>
                            <div><label>Port</label><input type="number" name="smtp_port" class="form-control" data-smtp-port value="<?= (int)$acc['smtp_port'] ?>"></div>
                        </div>
                        <div style="display:flex;gap:1.5rem;margin-top:.5rem;flex-wrap:wrap;align-items:center">
                            <label style="font-weight:normal"><input type="checkbox" name="smtp_ssl" value="1" data-smtp-ssl <?= $acc['smtp_ssl'] ? 'checked' : '' ?>> SSL</label>
                            <label style="font-weight:normal"><input type="checkbox" name="smtp_starttls" value="1" data-smtp-starttls <?= $acc['smtp_starttls'] ? 'checked' : '' ?>> STARTTLS</label>
                            <label title="Compatibility only: use when the server has an invalid or self-signed certificate." style="cursor:pointer;font-weight:normal;margin:0">
                                <input type="checkbox" name="allow_insecure_smtp" value="1" <?= ($acc['allow_insecure_smtp'] ?? 0) ? 'checked' : '' ?>>
                                <span style="color:var(--wm-danger);font-size:.78rem">Allow insecure certificate</span>
                            </label>
                        </div>
                    </fieldset>
                    <div style="display:flex;gap:.5rem;margin-top:1rem">
                        <button type="submit" class="btn btn-primary btn-sm">Save changes</button>
                        <a href="?action=settings&tab=accounts" class="btn btn-outline btn-sm" target="_self">Cancel</a>
                    </div>
                </form>
                <?php else: ?>
                <div style="font-size:.82rem;color:var(--wm-text-muted);display:flex;flex-wrap:wrap;gap:.25rem 1.5rem">
                    <span><?= htmlspecialchars($acc['email']) ?></span>
                    <?php if (!empty($acc['sender_name'])): ?>
                    <span>From name: <?= htmlspecialchars($acc['sender_name']) ?></span>
                    <?php endif; ?>
                    <span>IMAP: <?= htmlspecialchars($acc['imap_host']) ?>:<?= (int)$acc['imap_port'] ?></span>
                    <span>SMTP: <?= htmlspecialchars($acc['smtp_host']) ?>:<?= (int)$acc['smtp_port'] ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>

        <!-- ── Appearance ── -->
        <?php elseif ($tab === 'appearance'): ?>
        <h2 style="margin-top:0;font-size:1.1rem">Appearance</h2>

        <div class="wm-card">
            <div class="wm-card-header">Theme</div>
            <div class="wm-card-body">
                <p style="font-size:.875rem;color:var(--wm-text-muted);margin-top:0">
                    Choose how <?= htmlspecialchars($brandName) ?> looks. <strong>System</strong> automatically follows your
                    operating system's dark/light preference.
                </p>
                <form method="post" action="?action=settings_save&tab=appearance" id="theme-form">
                    <?= csrfInput() ?>
                    <div style="display:flex;gap:.75rem;flex-wrap:wrap">
                        <button type="submit" name="theme" value="system"
                                id="theme-system" class="wm-theme-card theme-btn">
                            <div class="wm-theme-preview" style="background:linear-gradient(135deg,#fff 50%,#0d1117 50%)"></div>
                            <span>System (auto)</span>
                        </button>
                        <button type="submit" name="theme" value="light"
                                id="theme-light" class="wm-theme-card theme-btn">
                            <div class="wm-theme-preview" style="background:#f0f4f8"></div>
                            <span>Light</span>
                        </button>
                        <button type="submit" name="theme" value="dark"
                                id="theme-dark" class="wm-theme-card theme-btn">
                            <div class="wm-theme-preview" style="background:#0d1117"></div>
                            <span>Dark</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ── System ── -->
        <?php elseif ($tab === 'system'): ?>
        <h2 style="margin-top:0;font-size:1.1rem;margin-bottom:1.5rem">System Information & Maintenance</h2>

        <div class="wm-card" style="margin-bottom:1.5rem">
            <div class="wm-card-header">Application Backup & Disaster Recovery</div>
            <div class="wm-card-body">
                <p style="font-size:.875rem;margin-top:0">
                    To perform a full backup of your WebyMail installation, you must preserve the following items:
                </p>
                <div style="background:var(--wm-surface-2);padding:.75rem;border-radius:8px;border:1px solid var(--wm-border);margin-bottom:.75rem">
                    <ul style="margin:0;padding-left:1.25rem;font-size:.82rem;line-height:1.6">
                        <li><strong>Configuration:</strong> <code>config/config.php</code> in the application root.</li>
                        <li><strong>Database:</strong> The SQLite file located at <code><?= htmlspecialchars(Config::resolveDbPath()) ?></code></li>
                        <li><strong>Encryption Key:</strong> The <code>app_secret.wm</code> file located in the same data directory.</li>
                        <li><strong>Setup:</strong> The <code>setup.php</code> file relocated in your data directory.</li>
                    </ul>
                </div>
                <div class="alert alert-info" style="font-size:.78rem;display:flex;align-items:flex-start;gap:.5rem">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="margin-top:.15rem;flex-shrink:0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                    <span>
                        For security, the database and secrets are stored <strong>outside</strong> the webroot by default. 
                        The exact path is defined by the <code>db_path</code> setting in your <code>config/config.php</code> file.
                    </span>
                </div>
                <p style="font-size:.82rem;color:var(--wm-text-muted);margin-top:1rem">
                    By keeping the database and secret file outside the web root directory, 
                    we ensure that sensitive data is not exposed if the server is misconfigured.
                </p>
                <div style="border-top:1px solid var(--wm-border);margin-top:1rem;padding-top:1rem">
                    <p style="font-size:.78rem;margin:0;color:var(--wm-text-muted)">
                        <strong>Legal Disclaimer:</strong> WebyMail is provided "as is." While we strive for security, you use this software at your own risk. Accepted during installation.
                    </p>
                </div>
            </div>
        </div>

        <div class="wm-card" style="margin-bottom:1.5rem">
            <div class="wm-card-header" style="justify-content:space-between">
                <span>System Health & Security</span>
                <div style="text-align:right">
                    <div style="font-size:.7rem;color:var(--wm-text-muted);font-weight:normal">
                        Last check: <?= ($lastAt = $_SESSION['system_check_cache']['at'] ?? null) ? date('Y-m-d H:i:s', (int)$lastAt) : 'Never' ?>
                    </div>
                    <a href="?action=settings&tab=system&recheck=1" class="btn btn-outline btn-xs" target="_self">Run check now</a>
                </div>
            </div>
            <div class="wm-card-body" style="padding:0">
        
        <?php 
        $sys = Config::checkSystem(); 
        $ignoreBanner = Config::get('ignore_security_banner', false);
        $ignoreUpdate = Config::get('ignore_update_banner', false);
        // Refresh version information together with the regular system check so
        // stale update or mismatch alerts clear as soon as the release state changes.
        $availableUpdateVersion = Config::getNewerVersion(true);
        ?>

        <?php
        $twoFaSystemEnabled = Config::get('2fa_enabled', true);
        $userHas2FA = (int)($user['totp_enabled'] ?? 0) === 1;
        $captchaEnabled = Config::get('captcha_enabled', true);
        $twoFaOk = $twoFaSystemEnabled && $userHas2FA;

        // Show "activation in progress" for 3 minutes after enabling; the flash message
        // advertises ~5 minutes as a conservative propagation estimate for the user.
        $captchaActivationTime = $_SESSION['captcha_activation_time'] ?? null;
        $captchaActivationPending = false;
        if ($captchaActivationTime !== null) {
            $elapsed = time() - $captchaActivationTime;
            if ($elapsed < 180) { // 3-minute "in progress" display window
                $captchaActivationPending = true;
            } else {
                unset($_SESSION['captcha_activation_time']);
            }
        }

        if ($twoFaOk && $captchaEnabled && !$captchaActivationPending) {
            $securityCardBorder = 'var(--wm-success)';
        } elseif ($captchaActivationPending) {
            $securityCardBorder = 'var(--wm-info)';
        } else {
            $securityCardBorder = 'var(--wm-warning)';
        }
        ?>
        <div class="wm-card" style="margin-bottom:1.5rem;border-left:4px solid <?= $securityCardBorder ?>">
            <div class="wm-card-header" style="color:<?= $securityCardBorder ?>">Security Status</div>
            <div class="wm-card-body">

                <?php if ($twoFaOk): ?>
                <div style="display:flex;align-items:center;gap:.5rem;color:var(--wm-success);font-weight:600;margin-bottom:.5rem">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                    Two-Factor Authentication is active
                </div>
                <p style="font-size:.85rem;margin:0 0 .75rem">
                    Your account is protected with an extra layer of security. This is excellent for your account protection.
                </p>
                <?php elseif (!$twoFaSystemEnabled): ?>
                <div style="display:flex;align-items:center;gap:.5rem;color:var(--wm-warning);font-weight:600;margin-bottom:.5rem">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    Two-Factor Authentication is globally disabled
                </div>
                <p style="font-size:.85rem;margin:0 0 .75rem">
                    2FA is disabled in the configuration file. Enable <code>2fa_enabled</code> in <code>config/config.php</code> to allow users to protect their accounts.
                </p>
                <?php else: ?>
                <div style="display:flex;align-items:center;gap:.5rem;color:var(--wm-warning);font-weight:600;margin-bottom:.5rem">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    Two-Factor Authentication is not enabled for your account
                </div>
                <p style="font-size:.85rem;margin:0 0 .5rem">
                    Enabling 2FA adds an extra layer of protection beyond just your password.
                </p>
                <a href="?action=settings&tab=security" class="btn btn-primary btn-xs" style="margin-bottom:.75rem" target="_self">Enable 2FA now</a>
                <?php endif; ?>

                <?php if ($captchaActivationPending): ?>
                <div style="display:flex;align-items:center;gap:.5rem;color:var(--wm-info);font-weight:600;margin-bottom:.5rem">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    CAPTCHA activation in progress
                </div>
                <p style="font-size:.85rem;margin:0">
                    CAPTCHA Proof-of-Work has been enabled and is propagating. Changes should be effective in about 5 minutes.
                </p>
                <?php elseif ($captchaEnabled): ?>
                <div style="display:flex;align-items:center;gap:.5rem;color:var(--wm-success);font-weight:600;margin-bottom:.5rem">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    Login Protected: CAPTCHA Proof-of-Work is active
                </div>
                <p style="font-size:.85rem;margin:0">
                    CAPTCHA Proof-of-Work is active and protecting your account from automated attacks.
                </p>
                <?php else: ?>
                <div style="display:flex;align-items:center;gap:.5rem;color:var(--wm-warning);font-weight:600;margin-bottom:.5rem">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    CAPTCHA Proof-of-Work is disabled
                </div>
                <p style="font-size:.85rem;margin:0 0 .5rem">
                    The login page is more vulnerable to automated brute-force attacks without CAPTCHA protection.
                </p>
                <form method="post" action="?action=settings_save&tab=enable_captcha" style="display:inline">
                    <?= csrfInput() ?>
                    <button type="submit" class="btn btn-outline btn-xs">Enable CAPTCHA now</button>
                </form>
                <?php endif; ?>

            </div>
        </div>

        <div class="wm-card" style="margin-bottom:1.5rem">
            <div class="wm-card-header">System Information</div>
            <div class="wm-card-body" style="padding:0">
                <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1.25rem;border-bottom:1px solid var(--wm-border)">
                    <span style="font-size:.85rem">Security Protocol</span>
                    <span style="font-size:.85rem;font-weight:600"><?= isRequestSecure() ? 'HTTPS ✅' : 'HTTP ⚠' ?></span>
                </div>
                <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1.25rem;border-bottom:1px solid var(--wm-border)">
                    <span style="font-size:.85rem">PHP Version</span>
                    <span style="font-size:.85rem;font-weight:600"><?= PHP_VERSION ?></span>
                </div>
                <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1.25rem;border-bottom:1px solid var(--wm-border)">
                    <span style="font-size:.85rem">WebyMail Version</span>
                    <span style="font-size:.85rem;font-weight:600;display:flex;align-items:center;gap:.4rem">
                        v<?= Config::VERSION ?>
                        <?php
                        $localAheadSys = Config::isLocalVersionAheadOfGitHub();
                        $latestSys = Config::getLatestGitHubVersion();
                        if ($localAheadSys === true):
                        ?>
                        <span class="wm-version-mismatch-badge" style="font-size:.68rem;color:var(--wm-warning);font-weight:700;border:1px solid rgba(var(--wm-warning-rgb),.35);border-radius:999px;padding:.1rem .45rem;display:inline-flex;align-items:center;gap:.2rem"
                              title="Installed version (v<?= htmlspecialchars(Config::VERSION) ?>) is newer than latest GitHub release (v<?= htmlspecialchars((string)$latestSys) ?>). Version mismatch warning.">
                            ⚠ version mismatch
                        </span>
                        <?php endif; ?>
                    </span>
                </div>
                <?php if ($localAheadSys === true): ?>
                <div class="wm-version-mismatch-badge" style="padding:.75rem 1.25rem;border-bottom:1px solid var(--wm-border);background:rgba(var(--wm-warning-rgb),.05)">
                    <p style="font-size:.78rem;color:var(--wm-warning);margin:0;display:flex;gap:.5rem;align-items:flex-start">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="margin-top:.1rem;flex-shrink:0"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        <span>
                            <strong>Note:</strong> You are currently using a version of WebyMail (v<?= htmlspecialchars(Config::VERSION) ?>) that is not indexed in the official GitHub repository releases (latest: v<?= htmlspecialchars((string)$latestSys) ?>). 
                            This is common if you are using a development/beta release, or if the update server is temporarily out of sync. 
                            The application remains fully functional, but ensure you only install versions from trusted sources.
                        </span>
                    </p>
                </div>
                <?php endif; ?>
                <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1.25rem;border-bottom:1px solid var(--wm-border)">
                    <span style="font-size:.85rem">Latest Releases</span>
                    <?php
                    $repoAvailSys = Config::isGitHubRepoAvailable();
                    if ($repoAvailSys === false):
                    ?>
                    <span style="font-size:.82rem;color:var(--wm-warning);display:flex;align-items:center;gap:.35rem" title="The public GitHub repository could not be reached. It may have been made private, deleted, or there is a network issue. This could indicate a security concern.">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        Repository unreachable
                    </span>
                    <?php else: ?>
                    <a href="<?= Config::UPDATE_URL ?>" target="_blank" style="font-size:.85rem;color:var(--wm-primary);text-decoration:none;display:flex;align-items:center;gap:.25rem">
                        GitHub Releases
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    </a>
                    <?php endif; ?>
                </div>
                <?php if ($availableUpdateVersion): ?>
                <div style="padding:.75rem 1.25rem;border-bottom:1px solid var(--wm-border);background:rgba(var(--wm-primary-rgb),.08)">
                    <div style="display:flex;align-items:flex-start;gap:.6rem;font-size:.82rem;color:var(--wm-primary)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;margin-top:.1rem"><path d="M12 5v14"/><path d="M19 12l-7 7-7-7"/><path d="M5 3h14"/></svg>
                        <div>
                            <strong>Update available.</strong>
                            Version v<?= htmlspecialchars($availableUpdateVersion) ?> is available on GitHub Releases.
                            <a href="<?= Config::UPDATE_URL ?>" target="_blank" style="color:inherit;font-weight:600">Open release page</a>.
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                <?php if ($repoAvailSys === false): ?>
                <div style="padding:.75rem 1.25rem;border-bottom:1px solid var(--wm-border);background:rgba(var(--wm-warning-rgb),.06)">
                    <div style="display:flex;align-items:flex-start;gap:.6rem;font-size:.82rem;color:var(--wm-warning)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;margin-top:.1rem"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        <div>
                            <strong>GitHub repository unreachable.</strong>
                            The public repository at <a href="<?= htmlspecialchars(Config::UPDATE_URL) ?>" target="_blank" style="color:inherit"><?= htmlspecialchars(Config::UPDATE_URL) ?></a> could not be found.
                            It may have been made private, renamed, or removed — or there may be a temporary network issue.
                            This could be a sign of a security concern. The version update check is unavailable until the repository is reachable again.
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1.25rem;border-bottom:1px solid var(--wm-border)">
                    <span style="font-size:.85rem">PHP Version</span>
                    <span style="font-size:.85rem;color:var(--wm-text-muted)"><?= PHP_VERSION ?></span>
                </div>
                <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1.25rem;border-bottom:1px solid var(--wm-border)">
                    <span style="font-size:.85rem">Server IP</span>
                    <span style="font-size:.85rem;color:var(--wm-text-muted)"><?= $_SERVER['SERVER_ADDR'] ?? 'Unknown' ?></span>
                </div>
                <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1.25rem;border-bottom:1px solid var(--wm-border)">
                    <span style="font-size:.85rem">Server Software</span>
                    <span style="font-size:.85rem;color:var(--wm-text-muted)"><?= htmlspecialchars($_SERVER['SERVER_SOFTWARE'] ?? 'Unknown') ?></span>
                </div>
            </div>
        </div>

        <div class="wm-card" style="margin-bottom:1.5rem">
            <div class="wm-card-header">PHP Extensions</div>
            <div class="wm-card-body" style="padding:0">
                <?php foreach ($sys['requirements'] as $ext => $ok): ?>
                <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1.25rem;border-bottom:1px solid var(--wm-border)">
                    <span style="font-family:var(--wm-font-mono);font-size:.85rem"><?= $ext ?></span>
                    <span style="font-size:.72rem;font-weight:700;color:<?= $ok ? 'var(--wm-success)' : 'var(--wm-danger)' ?>">
                        <?= $ok ? 'OK' : 'MISSING' ?>
                    </span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="wm-card">
            <div class="wm-card-header" style="justify-content:space-between">
                <span>File Permissions & Security</span>
                <form method="post" action="?action=fix_permissions">
                    <?= csrfInput() ?>
                    <button type="submit" class="btn btn-outline btn-xs" <?= ($sys['perms_ok'] ?? $sys['all_ok']) ? 'disabled style="cursor:not-allowed;opacity:0.6"' : '' ?>>Fix Permissions</button>
                </form>
            </div>
            <div class="wm-card-body" style="padding:0">
                <?php 
                $insecure = array_filter($sys['security'], fn($c) => !$c['ok']);
                $permInsecure = array_filter($insecure, fn($c) => ($c['type'] ?? '') !== 'db_webroot');
                if (empty($permInsecure)): ?>
                <div style="padding:1.25rem;text-align:center;color:var(--wm-success);font-size:.85rem">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-bottom:.5rem"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    <br>All files and folders have correct permissions.
                    <div style="margin-top:1rem">
                        <button type="button" class="btn btn-ghost btn-xs" id="show-perms-btn">View Checked Permissions</button>
                    </div>
                </div>
                <?php else: ?>
                    <?php foreach ($permInsecure as $check): ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1.25rem;border-bottom:1px solid var(--wm-border)">
                        <div>
                            <div style="font-family:var(--wm-font-mono);font-size:.85rem"><?= htmlspecialchars($check['path']) ?></div>
                            <?php if (isset($check['perms'])): ?>
                            <div style="font-size:.7rem;color:var(--wm-text-muted)">Perms: <?= $check['perms'] ?></div>
                            <?php endif; ?>
                        </div>
                        <span style="font-size:.72rem;font-weight:700;color:var(--wm-warning)">
                            INSECURE
                        </span>
                    </div>
                    <?php endforeach; ?>
                    <div style="padding:.75rem 1.25rem;text-align:center">
                        <button type="button" class="btn btn-ghost btn-xs" id="show-all-perms-btn">View All Checked Permissions</button>
                    </div>
                <?php endif; ?>

                <?php if (!empty($sys['db_in_webroot']) && !Config::get('ignore_db_webroot_warning', false)): ?>
                <div style="border-top:1px solid var(--wm-border);padding:.75rem 1.25rem">
                    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem;margin-bottom:.75rem">
                        <div>
                            <div style="display:flex;align-items:center;gap:.5rem">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="var(--wm-danger)" stroke-width="2.5"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                                <span style="font-family:var(--wm-font-mono);font-size:.85rem">Database (<?= htmlspecialchars(basename(Config::resolveDbPath())) ?>)</span>
                                <span style="font-size:.72rem;font-weight:700;color:var(--wm-danger)">INSECURE</span>
                            </div>
                            <div style="font-size:.78rem;color:var(--wm-text-muted);margin-top:.3rem">
                                Full path: <code style="font-size:.7rem"><?= htmlspecialchars(Config::resolveDbPath()) ?></code>
                            </div>
                            <div style="font-size:.78rem;color:var(--wm-text-muted);margin-top:.2rem">
                                The database is inside a web-accessible directory. On Nginx or misconfigured Apache servers the file could be downloaded directly, exposing encrypted passwords, TOTP secrets and session tokens.
                            </div>
                        </div>
                        <?php if ((int)($user['id'] ?? 0) === 1): ?>
                        <form method="post" action="?action=settings_save&tab=dismiss_db_warning" style="flex-shrink:0">
                            <?= csrfInput() ?>
                            <button type="submit" class="btn btn-ghost btn-xs" title="Dismiss this warning (the risk remains)">Dismiss</button>
                        </form>
                        <?php endif; ?>
                    </div>
                    <?php if ((int)($user['id'] ?? 0) === 1): ?>
                <form method="post" action="?action=move_database" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:flex-end" id="move-db-form">
                        <?= csrfInput() ?>
                        <div style="flex:1;min-width:220px">
                            <label for="db_target_path" style="font-size:.78rem;display:block;margin-bottom:.25rem">
                                Move to path <span style="color:var(--wm-text-muted)">(absolute, or relative to app root)</span>
                            </label>
                            <input type="text" id="db_target_path" name="db_target_path"
                                   class="form-control" style="font-family:var(--wm-font-mono);font-size:.78rem"
                                   value="<?= htmlspecialchars(Config::suggestSafeDbPath()) ?>"
                                   placeholder="<?= htmlspecialchars(Config::suggestSafeDbPath()) ?>">
                        </div>
                        <button type="submit" class="btn btn-danger btn-sm">
                            Move database
                        </button>
                    </form>
                    <?php else: ?>
                    <div style="font-size:.78rem;color:var(--wm-text-muted)">
                        Please contact the primary administrator to move the database outside the webroot.
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <div id="all-perms" style="display:none;max-height:400px;overflow-y:auto;border-top:1px solid var(--wm-border)">
                    <?php foreach ($sys['security'] as $check): ?>
                    <?php if (($check['type'] ?? '') === 'db_webroot') continue; ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;padding:.5rem 1.25rem;border-bottom:1px solid var(--wm-border);font-size:.8rem">
                        <div style="font-family:var(--wm-font-mono)"><?= htmlspecialchars($check['path']) ?></div>
                        <div style="display:flex;align-items:center;gap:1rem">
                            <span style="color:var(--wm-text-muted);font-size:.7rem"><?= $check['perms'] ?></span>
                            <span style="font-size:.65rem;font-weight:700;color:<?= $check['ok'] ? 'var(--wm-success)' : 'var(--wm-warning)' ?>">
                                <?= $check['ok'] ? 'OK' : 'FAIL' ?>
                            </span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <?php if (!$sys['all_ok']): ?>
        <div class="alert alert-warning" style="margin-top:1.5rem;font-size:.82rem">
            <strong>Action Required:</strong> Some security issues were detected. 
            Ensure your directories are set to <code>750</code> and files to <code>640</code>.
            Verify that <code>.htaccess</code> is present in the root directory.
        </div>
        <?php endif; ?>

        <?php endif; ?>

    </div><!-- /content -->
</div><!-- /grid -->

<style>
.wm-theme-card {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: .5rem;
    padding: .75rem 1rem;
    border: 2px solid var(--wm-border);
    border-radius: 10px;
    background: var(--wm-surface);
    cursor: pointer;
    color: var(--wm-text);
    font-size: .82rem;
    transition: border-color .15s;
    min-width: 90px;
}
.wm-theme-card.active { border-color: var(--wm-primary); }
.wm-theme-preview {
    width: 64px;
    height: 40px;
    border-radius: 6px;
    border: 1px solid var(--wm-border);
}
</style>

<script nonce="<?= $cspNonce ?>">
function updateThemeCards() {
    var current = ThemeManager.current();
    document.querySelectorAll('.wm-theme-card').forEach(function(btn) {
        btn.classList.remove('active');
    });
    var active = document.getElementById('theme-' + current);
    if (active) active.classList.add('active');
}
document.addEventListener('DOMContentLoaded', updateThemeCards);

function applyAndSubmitTheme(theme) {
    ThemeManager.apply(theme);
    updateThemeCards();
    return true;
}

// Sync current theme with server preference on load
(function() {
    function sync() {
        if (window.ThemeManager) {
            var allowed = <?= json_encode(Config::THEMES) ?>;
            var serverTheme = <?= json_encode($user['theme'] ?? 'system') ?>;
            if (allowed.indexOf(serverTheme) !== -1) {
                ThemeManager.apply(serverTheme);
            }
            if (typeof updateThemeCards === 'function') updateThemeCards();
        }
    }
    if (document.readyState === 'complete') sync();
    else window.addEventListener('load', sync);
})();

// AJAX for account forms
(function() {
    function handleAccountForm(formId, errorId) {
        var form = document.getElementById(formId);
        var error = document.getElementById(errorId);
        if (!form || !error) return;

        form.addEventListener('submit', function(e) {
            e.preventDefault();
            error.style.display = 'none';
            var btn = form.querySelector('button[type="submit"]') || form.querySelector('button');
            var origText = btn ? btn.textContent : '';
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Saving...';
            }

            var fd = new FormData(form);
            fetch(form.action, {
                method: 'POST',
                body: fd,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    window.location.href = '?action=settings&tab=accounts';
                } else {
                    error.textContent = data.error || 'An error occurred.';
                    error.style.display = 'flex';
                    if (btn) {
                        btn.disabled = false;
                        btn.textContent = origText;
                    }
                    error.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            })
            .catch(function(err) {
                error.textContent = 'Connection error. Please try again.';
                error.style.display = 'flex';
                if (btn) {
                    btn.disabled = false;
                    btn.textContent = origText;
                }
            });
        });
    }

    handleAccountForm('add-account-form', 'add-account-error');
    <?php foreach ($accounts as $acc): ?>
    handleAccountForm('edit-account-form-<?= (int)$acc['id'] ?>', 'edit-account-error-<?= (int)$acc['id'] ?>');
    <?php endforeach; ?>

    // General confirmations
    document.getElementById('disable-2fa-form')?.addEventListener('submit', function(e) {
        if (!confirm('Are you sure? This will disable 2FA protection.')) e.preventDefault();
    });
    document.getElementById('revoke-all-sessions-form')?.addEventListener('submit', function(e) {
        if (!confirm('This will revoke all other sessions and keep your current session active.')) e.preventDefault();
    });
    document.querySelectorAll('.revoke-session-form').forEach(form => {
        form.addEventListener('submit', function(e) {
            if (!confirm(this.dataset.confirmMsg)) e.preventDefault();
        });
    });
    document.querySelectorAll('.delete-account-form').forEach(form => {
        form.addEventListener('submit', function(e) {
            if (!confirm('Remove this account?')) e.preventDefault();
        });
    });
    document.getElementById('move-db-form')?.addEventListener('submit', function(e) {
        if (!confirm('Move the database to this path? The current file will be permanently deleted from the root after copying. WARNING: You will be signed out and must log in again.')) e.preventDefault();
    });
    document.getElementById('show-all-perms-btn')?.addEventListener('click', function() {
        var el = document.getElementById('all-perms');
        if (el) { el.style.display = 'block'; this.style.display = 'none'; }
    });
    document.getElementById('show-perms-btn')?.addEventListener('click', function() {
        var el = document.getElementById('all-perms');
        if (el) { el.style.display = 'block'; this.style.display = 'none'; }
    });

    // Theme buttons
    document.querySelectorAll('.theme-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            ThemeManager.apply(this.dataset.theme);
            updateThemeCards();
        });
    });
})();
</script>
