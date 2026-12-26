/**
 * WebyMail – client-side JS
 * Handles: theme toggle (dark/light/system), sidebar toggle,
 *          mail list actions, and misc UI helpers.
 */

/* =============================================================
   Theme management
   dark / light / system  –  persisted in localStorage
   ============================================================= */
const SMTP_SSL_PORT = '465';
const SMTP_STARTTLS_PORT = '587';

const ThemeManager = (() => {
    const KEY   = 'wm_theme';
    const MODES = ['system', 'light', 'dark'];
    const ICONS = {
        system: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>`,
        light:  `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>`,
        dark:   `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z"/></svg>`,
    };
    const LABELS = { system: 'System', light: 'Light', dark: 'Dark' };

    function current() {
        return localStorage.getItem(KEY) || 'system';
    }

    function apply(mode) {
        const html = document.documentElement;
        let themeToApply = mode;
        if (mode === 'system') {
            html.removeAttribute('data-theme');
            themeToApply = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        } else {
            html.setAttribute('data-theme', mode);
        }
        localStorage.setItem(KEY, mode);
        // Set cookie for server-side components (expires in 1 year)
        document.cookie = `wm_theme=${mode}; path=/; max-age=31536000; SameSite=Strict`;
        updateButtons(mode);

        // Broadcast to email iframe if present
        const frame = document.getElementById('email-frame');
        if (frame && frame.contentWindow) {
            frame.contentWindow.postMessage({ type: 'wm-theme-change', theme: themeToApply }, '*');
        }
    }

    function cycle() {
        const idx  = MODES.indexOf(current());
        const next = MODES[(idx + 1) % MODES.length];
        apply(next);
    }

    function updateButtons(mode) {
        document.querySelectorAll('.theme-toggle').forEach(btn => {
            btn.innerHTML = ICONS[mode] + '<span>' + LABELS[mode] + '</span>';
            btn.title = 'Theme: ' + LABELS[mode] + ' (click to cycle)';
        });
    }

    function init() {
        apply(current());
        document.querySelectorAll('.theme-toggle').forEach(btn => {
            btn.addEventListener('click', cycle);
        });

        // Listen for system theme changes
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
            if (current() === 'system') {
                apply('system');
            }
        });
    }

    return { init, apply, current, cycle };
})();

/* =============================================================
   Sidebar toggle (mobile & desktop)
   ============================================================= */
function initSidebar() {
    const toggle = document.getElementById('sidebar-toggle');
    const shell = document.querySelector('.wm-shell');
    const sidebar = document.querySelector('.wm-sidebar');
    
    if (!toggle || !sidebar) return;

    // Create backdrop for mobile if it doesn't exist
    let backdrop = document.querySelector('.wm-sidebar-backdrop');
    if (!backdrop) {
        backdrop = document.createElement('div');
        backdrop.className = 'wm-sidebar-backdrop';
        document.body.appendChild(backdrop);
    }

    toggle.addEventListener('click', (e) => {
        e.stopPropagation();
        if (window.innerWidth <= 768) {
            sidebar.classList.toggle('open');
            backdrop.style.display = sidebar.classList.contains('open') ? 'block' : 'none';
        } else {
            shell?.classList.toggle('sidebar-collapsed');
        }
    });

    // Close on outside click (mobile)
    document.addEventListener('click', (e) => {
        if (window.innerWidth <= 768) {
            if (!sidebar.contains(e.target) && !toggle.contains(e.target)) {
                sidebar.classList.remove('open');
                backdrop.style.display = 'none';
            }
        }
    });

    backdrop.addEventListener('click', () => {
        sidebar.classList.remove('open');
        backdrop.style.display = 'none';
    });
}

/* =============================================================
   Mobile Search Toggle
   ============================================================= */
function initMobileSearch() {
    const searchBtn = document.getElementById('mobile-search-toggle');
    const searchGroup = document.querySelector('.wm-topbar .wm-topbar-search');
    if (!searchBtn || !searchGroup) return;

    searchBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        searchGroup.classList.toggle('show-mobile');
        if (searchGroup.classList.contains('show-mobile')) {
            searchGroup.querySelector('input')?.focus();
        }
    });

    document.addEventListener('click', (e) => {
        if (!searchGroup.contains(e.target) && !searchBtn.contains(e.target)) {
            searchGroup.classList.remove('show-mobile');
        }
    });
}

/* =============================================================
   Mail list: checkbox select + bulk actions
   ============================================================= */
function initMailList() {
    const selectAll = document.getElementById('select-all');
    if (!selectAll || selectAll.dataset.wmBound === '1') return;
    selectAll.dataset.wmBound = '1';

    selectAll.addEventListener('change', () => {
        document.querySelectorAll('.mail-checkbox').forEach(cb => {
            cb.checked = selectAll.checked;
            cb.closest('.wm-mail-row')?.classList.toggle('selected', selectAll.checked);
        });
        updateBulkActions();
    });

    document.querySelectorAll('.mail-checkbox').forEach(cb => {
        if (cb.dataset.wmBound === '1') return;
        cb.dataset.wmBound = '1';
        cb.addEventListener('change', () => {
            cb.closest('.wm-mail-row')?.classList.toggle('selected', cb.checked);
            updateBulkActions();
        });
    });
}

function updateBulkActions() {
    const checked = document.querySelectorAll('.mail-checkbox:checked').length;
    const bar = document.getElementById('bulk-bar');
    if (bar) bar.style.display = checked > 0 ? 'flex' : 'none';
}

function getSelectedUids() {
    return Array.from(document.querySelectorAll('.mail-checkbox:checked'))
        .map(cb => cb.dataset.uid)
        .filter(Boolean);
}

/* =============================================================
   Mail row click navigation
   ============================================================= */
function initMailRows() {
    document.querySelectorAll('.wm-mail-row[data-href]').forEach(row => {
        if (row.dataset.wmRowBound === '1') return;
        row.dataset.wmRowBound = '1';
        row.addEventListener('click', (e) => {
            if (e.target.type === 'checkbox') return;
            const sidebar = document.querySelector('.wm-sidebar');
            if (sidebar) {
                try { sessionStorage.setItem('wm_sidebar_scroll_top', String(sidebar.scrollTop)); } catch (err) {}
            }
            if (typeof SectionLoader !== 'undefined') {
                SectionLoader.showDelayed('Opening message…', 50);
            }
            window.location.href = row.dataset.href;
        });
    });
}

/* =============================================================
   External image protection – show/hide images in email view
   ============================================================= */
function initImageProtection() {
    const banner  = document.getElementById('img-protection-banner');
    const showBtn = document.getElementById('show-images-btn');
    const frame   = document.getElementById('email-frame');

    // Modern message view handles srcdoc reloading inline in templates/view.php;
    // only attach the legacy fallback handler when data-src is explicitly provided.
    if (!banner || !showBtn || !frame || !frame.dataset.src) return;

    showBtn.addEventListener('click', () => {
        const src = frame.dataset.src;
        if (src) {
            frame.src = src;
            banner.style.display = 'none';
        }
    });
}

/* =============================================================
   Compose: CC / BCC toggle
   ============================================================= */
function initCompose() {
    ['cc', 'bcc'].forEach(field => {
        const btn = document.getElementById(`show-${field}`);
        const row = document.getElementById(`${field}-row`);
        if (btn && row) {
            btn.addEventListener('click', () => {
                row.style.display = row.style.display === 'none' ? 'flex' : 'none';
                btn.style.display = 'none';
            });
        }
    });

    // Auto-expand reply quote
    const quoteToggle = document.getElementById('quote-toggle');
    const quoteBlock  = document.getElementById('quote-block');
    if (quoteToggle && quoteBlock) {
        quoteToggle.addEventListener('click', () => {
            quoteBlock.style.display = quoteBlock.style.display === 'none' ? 'block' : 'none';
        });
    }
}

/* =============================================================
   AJAX helpers
   ============================================================= */
async function apiPost(url, data) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const res  = await fetch(url, {
        method:  'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': csrfToken
        },
        body:    JSON.stringify(data),
    });
    return res.json();
}

/* =============================================================
   Account switcher
   ============================================================= */
function initAccountSwitcher() {
    document.querySelectorAll('[data-switch-account]').forEach(btn => {
        if (btn.dataset.wmBound === '1') return;
        btn.dataset.wmBound = '1';
        btn.addEventListener('click', async () => {
            const id = btn.dataset.switchAccount;
            if (typeof SectionLoader !== 'undefined') {
                SectionLoader.show('Switching account…');
            }
            try {
                await apiPost('?action=switch_account', { account_id: id });
                window.location.href = '?action=inbox';
            } catch (err) {
                if (typeof SectionLoader !== 'undefined') SectionLoader.hide();
            }
        });
    });

    const select = document.querySelector('[data-account-select]');
    if (select && select.dataset.wmBound !== '1') {
        select.dataset.wmBound = '1';
        select.addEventListener('change', async (e) => {
            const id = e.target.value;
            await apiPost('?action=switch_account', { account_id: id });
            window.location.href = '?action=inbox';
        });
    }
}

/* =============================================================
   Flash / notification auto-dismiss
   ============================================================= */
function initAlerts() {
    document.querySelectorAll('.alert[data-dismiss]').forEach(el => {
        const ms = parseInt(el.dataset.dismiss, 10) || 4000;
        setTimeout(() => {
            el.style.transition = 'opacity .4s';
            el.style.opacity    = '0';
            setTimeout(() => el.remove(), 400);
        }, ms);
    });
}

/* =============================================================
   Copy-to-clipboard helper (recovery codes)
   ============================================================= */
function initCopyButtons() {
    document.querySelectorAll('[data-copy]').forEach(btn => {
        btn.addEventListener('click', () => {
            const text = document.querySelector(btn.dataset.copy)?.textContent;
            if (!text) return;
            navigator.clipboard.writeText(text.trim()).then(() => {
                const orig = btn.textContent;
                btn.textContent = 'Copied!';
                setTimeout(() => btn.textContent = orig, 2000);
            });
        });
    });
}

/* =============================================================
   SMTP port helpers – keep 465/587 in sync with SSL/STARTTLS
   ============================================================= */
function initSmtpPortSync() {
    document.querySelectorAll('fieldset').forEach(fieldset => {
        const port     = fieldset.querySelector('[data-smtp-port]');
        const ssl      = fieldset.querySelector('[data-smtp-ssl]');
        const starttls = fieldset.querySelector('[data-smtp-starttls]');
        if (!port || !ssl || !starttls) return;

        const sync = () => {
            if (ssl.checked) {
                starttls.checked = false;
                port.value = SMTP_SSL_PORT;
            } else if (starttls.checked) {
                ssl.checked = false;
                port.value = SMTP_STARTTLS_PORT;
            }
        };

        ssl.addEventListener('change', sync);
        starttls.addEventListener('change', sync);
        sync();
    });
}

/* =============================================================
   Auto-refresh / New mail check
   ============================================================= */
let inboxRefreshInFlight = false;

function getCurrentAction() {
    const params = new URLSearchParams(window.location.search);
    return params.get('action') || 'inbox';
}

function getCurrentFolderRaw() {
    const params = new URLSearchParams(window.location.search);
    return params.get('folder') || 'INBOX';
}

function getCurrentFolder() {
    return getCurrentFolderRaw().toUpperCase();
}

function getCurrentUnifiedFolder() {
    const params = new URLSearchParams(window.location.search);
    return (params.get('ufolder') || 'inbox').toLowerCase();
}

function isInboxListView() {
    // Explicitly check for compose or view containers to avoid any false positives
    if (document.getElementById('compose-form') || document.getElementById('email-body-shadow') || document.getElementById('email-frame')) {
        return false;
    }

    const params = new URLSearchParams(window.location.search);
    const action = params.get('action');
    // We only consider it the mailbox listing view if action is missing (default) or explicitly 'inbox'
    return !action || action === 'inbox';
}

function isUnifiedListView() {
    if (document.getElementById('compose-form') || document.getElementById('email-body-shadow') || document.getElementById('email-frame')) {
        return false;
    }

    return getCurrentAction() === 'unified';
}

function isMailListView() {
    return isInboxListView() || isUnifiedListView();
}

function isSafeToRefreshInboxView() {
    if (document.hidden) return false;

    // Don't refresh if a modal is open
    const hasModal = document.querySelector('.wm-modal[style*="display: flex"]') ||
        document.querySelector('.wm-modal[style*="display: block"]');
    if (hasModal) return false;

    // Don't refresh if the folder context menu is open
    const ctxMenu = document.getElementById('folder-ctx-menu');
    if (ctxMenu && ctxMenu.style.display === 'block') return false;

    // Don't refresh if the user is typing in any input, textarea or contenteditable element
    const activeEl = document.activeElement;
    const isInput = activeEl && (activeEl.tagName === 'INPUT' || activeEl.tagName === 'TEXTAREA' || activeEl.contentEditable === 'true');
    if (isInput) return false;

    // Don't refresh if the user has selected some text on the page
    const selection = window.getSelection();
    if (selection && selection.toString().length > 0) return false;

    return true;
}

async function refreshInboxViewPreservingState() {
    if (inboxRefreshInFlight || !isMailListView()) return false;

    const currentContainer = document.getElementById('inbox-content');
    const currentMailList = document.getElementById('mail-list');
    if (!currentContainer || !currentMailList) return false;

    const previousScrollTop = currentMailList.scrollTop;
    const selectedKeys = new Set(
        Array.from(document.querySelectorAll('.mail-checkbox:checked'))
            .map(cb => `${cb.dataset.accountId || '0'}|${cb.dataset.folder || ''}|${cb.dataset.uid || ''}`)
            .filter(key => !key.endsWith('|'))
    );

    inboxRefreshInFlight = true;
    try {
        const refreshUrl = new URL(window.location.href);
        if (!refreshUrl.searchParams.get('action')) {
            refreshUrl.searchParams.set('action', 'inbox');
        }
        refreshUrl.hash = '';

        const response = await fetch(refreshUrl.pathname + refreshUrl.search, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (!response.ok) return false;

        const html = await response.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const nextContainer = doc.getElementById('inbox-content');
        const nextTotal = doc.getElementById('inbox-total-count');

        // Safety check: if the fetched page doesn't have the mailbox content,
        // it means we probably got redirected to Login or something else.
        // We MUST NOT replace the current list with nothing.
        if (!nextContainer) return false;

        const replacement = document.createDocumentFragment();
        Array.from(nextContainer.children).forEach(node => {
            replacement.appendChild(node);
        });
        currentContainer.replaceChildren(replacement);

        const currentTotal = document.getElementById('inbox-total-count');
        if (currentTotal && nextTotal) {
            currentTotal.textContent = nextTotal.textContent;
        }

        const newMailList = document.getElementById('mail-list');
        if (newMailList) {
            newMailList.scrollTop = previousScrollTop;
        }

        document.querySelectorAll('.mail-checkbox').forEach(cb => {
            const key = `${cb.dataset.accountId || '0'}|${cb.dataset.folder || ''}|${cb.dataset.uid || ''}`;
            if (!selectedKeys.has(key)) return;
            cb.checked = true;
            cb.closest('.wm-mail-row')?.classList.add('selected');
        });

        initMailList();
        initMailRows();
        updateBulkActions();
        return true;
    } catch (err) {
        console.error('Inbox refresh failed:', err);
        return false;
    } finally {
        inboxRefreshInFlight = false;
    }
}

function initAutoRefresh() {
    const REFRESH_INTERVAL = 120000; // 2 minutes

    setInterval(() => {
        if ((isUnifiedListView() || (isInboxListView() && getCurrentFolder() === 'INBOX')) && isSafeToRefreshInboxView()) {
            refreshInboxViewPreservingState();
        }
    }, REFRESH_INTERVAL);
}

/* =============================================================
   Sidebar unread count updates
   ============================================================= */
window.updateFolderUnread = function(folderName, count) {
    const badges = document.querySelectorAll('#wm-active-account-folders .badge[data-folder-unread]');
    for (const badge of badges) {
        if (badge.dataset.folderUnread === folderName) {
            const countInt = parseInt(count, 10) || 0;
            badge.textContent = countInt;
            badge.style.display = countInt > 0 ? 'inline-block' : 'none';
            break;
        }
    }
};

/* =============================================================
   Unread Checker Polling
   ============================================================= */
function initUnreadChecker() {
    if (!document.querySelector('.wm-sidebar')) return;

    const CHECK_INTERVAL = 30000; // 30 seconds
    let baseTitle = String(document.title || '').replace(/^\(\d+\)\s*/, '');
    let lastCountsMap = null;
    let lastUnifiedSig = null;
    let lastUnifiedFolderMap = null;
    let lastInboxUnread = null;
    let lastUnifiedInboxUnread = null;
    let checkInFlight = false;
    let lastCheckAt = 0;

    function hasUnifiedUi() {
        return Boolean(document.getElementById('unified-subfolders') || document.getElementById('unified-accounts-list'));
    }

    function readInitialDomState() {
        const counts = {};
        let foundFolder = false;
        document.querySelectorAll('#wm-active-account-folders .badge[data-folder-unread]').forEach(badge => {
            const fName = badge.dataset.folderUnread;
            if (!fName) return;
            foundFolder = true;
            const val = parseInt(badge.textContent || '0', 10) || 0;
            counts[fName] = val;
            if (fName.toUpperCase() === 'INBOX') {
                lastInboxUnread = val;
            }
        });
        if (foundFolder) {
            lastCountsMap = counts;
        }

        const uMap = {};
        const accList = [];
        document.querySelectorAll('#unified-subfolders .badge[data-ufolder-unread]').forEach(badge => {
            const key = badge.dataset.ufolderUnread;
            if (!key) return;
            const val = parseInt(badge.textContent || '0', 10) || 0;
            uMap[key] = val;
            if (key === 'inbox') {
                lastUnifiedInboxUnread = val;
            }
        });
        document.querySelectorAll('#unified-accounts-list .wm-acc-group').forEach(group => {
            const accId = parseInt(group.dataset.accountId || '0', 10) || 0;
            const accBadge = group.querySelector('.badge[data-account-unread]');
            const hasErr = Boolean(group.querySelector('.wm-acc-error-icon'));
            const fMap = {};
            group.querySelectorAll('.wm-acc-group-folders .badge[data-acc-folder-unread]').forEach(fb => {
                if (fb.dataset.accFolderUnread) {
                    fMap[fb.dataset.accFolderUnread] = parseInt(fb.textContent || '0', 10) || 0;
                }
            });
            accList.push({
                id: accId,
                unread: accBadge ? (parseInt(accBadge.textContent || '0', 10) || 0) : 0,
                err: hasErr,
                folders: fMap
            });
        });
        if (Object.keys(uMap).length > 0 || accList.length > 0) {
            lastUnifiedFolderMap = uMap;
            lastUnifiedSig = JSON.stringify({ u: uMap, a: accList });
        }
    }

    function buildUnifiedSignature(unifiedFolders, unifiedAccountFolders) {
        const uMap = {};
        if (Array.isArray(unifiedFolders)) {
            unifiedFolders.forEach(uf => {
                uMap[String(uf.key || 'inbox')] = parseInt(uf.unread || 0, 10) || 0;
            });
        }
        const accList = [];
        if (Array.isArray(unifiedAccountFolders)) {
            unifiedAccountFolders.forEach(acc => {
                const fMap = {};
                (Array.isArray(acc.folders) ? acc.folders : []).forEach(f => {
                    fMap[String(f.name || 'INBOX')] = parseInt(f.unread || 0, 10) || 0;
                });
                accList.push({
                    id: parseInt(acc.account_id || 0, 10) || 0,
                    unread: parseInt(acc.unread_total || 0, 10) || 0,
                    err: Boolean(acc.error),
                    folders: fMap
                });
            });
        }
        return {
            uMap,
            sig: JSON.stringify({ u: uMap, a: accList })
        };
    }

    function syncTabTitle() {
        const activeCount = isUnifiedListView() && lastUnifiedInboxUnread !== null
            ? lastUnifiedInboxUnread
            : lastInboxUnread;
        if (activeCount === null || !Number.isFinite(activeCount)) return;
        document.title = activeCount > 0 ? `(${activeCount}) ${baseTitle}` : baseTitle;
    }

    window.wmSetBaseTitle = function(newTitle) {
        if (typeof newTitle === 'string' && newTitle !== '') {
            baseTitle = newTitle.replace(/^\(\d+\)\s*/, '');
        }
    };
    window.wmSyncTabTitleUnread = syncTabTitle;

    readInitialDomState();

    function check() {
        if (checkInFlight) return;
        checkInFlight = true;
        lastCheckAt = Date.now();

        const includeUnified = hasUnifiedUi();
        const url = includeUnified ? '?action=check_unread&include_unified=1' : '?action=check_unread';

        fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(response => response.json())
        .then(data => {
            if (data.status !== 'success' || !data.counts) return;

            const prevCounts = lastCountsMap;
            const nextCounts = data.counts;
            const countChanged = prevCounts !== null && JSON.stringify(prevCounts) !== JSON.stringify(nextCounts);
            const curFolderRaw = getCurrentFolderRaw();
            const curFolderCountChanged = prevCounts !== null
                && Object.prototype.hasOwnProperty.call(nextCounts, curFolderRaw)
                && prevCounts[curFolderRaw] !== nextCounts[curFolderRaw];
            lastCountsMap = nextCounts;

            // Update all active-account folder badges
            for (const [folder, count] of Object.entries(nextCounts)) {
                window.updateFolderUnread(folder, count);
            }

            const parsedInboxUnread = parseInt(data.inbox_unread, 10);
            if (Number.isFinite(parsedInboxUnread)) {
                lastInboxUnread = parsedInboxUnread;
            }

            let unifiedChanged = false;
            if (Array.isArray(data.unified_folders) && Array.isArray(data.unified_account_folders)) {
                const { uMap, sig } = buildUnifiedSignature(data.unified_folders, data.unified_account_folders);
                if (lastUnifiedSig !== null && lastUnifiedSig !== sig) {
                    unifiedChanged = true;
                }
                const curUfolder = getCurrentUnifiedFolder();
                const curUfolderChanged = lastUnifiedFolderMap !== null
                    && lastUnifiedFolderMap[curUfolder] !== uMap[curUfolder];
                if (curUfolderChanged) {
                    unifiedChanged = true;
                }
                lastUnifiedFolderMap = uMap;
                lastUnifiedSig = sig;

                if (typeof window.wmUpdateUnifiedCounts === 'function') {
                    window.wmUpdateUnifiedCounts(data.unified_folders, data.unified_account_folders);
                }

                const parsedUnifiedInbox = parseInt(data.unified_inbox_unread, 10);
                if (Number.isFinite(parsedUnifiedInbox)) {
                    lastUnifiedInboxUnread = parsedUnifiedInbox;
                }
            }

            syncTabTitle();

            if (isSafeToRefreshInboxView()) {
                if (isUnifiedListView() && unifiedChanged) {
                    refreshInboxViewPreservingState();
                } else if (isInboxListView() && (curFolderCountChanged || (getCurrentFolder() === 'INBOX' && countChanged))) {
                    refreshInboxViewPreservingState();
                }
            }
        })
        .catch(err => console.error('Unread check failed:', err))
        .finally(() => {
            checkInFlight = false;
        });
    }

    window.wmCheckUnreadNow = check;

    // Initial check: immediately refresh multi-account unified cache on non-unified pages
    if (hasUnifiedUi() && !isUnifiedListView()) {
        setTimeout(check, 1200);
    }

    // Periodic check
    setInterval(check, CHECK_INTERVAL);

    // Refresh unread counts when returning to tab or navigating via browser back/forward cache
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && (Date.now() - lastCheckAt) >= 10000) {
            check();
        }
    });
    window.addEventListener('pageshow', (e) => {
        if (e.persisted) {
            check();
        }
    });
}

/* =============================================================
   Copy-to-clipboard background sanitizer
   Prevents page background color (light or dark) from being
   copied into clipboard HTML when copying headers, emails, or UI text.
   Preserves rich HTML structure, table layout, image alignment,
   and signature formatting without injecting pre-wrap or broken styles.
   ============================================================= */
function initCopySanitizer() {
    function isDarkColor(colorStr) {
        if (!colorStr) return false;
        const c = colorStr.trim().toLowerCase();
        if (c.includes('var(--wm-surface') || c.includes('var(--wm-bg') || 
            c === '#161b22' || c === '#0d1117' || c === '#1a1a1a' || 
            c === '#121212' || c === '#1f2937' || c === '#000000' || c === '#000') {
            return true;
        }
        if (c.startsWith('rgb')) {
            const matches = c.match(/\d+/g);
            if (matches && matches.length >= 3) {
                const r = parseInt(matches[0], 10);
                const g = parseInt(matches[1], 10);
                const b = parseInt(matches[2], 10);
                if (r < 55 && g < 55 && b < 55) {
                    return true;
                }
            }
        }
        return false;
    }

    function sanitizeRichHtml(container) {
        if (!container) return;

        // Clean dark theme background from top container if present
        if (container.style) {
            const bg = container.style.backgroundColor || container.style.background;
            if (isDarkColor(bg)) {
                container.style.removeProperty('background');
                container.style.removeProperty('background-color');
            }
        }

        const elements = container.querySelectorAll('*');
        elements.forEach(el => {
            // Remove shadow wrapper id/attributes that bind dark theme styles
            if (el.id === 'wm-shadow-wrapper') {
                el.removeAttribute('id');
                el.removeAttribute('data-theme');
            }
            if (el.hasAttribute('bgcolor') && isDarkColor(el.getAttribute('bgcolor'))) {
                el.removeAttribute('bgcolor');
            }
            if (el.style) {
                const bg = el.style.backgroundColor || el.style.background;
                if (isDarkColor(bg)) {
                    el.style.removeProperty('background');
                    el.style.removeProperty('background-color');
                }
                const color = el.style.color;
                if (color && (color.includes('rgb(230') || color.includes('rgb(240') || color.includes('rgb(255') || color.toLowerCase() === '#fff' || color.toLowerCase() === '#ffffff')) {
                    if (!el.style.backgroundColor || isDarkColor(el.style.backgroundColor)) {
                        el.style.removeProperty('color');
                    }
                }
            }
        });
    }

    function isRichHtml(container) {
        if (!container) return false;
        // Check for rich structural elements: img, table, td, tr, a, hr, form, etc.
        const richSelector = 'img, table, tr, td, th, a, iframe, svg, canvas, button, form, hr, ul, ol, li, blockquote';
        if (container.querySelector(richSelector)) {
            return true;
        }
        // Check for multiple element children with inline attributes or styles
        const children = container.querySelectorAll('*');
        for (let i = 0; i < children.length; i++) {
            const el = children[i];
            if (el.tagName === 'A' || el.tagName === 'IMG' || el.tagName === 'TABLE' || el.tagName === 'TD') return true;
            if (el.attributes && el.attributes.length > 0) return true;
        }
        return false;
    }

    function escapeHtml(str) {
        return (str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function handleCopy(e) {
        // Do not intercept copying from standard form inputs or textareas
        const target = e.target;
        if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA')) {
            return;
        }

        // Get active selection from window or active shadow DOM
        let activeSel = window.getSelection();

        const shadowHost = document.getElementById('email-body-shadow');
        if (shadowHost && shadowHost.shadowRoot && typeof shadowHost.shadowRoot.getSelection === 'function') {
            try {
                const sSel = shadowHost.shadowRoot.getSelection();
                if (sSel && !sSel.isCollapsed && sSel.toString().length > 0) {
                    activeSel = sSel;
                }
            } catch (err) {}
        }

        if (!activeSel || activeSel.isCollapsed || activeSel.rangeCount === 0) {
            return;
        }

        const plainText = activeSel.toString();
        if (!plainText) return;

        // Determine if selection is preformatted / headers
        let isPreOrHeader = false;
        try {
            let anchor = activeSel.anchorNode;
            if (anchor && anchor.nodeType === Node.TEXT_NODE) anchor = anchor.parentNode;
            if (anchor && anchor.closest) {
                if (anchor.closest('pre') || anchor.closest('#headers-modal') || anchor.closest('#headers-content') || anchor.closest('.wm-view-meta')) {
                    isPreOrHeader = true;
                }
            }
        } catch (err) {}

        // Clone selected range contents into a container element
        const container = document.createElement('div');

        for (let i = 0; i < activeSel.rangeCount; i++) {
            container.appendChild(activeSel.getRangeAt(i).cloneContents());
        }

        let htmlPayload = '';

        if (isPreOrHeader) {
            const safeText = escapeHtml(plainText);
            const textWithBr = safeText.replace(/\r?\n/g, '<br>');
            htmlPayload = '<pre style="background: transparent !important; background-color: transparent !important; color: inherit !important; font-family: monospace, monospace; font-size: 13px; line-height: 1.5; white-space: pre-wrap !important; word-break: break-all; margin: 0; padding: 0;">' + textWithBr + '</pre>';
        } else if (isRichHtml(container)) {
            // Strip dark theme container background only, preserving rich HTML table layouts, signature formatting, image alignment & inline styles
            sanitizeRichHtml(container);
            htmlPayload = '<div style="color: inherit; font-family: inherit;">' + container.innerHTML + '</div>';
        } else {
            // Pure text selection: convert linebreaks to <br> with white-space: pre-wrap to preserve lines
            const safeText = escapeHtml(plainText);
            const textWithBr = safeText.replace(/\r?\n/g, '<br>');
            htmlPayload = '<div style="color: inherit; font-family: inherit; white-space: pre-wrap !important;">' + textWithBr + '</div>';
        }

        if (e.clipboardData) {
            e.clipboardData.setData('text/plain', plainText);
            e.clipboardData.setData('text/html', htmlPayload);
            e.preventDefault();
        }
    }

    document.addEventListener('copy', handleCopy, true);

    window.attachShadowCopySanitizer = function(shadowRoot) {
        if (shadowRoot) {
            shadowRoot.addEventListener('copy', handleCopy, true);
        }
    };
}

/* =============================================================
   Inbox & Unified toolbar initializers (safe after partial swap)
   ============================================================= */
function reloadCurrentMailView() {
    if (typeof window.wmNavigatePartial === 'function') {
        window.wmNavigatePartial(window.location.href, { pushHistory: false, preserveMainScroll: true });
    } else {
        window.location.reload();
    }
}

/* =============================================================
   WebyMail 3.6.4: Fluid Section Loader, Confirm Dialog & Undo Banner
   ============================================================= */
const SectionLoader = (() => {
    let delayTimer = null;

    function getEl() {
        return document.getElementById('wm-section-loader');
    }

    function setLabel(text) {
        const label = document.getElementById('wm-section-loader-label');
        if (label) label.textContent = text || 'Loading…';
    }

    function show(label) {
        if (delayTimer) {
            clearTimeout(delayTimer);
            delayTimer = null;
        }
        const el = getEl();
        if (!el) return;
        setLabel(label);
        el.classList.add('is-active');
        el.setAttribute('aria-hidden', 'false');
    }

    function showDelayed(label, delayMs = 110) {
        if (delayTimer) clearTimeout(delayTimer);
        delayTimer = setTimeout(() => {
            delayTimer = null;
            show(label);
        }, delayMs);
    }

    function hide() {
        if (delayTimer) {
            clearTimeout(delayTimer);
            delayTimer = null;
        }
        const el = getEl();
        if (!el) return;
        el.classList.remove('is-active');
        el.setAttribute('aria-hidden', 'true');
    }

    return { show, showDelayed, hide };
})();

function wmConfirmDialog(title, message, confirmLabel = 'Confirm') {
    const overlay = document.getElementById('wm-confirm-overlay');
    const titleEl = document.getElementById('wm-confirm-title');
    const msgEl = document.getElementById('wm-confirm-message');
    const cancelBtn = document.getElementById('wm-confirm-cancel');
    const okBtn = document.getElementById('wm-confirm-ok');

    if (!overlay || !cancelBtn || !okBtn) {
        return Promise.resolve(true);
    }

    const previousFocus = document.activeElement;
    if (titleEl) titleEl.textContent = title || 'Confirm action';
    if (msgEl) msgEl.textContent = message || '';
    okBtn.textContent = confirmLabel || 'Confirm';
    overlay.hidden = false;
    okBtn.focus();

    return new Promise((resolve) => {
        let settled = false;
        const finish = (accepted) => {
            if (settled) return;
            settled = true;
            overlay.hidden = true;
            cancelBtn.removeEventListener('click', onCancel);
            okBtn.removeEventListener('click', onOk);
            overlay.removeEventListener('click', onBackdrop);
            document.removeEventListener('keydown', onKeydown);
            if (previousFocus && typeof previousFocus.focus === 'function') {
                previousFocus.focus();
            }
            resolve(accepted);
        };
        const onCancel = () => finish(false);
        const onOk = () => finish(true);
        const onBackdrop = (e) => { if (e.target === overlay) finish(false); };
        const onKeydown = (e) => { if (e.key === 'Escape') finish(false); };

        cancelBtn.addEventListener('click', onCancel);
        okBtn.addEventListener('click', onOk);
        overlay.addEventListener('click', onBackdrop);
        document.addEventListener('keydown', onKeydown);
    });
}

function showInlineNotice(type, message) {
    const mainEl = document.querySelector('main.wm-main');
    if (!mainEl) return;
    const existing = document.getElementById('wm-dynamic-flash');
    if (existing) existing.remove();
    const div = document.createElement('div');
    div.id = 'wm-dynamic-flash';
    div.className = 'alert alert-' + type;
    div.dataset.dismiss = '5000';
    div.style.margin = '1rem';
    div.style.borderRadius = '8px';
    div.textContent = message;
    mainEl.prepend(div);
    if (typeof initAlerts === 'function') initAlerts();
}

const UndoTrashBanner = (() => {
    let countdownTimer = null;
    let activeToken = '';
    let expiresAtMs = 0;

    function getEls() {
        return {
            banner: document.getElementById('wm-undo-banner'),
            title: document.getElementById('wm-undo-banner-title'),
            meta: document.getElementById('wm-undo-banner-meta'),
            countdown: document.getElementById('wm-undo-countdown'),
            undoBtn: document.getElementById('wm-undo-action-btn'),
            dismissBtn: document.getElementById('wm-undo-dismiss-btn'),
            bar: document.getElementById('wm-undo-progress-bar'),
        };
    }

    function formatClock(sec) {
        const s = Math.max(0, Math.ceil(sec));
        const mm = String(Math.floor(s / 60)).padStart(2, '0');
        const ss = String(s % 60).padStart(2, '0');
        return mm + ':' + ss;
    }

    function clearTimer() {
        if (countdownTimer) {
            clearInterval(countdownTimer);
            countdownTimer = null;
        }
    }

    function hide() {
        clearTimer();
        activeToken = '';
        expiresAtMs = 0;
        const { banner, undoBtn } = getEls();
        if (banner) {
            banner.hidden = true;
            banner.dataset.token = '';
        }
        if (undoBtn) {
            undoBtn.disabled = false;
            undoBtn.textContent = 'Undo';
        }
    }

    function restartProgress(durationSec) {
        const { bar } = getEls();
        if (!bar) return;
        bar.style.animation = 'none';
        void bar.offsetWidth;
        bar.style.animation = '';
        bar.style.animationDuration = Math.max(1, durationSec) + 's';
    }

    function startCountdown(remainingSec, canUndo) {
        clearTimer();
        const { countdown, meta } = getEls();
        expiresAtMs = Date.now() + Math.max(1, remainingSec) * 1000;
        if (meta) {
            if (canUndo) {
                meta.textContent = 'Undo available for ';
                const span = document.createElement('span');
                span.id = 'wm-undo-countdown';
                span.textContent = formatClock(remainingSec);
                meta.appendChild(span);
            } else {
                meta.textContent = 'Moved to Trash. You can restore them manually from Trash.';
            }
        } else if (countdown) {
            countdown.textContent = formatClock(remainingSec);
        }

        countdownTimer = setInterval(() => {
            const left = (expiresAtMs - Date.now()) / 1000;
            if (left <= 0) {
                hide();
                return;
            }
            const cdEl = document.getElementById('wm-undo-countdown');
            if (cdEl) cdEl.textContent = formatClock(left);
        }, 250);
    }

    function show(payload) {
        if (!payload) return;
        const { banner, title, undoBtn } = getEls();
        if (!banner) return;

        const count = parseInt(payload.count || 0, 10) || 0;
        const label = String(payload.source_label || payload.source_folder || 'folder');
        const destLabel = String(payload.dest_label || payload.dest_folder || 'Trash');
        const actionType = payload.action_type === 'move' ? 'move' : 'trash';
        const token = String(payload.token || '');
        const remainingSec = Math.max(1, Math.min(60, parseInt(payload.remaining_sec || 60, 10) || 60));
        const canUndo = payload.can_undo !== false && token !== '';

        activeToken = canUndo ? token : '';
        banner.dataset.token = activeToken;
        banner.dataset.actionType = actionType;
        banner.dataset.sourceFolder = String(payload.source_folder || '');
        banner.dataset.sourceLabel = label;
        banner.dataset.destFolder = String(payload.dest_folder || 'Trash');
        banner.dataset.destLabel = destLabel;
        banner.dataset.count = String(count);

        if (title) {
            const noun = count === 1 ? 'message' : 'messages';
            title.textContent = 'Moved ' + count + ' ' + noun + ' from ' + label + ' to ' + destLabel;
        }
        if (undoBtn) {
            undoBtn.hidden = !canUndo;
            undoBtn.disabled = false;
            undoBtn.textContent = 'Undo';
        }

        banner.hidden = false;
        restartProgress(canUndo ? remainingSec : 8);
        startCountdown(canUndo ? remainingSec : 8, canUndo);
    }

    async function triggerUndo() {
        if (!activeToken) return;
        const { undoBtn } = getEls();
        if (undoBtn) {
            undoBtn.disabled = true;
            undoBtn.textContent = 'Restoring…';
        }
        SectionLoader.show('Restoring messages…');
        try {
            const res = await apiPost('?action=undo_move_batch', { token: activeToken });
            if (res && res.ok) {
                hide();
                if (typeof window.wmCheckUnreadNow === 'function') {
                    window.wmCheckUnreadNow();
                }
                const restored = parseInt(res.restored || 0, 10) || 0;
                const destLabel = String(res.source_label || res.source_folder || 'original folder');
                if (res.redirect && typeof window.wmNavigatePartial === 'function') {
                    await window.wmNavigatePartial(res.redirect, { pushHistory: true });
                } else {
                    reloadCurrentMailView();
                }
                showInlineNotice('success', 'Restored ' + restored + (restored === 1 ? ' message' : ' messages') + ' to ' + destLabel + '.');
            } else {
                const errMsg = (res && res.error) ? res.error : 'Could not undo this action.';
                showInlineNotice('warning', errMsg);
                if (errMsg.toLowerCase().includes('expired') || errMsg.toLowerCase().includes('no longer')) {
                    hide();
                } else if (undoBtn) {
                    undoBtn.disabled = false;
                    undoBtn.textContent = 'Undo';
                }
            }
        } catch (err) {
            showInlineNotice('danger', 'Network error while restoring messages.');
            if (undoBtn) {
                undoBtn.disabled = false;
                undoBtn.textContent = 'Undo';
            }
        } finally {
            SectionLoader.hide();
        }
    }

    function init() {
        const { banner, undoBtn, dismissBtn } = getEls();
        if (!banner || banner.dataset.wmBound === '1') return;
        banner.dataset.wmBound = '1';

        undoBtn?.addEventListener('click', triggerUndo);
        dismissBtn?.addEventListener('click', hide);

        if (!banner.hidden && banner.dataset.token) {
            const rem = parseInt(banner.dataset.remainingSec || '0', 10) || 0;
            const computedRem = Math.min(60, Math.max(0, rem));
            if (computedRem > 0) {
                activeToken = banner.dataset.token;
                restartProgress(computedRem);
                startCountdown(computedRem, true);
            } else {
                hide();
            }
        }
    }

    return { init, show, hide };
})();

function initInboxView() {
    const toolbar = document.getElementById('inbox-toolbar');
    if (!toolbar || toolbar.dataset.wmBound === '1') return;
    toolbar.dataset.wmBound = '1';

    const folder       = toolbar.dataset.folder || 'INBOX';
    const isTrash      = toolbar.dataset.isTrash === '1';
    const exportZipUrl = toolbar.dataset.exportZipUrl || ('?action=export_zip&folder=' + encodeURIComponent(folder));

    async function bulkAction(action) {
        const uids = getSelectedUids();
        if (!uids.length) return;

        if (action === 'delete') {
            const noun = uids.length === 1 ? 'message' : 'messages';
            const title = isTrash ? 'Delete permanently' : 'Move to Trash';
            const msg = isTrash
                ? 'Permanently delete ' + uids.length + ' selected ' + noun + '? This cannot be undone.'
                : 'Move ' + uids.length + ' selected ' + noun + ' to Trash? You will have 1 minute to undo.';
            const ok = await wmConfirmDialog(title, msg, isTrash ? 'Delete permanently' : 'Move to Trash');
            if (!ok) return;
            SectionLoader.show(isTrash ? 'Deleting messages…' : 'Moving to Trash…');
        } else {
            SectionLoader.showDelayed('Updating messages…', 100);
        }

        try {
            const res = await apiPost('?action=bulk', {
                action: action,
                uids:   uids,
                folder: folder
            });
            if (res && res.ok) {
                if (res.undo) {
                    UndoTrashBanner.show(res.undo);
                }
                if (typeof window.wmCheckUnreadNow === 'function') {
                    window.wmCheckUnreadNow();
                }
                if (res.redirect && typeof window.wmNavigatePartial === 'function') {
                    await window.wmNavigatePartial(res.redirect, { pushHistory: true });
                } else if (res.redirect) {
                    window.location.href = res.redirect;
                } else {
                    reloadCurrentMailView();
                }
            } else {
                showInlineNotice('danger', (res && res.error) ? res.error : 'Action failed.');
            }
        } catch (err) {
            showInlineNotice('danger', 'Network error while updating messages.');
        } finally {
            SectionLoader.hide();
        }
    }

    async function bulkMove() {
        const uids = getSelectedUids();
        const destination = document.getElementById('bulk-move-destination');
        if (!uids.length) return;
        if (!destination || !destination.value) {
            showInlineNotice('warning', 'Select a destination folder.');
            return;
        }
        const destText = destination.options[destination.selectedIndex].text;
        const noun = uids.length === 1 ? 'message' : 'messages';
        const ok = await wmConfirmDialog(
            'Move messages',
            'Move ' + uids.length + ' selected ' + noun + ' to "' + destText + '"? You will have 1 minute to undo.',
            'Move'
        );
        if (!ok) return;

        SectionLoader.show('Moving messages…');
        try {
            const res = await apiPost('?action=bulk', {
                action: 'move',
                uids: uids,
                folder: folder,
                destination: destination.value
            });
            if (res && res.ok) {
                if (res.undo) {
                    UndoTrashBanner.show(res.undo);
                }
                if (typeof window.wmCheckUnreadNow === 'function') {
                    window.wmCheckUnreadNow();
                }
                if (res.redirect && typeof window.wmNavigatePartial === 'function') {
                    await window.wmNavigatePartial(res.redirect, { pushHistory: true });
                } else if (res.redirect) {
                    window.location.href = res.redirect;
                } else {
                    reloadCurrentMailView();
                }
            } else {
                showInlineNotice('danger', (res && res.error) ? res.error : 'Action failed.');
            }
        } catch (err) {
            showInlineNotice('danger', 'Network error while moving messages.');
        } finally {
            SectionLoader.hide();
        }
    }

    async function bulkCopy() {
        const uids = getSelectedUids();
        const destination = document.getElementById('bulk-move-destination');
        if (!uids.length) return;
        if (!destination || !destination.value) {
            showInlineNotice('warning', 'Select a destination folder.');
            return;
        }
        const destText = destination.options[destination.selectedIndex].text;
        const ok = await wmConfirmDialog(
            'Copy messages',
            'Copy ' + uids.length + ' selected ' + (uids.length === 1 ? 'message' : 'messages') + ' to "' + destText + '"?',
            'Copy'
        );
        if (!ok) return;

        SectionLoader.show('Copying messages…');
        try {
            const res = await apiPost('?action=bulk', {
                action: 'copy',
                uids: uids,
                folder: folder,
                destination: destination.value
            });
            if (res && res.ok) {
                reloadCurrentMailView();
                showInlineNotice('success', 'Copied to "' + destText + '".');
            } else {
                showInlineNotice('danger', (res && res.error) ? res.error : 'Action failed.');
            }
        } catch (err) {
            showInlineNotice('danger', 'Network error while copying messages.');
        } finally {
            SectionLoader.hide();
        }
    }

    function bulkExport() {
        const uids = getSelectedUids();
        if (!uids.length) return;
        window.location.href = exportZipUrl + '&uids=' + encodeURIComponent(uids.join(','));
    }

    document.getElementById('bulk-read')?.addEventListener('click', () => bulkAction('read'));
    document.getElementById('bulk-unread')?.addEventListener('click', () => bulkAction('unread'));
    document.getElementById('bulk-export')?.addEventListener('click', bulkExport);
    document.getElementById('bulk-move')?.addEventListener('click', bulkMove);
    document.getElementById('bulk-copy')?.addEventListener('click', bulkCopy);
    document.getElementById('bulk-delete')?.addEventListener('click', () => bulkAction('delete'));
    document.getElementById('refresh-btn')?.addEventListener('click', () => {
        reloadCurrentMailView();
        if (typeof window.wmCheckUnreadNow === 'function') window.wmCheckUnreadNow();
    });

    const importBtn   = document.getElementById('import-eml-btn');
    const importInput = document.getElementById('eml-file-input');
    const importForm  = document.getElementById('import-eml-form');
    if (importBtn && importInput) {
        importBtn.addEventListener('click', () => importInput.click());
    }
    if (importInput && importForm) {
        importInput.addEventListener('change', () => importForm.submit());
    }

    const emptyForm = document.getElementById('empty-folder-form');
    if (emptyForm) {
        emptyForm.addEventListener('submit', async function(e) {
            if (emptyForm.dataset.confirmed === '1') return;
            e.preventDefault();
            const ok = await wmConfirmDialog(
                'Empty folder permanently',
                'Are you sure you want to permanently empty this folder? All emails will be deleted and this action cannot be undone.',
                'Empty folder'
            );
            if (ok) {
                emptyForm.dataset.confirmed = '1';
                SectionLoader.show('Emptying folder…');
                emptyForm.submit();
            }
        });
    }

    const moveAllTrashForm = document.getElementById('move-all-trash-form');
    if (moveAllTrashForm) {
        moveAllTrashForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            const targetFolder = moveAllTrashForm.querySelector('input[name="folder"]')?.value || folder;
            const folderLabel = moveAllTrashForm.dataset.folderName || targetFolder;
            const msgCount = parseInt(moveAllTrashForm.dataset.messageCount || '0', 10) || 0;
            const countText = msgCount > 0
                ? 'all ' + msgCount + (msgCount === 1 ? ' message' : ' messages')
                : 'all messages';

            const confirmed = await wmConfirmDialog(
                'Move all to Trash',
                'Move ' + countText + ' from "' + folderLabel + '" to Trash? You will have 1 minute to undo this action.',
                'Move to Trash'
            );
            if (!confirmed) return;

            const submitBtn = moveAllTrashForm.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;
            SectionLoader.show('Moving messages to Trash…');

            try {
                const res = await apiPost('?action=move_all_to_trash', { folder: targetFolder });
                if (res && res.ok) {
                    if (res.undo) {
                        UndoTrashBanner.show(res.undo);
                    }
                    if (typeof window.wmCheckUnreadNow === 'function') {
                        window.wmCheckUnreadNow();
                    }
                    reloadCurrentMailView();
                } else {
                    showInlineNotice('danger', (res && res.error) ? res.error : 'Could not move messages to Trash.');
                }
            } catch (err) {
                showInlineNotice('danger', 'Network error while moving messages to Trash.');
            } finally {
                if (submitBtn) submitBtn.disabled = false;
                SectionLoader.hide();
            }
        });
    }
}

function initUnifiedView() {
    const toolbar = document.getElementById('unified-toolbar');
    if (!toolbar || toolbar.dataset.wmBound === '1') return;
    toolbar.dataset.wmBound = '1';

    const isTrash = toolbar.dataset.isTrash === '1';

    function getSelectedUnifiedItems() {
        return Array.from(document.querySelectorAll('.mail-checkbox:checked')).map(cb => ({
            uid: parseInt(cb.dataset.uid || '0', 10),
            account_id: parseInt(cb.dataset.accountId || '0', 10),
            folder: cb.dataset.folder || 'INBOX'
        })).filter(item => item.uid > 0 && item.account_id > 0);
    }

    async function runUnifiedBulk(action) {
        const items = getSelectedUnifiedItems();
        if (!items.length) return;

        if (action === 'delete') {
            const noun = items.length === 1 ? 'message' : 'messages';
            const msg = isTrash
                ? 'Permanently delete ' + items.length + ' selected ' + noun + '? This cannot be undone.'
                : 'Move ' + items.length + ' selected ' + noun + ' to Trash? You will have 1 minute to undo.';
            const ok = await wmConfirmDialog(isTrash ? 'Delete permanently' : 'Move to Trash', msg, isTrash ? 'Delete permanently' : 'Move to Trash');
            if (!ok) return;
            SectionLoader.show(isTrash ? 'Deleting messages…' : 'Moving to Trash…');
        } else {
            SectionLoader.showDelayed('Updating messages…', 100);
        }

        try {
            const res = await apiPost('?action=unified_bulk', {
                action: action,
                items: items
            });
            if (res && res.ok) {
                if (res.undo) {
                    UndoTrashBanner.show(res.undo);
                }
                if (typeof window.wmCheckUnreadNow === 'function') {
                    window.wmCheckUnreadNow();
                }
                if (res.errors && res.errors.length) {
                    showInlineNotice('warning', res.errors.join(' '));
                }
                reloadCurrentMailView();
            } else {
                showInlineNotice('danger', (res && res.error) ? res.error : 'Action failed.');
            }
        } catch (err) {
            showInlineNotice('danger', 'Network error while updating messages.');
        } finally {
            SectionLoader.hide();
        }
    }

    document.getElementById('unified-bulk-read')?.addEventListener('click', () => runUnifiedBulk('read'));
    document.getElementById('unified-bulk-unread')?.addEventListener('click', () => runUnifiedBulk('unread'));
    document.getElementById('unified-bulk-delete')?.addEventListener('click', () => runUnifiedBulk('delete'));
    document.getElementById('refresh-btn')?.addEventListener('click', () => {
        reloadCurrentMailView();
        if (typeof window.wmCheckUnreadNow === 'function') window.wmCheckUnreadNow();
    });
}

/* =============================================================
   Partial right-pane navigation & sidebar scroll preservation
   ============================================================= */
function initPartialNavigation() {
    const SIDEBAR_SCROLL_KEY = 'wm_sidebar_scroll_top';
    const sidebar = document.querySelector('.wm-sidebar');
    const mainEl  = document.querySelector('main.wm-main');
    if (!sidebar || !mainEl) return;

    function saveSidebarScroll() {
        try {
            sessionStorage.setItem(SIDEBAR_SCROLL_KEY, String(sidebar.scrollTop));
        } catch (err) {}
    }

    function restoreSidebarScroll() {
        try {
            const saved = sessionStorage.getItem(SIDEBAR_SCROLL_KEY);
            if (saved !== null) {
                const pos = parseFloat(saved);
                if (Number.isFinite(pos) && pos >= 0) {
                    sidebar.scrollTop = pos;
                }
            }
        } catch (err) {}
    }

    window.wmRestoreSidebarScroll = restoreSidebarScroll;

    // Persist scroll position across full page reloads (e.g., opening email / compose / settings)
    let scrollTimer = null;
    sidebar.addEventListener('scroll', () => {
        if (scrollTimer) return;
        scrollTimer = setTimeout(() => {
            scrollTimer = null;
            saveSidebarScroll();
        }, 100);
    }, { passive: true });
    window.addEventListener('pagehide', saveSidebarScroll);
    restoreSidebarScroll();
    requestAnimationFrame(restoreSidebarScroll);

    let activeAbort = null;
    let navSeq = 0;

    function isPartialMailUrl(urlObj) {
        if (!urlObj || urlObj.origin !== window.location.origin) return false;
        const action = urlObj.searchParams.get('action') || 'inbox';
        return action === 'inbox' || action === 'unified' || action === 'search';
    }

    function updateSidebarActiveStates(urlObj, nextDoc) {
        const action = urlObj.searchParams.get('action') || 'inbox';

        // Sync #unified-subfolders links/unread badges while preserving open/closed display state
        const curUnifiedSub  = document.getElementById('unified-subfolders');
        const nextUnifiedSub = nextDoc.getElementById('unified-subfolders');
        if (curUnifiedSub && nextUnifiedSub) {
            const wasHidden = curUnifiedSub.style.display === 'none';
            curUnifiedSub.innerHTML = nextUnifiedSub.innerHTML;
            curUnifiedSub.style.display = wasHidden ? 'none' : 'block';
        }

        // Sync #unified-accounts-list unread badges & folders while preserving expanded/collapsed group states
        const curAccList  = document.getElementById('unified-accounts-list');
        const nextAccList = nextDoc.getElementById('unified-accounts-list');
        const curAccSec   = document.getElementById('unified-accounts-section');
        if (curAccList && nextAccList && nextAccList.querySelectorAll('.wm-acc-group').length > 0) {
            curAccList.innerHTML = nextAccList.innerHTML;
            curAccList.querySelectorAll('.wm-acc-group').forEach(g => {
                if (typeof window.wmBindAccountGroup === 'function') {
                    window.wmBindAccountGroup(g);
                }
            });
            if (curAccSec) {
                const isUnifiedOpen = curUnifiedSub ? curUnifiedSub.style.display !== 'none' : false;
                curAccSec.style.display = isUnifiedOpen ? 'block' : 'none';
            }
        }

        const unifiedRow  = document.querySelector('.wm-unified-row');
        const unifiedLink = document.querySelector('.wm-unified-link');

        if (action === 'unified') {
            const ufolder = (urlObj.searchParams.get('ufolder') || 'inbox').toLowerCase();
            document.querySelectorAll('#wm-active-account-folders a.active').forEach(a => a.classList.remove('active'));
            document.querySelectorAll('#unified-accounts-list .wm-acc-group-folders a.active').forEach(a => a.classList.remove('active'));
            document.querySelectorAll('#unified-accounts-list .wm-acc-group').forEach(g => {
                g.dataset.hasActive = '0';
            });
            unifiedRow?.classList.add('active');
            unifiedLink?.classList.add('active');
            if (curUnifiedSub) {
                curUnifiedSub.querySelectorAll('a').forEach(a => {
                    const key = (a.dataset.ufolder || '').toLowerCase();
                    a.classList.toggle('active', key === ufolder);
                });
            }
            return;
        }

        unifiedRow?.classList.remove('active');
        unifiedLink?.classList.remove('active');
        if (curUnifiedSub) {
            curUnifiedSub.querySelectorAll('a.active').forEach(a => a.classList.remove('active'));
        }

        const targetFolder = urlObj.searchParams.get('folder') || 'INBOX';
        let targetAccId = parseInt(urlObj.searchParams.get('account_id') || '0', 10);
        if (!targetAccId) {
            const nextActiveGroup = nextDoc.querySelector('#unified-accounts-list .wm-acc-group[data-has-active="1"]');
            if (nextActiveGroup) {
                targetAccId = parseInt(nextActiveGroup.dataset.accountId || '0', 10);
            }
        }

        document.querySelectorAll('#wm-active-account-folders a').forEach(a => {
            const fName = a.dataset.folder || '';
            a.classList.toggle('active', fName === targetFolder);
        });

        document.querySelectorAll('#unified-accounts-list .wm-acc-group').forEach(group => {
            const gAccId = parseInt(group.dataset.accountId || '0', 10);
            const isTargetAcc = targetAccId > 0 && gAccId === targetAccId;
            group.dataset.hasActive = isTargetAcc ? '1' : '0';
            group.querySelectorAll('.wm-acc-group-folders a').forEach(a => {
                const fName = a.dataset.folder || '';
                a.classList.toggle('active', isTargetAcc && fName === targetFolder);
            });
        });
    }

    async function navigatePartial(rawUrl, options = {}) {
        // Leave compose page via full navigation so any draft/editor state cleans up normally
        if (document.getElementById('compose-form')) {
            saveSidebarScroll();
            window.location.href = rawUrl;
            return;
        }

        let urlObj;
        try {
            urlObj = new URL(rawUrl, window.location.href);
        } catch (err) {
            window.location.href = rawUrl;
            return;
        }

        if (!isPartialMailUrl(urlObj)) {
            saveSidebarScroll();
            window.location.href = urlObj.href;
            return;
        }

        const pushHistory        = options.pushHistory !== false;
        const preserveMainScroll = options.preserveMainScroll === true;
        const mySeq = ++navSeq;

        if (activeAbort) {
            activeAbort.abort();
        }
        activeAbort = new AbortController();

        const savedScrollTop = sidebar.scrollTop;
        const currentMainList = document.getElementById('mail-list');
        const prevMainListScroll = currentMainList ? currentMainList.scrollTop : 0;

        mainEl.classList.add('is-loading');
        SectionLoader.showDelayed('Loading…', 110);

        try {
            const response = await fetch(urlObj.pathname + urlObj.search, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: activeAbort.signal
            });
            if (mySeq !== navSeq) return;

            if (!response.ok) {
                window.location.href = urlObj.href;
                return;
            }

            const finalUrl = response.url ? new URL(response.url, window.location.href) : urlObj;
            if (!isPartialMailUrl(finalUrl)) {
                window.location.href = finalUrl.href;
                return;
            }

            const html = await response.text();
            if (mySeq !== navSeq) return;

            const nextDoc  = new DOMParser().parseFromString(html, 'text/html');
            const nextMain = nextDoc.querySelector('main.wm-main');
            if (!nextMain) {
                window.location.href = finalUrl.href;
                return;
            }

            // Swap only the right-hand main pane with smooth entrance transition
            mainEl.classList.remove('wm-section-enter');
            mainEl.innerHTML = nextMain.innerHTML;
            void mainEl.offsetWidth;
            mainEl.classList.add('wm-section-enter');
            setTimeout(() => mainEl.classList.remove('wm-section-enter'), 300);
            if (nextDoc.title) {
                document.title = nextDoc.title;
                if (typeof window.wmSetBaseTitle === 'function') {
                    window.wmSetBaseTitle(nextDoc.title);
                }
                if (typeof window.wmSyncTabTitleUnread === 'function') {
                    window.wmSyncTabTitleUnread();
                }
            }

            // Sync top active account label/folders with exact scroll-delta compensation
            const curAccTag      = document.getElementById('wm-sidebar-account-tag');
            const nextAccTag     = nextDoc.getElementById('wm-sidebar-account-tag');
            const curTopFolders  = document.getElementById('wm-active-account-folders');
            const nextTopFolders = nextDoc.getElementById('wm-active-account-folders');

            let topBefore = 0;
            if (savedScrollTop > 0) {
                topBefore = (curAccTag ? curAccTag.offsetHeight : 0) + (curTopFolders ? curTopFolders.offsetHeight : 0);
            }

            if (curAccTag && nextAccTag) {
                curAccTag.title = nextAccTag.title;
                curAccTag.innerHTML = nextAccTag.innerHTML;
            }
            if (curTopFolders && nextTopFolders) {
                curTopFolders.innerHTML = nextTopFolders.innerHTML;
                if (typeof window.wmBindFolderMenus === 'function') {
                    window.wmBindFolderMenus();
                }
            }

            let topAfter = 0;
            if (savedScrollTop > 0) {
                topAfter = (curAccTag ? curAccTag.offsetHeight : 0) + (curTopFolders ? curTopFolders.offsetHeight : 0);
            }

            // Update active highlights without touching expanded/collapsed user choices
            updateSidebarActiveStates(finalUrl, nextDoc);

            // Sync topbar user badge & menu if account switched
            const curUserBtn  = document.getElementById('user-menu-btn');
            const nextUserBtn = nextDoc.getElementById('user-menu-btn');
            if (curUserBtn && nextUserBtn) {
                curUserBtn.innerHTML = nextUserBtn.innerHTML;
            }
            const curUserMenu  = document.getElementById('user-menu');
            const nextUserMenu = nextDoc.getElementById('user-menu');
            if (curUserMenu && nextUserMenu) {
                curUserMenu.innerHTML = nextUserMenu.innerHTML;
                initAccountSwitcher();
            }

            if (pushHistory) {
                window.history.pushState({ wmPartialUrl: finalUrl.pathname + finalUrl.search }, '', finalUrl.pathname + finalUrl.search);
            }

            // Keep sidebar scroll locked cleanly at the exact visual position
            const targetScrollTop = Math.max(0, savedScrollTop + (topAfter - topBefore));
            sidebar.scrollTop = targetScrollTop;
            requestAnimationFrame(() => {
                sidebar.scrollTop = targetScrollTop;
            });
            try { sessionStorage.setItem(SIDEBAR_SCROLL_KEY, String(targetScrollTop)); } catch (err) {}

            // Scroll main list cleanly
            const newMailList = document.getElementById('mail-list');
            if (newMailList && preserveMainScroll) {
                newMailList.scrollTop = prevMainListScroll;
            } else {
                mainEl.scrollTop = 0;
                if (newMailList) newMailList.scrollTop = 0;
            }

            // Re-bind view handlers
            initMailList();
            initMailRows();
            initInboxView();
            initUnifiedView();
            initAlerts();

            // On mobile drawer, close drawer after picking a folder
            if (window.innerWidth <= 768 && sidebar.classList.contains('open')) {
                sidebar.classList.remove('open');
                const backdrop = document.querySelector('.wm-sidebar-backdrop');
                if (backdrop) backdrop.style.display = 'none';
            }
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            window.location.href = urlObj.href;
        } finally {
            if (mySeq === navSeq) {
                mainEl.classList.remove('is-loading');
                SectionLoader.hide();
            }
        }
    }

    window.wmNavigatePartial = navigatePartial;

    // Intercept folder clicks in left sidebar
    sidebar.addEventListener('click', (e) => {
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
        const link = e.target.closest('a[href]');
        if (!link || !sidebar.contains(link)) return;
        if (link.target && link.target !== '_self') return;

        let urlObj;
        try {
            urlObj = new URL(link.getAttribute('href'), window.location.href);
        } catch (err) {
            return;
        }
        if (!isPartialMailUrl(urlObj)) {
            saveSidebarScroll();
            return;
        }

        e.preventDefault();
        navigatePartial(urlObj.href, { pushHistory: true });
    });

    // Intercept pagination, unified tabs, filter buttons, and back-to-folder links inside right pane
    mainEl.addEventListener('click', (e) => {
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
        const link = e.target.closest('.wm-pagination a[href], .wm-unified-tabs a[href], .wm-toolbar a[href], .wm-partial-link[href]');
        if (!link || !mainEl.contains(link)) return;
        if (link.hasAttribute('download') || (link.target && link.target !== '_self')) return;

        let urlObj;
        try {
            urlObj = new URL(link.getAttribute('href'), window.location.href);
        } catch (err) {
            return;
        }
        if (!isPartialMailUrl(urlObj)) return;

        e.preventDefault();
        navigatePartial(urlObj.href, { pushHistory: true });
    });

    window.addEventListener('popstate', () => {
        const curUrl = new URL(window.location.href);
        if (isPartialMailUrl(curUrl)) {
            navigatePartial(curUrl.href, { pushHistory: false });
        } else {
            window.location.reload();
        }
    });
}

/* =============================================================
   Global click & form-submit pre-loader / section loader
   ============================================================= */
function initGlobalNavigationLoader() {
    if (document.body.dataset.wmGlobalLoaderBound === '1') return;
    document.body.dataset.wmGlobalLoaderBound = '1';

    function isExportUrl(urlObj) {
        const action = (urlObj.searchParams.get('action') || '').toLowerCase();
        return action === 'attachment'
            || action === 'download_all'
            || action === 'export_eml'
            || action === 'export_zip'
            || action === 'logout_beacon'
            || action === 'view_eml_raw';
    }

    function showTransitionLoader(label) {
        const sectionLoaderEl = document.getElementById('wm-section-loader');
        if (sectionLoaderEl) {
            SectionLoader.showDelayed(label, 60);
        } else if (typeof window.wmShowPreloader === 'function') {
            window.wmShowPreloader(label);
        }
    }

    document.addEventListener('click', (e) => {
        if (e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
        const link = e.target.closest('a[href]');
        if (!link) return;
        if (link.hasAttribute('download') || link.dataset.noLoader === '1') return;
        const target = (link.getAttribute('target') || '').toLowerCase();
        if (target && target !== '_self') return;

        const rawHref = (link.getAttribute('href') || '').trim();
        if (!rawHref || rawHref.startsWith('#') || /^(mailto:|tel:|javascript:|data:|blob:)/i.test(rawHref)) return;

        let urlObj;
        try {
            urlObj = new URL(rawHref, window.location.href);
        } catch (err) {
            return;
        }
        if (urlObj.origin !== window.location.origin) return;
        if (urlObj.pathname === window.location.pathname && urlObj.search === window.location.search && urlObj.hash) return;
        if (isExportUrl(urlObj)) return;

        showTransitionLoader('Loading page…');
    });

    document.addEventListener('submit', (e) => {
        if (e.defaultPrevented) return;
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form.dataset.noLoader === '1') return;
        const target = (form.getAttribute('target') || '').toLowerCase();
        if (target && target !== '_self') return;

        const submitter = e.submitter || null;
        const actionAttr = (submitter && submitter.getAttribute('formaction'))
            || form.getAttribute('action')
            || window.location.href;
        try {
            const urlObj = new URL(actionAttr, window.location.href);
            if (isExportUrl(urlObj)) return;
        } catch (err) {}

        showTransitionLoader('Please wait…');
    });

    // Always clear loaders on browser back/forward cache restore
    window.addEventListener('pageshow', () => {
        SectionLoader.hide();
        if (typeof window.wmHidePreloader === 'function') {
            window.wmHidePreloader();
        }
    });
}

/* =============================================================
   Bootstrap
   ============================================================= */
document.addEventListener('DOMContentLoaded', () => {
    ThemeManager.init();
    initSidebar();
    initMobileSearch();
    initMailList();
    initMailRows();
    initInboxView();
    initUnifiedView();
    initPartialNavigation();
    initImageProtection();
    initCompose();
    initAccountSwitcher();
    initAlerts();
    initCopyButtons();
    initSmtpPortSync();
    initAutoRefresh();
    initUnreadChecker();
    initCopySanitizer();
    UndoTrashBanner.init();
    initGlobalNavigationLoader();
});

// Expose for inline use
window.ThemeManager = ThemeManager;
window.wmSectionLoader = SectionLoader;
window.wmUndoBanner = UndoTrashBanner;
window.wmConfirmDialog = wmConfirmDialog;
