<?php
declare(strict_types=1);

// Controllo preventivo dei requisiti di sistema (evita errori 500 silenziosi)
require_once __DIR__ . '/requirements_check.php';

ob_start();

// Prevent caching for the whole app
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');

/**
 * WebyMail – main entry-point / router
 *
 * URL routing is handled via the `action` query parameter.
 * All pages are rendered through templates/layout.php.
 */

// ── Bootstrap ────────────────────────────────────────────────────────────────

define('WEBYMAIL_ROOT', __DIR__);

/**
 * Generate a cryptographically secure random nonce for CSP.
 */
if (!isset($cspNonce)) {
    $cspNonce = base64_encode(random_bytes(16));
}

spl_autoload_register(function (string $class): void {
    $file = __DIR__ . '/src/' . $class . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

require_once __DIR__ . '/src/Config.php';

function isRequestSecure(): bool
{
    return Config::isRequestSecure();
}

// PHP native session is used only for the 2FA pending state
$secure = isRequestSecure();
if ($secure) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
}

session_set_cookie_params([
    'lifetime' => 0, // Session cookie
    'path'     => '/',
    'secure'   => $secure, // Dynamically set based on detected protocol
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// ── Security Headers ──────────────────────────────────────────────────────────
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$cspNonce}'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; img-src 'self' data: https: blob:; font-src 'self' https://fonts.gstatic.com; connect-src 'self'; worker-src 'self' blob:; frame-src 'self'; frame-ancestors 'self';");
header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: SAMEORIGIN");
header("X-XSS-Protection: 0");
header("Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()");
header("Referrer-Policy: strict-origin-when-cross-origin");

// Set timezone from config
date_default_timezone_set(Config::get('timezone', 'Europe/Rome'));

function appName(): string
{
    return (string) Config::get('app_name', 'WebyMail');
}

function pageTitle(string $section = ''): string
{
    $name = appName();
    return $section !== '' ? ($name . ' – ' . $section) : $name;
}

// ── First-run: redirect to setup wizard ──────────────────────────────────────
if (!Config::isSetup()) {
    header('Location: setup.php');
    exit;
}

// ── Housekeeping ─────────────────────────────────────────────────────────────
Config::cleanup();

// ── Helpers ───────────────────────────────────────────────────────────────────

/**
 * Render a template inside the layout.
 *
 * @param string $template   Template file name (without .php) inside templates/
 * @param array  $vars       Variables to extract into the template scope
 * @param bool   $shell      Whether to use the full app shell (sidebar + topbar)
 */
function render(string $template, array $vars = [], bool $shell = true): void
{
    global $cspNonce;
    extract($vars, EXTR_SKIP);

    // Capture inner template
    ob_start();
    include __DIR__ . '/templates/' . $template . '.php';
    $content = ob_get_clean();

    // Render in layout
    $shellLayout = $shell;
    include __DIR__ . '/templates/layout.php';
}

function redirect(string $url): never
{
    $safeUrl = str_replace(["\r", "\n"], '', $url);
    header('Location: ' . $safeUrl);
    exit;
}

function safeRedirectBack(string $fallback): never
{
    $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
    if ($referer !== '') {
        $refClean = str_replace(["\r", "\n"], '', $referer);
        if (str_starts_with($refClean, '?') || (str_starts_with($refClean, '/') && !str_starts_with($refClean, '//'))) {
            redirect($refClean);
        }
        $parts = @parse_url($refClean);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $currentHost = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        if ($host !== '' && $currentHost !== '' && hash_equals($currentHost, $host)) {
            $path = (string) ($parts['path'] ?? '/');
            $query = isset($parts['query']) ? ('?' . $parts['query']) : '';
            redirect($path . $query);
        }
    }
    redirect($fallback);
}

function jsonResponse(array $data): never
{
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function debugErrorMessage(string $publicMessage, string $debugMessage): string
{
    return (bool) Config::get('debug', false) ? $debugMessage : $publicMessage;
}

function findFolderName(array $folders, array $candidates, string $fallback): string
{
    /**
     * Find the first folder whose display, name, or last path segment matches any candidate (case-insensitive).
     * Falls back to the provided default if no match is found.
     */
    foreach ($folders as $f) {
        $display = (string) ($f['display'] ?? '');
        $name    = (string) ($f['name'] ?? '');
        foreach ($candidates as $cand) {
            if (strcasecmp($display, $cand) === 0 || strcasecmp($name, $cand) === 0) {
                return $name;
            }
        }
    }
    foreach ($folders as $f) {
        $name = (string) ($f['name'] ?? '');
        $parts = preg_split('/[\.\\/]/', $name) ?: [$name];
        $lastSegment = trim((string) end($parts));
        foreach ($candidates as $cand) {
            $candParts = preg_split('/[\.\\/]/', $cand) ?: [$cand];
            $candLast = trim((string) end($candParts));
            if ($lastSegment !== '' && strcasecmp($lastSegment, $candLast) === 0) {
                return $name;
            }
        }
    }
    return $fallback;
}

const TRASH_FOLDER_VARIANTS   = ['Trash', 'Deleted', 'Deleted Items', 'Deleted Messages', '[Gmail]/Trash', '[Gmail]/Cestino', 'Bin', 'Cestino', 'Posta eliminata', 'Posta cestinata', 'Eliminati'];
const SPAM_FOLDER_VARIANTS    = ['Spam', 'Junk', 'Junk E-mail', 'Junk Mail', 'Bulk Mail', '[Gmail]/Spam', '[Gmail]/Posta indesiderata', 'Posta indesiderata', 'Indesiderata', 'Antispam'];
const SENT_FOLDER_VARIANTS    = ['Sent', 'Sent Items', 'Sent Mail', 'Sent Messages', 'Sent Objects', '[Gmail]/Sent Mail', '[Gmail]/Posta inviata', 'Posta inviata', 'Inviata', 'Inviati', 'Inviate'];
const DRAFTS_FOLDER_VARIANTS  = ['Drafts', 'Bozze', 'Draft', '[Gmail]/Drafts', '[Gmail]/Bozze'];
const ARCHIVE_FOLDER_VARIANTS = ['Archive', 'Archives', 'Archivio', '[Gmail]/Archive', '[Gmail]/Archivio'];
const UNIFIED_FOLDER_TYPES    = ['inbox', 'sent', 'spam', 'trash', 'drafts', 'archive'];

function resolveTrashFolder(ImapClient $imap): string
{
    /**
     * Resolve the Trash folder name across common variants, falling back to "Trash".
     *
     * @param ImapClient $imap
     * @return string
     */
    return findFolderName($imap->getFolders(), TRASH_FOLDER_VARIANTS, 'Trash');
}

function resolveSpamFolder(ImapClient $imap): string
{
    return findFolderName($imap->getFolders(), SPAM_FOLDER_VARIANTS, 'Spam');
}

function resolveSentFolder(ImapClient $imap): string
{
    return findFolderName($imap->getFolders(), SENT_FOLDER_VARIANTS, 'Sent');
}

function resolveDraftsFolder(ImapClient $imap): string
{
    return findFolderName($imap->getFolders(), DRAFTS_FOLDER_VARIANTS, 'Drafts');
}

function isValidUnifiedFolder(string $ufolder): bool
{
    $ufolder = trim($ufolder);
    if (in_array(strtolower($ufolder), UNIFIED_FOLDER_TYPES, true)) {
        return true;
    }
    if (str_starts_with(strtolower($ufolder), 'custom:')) {
        $rest = substr($ufolder, 7);
        return $rest !== '' && strlen($rest) <= 200 && !preg_match('/[\x00-\x1F\x7F]/', $rest);
    }
    return false;
}

function normalizeUnifiedFolder(string $ufolder): string
{
    $ufolder = preg_replace('/[\x00-\x1F\x7F]/', '', trim($ufolder));
    $lower   = function_exists('mb_strtolower') ? mb_strtolower($ufolder, 'UTF-8') : strtolower($ufolder);
    if (in_array($lower, UNIFIED_FOLDER_TYPES, true)) {
        return $lower;
    }
    if (str_starts_with($lower, 'custom:') && strlen($lower) > 7) {
        return $lower;
    }
    return 'inbox';
}

function normalizeMailFilter(string $raw): string
{
    return match (strtolower(trim($raw))) {
        'unread_first', 'unread-first' => 'unread_first',
        'unread_only', 'unread-only', 'unread' => 'unread_only',
        default => 'all',
    };
}

function classifyFolderForUnified(array $folder): ?array
{
    $name    = (string) ($folder['name'] ?? '');
    $display = (string) ($folder['display'] ?? $name);
    if (trim($name) === '' || in_array(strtolower(trim($name)), ['[gmail]', '[google mail]'], true)) {
        return null;
    }
    if (strtoupper($name) === 'INBOX' || strcasecmp($display, 'Inbox') === 0) {
        return ['key' => 'inbox', 'label' => 'Inbox'];
    }
    $single = [['name' => $name, 'display' => $display]];
    if (findFolderName($single, SENT_FOLDER_VARIANTS, '') !== '') {
        return ['key' => 'sent', 'label' => 'Sent'];
    }
    if (findFolderName($single, SPAM_FOLDER_VARIANTS, '') !== '') {
        return ['key' => 'spam', 'label' => 'Spam'];
    }
    if (findFolderName($single, TRASH_FOLDER_VARIANTS, '') !== '') {
        return ['key' => 'trash', 'label' => 'Trash'];
    }
    if (findFolderName($single, DRAFTS_FOLDER_VARIANTS, '') !== '') {
        return ['key' => 'drafts', 'label' => 'Drafts'];
    }
    if (findFolderName($single, ARCHIVE_FOLDER_VARIANTS, '') !== '') {
        return ['key' => 'archive', 'label' => 'Archive'];
    }

    $rawName = trim($name);
    $rel = str_replace('\\', '/', $rawName);
    $rel = preg_replace('/^(\[Gmail\]\/|\[Google Mail\]\/|INBOX[\.\/])/i', '', $rel) ?? $rel;
    $rel = trim($rel, '/.');

    $delim = str_contains($rel, '/') ? '/' : (str_contains($rel, '.') ? '.' : '');
    if ($delim !== '') {
        $segments = array_values(array_filter(
            array_map('trim', explode($delim, $rel)),
            static fn(string $s): bool => $s !== ''
        ));
    } else {
        $segments = $rel !== '' ? [$rel] : [];
    }

    if (empty($segments)) {
        $fallback = trim($display) !== '' ? trim($display) : $rawName;
        $segments = [$fallback];
    }

    $relPath  = implode('/', $segments);
    $relLabel = implode(' / ', $segments);
    $relLower = function_exists('mb_strtolower') ? mb_strtolower($relPath, 'UTF-8') : strtolower($relPath);
    return ['key' => 'custom:' . $relLower, 'label' => $relLabel];
}

function resolveUnifiedFoldersForAccount(ImapClient $imap, string $ufolder, ?array $folders = null): array
{
    $folders = $folders ?? $imap->getFolders();
    if ($ufolder === 'inbox') {
        $matched = [];
        foreach ($folders as $f) {
            $name = (string) ($f['name'] ?? '');
            if (strtoupper($name) === 'INBOX') {
                $matched[] = $name;
            }
        }
        return !empty($matched) ? array_values(array_unique($matched)) : ['INBOX'];
    }

    $matched = [];
    foreach ($folders as $f) {
        $cls = classifyFolderForUnified($f);
        if ($cls !== null && $cls['key'] === $ufolder) {
            $name = (string) ($f['name'] ?? '');
            if ($name !== '') {
                $matched[] = $name;
            }
        }
    }
    return array_values(array_unique($matched));
}

function populateUnifiedSidebarCache(
    Account $accountMgr,
    array $accounts,
    int $userId,
    int $activeAccountId,
    array $activeFolders = []
): array {
    if (count($accounts) <= 1) {
        return ['unifiedFolders' => [], 'unifiedAccountFolders' => []];
    }

    $unifiedFoldersMap = [
        'inbox' => ['key' => 'inbox', 'label' => 'Inbox', 'unread' => 0],
        'sent'  => ['key' => 'sent',  'label' => 'Sent',  'unread' => 0],
        'spam'  => ['key' => 'spam',  'label' => 'Spam',  'unread' => 0],
        'trash' => ['key' => 'trash', 'label' => 'Trash', 'unread' => 0],
    ];
    $unifiedAccountFolders = [];

    foreach ($accounts as $acc) {
        $accId    = (int) ($acc['id'] ?? 0);
        $accLabel = ($acc['label'] ?? '') !== '' ? (string) $acc['label'] : (string) ($acc['email'] ?? '');
        $accEmail = (string) ($acc['email'] ?? '');
        $accImap  = null;

        try {
            if ($accId === $activeAccountId && !empty($activeFolders)) {
                $accFolders = $activeFolders;
            } else {
                $accImap = $accountMgr->imapConnect($accId);
                if (($acc['validation_status'] ?? '') === 'invalid') {
                    $accountMgr->setValidationStatus($accId, 'valid');
                }
                $accFolders = $accImap->getFolders();
                if (count($accFolders) <= 100) {
                    foreach ($accFolders as &$af) {
                        $af['unread'] = $accImap->getUnreadCount($af['name']);
                    }
                    unset($af);
                }
                usort($accFolders, static function (array $a, array $b): int {
                    $aIsInbox = strtoupper((string) ($a['name'] ?? '')) === 'INBOX';
                    $bIsInbox = strtoupper((string) ($b['name'] ?? '')) === 'INBOX';
                    if ($aIsInbox !== $bIsInbox) {
                        return $aIsInbox ? -1 : 1;
                    }
                    return strnatcasecmp((string) ($a['display'] ?? ''), (string) ($b['display'] ?? ''));
                });
                $accImap->disconnect();
                $accImap = null;
            }

            $accUnreadTotal = 0;
            foreach ($accFolders as $af) {
                $afUnread = (int) ($af['unread'] ?? 0);
                $accUnreadTotal += $afUnread;
                $cls = classifyFolderForUnified($af);
                if ($cls === null) {
                    continue;
                }
                $uKey = $cls['key'];
                if (!isset($unifiedFoldersMap[$uKey])) {
                    $unifiedFoldersMap[$uKey] = [
                        'key'    => $uKey,
                        'label'  => $cls['label'],
                        'unread' => 0,
                    ];
                }
                $unifiedFoldersMap[$uKey]['unread'] += $afUnread;
            }

            $unifiedAccountFolders[] = [
                'account_id'   => $accId,
                'label'        => $accLabel,
                'email'        => $accEmail,
                'folders'      => $accFolders,
                'unread_total' => $accUnreadTotal,
                'error'        => null,
            ];
        } catch (RuntimeException $e) {
            if ($accImap !== null) {
                try { $accImap->disconnect(); } catch (Throwable $ignored) {}
            }
            $errorMsg = $e->getMessage();
            error_log('Unified sidebar cache failed for user ' . $userId . ', account ' . $accId . ' (' . $accEmail . '): ' . $errorMsg);
            $isAuth = isImapAuthError($errorMsg);
            if ($isAuth) {
                $accountMgr->setValidationStatus($accId, 'invalid');
            }
            $unifiedAccountFolders[] = [
                'account_id'   => $accId,
                'label'        => $accLabel,
                'email'        => $accEmail,
                'folders'      => ($accId === $activeAccountId) ? $activeFolders : [],
                'unread_total' => 0,
                'error'        => $isAuth
                    ? 'Authentication failed for this account. Please check your settings.'
                    : 'Unable to load folders. Please check your account settings.',
            ];
        }
    }

    $unifiedFolders = rebuildUnifiedFoldersFromAccountFolders($unifiedAccountFolders);

    $_SESSION['unified_folders'] = [
        'user_id' => $userId,
        'folders' => $unifiedFolders,
    ];
    $_SESSION['unified_account_folders'] = [
        'user_id'  => $userId,
        'accounts' => $unifiedAccountFolders,
    ];

    return [
        'unifiedFolders'        => $unifiedFolders,
        'unifiedAccountFolders' => $unifiedAccountFolders,
    ];
}

function rebuildUnifiedFoldersFromAccountFolders(array $unifiedAccountFolders): array
{
    $unifiedFoldersMap = [
        'inbox' => ['key' => 'inbox', 'label' => 'Inbox', 'unread' => 0],
        'sent'  => ['key' => 'sent',  'label' => 'Sent',  'unread' => 0],
        'spam'  => ['key' => 'spam',  'label' => 'Spam',  'unread' => 0],
        'trash' => ['key' => 'trash', 'label' => 'Trash', 'unread' => 0],
    ];

    foreach ($unifiedAccountFolders as $accEntry) {
        $accFolders = $accEntry['folders'] ?? [];
        if (!is_array($accFolders)) {
            continue;
        }
        foreach ($accFolders as $af) {
            $cls = classifyFolderForUnified($af);
            if ($cls === null) {
                continue;
            }
            $uKey = $cls['key'];
            if (!isset($unifiedFoldersMap[$uKey])) {
                $unifiedFoldersMap[$uKey] = [
                    'key'    => $uKey,
                    'label'  => $cls['label'],
                    'unread' => 0,
                ];
            }
            $unifiedFoldersMap[$uKey]['unread'] += (int) ($af['unread'] ?? 0);
        }
    }

    $unifiedFolders = array_values($unifiedFoldersMap);
    $coreOrder = ['inbox' => 0, 'sent' => 1, 'spam' => 2, 'trash' => 3, 'drafts' => 4, 'archive' => 5];
    usort($unifiedFolders, static function (array $a, array $b) use ($coreOrder): int {
        $oa = $coreOrder[$a['key']] ?? 99;
        $ob = $coreOrder[$b['key']] ?? 99;
        if ($oa !== $ob) {
            return $oa <=> $ob;
        }
        return strnatcasecmp($a['label'], $b['label']);
    });

    return $unifiedFolders;
}

function syncFolderUnreadInSession(int $userId, int $targetAccountId, string $folderName, int $unreadCount): void
{
    $uaCache = $_SESSION['unified_account_folders'] ?? null;
    if (!is_array($uaCache) || (int) ($uaCache['user_id'] ?? 0) !== $userId || !is_array($uaCache['accounts'] ?? null)) {
        return;
    }

    $updated = false;
    $accounts = $uaCache['accounts'];
    foreach ($accounts as &$accEntry) {
        if ((int) ($accEntry['account_id'] ?? 0) !== $targetAccountId) {
            continue;
        }
        $accFolders = $accEntry['folders'] ?? [];
        if (!is_array($accFolders)) {
            break;
        }
        $total = 0;
        foreach ($accFolders as &$af) {
            if (($af['name'] ?? '') === $folderName) {
                $af['unread'] = max(0, $unreadCount);
                $updated = true;
            }
            $total += (int) ($af['unread'] ?? 0);
        }
        unset($af);
        if ($updated) {
            $accEntry['folders'] = $accFolders;
            $accEntry['unread_total'] = $total;
            $accEntry['error'] = null;
        }
        break;
    }
    unset($accEntry);

    if ($updated) {
        $_SESSION['unified_account_folders'] = [
            'user_id'  => $userId,
            'accounts' => $accounts,
        ];
        $_SESSION['unified_folders'] = [
            'user_id' => $userId,
            'folders' => rebuildUnifiedFoldersFromAccountFolders($accounts),
        ];
    }
}

function resolveTargetAccountId(Account $accountMgr, int $userId, int $defaultAccountId, ?int $requestedId = null): int
{
    if ($requestedId !== null && $requestedId > 0 && $requestedId !== $defaultAccountId) {
        if ($accountMgr->belongsToUser($requestedId, $userId)) {
            return $requestedId;
        }
    }
    return $defaultAccountId;
}

function isImapAuthError(string $errorMsg): bool
{
    $lower = strtolower($errorMsg);
    return str_contains($lower, 'auth')
        || str_contains($lower, 'login')
        || str_contains($lower, 'credential')
        || str_contains($lower, 'password');
}

function extractEmailAddressesList(string $header): array
{
    if (trim($header) === '') {
        return [];
    }
    $results = [];
    // Split on commas outside quotes
    $parts = preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $header) ?: [];
    foreach ($parts as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        if (preg_match('/<([^>\s]+@[^>\s]+)>/', $part, $m)) {
            $email = strtolower(trim($m[1]));
        } elseif (preg_match('/([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})/i', $part, $m)) {
            $email = strtolower(trim($m[1]));
        } else {
            $email = '';
        }
        $results[] = ['raw' => $part, 'email' => $email];
    }
    return $results;
}

function buildReplyAllCc(string $origTo, string $origCc, string $replyAddress, string $ownEmail): string
{
    $exclude = [];
    foreach (extractEmailAddressesList($replyAddress) as $item) {
        if ($item['email'] !== '') {
            $exclude[$item['email']] = true;
        }
    }
    if ($ownEmail !== '') {
        $exclude[strtolower(trim($ownEmail))] = true;
    }

    $seen = [];
    $out  = [];
    foreach (array_merge(extractEmailAddressesList($origTo), extractEmailAddressesList($origCc)) as $item) {
        $key = $item['email'] !== '' ? $item['email'] : strtolower($item['raw']);
        if ($key === '' || isset($exclude[$key]) || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $out[] = $item['raw'];
    }
    return implode(', ', $out);
}

function isTrashFolderEquivalent(string $folder, string $trash): bool
{
    $normalizeFolderName = static function (string $name): string {
        $parts = preg_split('/[\.\\/]/', $name) ?: [$name];
        return strtolower(end($parts));
    };
    return $normalizeFolderName($folder) === $normalizeFolderName($trash);
}

function isDraftsFolderEquivalent(string $folder, ImapClient $imap): bool
{
    $drafts = resolveDraftsFolder($imap);
    return isTrashFolderEquivalent($folder, $drafts); // We use the same normalization logic
}

function folderExists(array $folders, string $folderName): bool
{
    foreach ($folders as $folder) {
        if (($folder['name'] ?? null) === $folderName) {
            return true;
        }
    }
    return false;
}

/**
 * Validate that a user-supplied folder name exists on the IMAP server.
 * Falls back to INBOX and emits a flash warning if the folder is unknown.
 * Prevents unauthenticated folder-name injection via crafted GET/POST parameters.
 */
function validateSourceFolder(ImapClient $imap, string $folder): string
{
    $folders = $imap->getFolders();
    if (folderExists($folders, $folder)) {
        return $folder;
    }
    foreach ($folders as $item) {
        $name = (string) ($item['name'] ?? '');
        if ($name !== '' && strcasecmp($name, $folder) === 0) {
            return $name;
        }
    }
    // Unknown folder: silently fall back to INBOX to avoid leaking error details
    return 'INBOX';
}

function moveToTrashOrDelete(ImapClient $imap, string $folder, int $msgNo, string $trash, bool $isTrashFolder): void
{
    // Case-insensitive folder name comparison using the last path segment.
    // Messages already in Trash are permanently deleted; others are moved into Trash.
    if ($isTrashFolder) {
        $imap->deleteMessage($folder, $msgNo);
    } else {
        $imap->moveMessage($folder, $msgNo, $trash);
    }
}

function moveToTrashOrDeleteByUid(ImapClient $imap, string $folder, int $uid, string $trash, bool $isTrashFolder): void
{
    if ($isTrashFolder) {
        $imap->deleteMessageByUid($folder, $uid);
    } else {
        $imap->moveMessageByUid($folder, $uid, $trash);
    }
}

/**
 * Persists a 60-second reversible move/trash batch in the user session and
 * returns a safe public payload for the floating Undo banner.
 *
 * @param array<int, array{account_id:int, source_folder:string, dest_folder:string, dest_uidvalidity:int, dest_uids:array<int,int>}> $entries
 */
function saveUndoMoveBatch(
    int $userId,
    string $actionType,
    string $sourceFolder,
    string $sourceLabel,
    string $destFolder,
    string $destLabel,
    int $movedCount,
    array $entries
): array {
    $validEntries = array_values(array_filter($entries, static function (array $e): bool {
        return (int) ($e['account_id'] ?? 0) > 0
            && (string) ($e['source_folder'] ?? '') !== ''
            && (string) ($e['dest_folder'] ?? '') !== ''
            && !empty($e['dest_uids']);
    }));

    $canUndo   = !empty($validEntries) && $movedCount > 0;
    $token     = $canUndo ? bin2hex(random_bytes(16)) : '';
    $now       = time();
    $expiresAt = $now + 60;

    if ($canUndo) {
        $_SESSION['wm_undo_move_batch'] = [
            'token'         => $token,
            'user_id'       => $userId,
            'action_type'   => $actionType === 'move' ? 'move' : 'trash',
            'source_folder' => $sourceFolder,
            'source_label'  => $sourceLabel,
            'dest_folder'   => $destFolder,
            'dest_label'    => $destLabel,
            'count'         => $movedCount,
            'created_at'    => $now,
            'expires_at'    => $expiresAt,
            'entries'       => $validEntries,
        ];
    }

    return [
        'token'         => $token,
        'action_type'   => $actionType === 'move' ? 'move' : 'trash',
        'source_folder' => $sourceFolder,
        'source_label'  => $sourceLabel,
        'dest_folder'   => $destFolder,
        'dest_label'    => $destLabel,
        'count'         => $movedCount,
        'expires_at'    => $expiresAt,
        'remaining_sec' => 60,
        'can_undo'      => $canUndo,
    ];
}

function buildActiveUndoBatch(int $userId): ?array
{
    $raw = $_SESSION['wm_undo_move_batch'] ?? null;
    if (!is_array($raw)) {
        return null;
    }
    $expires = (int) ($raw['expires_at'] ?? 0);
    $entries = is_array($raw['entries'] ?? null) ? $raw['entries'] : [];
    if (
        (int) ($raw['user_id'] ?? 0) !== $userId
        || $expires <= time()
        || empty($entries)
        || (string) ($raw['token'] ?? '') === ''
    ) {
        unset($_SESSION['wm_undo_move_batch']);
        return null;
    }

    return [
        'token'         => (string) $raw['token'],
        'action_type'   => (($raw['action_type'] ?? 'trash') === 'move') ? 'move' : 'trash',
        'source_folder' => (string) ($raw['source_folder'] ?? ''),
        'source_label'  => (string) ($raw['source_label'] ?? ''),
        'dest_folder'   => (string) ($raw['dest_folder'] ?? ''),
        'dest_label'    => (string) ($raw['dest_label'] ?? ''),
        'count'         => (int) ($raw['count'] ?? 0),
        'expires_at'    => $expires,
        'remaining_sec' => max(1, min(60, $expires - time())),
        'can_undo'      => true,
    ];
}

function parseIniSize(string $value): int
{
    $value = trim($value);
    $unit  = strtolower(substr($value, -1));
    $num   = (float) $value;
    switch ($unit) {
        case 'g': return (int) ($num * 1024 * 1024 * 1024);
        case 'm': return (int) ($num * 1024 * 1024);
        case 'k': return (int) ($num * 1024);
        default:  return (int) $num;
    }
}

function isAjax(): bool
{
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
}

function flashSet(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flashGet(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

function flashDismissMs(string $type): int
{
    return $type === 'danger' ? 10000 : 4000;
}

const COMPOSE_PREFILL_ALLOWED_KEYS = [
    'to',
    'cc',
    'bcc',
    'subject',
    'reply_to',
    'in_reply_to',
    'body_html',
    'priority',
    'request_read_receipt',
    'from_account',
    'draft_uid',
    'draft_folder',
    'reply_msg',
    'folder',
    'from_unified',
    'resume_send',
    'body_before_signature',
];

function sanitizeComposePrefill(array $prefill): array
{
    $clean = [];
    foreach ($prefill as $key => $value) {
        if (!in_array($key, COMPOSE_PREFILL_ALLOWED_KEYS, true)) {
            continue;
        }
        if ($key === 'body_html') {
            $clean[$key] = is_string($value) ? $value : '';
            continue;
        }
        if ($key === 'draft_folder') {
            $cleanFolder = preg_replace('/[\x00-\x08\x0B-\x0C\x0E-\x1F\x7F]/', '', (string)$value);
            $cleanFolder = preg_replace('#(\.\./|\.{2,}\\\\|[^\p{L}\p{N}\s._/-])#u', '', $cleanFolder);
            $clean[$key] = $cleanFolder;
            continue;
        }
        if (in_array($key, ['draft_uid', 'reply_msg', 'from_account'], true)) {
            $clean[$key] = (int) $value;
            continue;
        }
        if (is_bool($value) || is_int($value)) {
            $clean[$key] = $value;
            continue;
        }
        $clean[$key] = preg_replace('/[\x00-\x08\x0B-\x0C\x0E-\x1F\x7F]/', '', (string)$value);
    }
    return $clean;
}

function requireAuth(): array
{
    $sessionObj = new Session();
    $session = $sessionObj->current();
    if ($session === null) {
        redirect('?action=login');
    }

    // Validate CSRF for all POST requests when authenticated
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if ($token === '' && isAjax()) {
            $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        }
        if ($token === '' || !hash_equals($sessionObj->getCsrfToken(), $token)) {
            if (isAjax()) {
                jsonResponse(['ok' => false, 'error' => 'Security token mismatch. Please refresh the page.']);
            }
            flashSet('danger', 'Security token mismatch. Please try again.');
            redirect('?action=inbox');
        }
    }

    return $session;
}

function csrfToken(): string
{
    return (new Session())->getCsrfToken();
}

function csrfInput(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken()) . '">';
}

// ── Router ────────────────────────────────────────────────────────────────────

$action = $_GET['action'] ?? 'inbox';

// ── Proof-of-Work captcha challenge endpoint (GET, public) ─────────────────────
if ($action === 'pow_challenge') {
    if (!Config::get('captcha_enabled', true)) {
        http_response_code(404);
        exit;
    }
    $captcha   = new Captcha();
    $challenge = $captcha->issue();
    header('Content-Type: application/json');
    echo json_encode($challenge);
    exit;
}

// ── Login ─────────────────────────────────────────────────────────────────────
if ($action === 'cancel_2fa') {
    unset($_SESSION['pending_2fa']);
    redirect('?action=login');
}

if ($action === 'login') {
    // Already logged in?
    $session = (new Session())->current();
    if ($session !== null) {
        redirect('?action=inbox');
    }

    $error   = null;
    $needs2fa = isset($_SESSION['pending_2fa']) && time() < ($_SESSION['pending_2fa']['expires'] ?? 0);
    $captchaEnabled = (bool) Config::get('captcha_enabled', true);
    $captcha = new Captcha();

    // Pick up any flash error (e.g. from a failed 2FA attempt)
    $flashMsg = flashGet();
    if ($flashMsg !== null) {
        $error = $flashMsg['message'];
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Verify proof-of-work captcha
        $captchaCheckPassed = !$captchaEnabled;
        if ($captchaEnabled) {
            $powSolution   = $_POST['pow_solution']   ?? '';
            $powToken      = $_POST['pow_token']      ?? '';
            $powChallenge  = $_POST['pow_challenge']  ?? '';
            $powDifficulty = (int) ($_POST['pow_difficulty'] ?? 0);
            $powExpires    = (int) ($_POST['pow_expires']    ?? 0);
            if ($captcha->verify($powSolution, $powToken, $powChallenge, $powDifficulty, $powExpires)) {
                $captchaCheckPassed = true;
            } else {
                $error = 'Security check failed. Please try again.';
            }
        }
        if ($captchaCheckPassed && $error === null) {
            $auth     = new Auth();
            $allowCustomServer = !Config::get('hide_server_on_login', true)
                || (bool) Config::get('allow_custom_server_on_login', false);
            $serverSettingsShown = $allowCustomServer && !empty($_POST['server_settings_shown']);

            $host     = $serverSettingsShown
                ? trim((string) ($_POST['imap_host'] ?? Config::get('imap_host', '')))
                : trim((string) Config::get('imap_host', ''));
            $port     = $serverSettingsShown
                ? (int) ($_POST['imap_port'] ?? Config::get('imap_port', 993))
                : (int) Config::get('imap_port', 993);
            $ssl      = $serverSettingsShown ? !empty($_POST['imap_ssl']) : (bool) Config::get('imap_ssl', true);

            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';

            $smtpHost = $serverSettingsShown
                ? trim((string) ($_POST['smtp_host'] ?? Config::get('smtp_host', $host)))
                : trim((string) Config::get('smtp_host', $host));
            $smtpPort = $serverSettingsShown
                ? (int) ($_POST['smtp_port'] ?? Config::get('smtp_port', 465))
                : (int) Config::get('smtp_port', 465);
            $smtpSsl  = $serverSettingsShown ? !empty($_POST['smtp_ssl']) : (bool) Config::get('smtp_ssl', true);
            $smtpTls  = $serverSettingsShown ? !empty($_POST['smtp_starttls']) : (bool) Config::get('smtp_starttls', false);

            if ($smtpSsl) {
                $smtpTls = false;
            }

            // Auto-fill host from email domain if left blank
            if ($host === '' && str_contains($username, '@')) {
                $domain   = substr($username, strpos($username, '@') + 1);
                $host     = 'mail.' . $domain;
                $smtpHost = $smtpHost ?: $host;
            }

            $allowImapInsecure = $serverSettingsShown ? !empty($_POST['allow_insecure_imap']) : (bool) Config::get('allow_insecure_imap_cert', false);
            $allowSmtpInsecure = $serverSettingsShown ? !empty($_POST['allow_insecure_smtp']) : (bool) Config::get('allow_insecure_imap_cert', false);

            $result = $auth->loginWithImap(
                $host, $port, $ssl, $username, $password,
                $smtpHost, $smtpPort, $smtpSsl, $smtpTls,
                $_POST['remember_me'] ?? '0',
                $allowImapInsecure,
                $allowSmtpInsecure,
                !$allowCustomServer
            );
            $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

            if (!$result['ok']) {
                $error = debugErrorMessage(
                    'Login failed. Please verify your credentials and try again.',
                    $result['error']
                );
                error_log(sprintf('WebyMail login failure from %s for %s: %s', $ip, $username, $result['error']));
                sleep(1); // Deter brute force
            } elseif ($result['needs_2fa']) {
                $needs2fa = true;
                redirect('?action=login');
            } else {
                redirect('?action=inbox');
            }
        }
    }

    if ($needs2fa && empty($_SESSION['login_2fa_csrf'])) {
        $_SESSION['login_2fa_csrf'] = bin2hex(random_bytes(32));
    }
    $challenge = $captchaEnabled ? $captcha->issue() : null;
    render('login', [
        'error'        => $error,
        'needs2fa'     => $needs2fa,
        'twoFaCsrf'    => $needs2fa ? (string) ($_SESSION['login_2fa_csrf'] ?? '') : '',
        'challenge'    => $challenge,
        'pageTitle'    => pageTitle('Login'),
    ], false);
    exit;
}

// ── 2FA verification ──────────────────────────────────────────────────────────
if ($action === 'login2fa') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $expectedCsrf  = (string) ($_SESSION['login_2fa_csrf'] ?? '');
        $submittedCsrf = (string) ($_POST['login_2fa_csrf'] ?? '');
        if ($expectedCsrf === '' || $submittedCsrf === '' || !hash_equals($expectedCsrf, $submittedCsrf)) {
            flashSet('danger', 'Security token mismatch. Please try again.');
            redirect('?action=login');
        }
        $auth   = new Auth();
        $result = $auth->completeTwoFactor(trim($_POST['code'] ?? ''));
        if ($result['ok']) {
            unset($_SESSION['login_2fa_csrf']);
            if (!empty($result['recovery_used'])) {
                flashSet('warning', "Recovery code used. {$result['remaining']} code(s) remaining.");
            }
            redirect('?action=inbox');
        } else {
            // Redirect back to login with 2FA step still pending
            flashSet('danger', $result['error']);
            redirect('?action=login');
        }
    }
    redirect('?action=login');
}

// ── Logout ────────────────────────────────────────────────────────────────────
if ($action === 'logout') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        redirect('?action=inbox');
    }

    $sessionObj = new Session();
    $token = $_POST['csrf_token'] ?? '';
    if ($token === '' || !hash_equals($sessionObj->getCsrfToken(), $token)) {
        flashSet('danger', 'Security token mismatch. Please try again.');
        redirect('?action=inbox');
    }

    (new Auth())->logout();
    redirect('?action=login');
}

// ═════════════════════════════════════════════════════════════════════════════
// All routes below require authentication
// ═════════════════════════════════════════════════════════════════════════════

$session   = requireAuth();
$userId    = (int) $session['user_id'];
$accountId = (int) $session['account_id'];

$accountMgr = new Account();
if ($action === 'inbox' && isset($_GET['account_id'])) {
    $reqAccountId = (int) $_GET['account_id'];
    if ($reqAccountId > 0 && $reqAccountId !== $accountId && $accountMgr->belongsToUser($reqAccountId, $userId)) {
        (new Session())->switchAccount($reqAccountId);
        $accountId = $reqAccountId;
        $session['account_id'] = $reqAccountId;
    }
}
$accounts   = $accountMgr->getForUser($userId);
$flash      = flashGet();
$hadSessionFlash = ($flash !== null);

// Check if current account is already invalid to show persistent banner
$currentAccount = null;
foreach ($accounts as $acc) {
    if ((int)$acc['id'] === $accountId) {
        $currentAccount = $acc;
        break;
    }
}
if ($currentAccount && $currentAccount['validation_status'] === 'invalid' && empty($flash)) {
    $flash = ['type' => 'danger', 'message' => 'Authentication failed for this account. Please check your settings.'];
}

// Check if setup.php still exists to show a warning banner
$setupBanner = null;
if (file_exists(WEBYMAIL_ROOT . '/setup.php')) {
    $setupBanner = 'Setup is incomplete. Please open <a href="setup.php?force=1">setup.php?force=1</a> to finish configuration.';
}

// Build folder list (from IMAP)
$folders       = [];
$currentFolder = $_GET['folder'] ?? 'INBOX';
$preImap       = null;
$preImapError  = null;
try {
    $imap    = $accountMgr->imapConnect($accountId);
    $folders = $imap->getFolders();
    // Add unread count for all folders
    foreach ($folders as &$f) {
        $f['unread'] = $imap->getUnreadCount($f['name']);
    }
    unset($f);
    // Sort: INBOX first, then others alphabetically
    usort($folders, function (array $a, array $b): int {
        $aIsInbox = strtoupper($a['name']) === 'INBOX';
        $bIsInbox = strtoupper($b['name']) === 'INBOX';
        if ($aIsInbox !== $bIsInbox) {
            return $aIsInbox ? -1 : 1;
        }
        return strcmp($a['display'], $b['display']);
    });
    $preImap = $imap;
} catch (RuntimeException $e) {
    // IMAP might be temporarily unavailable; non-fatal
    $errorMsg = $e->getMessage();
    $preImapError = $errorMsg;
    error_log('Folder list load failed for user ' . $userId . ', account ' . $accountId . ': ' . $errorMsg);
    if (isImapAuthError($errorMsg)) {
        $accountMgr->setValidationStatus($accountId, 'invalid');
        if ($currentAccount) {
            $currentAccount['validation_status'] = 'invalid';
        }
        if (empty($flash)) {
            $flash = ['type' => 'danger', 'message' => 'Authentication failed for this account. Please check your settings.'];
        }
    }
}
if (empty($folders)) {
    $folders = [
        ['name' => 'INBOX',  'display' => 'Inbox',  'unread' => 0],
        ['name' => 'Sent',   'display' => 'Sent',   'unread' => 0],
        ['name' => 'Drafts', 'display' => 'Drafts', 'unread' => 0],
    ];
}

$rawFromUnified = (string) ($_GET['from_unified'] ?? $_POST['from_unified'] ?? '');
$fromUnified = isValidUnifiedFolder($rawFromUnified) ? normalizeUnifiedFolder($rawFromUnified) : '';
$unifiedFolder = $action === 'unified'
    ? normalizeUnifiedFolder((string) ($_GET['ufolder'] ?? 'inbox'))
    : $fromUnified;
$isUnified = ($action === 'unified') || ($fromUnified !== '' && in_array($action, ['view', 'compose', 'preview_eml'], true));
$mailFilter = normalizeMailFilter((string) ($_GET['filter'] ?? $_POST['filter'] ?? 'all'));

if ($action === 'unified' && count($accounts) > 1) {
    $_SESSION['unified_sidebar_open'] = [
        'user_id' => $userId,
        'open'    => true,
    ];
}

$uSidebarState = $_SESSION['unified_sidebar_open'] ?? null;
$unifiedSidebarOpen = $isUnified || (
    count($accounts) > 1
    && is_array($uSidebarState)
    && (int) ($uSidebarState['user_id'] ?? 0) === $userId
    && !empty($uSidebarState['open'])
);

$cachedUnifiedFolders = [];
$uCache = $_SESSION['unified_folders'] ?? null;
if (is_array($uCache) && (int) ($uCache['user_id'] ?? 0) === $userId && is_array($uCache['folders'] ?? null)) {
    $cachedUnifiedFolders = $uCache['folders'];
}

$cachedUnifiedAccountFolders = [];
$uaCache = $_SESSION['unified_account_folders'] ?? null;
if (is_array($uaCache) && (int) ($uaCache['user_id'] ?? 0) === $userId && is_array($uaCache['accounts'] ?? null)) {
    $cachedUnifiedAccountFolders = $uaCache['accounts'];
}

if (!empty($cachedUnifiedAccountFolders) && !empty($folders) && $action !== 'unified') {
    $freshUnreadTotal = 0;
    foreach ($folders as $ff) {
        $freshUnreadTotal += (int) ($ff['unread'] ?? 0);
    }
    foreach ($cachedUnifiedAccountFolders as &$cachedAcc) {
        if ((int) ($cachedAcc['account_id'] ?? 0) === $accountId) {
            $cachedAcc['folders']      = $folders;
            $cachedAcc['unread_total'] = $freshUnreadTotal;
            $cachedAcc['error']        = null;
            break;
        }
    }
    unset($cachedAcc);
    $_SESSION['unified_account_folders'] = [
        'user_id'  => $userId,
        'accounts' => $cachedUnifiedAccountFolders,
    ];
    $cachedUnifiedFolders = rebuildUnifiedFoldersFromAccountFolders($cachedUnifiedAccountFolders);
    $_SESSION['unified_folders'] = [
        'user_id' => $userId,
        'folders' => $cachedUnifiedFolders,
    ];
}

if (
    $unifiedSidebarOpen
    && count($accounts) > 1
    && !in_array($action, ['unified', 'unified_sidebar_state'], true)
    && (empty($cachedUnifiedAccountFolders) || empty($cachedUnifiedFolders))
) {
    $refreshed = populateUnifiedSidebarCache($accountMgr, $accounts, $userId, $accountId, $folders);
    $cachedUnifiedFolders        = $refreshed['unifiedFolders'];
    $cachedUnifiedAccountFolders = $refreshed['unifiedAccountFolders'];
}

$activeUndoBatch = buildActiveUndoBatch($userId);
unset($_SESSION['wm_undo_trash_batch']);

$layoutCommon = [
    'session'               => $session,
    'accounts'              => $accounts,
    'currentAccount'        => $currentAccount,
    'folders'               => $folders,
    'currentFolder'         => $currentFolder,
    'currentAction'         => $action,
    'flash'                 => $flash,
    'setupBanner'           => $setupBanner,
    'isUnified'             => $isUnified,
    'unifiedSidebarOpen'    => $unifiedSidebarOpen,
    'unifiedFolder'         => $unifiedFolder,
    'unifiedFolders'        => $cachedUnifiedFolders,
    'unifiedAccountFolders' => $cachedUnifiedAccountFolders,
    'activeUndoBatch'       => $activeUndoBatch,
];

if ($action !== 'unified' && $preImap !== null) {
    try {
        $preImap->disconnect();
    } catch (Throwable $e) {
        // Ignore
    }
    $preImap = null;
}

// ── Account switch ────────────────────────────────────────────────────────────
if ($action === 'switch_account') {
    $newId = (int) ($_POST['account_id'] ?? 0);
    if ($newId === 0 && isAjax()) {
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $newId = (int) ($body['account_id'] ?? 0);
    }
    if ($accountMgr->belongsToUser($newId, $userId)) {
        (new Session())->switchAccount($newId);
    }
    if (isAjax()) jsonResponse(['ok' => true]);
    redirect('?action=inbox');
}

// ── Unified sidebar open/close state (AJAX) ───────────────────────────────────
if ($action === 'unified_sidebar_state' && isAjax() && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $open = !empty($body['open']);
    $_SESSION['unified_sidebar_open'] = [
        'user_id' => $userId,
        'open'    => $open,
    ];
    if ($open && count($accounts) > 1 && (empty($cachedUnifiedAccountFolders) || empty($cachedUnifiedFolders))) {
        $refreshed = populateUnifiedSidebarCache($accountMgr, $accounts, $userId, $accountId, $folders);
        $cachedUnifiedFolders        = $refreshed['unifiedFolders'];
        $cachedUnifiedAccountFolders = $refreshed['unifiedAccountFolders'];
    }
    jsonResponse([
        'ok'                    => true,
        'open'                  => $open,
        'unifiedFolders'        => $cachedUnifiedFolders,
        'unifiedAccountFolders' => $cachedUnifiedAccountFolders,
    ]);
}

// ── Folder management ─────────────────────────────────────────────────────────
if ($action === 'create_folder' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = preg_replace('/[\x00-\x1F\x7F]/', '', trim((string) ($_POST['name'] ?? ''))) ?? '';
    if ($name === '') {
        flashSet('danger', 'Folder name cannot be empty.');
        redirect('?action=inbox');
    }
    try {
        $imap = $accountMgr->imapConnect($accountId);
        $imap->createFolder($name);
        $imap->disconnect();
        unset($_SESSION['unified_folders'], $_SESSION['unified_account_folders']);
        flashSet('success', 'Folder "' . htmlspecialchars($name) . '" created.');
    } catch (RuntimeException $e) {
        error_log('Folder creation failed for user ' . $userId . ': ' . $e->getMessage());
        flashSet('danger', 'Could not create folder. Please try again later.');
    }
    redirect('?action=inbox');
}

if ($action === 'rename_folder' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $oldName = preg_replace('/[\x00-\x1F\x7F]/', '', trim((string) ($_POST['old_name'] ?? ''))) ?? '';
    $newName = preg_replace('/[\x00-\x1F\x7F]/', '', trim((string) ($_POST['new_name'] ?? ''))) ?? '';
    if ($oldName === '' || $newName === '') {
        flashSet('danger', 'Folder names cannot be empty.');
        redirect('?action=inbox');
    }
    try {
        $imap = $accountMgr->imapConnect($accountId);
        $imap->renameFolder($oldName, $newName);
        $imap->disconnect();
        unset($_SESSION['unified_folders'], $_SESSION['unified_account_folders']);
        flashSet('success', 'Folder renamed to "' . htmlspecialchars($newName) . '".');
    } catch (RuntimeException $e) {
        error_log('Folder rename failed for user ' . $userId . ': ' . $e->getMessage());
        flashSet('danger', 'Could not rename folder. Please try again later.');
    }
    redirect('?action=inbox');
}

if ($action === 'delete_folder' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = preg_replace('/[\x00-\x1F\x7F]/', '', trim((string) ($_POST['name'] ?? ''))) ?? '';
    if (strtoupper($name) === 'INBOX') {
        flashSet('danger', 'Cannot delete INBOX.');
        redirect('?action=inbox');
    }
    if ($name === '') {
        flashSet('danger', 'Folder name cannot be empty.');
        redirect('?action=inbox');
    }
    try {
        $imap = $accountMgr->imapConnect($accountId);
        $imap->deleteFolder($name);
        $imap->disconnect();
        unset($_SESSION['unified_folders'], $_SESSION['unified_account_folders']);
        flashSet('success', 'Folder "' . htmlspecialchars($name) . '" deleted.');
    } catch (RuntimeException $e) {
        error_log('Folder deletion failed for user ' . $userId . ': ' . $e->getMessage());
        flashSet('danger', 'Could not delete folder. Please try again later.');
    }
    redirect('?action=inbox');
}

if ($action === 'empty_folder' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $folder = trim((string) ($_POST['folder'] ?? $currentFolder));
    try {
        $imap = $accountMgr->imapConnect($accountId);
        if (!folderExists($imap->getFolders(), $folder)) {
            $imap->disconnect();
            flashSet('danger', 'Selected folder is not available.');
            redirect('?action=inbox');
        }
        $imap->emptyFolder($folder);
        $imap->disconnect();
        syncFolderUnreadInSession($userId, $accountId, $folder, 0);
        flashSet('success', 'Folder "' . htmlspecialchars($folder) . '" emptied.');
    } catch (RuntimeException $e) {
        error_log('Folder empty failed for user ' . $userId . ': ' . $e->getMessage());
        flashSet('danger', 'Could not empty folder. Please try again later.');
    }
    redirect('?action=inbox&folder=' . urlencode($folder));
}

if ($action === 'move_all_to_trash' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $folder = trim((string) ($_POST['folder'] ?? $currentFolder));
    if (isAjax() && $folder === $currentFolder) {
        $rawBody = file_get_contents('php://input');
        $jsonBody = ($rawBody !== false && $rawBody !== '') ? json_decode($rawBody, true) : null;
        if (is_array($jsonBody) && isset($jsonBody['folder'])) {
            $folder = trim((string) $jsonBody['folder']);
        }
    }

    try {
        $imap = $accountMgr->imapConnect($accountId);
        $allFolders = $imap->getFolders();
        if (!folderExists($allFolders, $folder)) {
            $imap->disconnect();
            if (isAjax()) jsonResponse(['ok' => false, 'error' => 'Selected folder is not available.']);
            flashSet('danger', 'Selected folder is not available.');
            redirect('?action=inbox');
        }

        $trash = resolveTrashFolder($imap);
        if (isTrashFolderEquivalent($folder, $trash)) {
            $imap->disconnect();
            if (isAjax()) jsonResponse(['ok' => false, 'error' => 'Messages are already in Trash.']);
            flashSet('warning', 'Messages are already in Trash.');
            redirect('?action=inbox&folder=' . urlencode($folder));
        }

        if (!folderExists($allFolders, $trash)) {
            $imap->disconnect();
            if (isAjax()) jsonResponse(['ok' => false, 'error' => 'Trash folder was not found on the mail server.']);
            flashSet('danger', 'Trash folder was not found on the mail server.');
            redirect('?action=inbox&folder=' . urlencode($folder));
        }

        $sourceUids = $imap->getAllUids($folder);
        if (empty($sourceUids)) {
            $imap->disconnect();
            if (isAjax()) jsonResponse(['ok' => false, 'error' => 'There are no messages to move in this folder.']);
            flashSet('info', 'There are no messages to move in this folder.');
            redirect('?action=inbox&folder=' . urlencode($folder));
        }

        $beforeTrashUids = $imap->getAllUids($trash);
        $beforeTrashMap  = array_flip($beforeTrashUids);
        $trashValidity   = $imap->getUidValidity($trash);

        $movedCount = $imap->moveMessagesByUids($folder, $sourceUids, $trash);
        if ($movedCount === 0) {
            $imap->disconnect();
            if (isAjax()) jsonResponse(['ok' => false, 'error' => 'Could not move messages to Trash.']);
            flashSet('danger', 'Could not move messages to Trash.');
            redirect('?action=inbox&folder=' . urlencode($folder));
        }

        $afterTrashUids = $imap->getAllUids($trash);
        $movedTrashUids = [];
        foreach ($afterTrashUids as $tUid) {
            if (!isset($beforeTrashMap[$tUid])) {
                $movedTrashUids[] = $tUid;
            }
        }

        syncFolderUnreadInSession($userId, $accountId, $folder, $imap->getUnreadCount($folder));
        syncFolderUnreadInSession($userId, $accountId, $trash, $imap->getUnreadCount($trash));
        $sourceLabel = $imap->getFriendlyName($folder);
        $trashLabel  = $imap->getFriendlyName($trash);
        $imap->disconnect();

        $undoPayload = saveUndoMoveBatch(
            $userId,
            'trash',
            $folder,
            $sourceLabel,
            $trash,
            $trashLabel,
            $movedCount,
            !empty($movedTrashUids) ? [[
                'account_id'       => $accountId,
                'source_folder'    => $folder,
                'dest_folder'      => $trash,
                'dest_uidvalidity' => $trashValidity,
                'dest_uids'        => $movedTrashUids,
            ]] : []
        );

        if (isAjax()) {
            jsonResponse(['ok' => true, 'undo' => $undoPayload]);
        }
        if (empty($undoPayload['can_undo'])) {
            flashSet('success', $movedCount . ' message(s) moved to Trash.');
        }
        redirect('?action=inbox&folder=' . urlencode($folder));
    } catch (RuntimeException $e) {
        error_log('Move all to Trash failed for user ' . $userId . ': ' . $e->getMessage());
        if (isAjax()) {
            jsonResponse(['ok' => false, 'error' => 'Could not move messages to Trash. Please try again.']);
        }
        flashSet('danger', 'Could not move messages to Trash. Please try again.');
        redirect('?action=inbox&folder=' . urlencode($folder));
    }
}

if (($action === 'undo_move_batch' || $action === 'undo_move_all_to_trash') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = trim((string) ($_POST['token'] ?? ''));
    if ($token === '' && isAjax()) {
        $rawBody = file_get_contents('php://input');
        $jsonBody = ($rawBody !== false && $rawBody !== '') ? json_decode($rawBody, true) : null;
        if (is_array($jsonBody) && isset($jsonBody['token'])) {
            $token = trim((string) $jsonBody['token']);
        }
    }

    $batch = $_SESSION['wm_undo_move_batch'] ?? null;
    if (
        !is_array($batch)
        || $token === ''
        || !hash_equals((string) ($batch['token'] ?? ''), $token)
        || (int) ($batch['user_id'] ?? 0) !== $userId
    ) {
        if (isAjax()) jsonResponse(['ok' => false, 'error' => 'Undo session is no longer available.']);
        flashSet('warning', 'Undo session is no longer available.');
        redirect('?action=inbox');
    }

    $sourceFolder = (string) ($batch['source_folder'] ?? 'INBOX');
    $sourceLabel  = (string) ($batch['source_label'] ?? $sourceFolder);
    $destFolder   = (string) ($batch['dest_folder'] ?? 'Trash');
    $destLabel    = (string) ($batch['dest_label'] ?? $destFolder);
    $actionType   = (($batch['action_type'] ?? 'trash') === 'move') ? 'move' : 'trash';

    if (time() > (int) ($batch['expires_at'] ?? 0)) {
        unset($_SESSION['wm_undo_move_batch']);
        if (isAjax()) jsonResponse(['ok' => false, 'error' => 'Undo window expired (1 minute limit).']);
        flashSet('warning', 'Undo window expired (1 minute limit).');
        redirect('?action=inbox&folder=' . urlencode($sourceFolder));
    }

    $entries = is_array($batch['entries'] ?? null) ? $batch['entries'] : [];
    if (empty($entries)) {
        unset($_SESSION['wm_undo_move_batch']);
        if (isAjax()) jsonResponse(['ok' => false, 'error' => 'Could not determine moved messages to restore.']);
        flashSet('warning', 'Could not determine moved messages to restore.');
        redirect('?action=inbox&folder=' . urlencode($sourceFolder));
    }

    $restoredTotal = 0;
    $skippedState  = false;
    $byAccount     = [];
    foreach ($entries as $entry) {
        if (!is_array($entry)) continue;
        $eAcc = (int) ($entry['account_id'] ?? 0);
        if ($eAcc <= 0 || !$accountMgr->belongsToUser($eAcc, $userId)) {
            continue;
        }
        $byAccount[$eAcc][] = $entry;
    }

    try {
        foreach ($byAccount as $eAcc => $accEntries) {
            $imap = null;
            try {
                $imap = $accountMgr->imapConnect((int) $eAcc);
                $allFolders = $imap->getFolders();
                foreach ($accEntries as $entry) {
                    $eSrc      = (string) ($entry['source_folder'] ?? '');
                    $eDst      = (string) ($entry['dest_folder'] ?? '');
                    $eValid    = (int) ($entry['dest_uidvalidity'] ?? 0);
                    $eUids     = is_array($entry['dest_uids'] ?? null) ? $entry['dest_uids'] : [];
                    if ($eSrc === '' || $eDst === '' || empty($eUids)) {
                        continue;
                    }
                    if (!folderExists($allFolders, $eDst) || !folderExists($allFolders, $eSrc)) {
                        $skippedState = true;
                        continue;
                    }
                    $curValid = $imap->getUidValidity($eDst);
                    if ($eValid > 0 && $curValid > 0 && $eValid !== $curValid) {
                        $skippedState = true;
                        continue;
                    }
                    $restoredTotal += $imap->moveMessagesByUids($eDst, $eUids, $eSrc);
                    syncFolderUnreadInSession($userId, (int) $eAcc, $eSrc, $imap->getUnreadCount($eSrc));
                    syncFolderUnreadInSession($userId, (int) $eAcc, $eDst, $imap->getUnreadCount($eDst));
                }
                $imap->disconnect();
            } catch (RuntimeException $innerErr) {
                if ($imap !== null) {
                    try { $imap->disconnect(); } catch (Throwable $ignored) {}
                }
                throw $innerErr;
            }
        }
        unset($_SESSION['wm_undo_move_batch']);

        if ($restoredTotal === 0 && $skippedState) {
            $warn = 'Folder state changed; automatic restore was skipped for safety.';
            if (isAjax()) jsonResponse(['ok' => false, 'error' => $warn]);
            flashSet('warning', $warn);
            redirect('?action=inbox&folder=' . urlencode($sourceFolder));
        }

        $singleAccountRestore = count($byAccount) === 1;
        $firstAccountId = $singleAccountRestore ? (int) array_key_first($byAccount) : $accountId;
        $redirectUrl = (!$singleAccountRestore || $firstAccountId !== $accountId)
            ? '?action=unified&ufolder=inbox'
            : '?action=inbox&folder=' . urlencode($sourceFolder);

        if (isAjax()) {
            jsonResponse([
                'ok'            => true,
                'restored'      => $restoredTotal,
                'action_type'   => $actionType,
                'source_folder' => $sourceFolder,
                'source_label'  => $sourceLabel,
                'dest_folder'   => $destFolder,
                'dest_label'    => $destLabel,
                'redirect'      => $redirectUrl,
            ]);
        }
        flashSet('success', $restoredTotal . ' message(s) restored to "' . $sourceLabel . '".');
        redirect($redirectUrl);
    } catch (RuntimeException $e) {
        error_log('Undo move batch failed for user ' . $userId . ': ' . $e->getMessage());
        if (isAjax()) jsonResponse(['ok' => false, 'error' => 'Could not restore messages. Please check the destination folder manually.']);
        flashSet('danger', 'Could not restore messages. Please check the destination folder manually.');
        redirect('?action=inbox&folder=' . urlencode($sourceFolder));
    }
}

// ── Contacts ──────────────────────────────────────────────────────────────────
if ($action === 'contacts_list' && isAjax()) {
    $contactMgr = new Contact($userId);
    jsonResponse(['ok' => true, 'contacts' => $contactMgr->list()]);
}

if ($action === 'contacts_add' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $phone   = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $notes   = trim($_POST['notes'] ?? '');
    
    if ($name === '' || $email === '') {
        if (isAjax()) jsonResponse(['ok' => false, 'error' => 'Name and email are required.']);
        flashSet('danger', 'Name and email are required.');
        safeRedirectBack('?action=inbox');
    }
    
    $contactMgr = new Contact($userId);
    $contactMgr->add($name, $email, $phone, $address, $notes);
    
    if (isAjax()) jsonResponse(['ok' => true]);
    flashSet('success', 'Contact added.');
    safeRedirectBack('?action=inbox');
}

if ($action === 'contacts_edit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id      = (int) ($_POST['id'] ?? 0);
    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $phone   = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $notes   = trim($_POST['notes'] ?? '');
    
    if ($id === 0 || $name === '' || $email === '') {
        if (isAjax()) jsonResponse(['ok' => false, 'error' => 'ID, name and email are required.']);
        flashSet('danger', 'ID, name and email are required.');
        safeRedirectBack('?action=inbox');
    }
    
    $contactMgr = new Contact($userId);
    $contactMgr->edit($id, $name, $email, $phone, $address, $notes);
    
    if (isAjax()) jsonResponse(['ok' => true]);
    flashSet('success', 'Contact updated.');
    safeRedirectBack('?action=inbox');
}

if ($action === 'contacts_delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) ($_POST['id'] ?? 0);
    $contactMgr = new Contact($userId);
    $contactMgr->delete($id);
    
    if (isAjax()) jsonResponse(['ok' => true]);
    flashSet('success', 'Contact deleted.');
    safeRedirectBack('?action=inbox');
}

// ── Email Templates ───────────────────────────────────────────────────────────
if ($action === 'templates_list' && isAjax()) {
    $tplMgr = new EmailTemplate($userId);
    $list   = $tplMgr->list();
    foreach ($list as &$tpl) {
        if (!empty($tpl['body_html'])) {
            $tpl['body_html'] = sanitizeHtml((string) $tpl['body_html'], true, 'light', false, true);
        }
    }
    unset($tpl);
    jsonResponse(['ok' => true, 'templates' => $list]);
}

if ($action === 'templates_add' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim((string) ($_POST['name'] ?? ''));
    $subject  = trim((string) ($_POST['subject'] ?? ''));
    $rawBody  = (string) ($_POST['body_html'] ?? '');
    $bodyHtml = sanitizeHtml($rawBody, true, 'light', false, true);

    if ($name === '') {
        if (isAjax()) jsonResponse(['ok' => false, 'error' => 'Template name is required.']);
        flashSet('danger', 'Template name is required.');
        safeRedirectBack('?action=compose');
    }

    $tplMgr = new EmailTemplate($userId);
    $newId  = $tplMgr->add($name, $subject, $bodyHtml);

    if (isAjax()) jsonResponse(['ok' => true, 'id' => $newId, 'template' => $tplMgr->get($newId)]);
    flashSet('success', 'Template saved.');
    safeRedirectBack('?action=compose');
}

if ($action === 'templates_edit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id       = (int) ($_POST['id'] ?? 0);
    $name     = trim((string) ($_POST['name'] ?? ''));
    $subject  = trim((string) ($_POST['subject'] ?? ''));
    $rawBody  = (string) ($_POST['body_html'] ?? '');
    $bodyHtml = sanitizeHtml($rawBody, true, 'light', false, true);

    if ($id <= 0 || $name === '') {
        if (isAjax()) jsonResponse(['ok' => false, 'error' => 'Template ID and name are required.']);
        flashSet('danger', 'Template ID and name are required.');
        safeRedirectBack('?action=compose');
    }

    $tplMgr = new EmailTemplate($userId);
    if (!$tplMgr->get($id)) {
        if (isAjax()) jsonResponse(['ok' => false, 'error' => 'Template not found.']);
        flashSet('danger', 'Template not found.');
        safeRedirectBack('?action=compose');
    }
    $tplMgr->edit($id, $name, $subject, $bodyHtml);

    if (isAjax()) jsonResponse(['ok' => true, 'template' => $tplMgr->get($id)]);
    flashSet('success', 'Template updated.');
    safeRedirectBack('?action=compose');
}

if ($action === 'templates_delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id     = (int) ($_POST['id'] ?? 0);
    $tplMgr = new EmailTemplate($userId);
    $tplMgr->delete($id);

    if (isAjax()) jsonResponse(['ok' => true]);
    flashSet('success', 'Template deleted.');
    safeRedirectBack('?action=compose');
}

// ── Inbox ─────────────────────────────────────────────────────────────────────
if ($action === 'inbox' || $action === 'search') {
    $page    = max(1, (int) ($_GET['page'] ?? 1));
    $mailData = [];

    $imap = null;
    $isTrash = false;
    $isSpam = false;
    $isDrafts = false;
    try {
        $imap = $accountMgr->imapConnect($accountId);
        $mailData = $imap->getMessages($currentFolder, $page, 30, $mailFilter);
        $trash = resolveTrashFolder($imap);
        $isTrash = isTrashFolderEquivalent($currentFolder, $trash);
        $isSpam = in_array(strtoupper($currentFolder), ['SPAM', 'JUNK', 'JUNK E-MAIL'], true);
        $isDrafts = isDraftsFolderEquivalent($currentFolder, $imap);
        $imap->disconnect();
    } catch (RuntimeException $e) {
        $errorMsg = $e->getMessage();
        error_log('Inbox load failed for user ' . $userId . ', account ' . $accountId . ': ' . $errorMsg);
        if (str_contains(strtolower($errorMsg), 'auth') || str_contains(strtolower($errorMsg), 'login') || str_contains(strtolower($errorMsg), 'credential')) {
            $accountMgr->setValidationStatus($accountId, 'invalid');
        }
        $flash = ['type' => 'danger', 'message' => 'Unable to load messages. Please check your account settings.'];
    }

    render('inbox', $layoutCommon + [
        'mailData'     => $mailData,
        'folder'       => $currentFolder,
        'mailFilter'   => $mailFilter,
        'isTrash'      => $isTrash,
        'isSpam'       => $isSpam,
        'isDrafts'     => $isDrafts,
        'pageTitle'    => pageTitle($imap ? $imap->getFriendlyName($currentFolder) : $currentFolder),
    ]);
    exit;
}

// ── Unified Mailbox (multi-account) ───────────────────────────────────────────
if ($action === 'unified') {
    if (count($accounts) <= 1) {
        if ($preImap !== null) {
            try { $preImap->disconnect(); } catch (Throwable $e) {}
        }
        redirect('?action=inbox');
    }

    $ufolder     = normalizeUnifiedFolder((string) ($_GET['ufolder'] ?? 'inbox'));
    $page        = max(1, (int) ($_GET['page'] ?? 1));
    $perPage     = 30;
    $fetchLimit  = $page * $perPage;
    $allMessages = [];
    $totalCount  = 0;
    $unifiedErrors = [];

    // If flash came solely from the stale pre-check on invalid status, let live multi-account check report errors cleanly
    if (!$hadSessionFlash) {
        $flash = null;
    }

    $folderLabels = [
        'inbox'   => 'Inbox',
        'sent'    => 'Sent',
        'spam'    => 'Spam',
        'trash'   => 'Trash',
        'drafts'  => 'Drafts',
        'archive' => 'Archive',
    ];

    $unifiedFoldersMap = [
        'inbox' => ['key' => 'inbox', 'label' => 'Inbox', 'unread' => 0],
        'sent'  => ['key' => 'sent',  'label' => 'Sent',  'unread' => 0],
        'spam'  => ['key' => 'spam',  'label' => 'Spam',  'unread' => 0],
        'trash' => ['key' => 'trash', 'label' => 'Trash', 'unread' => 0],
    ];
    $unifiedAccountFolders = [];

    foreach ($accounts as &$acc) {
        $accId    = (int) $acc['id'];
        $accLabel = ($acc['label'] ?? '') !== '' ? $acc['label'] : $acc['email'];
        $accEmail = (string) ($acc['email'] ?? '');
        $accImap  = null;

        try {
            if ($accId === $accountId && $preImap !== null) {
                $accImap = $preImap;
                $preImap = null;
            } elseif ($accId === $accountId && $preImapError !== null) {
                throw new RuntimeException($preImapError);
            } else {
                $accImap = $accountMgr->imapConnect($accId);
            }

            if (($acc['validation_status'] ?? '') === 'invalid') {
                $accountMgr->setValidationStatus($accId, 'valid');
                $acc['validation_status'] = 'valid';
            }

            if ($accId === $accountId && !empty($folders)) {
                $accFolders = $folders;
            } else {
                $accFolders = $accImap->getFolders();
                if (count($accFolders) <= 100) {
                    foreach ($accFolders as &$af) {
                        $af['unread'] = $accImap->getUnreadCount($af['name']);
                    }
                    unset($af);
                }
                usort($accFolders, static function (array $a, array $b): int {
                    $aIsInbox = strtoupper((string) ($a['name'] ?? '')) === 'INBOX';
                    $bIsInbox = strtoupper((string) ($b['name'] ?? '')) === 'INBOX';
                    if ($aIsInbox !== $bIsInbox) {
                        return $aIsInbox ? -1 : 1;
                    }
                    return strnatcasecmp((string) ($a['display'] ?? ''), (string) ($b['display'] ?? ''));
                });
            }

            $accUnreadTotal = 0;
            foreach ($accFolders as $af) {
                $afUnread = (int) ($af['unread'] ?? 0);
                $accUnreadTotal += $afUnread;
                $cls = classifyFolderForUnified($af);
                if ($cls === null) {
                    continue;
                }
                $uKey = $cls['key'];
                if (!isset($unifiedFoldersMap[$uKey])) {
                    $unifiedFoldersMap[$uKey] = [
                        'key'    => $uKey,
                        'label'  => $cls['label'],
                        'unread' => 0,
                    ];
                }
                $unifiedFoldersMap[$uKey]['unread'] += $afUnread;
            }

            $unifiedAccountFolders[] = [
                'account_id'    => $accId,
                'label'         => $accLabel,
                'email'         => $accEmail,
                'folders'       => $accFolders,
                'unread_total'  => $accUnreadTotal,
                'error'         => null,
            ];

            $targetFolders = resolveUnifiedFoldersForAccount($accImap, $ufolder, $accFolders);
            foreach ($targetFolders as $targetFolder) {
                $res = $accImap->getMessages($targetFolder, 1, $fetchLimit, $mailFilter);
                $totalCount += (int) ($res['total'] ?? 0);
                foreach (($res['messages'] ?? []) as $msg) {
                    $msg['account_id']     = $accId;
                    $msg['account_label']  = $accLabel;
                    $msg['account_email']  = $accEmail;
                    $msg['account_folder'] = $targetFolder;
                    $allMessages[] = $msg;
                }
            }

            $accImap->disconnect();
            $accImap = null;
        } catch (RuntimeException $e) {
            if ($accImap !== null) {
                try { $accImap->disconnect(); } catch (Throwable $ignored) {}
            }
            $errorMsg = $e->getMessage();
            error_log('Unified mailbox load failed for user ' . $userId . ', account ' . $accId . ' (' . $accEmail . '): ' . $errorMsg);
            $isAuth = isImapAuthError($errorMsg);
            if ($isAuth) {
                $accountMgr->setValidationStatus($accId, 'invalid');
                $acc['validation_status'] = 'invalid';
            }
            $errText = $isAuth
                ? 'Authentication failed for this account. Please check your settings.'
                : 'Unable to load messages. Please check your account settings.';
            $unifiedErrors[] = [
                'account_id'    => $accId,
                'account_label' => $accLabel,
                'account_email' => $accEmail,
                'is_auth'       => $isAuth,
                'message'       => $errText,
            ];
            $unifiedAccountFolders[] = [
                'account_id'   => $accId,
                'label'        => $accLabel,
                'email'        => $accEmail,
                'folders'      => ($accId === $accountId) ? $folders : [],
                'unread_total' => 0,
                'error'        => $errText,
            ];
        }
    }
    unset($acc);

    $unifiedFolders = array_values($unifiedFoldersMap);
    $coreOrder = ['inbox' => 0, 'sent' => 1, 'spam' => 2, 'trash' => 3, 'drafts' => 4, 'archive' => 5];
    usort($unifiedFolders, static function (array $a, array $b) use ($coreOrder): int {
        $oa = $coreOrder[$a['key']] ?? 99;
        $ob = $coreOrder[$b['key']] ?? 99;
        if ($oa !== $ob) {
            return $oa <=> $ob;
        }
        return strnatcasecmp($a['label'], $b['label']);
    });

    $_SESSION['unified_folders'] = [
        'user_id' => $userId,
        'folders' => $unifiedFolders,
    ];
    $_SESSION['unified_account_folders'] = [
        'user_id'  => $userId,
        'accounts' => $unifiedAccountFolders,
    ];

    if ($preImap !== null) {
        try { $preImap->disconnect(); } catch (Throwable $e) {}
    }

    // Refresh currentAccount & layoutCommon after live validation status updates
    foreach ($accounts as $acc) {
        if ((int)$acc['id'] === $accountId) {
            $currentAccount = $acc;
            break;
        }
    }
    $layoutCommon['accounts']              = $accounts;
    $layoutCommon['currentAccount']        = $currentAccount;
    $layoutCommon['flash']                 = $flash;
    $layoutCommon['unifiedFolders']        = $unifiedFolders;
    $layoutCommon['unifiedAccountFolders'] = $unifiedAccountFolders;

    $activeFolderLabel = $folderLabels[$ufolder] ?? ($unifiedFoldersMap[$ufolder]['label'] ?? ucfirst(str_replace('custom:', '', $ufolder)));

    usort($allMessages, static function (array $a, array $b) use ($mailFilter): int {
        if ($mailFilter === 'unread_first') {
            $aRead = !empty($a['is_read']) ? 1 : 0;
            $bRead = !empty($b['is_read']) ? 1 : 0;
            if ($aRead !== $bRead) {
                return $aRead <=> $bRead;
            }
        }
        $cmp = ((int) ($b['timestamp'] ?? 0)) <=> ((int) ($a['timestamp'] ?? 0));
        if ($cmp !== 0) {
            return $cmp;
        }
        return ((int) ($b['msg_no'] ?? 0)) <=> ((int) ($a['msg_no'] ?? 0));
    });

    $pages = $totalCount > 0 ? (int) ceil($totalCount / $perPage) : 0;
    if ($pages > 0 && $page > $pages) {
        $page = $pages;
    }
    $offset       = ($page - 1) * $perPage;
    $pageMessages = array_slice($allMessages, $offset, $perPage);

    render('unified', $layoutCommon + [
        'messages'       => $pageMessages,
        'total'          => $totalCount,
        'page'           => $page,
        'pages'          => $pages,
        'ufolder'        => $ufolder,
        'mailFilter'     => $mailFilter,
        'folderLabel'    => $activeFolderLabel,
        'unifiedFolders' => $unifiedFolders,
        'unifiedErrors'  => $unifiedErrors,
        'pageTitle'      => pageTitle('Unified – ' . $activeFolderLabel),
    ]);
    exit;
}

// ── Unified Bulk Actions (AJAX) ───────────────────────────────────────────────
if ($action === 'unified_bulk' && isAjax() && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body  = json_decode(file_get_contents('php://input'), true) ?? [];
    $act   = (string) ($body['action'] ?? '');
    $items = is_array($body['items'] ?? null) ? $body['items'] : [];

    if (!in_array($act, ['read', 'unread', 'delete'], true) || empty($items)) {
        jsonResponse(['ok' => false, 'error' => 'Invalid unified bulk request.']);
    }

    $grouped = [];
    foreach ($items as $item) {
        if (!is_array($item)) continue;
        $tAccId  = (int) ($item['account_id'] ?? 0);
        $tFolder = (string) ($item['folder'] ?? 'INBOX');
        $tUid    = (int) ($item['uid'] ?? 0);
        if ($tAccId <= 0 || $tUid <= 0 || !$accountMgr->belongsToUser($tAccId, $userId)) {
            continue;
        }
        $grouped[$tAccId][$tFolder][] = $tUid;
    }

    if (empty($grouped)) {
        jsonResponse(['ok' => false, 'error' => 'No valid messages selected.']);
    }

    $errors = [];
    $succeeded = 0;
    $movedTotal = 0;
    $undoEntries = [];
    $firstSrcFolder = '';
    $firstSrcLabel  = '';
    $firstTrashLabel = 'Trash';
    foreach ($grouped as $tAccId => $byFolder) {
        $tImap = null;
        try {
            $tImap = $accountMgr->imapConnect((int) $tAccId);
            $trash = $act === 'delete' ? resolveTrashFolder($tImap) : '';
            foreach ($byFolder as $tFolder => $uids) {
                $validFolder = validateSourceFolder($tImap, $tFolder);
                if ($act === 'delete') {
                    $inTrash = isTrashFolderEquivalent($validFolder, $trash);
                    if ($inTrash) {
                        foreach ($uids as $uid) {
                            moveToTrashOrDeleteByUid($tImap, $validFolder, (int) $uid, $trash, true);
                            $succeeded++;
                        }
                    } else {
                        $beforeTrashMap = array_flip($tImap->getAllUids($trash));
                        $trashValidity  = $tImap->getUidValidity($trash);
                        $movedHere      = $tImap->moveMessagesByUids($validFolder, $uids, $trash);
                        $succeeded     += $movedHere;
                        $movedTotal    += $movedHere;
                        if ($movedHere > 0) {
                            if ($firstSrcFolder === '') {
                                $firstSrcFolder  = $validFolder;
                                $firstSrcLabel   = $tImap->getFriendlyName($validFolder);
                                $firstTrashLabel = $tImap->getFriendlyName($trash);
                            }
                            $afterTrashUids = $tImap->getAllUids($trash);
                            $newTrashUids   = [];
                            foreach ($afterTrashUids as $tUid) {
                                if (!isset($beforeTrashMap[$tUid])) {
                                    $newTrashUids[] = $tUid;
                                }
                            }
                            if (!empty($newTrashUids)) {
                                $undoEntries[] = [
                                    'account_id'       => (int) $tAccId,
                                    'source_folder'    => $validFolder,
                                    'dest_folder'      => $trash,
                                    'dest_uidvalidity' => $trashValidity,
                                    'dest_uids'        => $newTrashUids,
                                ];
                            }
                        }
                    }
                    syncFolderUnreadInSession($userId, (int) $tAccId, $validFolder, $tImap->getUnreadCount($validFolder));
                    if (!$inTrash && $trash !== $validFolder) {
                        syncFolderUnreadInSession($userId, (int) $tAccId, $trash, $tImap->getUnreadCount($trash));
                    }
                } else {
                    foreach ($uids as $uid) {
                        $tImap->markReadByUid($validFolder, (int) $uid, $act === 'read');
                        $succeeded++;
                    }
                    syncFolderUnreadInSession($userId, (int) $tAccId, $validFolder, $tImap->getUnreadCount($validFolder));
                }
            }
            $tImap->disconnect();
        } catch (RuntimeException $e) {
            if ($tImap !== null) {
                try { $tImap->disconnect(); } catch (Throwable $ignored) {}
            }
            error_log('Unified bulk action failed for user ' . $userId . ', account ' . $tAccId . ', action ' . $act . ': ' . $e->getMessage());
            $errors[] = 'Action failed for one of the accounts.';
        }
    }

    if ($succeeded === 0 && !empty($errors)) {
        jsonResponse(['ok' => false, 'error' => $errors[0]]);
    }
    $undoPayload = null;
    if ($act === 'delete' && $movedTotal > 0 && !empty($undoEntries)) {
        $srcLabel = count($undoEntries) > 1 ? 'Unified mailbox' : ($firstSrcLabel ?: 'Unified mailbox');
        $undoPayload = saveUndoMoveBatch($userId, 'trash', $firstSrcFolder ?: 'INBOX', $srcLabel, 'Trash', $firstTrashLabel, $movedTotal, $undoEntries);
    }
    jsonResponse(['ok' => true, 'errors' => $errors, 'undo' => $undoPayload]);
}

// ── View message ──────────────────────────────────────────────────────────────
if ($action === 'view') {
    $msgNo           = (int) ($_GET['msg'] ?? 0);
    $targetAccountId = resolveTargetAccountId($accountMgr, $userId, $accountId, isset($_GET['account_id']) ? (int)$_GET['account_id'] : null);
    $targetAccount   = null;
    foreach ($accounts as $acc) {
        if ((int)$acc['id'] === $targetAccountId) {
            $targetAccount = $acc;
            break;
        }
    }
    $message       = null;
    $isTrash       = false;
    $isDraft       = false;
    $targetFolders = $folders;

    try {
        $imap          = $accountMgr->imapConnect($targetAccountId);
        $targetFolders = $targetAccountId === $accountId ? $folders : $imap->getFolders();
        $message       = $imap->getMessage($currentFolder, $msgNo);
        $trash         = resolveTrashFolder($imap);
        $isTrash       = isTrashFolderEquivalent($currentFolder, $trash);
        $isDraft       = isDraftsFolderEquivalent($currentFolder, $imap);

        // Redirect to compose for drafts instead of simple view
        if ($isDraft) {
            $imap->disconnect(false);
            $folderEnc = urlencode($currentFolder);
            $extra = ($targetAccountId !== $accountId ? '&account_id=' . $targetAccountId : '')
                . ($fromUnified !== '' ? '&from_unified=' . urlencode($fromUnified) : '')
                . ($mailFilter !== 'all' ? '&filter=' . urlencode($mailFilter) : '');
            header('Location: ?action=compose&folder=' . $folderEnc . '&edit_draft=' . $msgNo . $extra);
            exit;
        }

        // Refresh unread count now that getMessage() has marked the message as \Seen
        $freshUnread = $imap->getUnreadCount($currentFolder);
        $imap->disconnect(false);

        if ($targetAccountId === $accountId) {
            foreach ($folders as &$fRef) {
                if (($fRef['name'] ?? '') === $currentFolder) {
                    $fRef['unread'] = $freshUnread;
                    break;
                }
            }
            unset($fRef);
            $layoutCommon['folders'] = $folders;
        }
        syncFolderUnreadInSession($userId, $targetAccountId, $currentFolder, $freshUnread);
        if (isset($_SESSION['unified_folders']['folders'])) {
            $layoutCommon['unifiedFolders'] = $_SESSION['unified_folders']['folders'];
        }
        if (isset($_SESSION['unified_account_folders']['accounts'])) {
            $layoutCommon['unifiedAccountFolders'] = $_SESSION['unified_account_folders']['accounts'];
        }
    } catch (RuntimeException $e) {
        error_log('Message load failed for user ' . $userId . ', account ' . $targetAccountId . ', folder ' . $currentFolder . ', msg ' . $msgNo . ': ' . $e->getMessage());
        if (isImapAuthError($e->getMessage())) {
            $accountMgr->setValidationStatus($targetAccountId, 'invalid');
        }
        flashSet('danger', 'Unable to load the selected message. Please try again later.');
        $filterQuery = $mailFilter !== 'all' ? '&filter=' . urlencode($mailFilter) : '';
        if ($fromUnified !== '') {
            redirect('?action=unified&ufolder=' . urlencode($fromUnified) . $filterQuery);
        }
        redirect('?action=inbox&folder=' . urlencode($currentFolder) . $filterQuery);
    }

    // Detect external images / URLs in HTML body
    $hasExternal = false;
    if (!empty($message['body_html'])) {
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $hasExternal = (bool) preg_match(
            '/\b(src|href)\s*=\s*["\']https?:\/\/(?!' . preg_quote($host, '/') . ')/i',
            $message['body_html']
        );
    }

    render('view', $layoutCommon + [
        'message'         => $message,
        'folder'          => $currentFolder,
        'targetFolders'   => $targetFolders,
        'targetAccountId' => $targetAccountId,
        'targetAccount'   => $targetAccount,
        'fromUnified'     => $fromUnified,
        'mailFilter'      => $mailFilter,
        'isTrash'         => $isTrash,
        'isDraft'         => $isDraft,
        'hasExternal'     => $hasExternal,
        'pageTitle'       => pageTitle($message['subject'] ?? 'View message'),
    ]);
    exit;
}

// ── Email body (rendered in sandboxed iframe) ─────────────────────────────────
if ($action === 'email_body') {
    $msgNo           = (int) ($_GET['msg']    ?? 0);
    $folder          = $_GET['folder'] ?? 'INBOX';
    $showImages      = !empty($_GET['images']) && $_GET['images'] === '1';
    $targetAccountId = resolveTargetAccountId($accountMgr, $userId, $accountId, isset($_GET['account_id']) ? (int)$_GET['account_id'] : null);
    $theme           = $session['theme'] ?? ($_COOKIE['wm_theme'] ?? 'system');

    // Release the PHP session file lock before blocking IMAP I/O so toggling
    // "Show images" never stalls behind an in-flight initial body fetch.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    try {
        $imap    = $accountMgr->imapConnect($targetAccountId);
        $folder  = validateSourceFolder($imap, $folder);
        $message = $imap->getMessage($folder, $msgNo);
        $imap->disconnect(false);
    } catch (Throwable $e) {
        error_log('Email body load failed for user ' . $userId . ', account ' . $targetAccountId . ', folder ' . $folder . ', msg ' . $msgNo . ': ' . $e->getMessage());
        http_response_code(500);
        exit('Error loading email content.');
    }

    if (!$message || !is_array($message)) {
        http_response_code(404);
        exit('Message not found.');
    }

    $html = $message['body_html'] ?? '';
    if (empty($html) && !empty($message['body_text'])) {
        $html = '<pre style="white-space:pre-wrap;word-break:break-word">' . htmlspecialchars($message['body_text']) . '</pre>';
    }

    $sanitized = sanitizeHtml($html, $showImages, $theme);

    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    // Strict CSP for the iframe content; restrict external images when they are not explicitly requested
    $imgSrc = $showImages ? "'self' data: https:" : "'self' data:";
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src {$imgSrc}; script-src 'none'; frame-ancestors 'self';");
    echo $sanitized;
    exit;
}

/**
 * Robust HTML sanitization for email bodies.
 */
function sanitizeHtmlFailClosed(string $html, bool $isOutgoing): string
{
    $safe = htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if ($isOutgoing) {
        return nl2br($safe);
    }
    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; script-src \'none\';"></head><body><pre style="white-space:pre-wrap;word-break:break-word;margin:0;padding:1.5rem;font-family:inherit">' . $safe . '</pre></body></html>';
}

function isSafeEmailHref(string $url): bool
{
    $decoded = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $clean   = strtolower((string) preg_replace('/[\x00-\x20\x7F]+/', '', $decoded));
    if ($clean === '') {
        return false;
    }
    if (str_starts_with($clean, '#')) {
        return true;
    }
    return (bool) preg_match('/^(https?:|mailto:|tel:)/i', $clean);
}

function isSafeCssUrl(string $url): bool
{
    $decoded = html_entity_decode(trim($url, " \t\n\r\0\x0B\"'"), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $clean   = strtolower((string) preg_replace('/[\x00-\x20\x7F]+/', '', $decoded));
    return (bool) preg_match('/^https?:\/\//i', $clean);
}

function sanitizeInlineCss(string $css, bool $showImages): string
{
    $css = preg_replace('/\/\*.*?\*\//s', '', $css) ?? '';
    $css = str_replace('\\', '', $css);
    $collapsed = strtolower((string) preg_replace('/[\x00-\x20\x7F]+/', '', $css));
    if (
        str_contains($collapsed, 'expression(')
        || str_contains($collapsed, 'javascript:')
        || str_contains($collapsed, 'vbscript:')
        || str_contains($collapsed, '-moz-binding')
        || str_contains($collapsed, 'behavior:')
    ) {
        return '';
    }

    static $allowedProps = [
        'color' => true,
        'background-color' => true,
        'background' => true,
        'font' => true,
        'font-family' => true,
        'font-size' => true,
        'font-weight' => true,
        'font-style' => true,
        'font-variant' => true,
        'text-align' => true,
        'text-decoration' => true,
        'text-indent' => true,
        'text-transform' => true,
        'line-height' => true,
        'letter-spacing' => true,
        'word-spacing' => true,
        'white-space' => true,
        'vertical-align' => true,
        'margin' => true,
        'margin-top' => true,
        'margin-right' => true,
        'margin-bottom' => true,
        'margin-left' => true,
        'padding' => true,
        'padding-top' => true,
        'padding-right' => true,
        'padding-bottom' => true,
        'padding-left' => true,
        'border' => true,
        'border-top' => true,
        'border-right' => true,
        'border-bottom' => true,
        'border-left' => true,
        'border-color' => true,
        'border-style' => true,
        'border-width' => true,
        'border-radius' => true,
        'border-collapse' => true,
        'border-spacing' => true,
        'width' => true,
        'min-width' => true,
        'max-width' => true,
        'height' => true,
        'min-height' => true,
        'max-height' => true,
        'display' => true,
        'float' => true,
        'clear' => true,
        'list-style' => true,
        'list-style-type' => true,
        'list-style-position' => true,
        'table-layout' => true,
        'word-break' => true,
        'overflow-wrap' => true,
        'word-wrap' => true,
        'opacity' => true,
        'box-sizing' => true,
        'visibility' => true,
    ];

    $safeDecls = [];
    foreach (explode(';', $css) as $decl) {
        $decl = trim($decl);
        if ($decl === '' || !str_contains($decl, ':')) {
            continue;
        }
        [$prop, $val] = explode(':', $decl, 2);
        $prop = strtolower(trim($prop));
        $val  = trim($val);
        if ($prop === '' || $val === '' || !isset($allowedProps[$prop])) {
            continue;
        }
        $valNorm = strtolower((string) preg_replace('/[\x00-\x20\x7F]+/', '', $val));
        if (
            str_contains($valNorm, 'expression(')
            || str_contains($valNorm, 'javascript:')
            || str_contains($valNorm, 'vbscript:')
            || str_contains($valNorm, '-moz-binding')
            || str_contains($valNorm, 'behavior:')
        ) {
            continue;
        }
        if ($prop === 'display') {
            $allowedDisplay = ['block', 'inline', 'inline-block', 'flex', 'inline-flex', 'grid', 'table', 'table-row', 'table-cell', 'table-header-group', 'table-row-group', 'table-footer-group', 'list-item', 'none'];
            if (!in_array(strtolower($val), $allowedDisplay, true)) {
                continue;
            }
        }
        if (preg_match('/url\s*\(/i', $val)) {
            if (!$showImages) {
                $val = preg_replace('/url\s*\([^)]*\)/i', 'none', $val) ?? 'none';
            } else {
                $val = preg_replace_callback('/url\s*\(([^)]*)\)/i', static function (array $m): string {
                    return isSafeCssUrl($m[1]) ? 'url(' . trim($m[1]) . ')' : 'none';
                }, $val) ?? 'none';
            }
        }
        $safeDecls[] = $prop . ': ' . $val;
    }

    return implode('; ', $safeDecls);
}

/**
 * Detects whether an HTML body references remote (http/https) images, either via <img src>,
 * legacy background attributes or CSS url(...) declarations. Used to decide whether to show
 * the "remote images blocked" banner. Conservative and read-only: it never alters the HTML.
 */
function htmlHasRemoteImages(string $html): bool
{
    if ($html === '') {
        return false;
    }
    $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $decoded = (string) preg_replace('/[\x00-\x20\x7F]+/', ' ', $decoded);
    if (preg_match('/<img\b[^>]*\ssrc\s*=\s*["\']?\s*https?:\/\//i', $decoded)) {
        return true;
    }
    if (preg_match('/\sbackground\s*=\s*["\']?\s*https?:\/\//i', $decoded)) {
        return true;
    }
    if (preg_match('/url\s*\(\s*["\']?\s*https?:\/\//i', $decoded)) {
        return true;
    }
    return false;
}

/**
 * Strict fail-closed, allowlist-based HTML sanitization for email bodies, drafts, and signatures.
 */
function sanitizeHtml(string $html, bool $showImages, string $theme, bool $stripRemoteImages = false, bool $isOutgoing = false): string
{
    if (trim($html) === '') {
        return '';
    }
    if (!class_exists('DOMDocument')) {
        return sanitizeHtmlFailClosed($html, $isOutgoing);
    }

    $theme = in_array($theme, ['light', 'dark', 'system'], true) ? $theme : 'system';

    try {
        $doc = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);

        $isFullDoc = str_contains(strtolower($html), '<html');
        if ($isFullDoc) {
            $success = $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NODEFDTD);
        } else {
            $success = $doc->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        }
        libxml_clear_errors();

        if (!$success || !$doc->documentElement) {
            return sanitizeHtmlFailClosed($html, $isOutgoing);
        }

        // Remove XML processing instructions (e.g., UTF-8 encoding PI)
        for ($i = $doc->childNodes->length - 1; $i >= 0; $i--) {
            $child = $doc->childNodes->item($i);
            if ($child && $child->nodeType === XML_PI_NODE && $child->parentNode) {
                $child->parentNode->removeChild($child);
            }
        }

        // Strip HTML comments (prevents comment-smuggling / parser-differential mXSS)
        $xpath = new DOMXPath($doc);
        $comments = $xpath->query('//comment()');
        if ($comments) {
            for ($i = $comments->length - 1; $i >= 0; $i--) {
                $c = $comments->item($i);
                if ($c && $c->parentNode) {
                    $c->parentNode->removeChild($c);
                }
            }
        }

        static $dropSubtreeTags = [
            'script', 'style', 'svg', 'math', 'iframe', 'frame', 'frameset',
            'object', 'embed', 'applet', 'noscript', 'noembed', 'noframes',
            'xmp', 'plaintext', 'template', 'title',
            'meta', 'link', 'base', 'form', 'input', 'button', 'select',
            'option', 'optgroup', 'textarea', 'keygen', 'audio', 'video',
            'source', 'track', 'canvas', 'map', 'area', 'xml',
        ];

        static $allowedTags = [
            'html' => true, 'head' => true, 'body' => true, 'div' => true, 'span' => true,
            'p' => true, 'br' => true, 'hr' => true, 'wbr' => true,
            'b' => true, 'strong' => true, 'i' => true, 'em' => true, 'u' => true,
            's' => true, 'strike' => true, 'del' => true, 'ins' => true,
            'sub' => true, 'sup' => true, 'small' => true, 'big' => true, 'mark' => true,
            'code' => true, 'pre' => true, 'kbd' => true, 'samp' => true, 'var' => true,
            'blockquote' => true, 'q' => true, 'cite' => true, 'abbr' => true, 'acronym' => true,
            'dfn' => true, 'time' => true, 'address' => true, 'center' => true, 'font' => true,
            'h1' => true, 'h2' => true, 'h3' => true, 'h4' => true, 'h5' => true, 'h6' => true,
            'ul' => true, 'ol' => true, 'li' => true, 'dl' => true, 'dt' => true, 'dd' => true,
            'a' => true, 'img' => true, 'table' => true, 'caption' => true,
            'colgroup' => true, 'col' => true, 'thead' => true, 'tbody' => true, 'tfoot' => true,
            'tr' => true, 'th' => true, 'td' => true, 'figure' => true, 'figcaption' => true,
            'header' => true, 'footer' => true, 'section' => true, 'article' => true,
            'aside' => true, 'main' => true, 'nav' => true,
        ];

        // 1. Drop executable / dangerous subtrees completely
        foreach ($dropSubtreeTags as $tag) {
            $nodes = $doc->getElementsByTagName($tag);
            while ($nodes && $nodes->length > 0) {
                $node = $nodes->item(0);
                if ($node && $node->parentNode) {
                    $node->parentNode->removeChild($node);
                } else {
                    break;
                }
            }
        }

        // 2. Unwrap any non-allowlisted elements while preserving safe text/children
        $allElements = $doc->getElementsByTagName('*');
        for ($i = $allElements->length - 1; $i >= 0; $i--) {
            $el = $allElements->item($i);
            if (!$el || !($el instanceof DOMElement)) {
                continue;
            }
            $tagName = strtolower($el->tagName);
            if (!isset($allowedTags[$tagName])) {
                if ($el->parentNode) {
                    while ($el->firstChild) {
                        $el->parentNode->insertBefore($el->firstChild, $el);
                    }
                    $el->parentNode->removeChild($el);
                }
            }
        }

        // 3. Attribute allowlist per tag
        static $globalAttrs = [
            'dir' => true, 'lang' => true, 'title' => true, 'align' => true,
            'valign' => true, 'width' => true, 'height' => true, 'style' => true,
            'class' => true,
        ];
        static $tagAttrs = [
            'a'          => ['href' => true, 'target' => true, 'rel' => true, 'name' => true],
            'img'        => ['src' => true, 'alt' => true, 'width' => true, 'height' => true, 'border' => true, 'hspace' => true, 'vspace' => true, 'referrerpolicy' => true, 'data-blocked-src' => true],
            'table'      => ['border' => true, 'cellpadding' => true, 'cellspacing' => true, 'width' => true, 'height' => true, 'bgcolor' => true, 'align' => true, 'summary' => true],
            'td'         => ['colspan' => true, 'rowspan' => true, 'width' => true, 'height' => true, 'bgcolor' => true, 'align' => true, 'valign' => true, 'nowrap' => true, 'scope' => true, 'headers' => true],
            'th'         => ['colspan' => true, 'rowspan' => true, 'width' => true, 'height' => true, 'bgcolor' => true, 'align' => true, 'valign' => true, 'nowrap' => true, 'scope' => true, 'headers' => true],
            'tr'         => ['align' => true, 'valign' => true, 'bgcolor' => true],
            'thead'      => ['align' => true, 'valign' => true, 'bgcolor' => true],
            'tbody'      => ['align' => true, 'valign' => true, 'bgcolor' => true],
            'tfoot'      => ['align' => true, 'valign' => true, 'bgcolor' => true],
            'col'        => ['span' => true, 'width' => true, 'align' => true, 'valign' => true],
            'colgroup'   => ['span' => true, 'width' => true, 'align' => true, 'valign' => true],
            'ol'         => ['start' => true, 'type' => true, 'reversed' => true],
            'ul'         => ['type' => true],
            'li'         => ['type' => true, 'value' => true],
            'font'       => ['color' => true, 'face' => true, 'size' => true],
            'hr'         => ['width' => true, 'size' => true, 'color' => true, 'noshade' => true],
            'blockquote' => ['cite' => true],
            'body'       => ['bgcolor' => true, 'text' => true, 'link' => true, 'vlink' => true, 'alink' => true, 'leftmargin' => true, 'topmargin' => true, 'marginwidth' => true, 'marginheight' => true],
        ];

        $allElements = $doc->getElementsByTagName('*');
        for ($i = $allElements->length - 1; $i >= 0; $i--) {
            $el = $allElements->item($i);
            if (!$el || !($el instanceof DOMElement) || !$el->hasAttributes()) {
                continue;
            }
            $tagName = strtolower($el->tagName);
            $allowedForTag = $tagAttrs[$tagName] ?? [];
            $attrNames = [];
            foreach ($el->attributes as $attr) {
                $attrNames[] = $attr->nodeName;
            }
            foreach ($attrNames as $attrName) {
                $attrLower = strtolower($attrName);
                if (!isset($globalAttrs[$attrLower]) && !isset($allowedForTag[$attrLower])) {
                    $el->removeAttribute($attrName);
                    continue;
                }
                if ($attrLower === 'style') {
                    $cleanStyle = sanitizeInlineCss($el->getAttribute($attrName), $showImages);
                    if ($cleanStyle === '') {
                        $el->removeAttribute($attrName);
                    } else {
                        $el->setAttribute('style', $cleanStyle);
                    }
                } elseif ($attrLower === 'class') {
                    $cleanClass = trim((string) preg_replace('/[^a-zA-Z0-9_\-\s]/', '', $el->getAttribute($attrName)));
                    if ($cleanClass === '') {
                        $el->removeAttribute($attrName);
                    } else {
                        $el->setAttribute('class', $cleanClass);
                    }
                }
            }
        }

        // 4. Sanitize links
        foreach ($doc->getElementsByTagName('a') as $a) {
            if (!($a instanceof DOMElement)) {
                continue;
            }
            $href = trim($a->getAttribute('href'));
            if ($href === '' || !isSafeEmailHref($href)) {
                $a->setAttribute('href', '#');
            }
            $a->setAttribute('target', '_blank');
            $a->setAttribute('rel', 'noopener noreferrer');
        }

        // 5. Sanitize images (allow https/http, cid:, safe raster data URIs; block SVG data URIs)
        $imgs = $doc->getElementsByTagName('img');
        $blockedPlaceholder = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
        for ($i = $imgs->length - 1; $i >= 0; $i--) {
            $img = $imgs->item($i);
            if (!($img instanceof DOMElement) || !$img->parentNode) {
                continue;
            }
            $src = trim($img->getAttribute('src'));
            $srcClean = strtolower((string) preg_replace('/[\x00-\x20\x7F]+/', '', html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            $isRemote = (bool) preg_match('/^https?:\/\//i', $srcClean);
            $isCid    = str_starts_with($srcClean, 'cid:');
            $isSafeRasterData = (bool) preg_match('/^data:image\/(png|jpeg|jpg|gif|webp);base64,[a-z0-9+\/=]+$/i', $srcClean);

            if ($stripRemoteImages && $isRemote) {
                $img->parentNode->removeChild($img);
                continue;
            }

            if (!$isRemote && !$isCid && !$isSafeRasterData) {
                $img->removeAttribute('src');
                $img->removeAttribute('data-blocked-src');
                continue;
            }

            if (!$showImages && $isRemote) {
                $img->setAttribute('data-blocked-src', $src);
                $img->setAttribute('src', $blockedPlaceholder);
                $img->setAttribute('alt', '[Blocked Image]');
                $img->setAttribute('title', 'This remote image was blocked for your privacy. Use the "Allow images" button to see it.');
                $img->setAttribute('class', trim($img->getAttribute('class') . ' wm-blocked-image'));
            }
            $img->setAttribute('referrerpolicy', 'no-referrer');
        }

        if (!$isOutgoing) {
            $head = $doc->getElementsByTagName('head')->item(0);
            if (!$head) {
                $head = $doc->createElement('head');
                if ($doc->documentElement->firstChild) {
                    $doc->documentElement->insertBefore($head, $doc->documentElement->firstChild);
                } else {
                    $doc->documentElement->appendChild($head);
                }
            }

            $metaCharset = $doc->createElement('meta');
            $metaCharset->setAttribute('charset', 'UTF-8');
            $head->appendChild($metaCharset);

            $imgCsp = $showImages ? "'self' data: https:" : "'self' data:";
            $metaCsp = $doc->createElement('meta');
            $metaCsp->setAttribute('http-equiv', 'Content-Security-Policy');
            $metaCsp->setAttribute('content', "default-src 'none'; style-src 'unsafe-inline'; img-src {$imgCsp}; script-src 'none';");
            $head->appendChild($metaCsp);

            $base = $doc->createElement('base');
            $base->setAttribute('target', '_blank');
            $base->setAttribute('rel', 'noopener noreferrer');
            $head->appendChild($base);

            $lightBg = '#ffffff';
            $lightColor = '#1a2332';
            $darkBg = '#161b22';
            $darkColor = '#e6edf3';

            $styleStr = '
                :root {
                    --bg: ' . $lightBg . ';
                    --color: ' . $lightColor . ';
                    color-scheme: light;
                }
                [data-theme="dark"] {
                    --bg: ' . $darkBg . ';
                    --color: ' . $darkColor . ';
                    color-scheme: dark;
                }
                @media (prefers-color-scheme: dark) {
                    :root:not([data-theme="light"]) {
                        --bg: ' . $darkBg . ';
                        --color: ' . $darkColor . ';
                        color-scheme: dark;
                    }
                }
                html, body {
                    margin: 0;
                    padding: 0;
                    height: auto !important;
                    min-height: 100%;
                    overflow-x: auto;
                    overflow-y: visible;
                    background: var(--bg);
                    color: var(--color);
                }
                #wm-shadow-wrapper {
                    min-height: 100%;
                    display: block;
                    padding: 2rem;
                    box-sizing: border-box;
                    width: 100%;
                    max-width: 100%;
                    background: #ffffff;
                    color: #1a2332;
                    transition: background-color .2s, color .2s;
                }
                body {
                    padding: 0;
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
                    font-size: .95rem;
                    line-height: 1.6;
                    word-break: break-word;
                    overflow-wrap: anywhere;
                    max-width: 100%;
                    margin: 0 auto;
                }
                * {
                    box-sizing: border-box;
                    overflow-wrap: anywhere !important;
                    word-break: break-word !important;
                }
                pre, code {
                    white-space: pre-wrap !important;
                    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
                }
                pre { margin: 0; }
                blockquote {
                    margin: 0;
                    padding-left: 1rem;
                    border-left: 3px solid #d8e0e8;
                }
                img, table { max-width: 100% !important; height: auto !important; }
                table { border-collapse: collapse; }
                a { color: #388bfd; }
                img.wm-blocked-image {
                    display: inline-block;
                    min-width: 110px;
                    min-height: 24px;
                    padding: 2px 6px;
                    border: 1px dashed #94a3b8;
                    border-radius: 4px;
                    background: #f1f5f9;
                    color: #475569;
                    font-size: 0.75rem;
                    vertical-align: middle;
                }
                @media (max-width: 600px) {
                    #wm-shadow-wrapper { padding: 1.25rem; }
                }
                [data-theme="dark"] {
                    background-color: var(--bg) !important;
                    color: var(--color) !important;
                }
                #wm-shadow-wrapper[data-theme="dark"] {
                    filter: invert(100%) hue-rotate(180deg) brightness(1.1) contrast(0.9);
                    background: transparent !important;
                    color: #000000 !important;
                }
                @media (prefers-color-scheme: dark) {
                    #wm-shadow-wrapper:not([data-theme="light"]) {
                        filter: invert(100%) hue-rotate(180deg) brightness(1.1) contrast(0.9);
                        background: transparent !important;
                        color: #000000 !important;
                    }
                }
                #wm-shadow-wrapper[data-theme="dark"] * {
                    text-shadow: 0 0 0.5px rgba(255,255,255,0.05);
                }
                @media (prefers-color-scheme: dark) {
                    #wm-shadow-wrapper:not([data-theme="light"]) * {
                        text-shadow: 0 0 0.5px rgba(255,255,255,0.05);
                    }
                }
                #wm-shadow-wrapper[data-theme="dark"] img,
                #wm-shadow-wrapper[data-theme="dark"] [style*="background-image"],
                #wm-shadow-wrapper[data-theme="dark"] [style*="background: url"],
                #wm-shadow-wrapper[data-theme="dark"] [style*="background:url"] {
                    filter: invert(100%) hue-rotate(180deg) !important;
                }
                @media (prefers-color-scheme: dark) {
                    #wm-shadow-wrapper:not([data-theme="light"]) img,
                    #wm-shadow-wrapper:not([data-theme="light"]) [style*="background-image"],
                    #wm-shadow-wrapper:not([data-theme="light"]) [style*="background: url"],
                    #wm-shadow-wrapper:not([data-theme="light"]) [style*="background:url"] {
                        filter: invert(100%) hue-rotate(180deg) !important;
                    }
                }
                #wm-shadow-wrapper[data-theme="dark"] a {
                    filter: invert(100%) hue-rotate(180deg) !important;
                    color: #58a6ff !important;
                    text-decoration: underline;
                }
                @media (prefers-color-scheme: dark) {
                    #wm-shadow-wrapper:not([data-theme="light"]) a {
                        filter: invert(100%) hue-rotate(180deg) !important;
                        color: #58a6ff !important;
                        text-decoration: underline;
                    }
                }
                [data-theme="dark"] img.wm-blocked-image {
                    filter: none !important;
                    background: #30363d;
                    color: #8b949e;
                    border-color: #484f58;
                }
            ';
            $style = $doc->createElement('style');
            $style->appendChild($doc->createTextNode($styleStr));
            $head->appendChild($style);

            $bodyNode = $doc->getElementsByTagName('body')->item(0);
            if ($bodyNode) {
                $wrapper = $doc->createElement('div');
                $wrapper->setAttribute('id', 'wm-shadow-wrapper');
                $wrapper->setAttribute('data-theme', $theme);
                while ($bodyNode->firstChild) {
                    $wrapper->appendChild($bodyNode->firstChild);
                }
                $bodyNode->appendChild($wrapper);
            }
            $doc->documentElement->setAttribute('data-theme', $theme);
        }

        if ($isOutgoing) {
            if (!$isFullDoc) {
                $bodyNode = $doc->getElementsByTagName('body')->item(0);
                if ($bodyNode) {
                    $innerHTML = '';
                    foreach ($bodyNode->childNodes as $child) {
                        $saved = $doc->saveHTML($child);
                        if ($saved === false) {
                            return sanitizeHtmlFailClosed($html, true);
                        }
                        $innerHTML .= $saved;
                    }
                    return $innerHTML;
                }
            }
            $savedDoc = $doc->saveHTML();
            return $savedDoc !== false ? $savedDoc : sanitizeHtmlFailClosed($html, true);
        }

        $savedDoc = $doc->saveHTML();
        return $savedDoc !== false ? $savedDoc : sanitizeHtmlFailClosed($html, false);
    } catch (Throwable $e) {
        error_log('HTML Sanitization failed: ' . $e->getMessage());
        return sanitizeHtmlFailClosed($html, $isOutgoing);
    }
}

// ── Import EML ──────────────────────────────────────────────────────────────
if ($action === 'import_eml' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $folder = trim((string) ($_POST['folder'] ?? 'INBOX'));
    $file = $_FILES['eml_file'] ?? null;

    if ($file && $file['error'] === UPLOAD_ERR_OK) {
        // Basic EML validation: check for common MIME/Email headers
        $f = fopen($file['tmp_name'], 'r');
        $headerLine = fgets($f, 1024);
        fclose($f);
        
        $isValid = false;
        if ($headerLine !== false) {
            $headerLine = trim($headerLine);
            // Common headers at the start of EML files
            if (preg_match('/^(Return-Path:|Received:|Date:|From:|Subject:|MIME-Version:|X-)/i', $headerLine)) {
                $isValid = true;
            }
        }

        if (!$isValid) {
            $flash = ['type' => 'danger', 'message' => 'Invalid email format. Only .eml files are supported.'];
        } else {
            $raw = file_get_contents($file['tmp_name']);
            try {
                $imap = $accountMgr->imapConnect($accountId);
                if (!folderExists($imap->getFolders(), $folder)) {
                    $imap->disconnect();
                    $flash = ['type' => 'danger', 'message' => 'Selected folder is not available.'];
                } elseif ($imap->appendMessage($folder, $raw)) {
                    syncFolderUnreadInSession($userId, $accountId, $folder, $imap->getUnreadCount($folder));
                    $flash = ['type' => 'success', 'message' => 'Email imported successfully.'];
                    $imap->disconnect();
                } else {
                    $flash = ['type' => 'danger', 'message' => 'Failed to import email.'];
                    $imap->disconnect();
                }
            } catch (Exception $e) {
                error_log('EML import failed for user ' . $userId . ', account ' . $accountId . ': ' . $e->getMessage());
                $flash = ['type' => 'danger', 'message' => 'Failed to import email.'];
            }
        }
    } else {
        $flash = ['type' => 'danger', 'message' => 'No file uploaded or upload error.'];
    }
    
    $_SESSION['flash'] = $flash;
    redirect('?action=inbox&folder=' . urlencode($folder));
}

// ── Delete message ────────────────────────────────────────────────────────────
if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $msgNo           = (int) ($_GET['msg']    ?? 0);
    $folder          = $_GET['folder'] ?? 'INBOX';
    $targetAccountId = resolveTargetAccountId($accountMgr, $userId, $accountId, isset($_GET['account_id']) ? (int)$_GET['account_id'] : null);
    $filterQuery     = $mailFilter !== 'all' ? '&filter=' . urlencode($mailFilter) : '';

    try {
        $imap = $accountMgr->imapConnect($targetAccountId);
        $folder = validateSourceFolder($imap, $folder); // L-NEW: validate source folder
        $trash = resolveTrashFolder($imap);
        $inTrash = isTrashFolderEquivalent($folder, $trash);
        $undoSaved = false;
        if ($inTrash) {
            moveToTrashOrDelete($imap, $folder, $msgNo, $trash, true);
        } else {
            $uid = $imap->getMessageUid($folder, $msgNo);
            if ($uid > 0) {
                $beforeTrashMap = array_flip($imap->getAllUids($trash));
                $trashValidity  = $imap->getUidValidity($trash);
                $movedHere      = $imap->moveMessagesByUids($folder, [$uid], $trash);
                if ($movedHere > 0) {
                    $afterTrashUids = $imap->getAllUids($trash);
                    $newTrashUids   = [];
                    foreach ($afterTrashUids as $tUid) {
                        if (!isset($beforeTrashMap[$tUid])) {
                            $newTrashUids[] = $tUid;
                        }
                    }
                    if (!empty($newTrashUids)) {
                        $srcLabel   = $imap->getFriendlyName($folder);
                        $trashLabel = $imap->getFriendlyName($trash);
                        saveUndoMoveBatch($userId, 'trash', $folder, $srcLabel, $trash, $trashLabel, $movedHere, [[
                            'account_id'       => $targetAccountId,
                            'source_folder'    => $folder,
                            'dest_folder'      => $trash,
                            'dest_uidvalidity' => $trashValidity,
                            'dest_uids'        => $newTrashUids,
                        ]]);
                        $undoSaved = true;
                    }
                }
            } else {
                moveToTrashOrDelete($imap, $folder, $msgNo, $trash, false);
            }
        }
        syncFolderUnreadInSession($userId, $targetAccountId, $folder, $imap->getUnreadCount($folder));
        if (!$inTrash && $trash !== $folder) {
            syncFolderUnreadInSession($userId, $targetAccountId, $trash, $imap->getUnreadCount($trash));
        }
        $imap->disconnect();
        if (!$undoSaved) {
            flashSet('success', $inTrash ? 'Message deleted.' : 'Message moved to Trash.');
        }
    } catch (RuntimeException $e) {
        error_log('Delete message failed for user ' . $userId . ', account ' . $targetAccountId . ', msg ' . $msgNo . ': ' . $e->getMessage());
        flashSet('danger', 'Could not delete message. Please try again later.');
    }
    if ($fromUnified !== '') {
        redirect('?action=unified&ufolder=' . urlencode($fromUnified) . $filterQuery);
    }
    redirect('?action=inbox&folder=' . urlencode($folder) . $filterQuery);
}

// ── Mark as spam ──────────────────────────────────────────────────────────────
if ($action === 'spam' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $msgNo           = (int) ($_GET['msg']    ?? 0);
    $folder          = $_GET['folder'] ?? 'INBOX';
    $targetAccountId = resolveTargetAccountId($accountMgr, $userId, $accountId, isset($_GET['account_id']) ? (int)$_GET['account_id'] : null);
    $filterQuery     = $mailFilter !== 'all' ? '&filter=' . urlencode($mailFilter) : '';

    try {
        $imap = $accountMgr->imapConnect($targetAccountId);
        $folder = validateSourceFolder($imap, $folder); // L-NEW: validate source folder
        $spam = resolveSpamFolder($imap);
        $imap->moveMessage($folder, $msgNo, $spam);
        syncFolderUnreadInSession($userId, $targetAccountId, $folder, $imap->getUnreadCount($folder));
        if ($spam !== $folder) {
            syncFolderUnreadInSession($userId, $targetAccountId, $spam, $imap->getUnreadCount($spam));
        }
        $imap->disconnect();
        flashSet('success', 'Message moved to Spam.');
    } catch (RuntimeException $e) {
        error_log('Spam move failed for user ' . $userId . ', account ' . $targetAccountId . ', msg ' . $msgNo . ': ' . $e->getMessage());
        flashSet('danger', 'Could not move message to Spam. Please try again later.');
    }
    if ($fromUnified !== '') {
        redirect('?action=unified&ufolder=' . urlencode($fromUnified) . $filterQuery);
    }
    redirect('?action=inbox&folder=' . urlencode($folder) . $filterQuery);
}

// ── Move message ─────────────────────────────────────────────────────────────────
if ($action === 'move' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $msgNo           = (int) ($_GET['msg'] ?? 0);
    $folder          = $_GET['folder'] ?? 'INBOX';
    $destination     = trim((string) ($_POST['destination'] ?? ''));
    $targetAccountId = resolveTargetAccountId($accountMgr, $userId, $accountId, isset($_GET['account_id']) ? (int)$_GET['account_id'] : null);
    $filterQuery     = $mailFilter !== 'all' ? '&filter=' . urlencode($mailFilter) : '';
    $viewExtra       = ($targetAccountId !== $accountId ? '&account_id=' . $targetAccountId : '')
                     . ($fromUnified !== '' ? '&from_unified=' . urlencode($fromUnified) : '')
                     . $filterQuery;

    if ($msgNo <= 0 || $destination === '') {
        flashSet('danger', 'Select a destination folder.');
        redirect('?action=view&folder=' . urlencode($folder) . '&msg=' . $msgNo . $viewExtra);
    }

    if ($destination === $folder) {
        flashSet('warning', 'The message is already in that folder.');
        redirect('?action=view&folder=' . urlencode($folder) . '&msg=' . $msgNo . $viewExtra);
    }

    try {
        $imap = $accountMgr->imapConnect($targetAccountId);
        $folders = $imap->getFolders();
        if (!folderExists($folders, $destination)) {
            $imap->disconnect();
            flashSet('danger', 'Selected folder is not available.');
            redirect('?action=view&folder=' . urlencode($folder) . '&msg=' . $msgNo . $viewExtra);
        }

        $undoSaved = false;
        $uid = $imap->getMessageUid($folder, $msgNo);
        if ($uid > 0) {
            $beforeDestMap = array_flip($imap->getAllUids($destination));
            $destValidity  = $imap->getUidValidity($destination);
            $movedHere     = $imap->moveMessagesByUids($folder, [$uid], $destination);
            if ($movedHere > 0) {
                $afterDestUids = $imap->getAllUids($destination);
                $newDestUids   = [];
                foreach ($afterDestUids as $dUid) {
                    if (!isset($beforeDestMap[$dUid])) {
                        $newDestUids[] = $dUid;
                    }
                }
                if (!empty($newDestUids)) {
                    $srcLabel = $imap->getFriendlyName($folder);
                    $dstLabel = $imap->getFriendlyName($destination);
                    saveUndoMoveBatch($userId, 'move', $folder, $srcLabel, $destination, $dstLabel, $movedHere, [[
                        'account_id'       => $targetAccountId,
                        'source_folder'    => $folder,
                        'dest_folder'      => $destination,
                        'dest_uidvalidity' => $destValidity,
                        'dest_uids'        => $newDestUids,
                    ]]);
                    $undoSaved = true;
                }
            }
        } else {
            $imap->moveMessage($folder, $msgNo, $destination);
        }
        syncFolderUnreadInSession($userId, $targetAccountId, $folder, $imap->getUnreadCount($folder));
        syncFolderUnreadInSession($userId, $targetAccountId, $destination, $imap->getUnreadCount($destination));
        $imap->disconnect();
        if (!$undoSaved) {
            flashSet('success', 'Message moved to "' . $destination . '".');
        }
        if ($fromUnified !== '') {
            redirect('?action=unified&ufolder=' . urlencode($fromUnified) . $filterQuery);
        }
        redirect('?action=inbox&folder=' . urlencode($destination));
    } catch (RuntimeException $e) {
        error_log('Move message failed for user ' . $userId . ', account ' . $targetAccountId . ', msg ' . $msgNo . ': ' . $e->getMessage());
        flashSet('danger', 'Could not move the message. Please try again later.');
    }
    redirect('?action=view&folder=' . urlencode($folder) . '&msg=' . $msgNo . $viewExtra);
}

// ── Copy message ─────────────────────────────────────────────────────────────────
if ($action === 'copy' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $msgNo           = (int) ($_GET['msg']    ?? 0);
    $folder          = $_GET['folder'] ?? 'INBOX';
    $destination     = trim((string) ($_POST['destination'] ?? ''));
    $targetAccountId = resolveTargetAccountId($accountMgr, $userId, $accountId, isset($_GET['account_id']) ? (int)$_GET['account_id'] : null);
    $filterQuery     = $mailFilter !== 'all' ? '&filter=' . urlencode($mailFilter) : '';
    $viewExtra       = ($targetAccountId !== $accountId ? '&account_id=' . $targetAccountId : '')
                     . ($fromUnified !== '' ? '&from_unified=' . urlencode($fromUnified) : '')
                     . $filterQuery;

    if ($msgNo <= 0 || $destination === '') {
        flashSet('danger', 'Select a destination folder.');
        redirect('?action=view&folder=' . urlencode($folder) . '&msg=' . $msgNo . $viewExtra);
    }

    try {
        $imap = $accountMgr->imapConnect($targetAccountId);
        $folders = $imap->getFolders();
        if (!folderExists($folders, $destination)) {
            $imap->disconnect();
            flashSet('danger', 'Selected folder is not available.');
            redirect('?action=view&folder=' . urlencode($folder) . '&msg=' . $msgNo . $viewExtra);
        }

        $imap->copyMessage($folder, $msgNo, $destination);
        syncFolderUnreadInSession($userId, $targetAccountId, $destination, $imap->getUnreadCount($destination));
        $imap->disconnect();
        flashSet('success', 'Message copied to "' . $destination . '".');
        redirect('?action=view&folder=' . urlencode($folder) . '&msg=' . $msgNo . $viewExtra);
    } catch (RuntimeException $e) {
        error_log('Copy message failed for user ' . $userId . ', account ' . $targetAccountId . ', msg ' . $msgNo . ': ' . $e->getMessage());
        flashSet('danger', 'Could not copy the message. Please try again later.');
        redirect('?action=view&folder=' . urlencode($folder) . '&msg=' . $msgNo . $viewExtra);
    }
}

// ── Email headers (raw) ───────────────────────────────────────────────────────
if ($action === 'email_headers' && isAjax()) {
    $msgNo           = (int) ($_GET['msg']    ?? 0);
    $folder          = $_GET['folder'] ?? 'INBOX';
    $targetAccountId = resolveTargetAccountId($accountMgr, $userId, $accountId, isset($_GET['account_id']) ? (int)$_GET['account_id'] : null);

    try {
        $imap    = $accountMgr->imapConnect($targetAccountId);
        $folder  = validateSourceFolder($imap, $folder); // L-NEW: validate source folder
        $headers = $imap->getRawHeaders($folder, $msgNo);
        $imap->disconnect();
        jsonResponse(['ok' => true, 'headers' => $headers]);
    } catch (RuntimeException $e) {
        error_log('Raw headers request failed for user ' . $userId . ', account ' . $targetAccountId . ', msg ' . $msgNo . ': ' . $e->getMessage());
        jsonResponse(['ok' => false, 'error' => 'Could not load headers.']);
    }
}

// ── Check unread counts (AJAX) ───────────────────────────────────────────────
if ($action === 'check_unread' && isAjax()) {
    if (!$accountId) {
        jsonResponse(['status' => 'error', 'message' => 'Not logged in']);
    }

    if ($preImapError !== null) {
        error_log('Unread count request failed for user ' . $userId . ', account ' . $accountId . ': ' . $preImapError);
        jsonResponse(['status' => 'error', 'message' => 'Could not retrieve unread counts.']);
    }

    try {
        $counts = [];
        $inboxUnread = 0;
        foreach ($folders as $f) {
            $count = (int) ($f['unread'] ?? 0);
            $counts[$f['name']] = $count;
            if (strtoupper($f['name']) === 'INBOX') {
                $inboxUnread = $count;
            }
        }

        $payload = [
            'status'       => 'success',
            'counts'       => $counts,
            'inbox_unread' => $inboxUnread,
        ];

        $includeUnified = !empty($_GET['include_unified']) && count($accounts) > 1;
        if ($includeUnified) {
            $refreshed = populateUnifiedSidebarCache($accountMgr, $accounts, $userId, $accountId, $folders);
            $uFolders  = $refreshed['unifiedFolders'] ?? [];
            $uaFolders = $refreshed['unifiedAccountFolders'] ?? [];
            $uInboxUnread = 0;
            foreach ($uFolders as $uf) {
                if (($uf['key'] ?? '') === 'inbox') {
                    $uInboxUnread = (int) ($uf['unread'] ?? 0);
                    break;
                }
            }
            $payload['unified_folders']         = $uFolders;
            $payload['unified_account_folders'] = $uaFolders;
            $payload['unified_inbox_unread']    = $uInboxUnread;
        }

        jsonResponse($payload);
    } catch (Throwable $e) {
        error_log('Unread count request failed for user ' . $userId . ', account ' . $accountId . ': ' . $e->getMessage());
        jsonResponse(['status' => 'error', 'message' => 'Could not retrieve unread counts.']);
    }
}

// ── Bulk actions ──────────────────────────────────────────────────────────────
if ($action === 'bulk' && isAjax()) {
    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $folder = trim((string) ($body['folder'] ?? 'INBOX'));
    $uids   = array_map('intval', $body['uids'] ?? []);
    $act    = $body['action'] ?? '';
    $destination = trim((string) ($body['destination'] ?? ''));

    try {
        $imap = $accountMgr->imapConnect($accountId);
        $allFolders = $imap->getFolders();
        if (!folderExists($allFolders, $folder)) {
            $imap->disconnect();
            jsonResponse(['ok' => false, 'error' => 'Source folder is not available.']);
        }
        $undoPayload = null;
        if ($act === 'delete') {
            $trash = resolveTrashFolder($imap);
            $inTrash = isTrashFolderEquivalent($folder, $trash);
            if ($inTrash) {
                foreach ($uids as $uid) {
                    moveToTrashOrDeleteByUid($imap, $folder, $uid, $trash, true);
                }
            } else {
                $beforeTrashMap = array_flip($imap->getAllUids($trash));
                $trashValidity  = $imap->getUidValidity($trash);
                $movedCount     = $imap->moveMessagesByUids($folder, $uids, $trash);
                if ($movedCount > 0) {
                    $afterTrashUids = $imap->getAllUids($trash);
                    $newTrashUids   = [];
                    foreach ($afterTrashUids as $tUid) {
                        if (!isset($beforeTrashMap[$tUid])) {
                            $newTrashUids[] = $tUid;
                        }
                    }
                    $srcLabel   = $imap->getFriendlyName($folder);
                    $trashLabel = $imap->getFriendlyName($trash);
                    $undoPayload = saveUndoMoveBatch(
                        $userId,
                        'trash',
                        $folder,
                        $srcLabel,
                        $trash,
                        $trashLabel,
                        $movedCount,
                        !empty($newTrashUids) ? [[
                            'account_id'       => $accountId,
                            'source_folder'    => $folder,
                            'dest_folder'      => $trash,
                            'dest_uidvalidity' => $trashValidity,
                            'dest_uids'        => $newTrashUids,
                        ]] : []
                    );
                }
            }
            syncFolderUnreadInSession($userId, $accountId, $folder, $imap->getUnreadCount($folder));
            if (!$inTrash && $trash !== $folder) {
                syncFolderUnreadInSession($userId, $accountId, $trash, $imap->getUnreadCount($trash));
            }
        } elseif ($act === 'move') {
            $moveError = null;
            if ($destination === '') {
                $moveError = 'Select a destination folder.';
            } elseif ($destination === $folder) {
                $moveError = 'Selected messages are already in that folder.';
            } elseif (!folderExists($allFolders, $destination)) {
                $moveError = 'Selected folder is not available.';
            }

            if ($moveError !== null) {
                $imap->disconnect();
                jsonResponse(['ok' => false, 'error' => $moveError]);
            }
            $beforeDestMap = array_flip($imap->getAllUids($destination));
            $destValidity  = $imap->getUidValidity($destination);
            $movedCount    = $imap->moveMessagesByUids($folder, $uids, $destination);
            if ($movedCount > 0) {
                $afterDestUids = $imap->getAllUids($destination);
                $newDestUids   = [];
                foreach ($afterDestUids as $dUid) {
                    if (!isset($beforeDestMap[$dUid])) {
                        $newDestUids[] = $dUid;
                    }
                }
                $srcLabel = $imap->getFriendlyName($folder);
                $dstLabel = $imap->getFriendlyName($destination);
                $undoPayload = saveUndoMoveBatch(
                    $userId,
                    'move',
                    $folder,
                    $srcLabel,
                    $destination,
                    $dstLabel,
                    $movedCount,
                    !empty($newDestUids) ? [[
                        'account_id'       => $accountId,
                        'source_folder'    => $folder,
                        'dest_folder'      => $destination,
                        'dest_uidvalidity' => $destValidity,
                        'dest_uids'        => $newDestUids,
                    ]] : []
                );
            }
            syncFolderUnreadInSession($userId, $accountId, $folder, $imap->getUnreadCount($folder));
            syncFolderUnreadInSession($userId, $accountId, $destination, $imap->getUnreadCount($destination));
        } elseif ($act === 'copy') {
            if ($destination === '' || !folderExists($allFolders, $destination)) {
                $imap->disconnect();
                jsonResponse(['ok' => false, 'error' => 'Selected destination folder is not available.']);
            }
            foreach ($uids as $uid) {
                $imap->copyMessageByUid($folder, $uid, $destination);
            }
            syncFolderUnreadInSession($userId, $accountId, $destination, $imap->getUnreadCount($destination));
        } else {
            foreach ($uids as $uid) {
                match ($act) {
                    'read'   => $imap->markReadByUid($folder, $uid, true),
                    'unread' => $imap->markReadByUid($folder, $uid, false),
                    default  => null,
                };
            }
            syncFolderUnreadInSession($userId, $accountId, $folder, $imap->getUnreadCount($folder));
        }
        $imap->disconnect();
        $redirectUrl = $act === 'move'
            ? '?action=inbox&folder=' . urlencode($destination)
            : null;
        jsonResponse(['ok' => true, 'redirect' => $redirectUrl, 'undo' => $undoPayload]);
    } catch (RuntimeException $e) {
        error_log('Bulk action failed for user ' . $userId . ', account ' . $accountId . ', action ' . $act . ': ' . $e->getMessage());
        jsonResponse(['ok' => false, 'error' => 'Could not perform bulk action.']);
    }
}

// ── Attachment download ───────────────────────────────────────────────────────
if ($action === 'attachment' || $action === 'download_all') {
    $msgNo           = (int) ($_GET['msg']     ?? 0);
    $folder          = $_GET['folder']  ?? 'INBOX';
    $targetAccountId = resolveTargetAccountId($accountMgr, $userId, $accountId, isset($_GET['account_id']) ? (int)$_GET['account_id'] : null);

    if ($action === 'download_all') {
        if (!class_exists('ZipArchive')) {
            exit('Error: ZipArchive extension is not enabled on this server.');
        }

        try {
            $imap = $accountMgr->imapConnect($targetAccountId);
            $folder = validateSourceFolder($imap, $folder);
            $imap->selectFolder($folder);
            $structure = $imap->fetchStructure($msgNo);
            $attachments = $imap->getAttachments($msgNo, $structure);

            if (empty($attachments)) {
                exit('No attachments found.');
            }

            $zip = new ZipArchive();
            $zipFile = tempnam(sys_get_temp_dir(), 'wm_zip');
            if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                exit('Failed to create ZIP file.');
            }

            $usedNames = [];
            foreach ($attachments as $att) {
                $data = $imap->fetchAttachment($msgNo, $att['section']);
                $rawName = str_replace(['\\', "\0", "\r", "\n"], '/', (string) ($att['filename'] ?? 'attachment'));
                $entryName = basename($rawName);
                $entryName = trim((string) preg_replace('/[\x00-\x1F\x7F\/]+/', '_', $entryName));
                if ($entryName === '' || $entryName === '.' || $entryName === '..') {
                    $entryName = 'attachment';
                }
                $baseEntry = $entryName;
                $suffixIdx = 1;
                while (isset($usedNames[strtolower($entryName)])) {
                    $dotPos = strrpos($baseEntry, '.');
                    if ($dotPos !== false && $dotPos > 0) {
                        $entryName = substr($baseEntry, 0, $dotPos) . ' (' . $suffixIdx . ')' . substr($baseEntry, $dotPos);
                    } else {
                        $entryName = $baseEntry . ' (' . $suffixIdx . ')';
                    }
                    $suffixIdx++;
                }
                $usedNames[strtolower($entryName)] = true;
                $zip->addFromString($entryName, $data);
            }
            $zip->close();
            $imap->disconnect();

            if (ob_get_level()) ob_clean();
            
            // Anti-cache for downloads
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
            
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="attachments_' . $msgNo . '.zip"');
            header('Content-Length: ' . filesize($zipFile));
            readfile($zipFile);
            unlink($zipFile);
            exit;
        } catch (Throwable $e) {
            error_log('Download all attachments failed for user ' . $userId . ', account ' . $targetAccountId . ', folder ' . $folder . ', msg ' . $msgNo . ': ' . $e->getMessage());
            if (ob_get_level()) ob_clean();
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Error downloading attachments.');
        }
    }

    $section = $_GET['section'] ?? '';
    $name    = basename($_GET['name'] ?? 'attachment');

    // Validate section: must be a MIME part identifier (digits separated by dots)
    if ($section === '' || !preg_match('/^[0-9]+(\.[0-9]+)*$/', $section)) {
        http_response_code(400);
        exit('Invalid attachment section.');
    }

    // Disable errors for binary output to prevent corruption
    ini_set('display_errors', '0');
    error_reporting(0);
    set_time_limit(0);
    ini_set('memory_limit', '256M');

    try {
        $imap = $accountMgr->imapConnect($targetAccountId);
        $folder = validateSourceFolder($imap, $folder);
        $imap->selectFolder($folder);
        $data = $imap->fetchAttachment($msgNo, $section);
        $imap->disconnect();
        
        if ($data === '') {
            throw new Exception("Attachment data is empty or could not be retrieved.");
        }
    } catch (Throwable $e) {
        error_log('Attachment download failed for user ' . $userId . ', account ' . $targetAccountId . ', folder ' . $folder . ', msg ' . $msgNo . ', section ' . $section . ': ' . $e->getMessage());
        if (ob_get_level()) ob_clean();
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: inline');
        exit('Error downloading attachment.');
    }

    if (ob_get_level()) ob_clean();
    
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

    $ctype = 'application/octet-stream';
    if ($ext === 'eml') $ctype = 'message/rfc822';

    // Anti-cache for downloads
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');

    // Robust filename handling
    $safeName = str_replace(['"', "\r", "\n", "\0"], '', $name);
    header('Content-Disposition: attachment; filename="' . $safeName . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    header('Content-Type: ' . $ctype . '; name="' . $safeName . '"');
    header('Content-Length: ' . strlen($data));
    echo $data;
    exit;
}

// ── Preview .eml Attachment (In-browser viewer) ───────────────────────────────
if ($action === 'preview_eml') {
    $msgNo           = (int) ($_GET['msg'] ?? 0);
    $folder          = $_GET['folder'] ?? 'INBOX';
    $section         = $_GET['section'] ?? '';
    $name            = basename($_GET['name'] ?? 'attachment.eml');
    $targetAccountId = resolveTargetAccountId($accountMgr, $userId, $accountId, isset($_GET['account_id']) ? (int)$_GET['account_id'] : null);

    if ($section === '' || !preg_match('/^[0-9]+(\.[0-9]+)*$/', $section)) {
        if (isAjax()) {
            jsonResponse(['ok' => false, 'error' => 'Invalid attachment section.']);
        }
        http_response_code(400);
        exit('Invalid attachment section.');
    }

    try {
        $imap = $accountMgr->imapConnect($targetAccountId);
        $folder = validateSourceFolder($imap, $folder);
        $imap->selectFolder($folder);
        $data = $imap->fetchAttachment($msgNo, $section);
        $imap->disconnect();

        if ($data === '') {
            throw new Exception('EML attachment data is empty or could not be retrieved.');
        }

        $parsed = EmlParser::parse($data);
        $theme = $session['theme'] ?? ($_COOKIE['wm_theme'] ?? 'system');

        // Remote images are blocked by default (same privacy behaviour as normal messages);
        // they are only rendered after an explicit request (?images=1).
        $showImages      = !empty($_GET['images']) && $_GET['images'] === '1';
        $hasRemoteImages = $parsed['body_html'] !== '' && htmlHasRemoteImages($parsed['body_html']);
        $safeHtml        = $parsed['body_html'] !== '' ? sanitizeHtml($parsed['body_html'], $showImages, $theme) : '';

        $emlData = [
            'subject'     => $parsed['subject'],
            'from'        => $parsed['from'],
            'to'          => $parsed['to'],
            'cc'          => $parsed['cc'],
            'reply_to'    => $parsed['reply_to'] ?? '',
            'message_id'  => $parsed['message_id'] ?? '',
            'date'        => $parsed['date'],
            'body_html'   => $safeHtml,
            'body_text'   => $parsed['body_text'],
            'has_html'    => !empty($safeHtml),
            'has_remote_images' => $hasRemoteImages,
            'images_allowed'    => $showImages,
            'attachments' => $parsed['attachments'],
            'raw_headers' => $parsed['raw_headers'] ?? '',
            'auth_status' => EmailAuthAnalyzer::analyze($parsed['raw_headers'] ?? '', $parsed['from'] ?? ''),
            'filename'    => $name,
            'section'     => $section,
            'size'        => strlen($data),
        ];

        if (isAjax() || !empty($_GET['json'])) {
            jsonResponse(['ok' => true, 'eml' => $emlData]);
        }

        // Standalone preview
        render('view_eml', $layoutCommon + [
            'eml'             => $emlData,
            'filename'        => $name,
            'folder'          => $folder,
            'msgNo'           => $msgNo,
            'section'         => $section,
            'targetAccountId' => $targetAccountId,
            'fromUnified'     => $fromUnified,
            'showImages'      => $showImages,
            'hasRemoteImages' => $hasRemoteImages,
            'pageTitle'       => pageTitle('Preview .eml - ' . $parsed['subject']),
        ], true);
        exit;
    } catch (Throwable $e) {
        error_log('Preview EML failed for user ' . $userId . ', account ' . $targetAccountId . ', folder ' . $folder . ', msg ' . $msgNo . ': ' . $e->getMessage());
        if (isAjax()) {
            jsonResponse(['ok' => false, 'error' => 'Error previewing .eml attachment.']);
        }
        http_response_code(500);
        exit('Error previewing EML attachment.');
    }
}

// ── Download Nested Attachment Inside .eml ────────────────────────────────────
if ($action === 'eml_attachment') {
    $msgNo           = (int) ($_GET['msg'] ?? 0);
    $folder          = $_GET['folder'] ?? 'INBOX';
    $section         = $_GET['section'] ?? '';
    $attIndexRaw     = (string) ($_GET['att_index'] ?? '');
    $targetAccountId = resolveTargetAccountId($accountMgr, $userId, $accountId, isset($_GET['account_id']) ? (int)$_GET['account_id'] : null);

    if ($section === '' || !preg_match('/^[0-9]+(\.[0-9]+)*$/', $section)) {
        http_response_code(400);
        exit('Invalid attachment section.');
    }
    if ($attIndexRaw === '' || !ctype_digit($attIndexRaw)) {
        http_response_code(400);
        exit('Invalid nested attachment index.');
    }
    $attIndex = (int) $attIndexRaw;

    ini_set('display_errors', '0');
    error_reporting(0);
    set_time_limit(0);
    ini_set('memory_limit', '256M');

    try {
        $imap = $accountMgr->imapConnect($targetAccountId);
        $folder = validateSourceFolder($imap, $folder);
        $imap->selectFolder($folder);
        $rawEml = $imap->fetchAttachment($msgNo, $section);
        $imap->disconnect();

        if ($rawEml === '') {
            throw new Exception('EML attachment data is empty or could not be retrieved.');
        }

        $nested = EmlParser::extractAttachment($rawEml, $attIndex);
        if ($nested === null || !isset($nested['content'])) {
            if (ob_get_level()) ob_clean();
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Nested attachment not found.');
        }

        $attName = basename(str_replace(["\0", "\r", "\n"], '', (string) ($nested['filename'] ?? 'attachment')));
        if ($attName === '' || $attName === '.' || $attName === '..') {
            $attName = 'attachment';
        }
        $safeName = str_replace(['"', "\r", "\n", "\0"], '', $attName);
        $ext = strtolower(pathinfo($attName, PATHINFO_EXTENSION));
        $ctype = ($ext === 'eml') ? 'message/rfc822' : 'application/octet-stream';
        $payload = (string) $nested['content'];

        if (ob_get_level()) ob_clean();
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . $safeName . '"; filename*=UTF-8\'\'' . rawurlencode($attName));
        header('Content-Type: ' . $ctype . '; name="' . $safeName . '"');
        header('Content-Length: ' . strlen($payload));
        echo $payload;
        exit;
    } catch (Throwable $e) {
        error_log('Nested EML attachment download failed for user ' . $userId . ', account ' . $targetAccountId . ', folder ' . $folder . ', msg ' . $msgNo . ': ' . $e->getMessage());
        if (ob_get_level()) ob_clean();
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: inline');
        exit('Error downloading nested attachment.');
    }
}

// ── Email Export (EML / ZIP) ──────────────────────────────────────────────────
if ($action === 'export_eml') {
    $msgNo           = (int) ($_GET['msg'] ?? 0);
    $folder          = $_GET['folder'] ?? 'INBOX';
    $targetAccountId = resolveTargetAccountId($accountMgr, $userId, $accountId, isset($_GET['account_id']) ? (int)$_GET['account_id'] : null);

    try {
        $imap = $accountMgr->imapConnect($targetAccountId);
        $folder = validateSourceFolder($imap, $folder);
        $raw  = $imap->getRawMessage($folder, $msgNo);
        $imap->disconnect();

        if (ob_get_level()) ob_clean();
        header('Content-Type: message/rfc822');
        header('Content-Disposition: attachment; filename="email_' . $msgNo . '.eml"');
        header('Content-Length: ' . strlen($raw));
        echo $raw;
        exit;
    } catch (RuntimeException $e) {
        error_log('EML export failed for user ' . $userId . ', account ' . $targetAccountId . ', folder ' . $folder . ', msg ' . $msgNo . ': ' . $e->getMessage());
        http_response_code(500);
        exit('Error exporting message.');
    }
}

if ($action === 'export_zip') {
    $uids   = array_map('intval', explode(',', $_GET['uids'] ?? ''));
    $folder = $_GET['folder'] ?? 'INBOX';

    if (empty($uids)) exit('No emails selected.');
    if (!class_exists('ZipArchive')) exit('Error: ZipArchive extension is not enabled.');

    try {
        $imap = $accountMgr->imapConnect($accountId);
        $folder = validateSourceFolder($imap, $folder);
        $zip = new ZipArchive();
        $zipFile = tempnam(sys_get_temp_dir(), 'wm_export');
        if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            exit('Failed to create ZIP.');
        }

        foreach ($uids as $uid) {
            $raw = $imap->getRawMessage($folder, $uid);
            $zip->addFromString("email_{$uid}.eml", $raw);
        }
        $zip->close();
        $imap->disconnect();

        if (ob_get_level()) ob_clean();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="emails_export.zip"');
        header('Content-Length: ' . filesize($zipFile));
        readfile($zipFile);
        unlink($zipFile);
        exit;
    } catch (RuntimeException $e) {
        error_log('ZIP export failed for user ' . $userId . ', account ' . $accountId . ', folder ' . $folder . ', uids ' . implode(',', $uids) . ': ' . $e->getMessage());
        http_response_code(500);
        exit('Error exporting messages.');
    }
}

// ── Compose / Reply / Forward ─────────────────────────────────────────────────
if ($action === 'compose') {
    $prefill          = [];
    $replyMsg         = 0;
    $composeAccountId = resolveTargetAccountId($accountMgr, $userId, $accountId, isset($_GET['account_id']) ? (int)$_GET['account_id'] : null);
    $rawResumePrefill = $_SESSION['compose_prefill'] ?? null;
    $resumePrefill = null;
    if ($rawResumePrefill !== null) {
        $resumePrefill = sanitizeComposePrefill($rawResumePrefill);
        if (empty($resumePrefill)) {
            $resumePrefill = null;
        }
    }
    $hasEmlContext             = (isset($_GET['reply_eml']) || isset($_GET['forward_eml'])) && isset($_GET['msg']) && !empty($_GET['section']);
    $hasExistingMessageContext = $hasEmlContext || isset($_GET['reply']) || isset($_GET['reply_all']) || isset($_GET['forward']) || isset($_GET['edit_draft']);

    if ($hasEmlContext) {
        $origNo  = (int) ($_GET['msg'] ?? 0);
        $section = (string) ($_GET['section'] ?? '');
        if ($origNo <= 0 || $section === '' || !preg_match('/^[0-9]+(\.[0-9]+)*$/', $section)) {
            flashSet('danger', 'Invalid .eml attachment reference.');
        } else {
            try {
                $imap = $accountMgr->imapConnect($composeAccountId);
                $imap->selectFolder($currentFolder);
                $rawEml = $imap->fetchAttachment($origNo, $section);
                $imap->disconnect();

                if ($rawEml === '') {
                    throw new RuntimeException('EML attachment data is empty.');
                }

                $orig          = EmlParser::parse($rawEml);
                $isForward     = isset($_GET['forward_eml']);
                $isReplyAll    = isset($_GET['reply_all']);
                $imagesAllowed = !isset($_GET['images']) || $_GET['images'] === '1';

                $rawHtml = ($orig['body_html'] ?? '') !== ''
                    ? $orig['body_html']
                    : nl2br(htmlspecialchars($orig['body_text'] ?? ''));
                $theme    = $session['theme'] ?? ($_COOKIE['wm_theme'] ?? 'system');
                $bodyHtml = sanitizeHtml($rawHtml, $imagesAllowed, $theme, false, true);

                $replyAddress = ($orig['reply_to'] ?? '') !== '' ? $orig['reply_to'] : ($orig['from'] ?? '');
                $origAccount  = $accountMgr->get($composeAccountId);
                $ownEmail     = (string) ($origAccount['email'] ?? '');
                $ccValue      = $isReplyAll
                    ? buildReplyAllCc((string) ($orig['to'] ?? ''), (string) ($orig['cc'] ?? ''), $replyAddress, $ownEmail)
                    : '';
                $origSubject  = ($orig['subject'] ?? '') !== '' ? $orig['subject'] : '(no subject)';
                $origFrom     = (string) ($orig['from'] ?? '');
                $origDate     = (string) ($orig['date'] ?? '');
                $origTo       = (string) ($orig['to'] ?? '');
                $quoteHeader  = sprintf('On %s, %s wrote:', $origDate, $origFrom);
                $inReplyTo    = trim((string) ($orig['message_id'] ?? ''));

                $prefill = [
                    'to'          => $isForward ? '' : $replyAddress,
                    'cc'          => $ccValue,
                    'subject'     => ($isForward ? 'Fwd: ' : 'Re: ') . preg_replace('/^(Re:|Fwd:)\s*/i', '', $origSubject),
                    'in_reply_to' => $isForward ? '' : $inReplyTo,
                    'reply_to'    => '',
                    'body_html'   => $isForward
                        ? '<br><br><hr><b>--- Forwarded Message ---</b><br>' .
                          '<b>From:</b> ' . htmlspecialchars($origFrom) . '<br>' .
                          '<b>Date:</b> ' . htmlspecialchars($origDate) . '<br>' .
                          '<b>Subject:</b> ' . htmlspecialchars($origSubject) . '<br>' .
                          '<b>To:</b> ' . htmlspecialchars($origTo) . '<br><br>' .
                          $bodyHtml
                        : '<br><br>' . htmlspecialchars($quoteHeader) . '<br><blockquote style="border-left:3px solid #ccc;margin:0;padding-left:1em;color:#666">' . $bodyHtml . '</blockquote>',
                ];
                $replyMsg = $origNo;
            } catch (Throwable $e) {
                error_log('Compose EML reply/forward load failed for user ' . $userId . ', account ' . $composeAccountId . ', orig ' . $origNo . ': ' . $e->getMessage());
                flashSet('danger', 'Could not load attached .eml message. Please try again later.');
            }
        }
    } elseif ($hasExistingMessageContext) {
        // Reply / Forward / Edit Draft
        $origNo = (int) ($_GET['reply'] ?? $_GET['reply_all'] ?? $_GET['forward'] ?? $_GET['edit_draft'] ?? 0);
        try {
            $imap    = $accountMgr->imapConnect($composeAccountId);
            $orig    = $imap->getMessage($currentFolder, $origNo);
            $imap->disconnect();

            $isForward  = isset($_GET['forward']);
            $isReplyAll = isset($_GET['reply_all']);
            $isEditDraft = isset($_GET['edit_draft']);
            $imagesAllowed = !empty($_GET['images']) && $_GET['images'] === '1';

            $rawHtml = $orig['body_html'] ?: nl2br(htmlspecialchars($orig['body_text']));
            $theme = $session['theme'] ?? ($_COOKIE['wm_theme'] ?? 'system');

            // Block remote images from the original body if they were not explicitly accepted
            // in the previous view. This follows User Request.
            $bodyHtml = sanitizeHtml($rawHtml, $isEditDraft ? true : $imagesAllowed, $theme, false, true);

            if ($isEditDraft) {
                $prefill = [
                    'to'          => $orig['to'],
                    'cc'          => $orig['cc'],
                    'bcc'         => $orig['bcc'] ?? '',
                    'subject'     => $orig['subject'],
                    'body_html'   => $bodyHtml,
                    'draft_uid'   => $orig['uid'],
                    'draft_folder'=> $currentFolder,
                    'priority'    => $orig['priority'] ?? 'normal',
                    'request_read_receipt' => !empty($orig['read_receipt_to']),
                    'attachments' => $orig['attachments'] ?? []
                ];
            } else {
                $replyAddress = $orig['reply_to'] ?: $orig['from'];
                $quoteHeader  = sprintf('On %s, %s wrote:', $orig['date'], $orig['from']);
                $origAccount  = $accountMgr->get($composeAccountId);
                $ownEmail     = (string) ($origAccount['email'] ?? '');
                $ccValue      = $isReplyAll
                    ? buildReplyAllCc((string) ($orig['to'] ?? ''), (string) ($orig['cc'] ?? ''), $replyAddress, $ownEmail)
                    : '';

                $prefill = [
                    'to'          => $isForward ? '' : $replyAddress,
                    'cc'          => $ccValue,
                    'subject'     => ($isForward ? 'Fwd: ' : 'Re: ') . preg_replace('/^(Re:|Fwd:)\s*/i', '', $orig['subject']),
                    'in_reply_to' => "<{$orig['uid']}@{$_SERVER['HTTP_HOST']}>",
                    'reply_to'    => '',
                    'body_html'   => $isForward
                        ? '<br><br><hr><b>--- Forwarded Message ---</b><br>' .
                          '<b>From:</b> ' . htmlspecialchars($orig['from']) . '<br>' .
                          '<b>Date:</b> ' . htmlspecialchars($orig['date']) . '<br>' .
                          '<b>Subject:</b> ' . htmlspecialchars($orig['subject']) . '<br>' .
                          '<b>To:</b> ' . htmlspecialchars($orig['to']) . '<br><br>' .
                          $bodyHtml
                        : '<br><br>' . htmlspecialchars($quoteHeader) . '<br><blockquote style="border-left:3px solid #ccc;margin:0;padding-left:1em;color:#666">' . $bodyHtml . '</blockquote>',
                ];
            }
            $replyMsg = $origNo;
        } catch (RuntimeException $e) {
            error_log('Compose reply/forward load failed for user ' . $userId . ', account ' . $composeAccountId . ', orig ' . $origNo . ': ' . $e->getMessage());
            flashSet('danger', 'Could not load original message. Please try again later.');
        }
    }

    // Only restore saved compose input on a fresh compose view to avoid overwriting
    // reply/forward/draft contexts that have their own prefill sources.
    if (!empty($resumePrefill) && !$hasExistingMessageContext) {
        $prefill = $resumePrefill;
        if (!empty($prefill['reply_msg'])) {
            $replyMsg = (int)$prefill['reply_msg'];
        }
        if (!empty($prefill['folder'])) {
            $currentFolder = $prefill['folder'];
        }
        if (!empty($prefill['from_account'])) {
            $composeAccountId = resolveTargetAccountId($accountMgr, $userId, $accountId, (int)$prefill['from_account']);
        }
        if (!empty($prefill['from_unified']) && isValidUnifiedFolder((string)$prefill['from_unified'])) {
            $fromUnified = normalizeUnifiedFolder((string)$prefill['from_unified']);
        }
    }
    // Clear any saved compose data to avoid leaking stale content into future visits.
    unset($_SESSION['compose_prefill']);

    if (!$hasExistingMessageContext && empty($prefill['to']) && !empty($_GET['to'])) {
        $prefill['to'] = preg_replace('/[\x00-\x1F\x7F]/', '', trim((string) $_GET['to']));
    }

    $account = $accountMgr->get($composeAccountId);
    $user    = Database::getInstance()->fetch('SELECT * FROM users WHERE id = ?', [$userId]);
    $rawSignature = ($account['signature'] ?? '') ?: ($user['signature'] ?? '');
    $signature    = sanitizeHtml((string) $rawSignature, true, 'light', false, true);
    if (!empty($user['signature'])) {
        $user['signature'] = sanitizeHtml((string) $user['signature'], true, 'light', false, true);
    }
    $composeAccounts = $accounts;
    foreach ($composeAccounts as &$cAcc) {
        if (!empty($cAcc['signature'])) {
            $cAcc['signature'] = sanitizeHtml((string) $cAcc['signature'], true, 'light', false, true);
        }
    }
    unset($cAcc);

    render('compose', array_merge($layoutCommon, [
        'accounts'          => $composeAccounts,
        'user'              => $user,
        'prefill'           => $prefill,
        'replyMsg'          => $replyMsg,
        'folder'            => $currentFolder,
        'currentAccountId'  => $composeAccountId,
        'composeAccount'    => $account,
        'fromUnified'       => $fromUnified,
        'signature'         => $signature,
        'resumeSend'        => !empty($prefill['resume_send']),
        'pageTitle'         => pageTitle('Compose'),
    ]));
    exit;
}

// ── Send message ──────────────────────────────────────────────────────────────
if ($action === 'send' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $fromAccountId = (int) ($_POST['from_account'] ?? $accountId);
    if (!$accountMgr->belongsToUser($fromAccountId, $userId)) {
        $fromAccountId = $accountId;
    }

    $smtp   = new SmtpClient();
    $params = $accountMgr->smtpParams($fromAccountId);
    // Fix M-3b: use per-account allow_insecure_smtp flag instead of the global config key
    $allowInsecure = (bool) ($params['allow_insecure'] ?? false);
    $smtp->setSslVerify(!$allowInsecure);
    $user   = Database::getInstance()->fetch('SELECT display_name FROM users WHERE id = ?', [$userId]);
    $accountFrom = $accountMgr->get($fromAccountId);

    $fromName = ($accountFrom['sender_name'] ?? '');
    if ($fromName === '' && ($user['display_name'] ?? '') !== '') {
        $fromName = $user['display_name'];
    }
    if ($fromName === '' && ($accountFrom['label'] ?? '') !== '') {
        $fromName = $accountFrom['label'];
    }

    $message = [
        'to'          => $_POST['to']       ?? '',
        'cc'          => $_POST['cc']       ?? '',
        'bcc'         => $_POST['bcc']      ?? '',
        'subject'     => $_POST['subject']  ?? '',
        'reply_to'    => $_POST['reply_to'] ?? '',
        'in_reply_to' => $_POST['in_reply_to'] ?? '',
        'body_html'   => sanitizeHtml($_POST['body_html'] ?? '', true, 'light', false, true),
        'from_name'   => $fromName,
        'priority'    => $_POST['priority'] ?? 'normal',
        'request_read_receipt' => !empty($_POST['request_read_receipt']),
    ];

    $prefillData = array_merge($message, [
        'from_account' => $fromAccountId,
        'draft_uid'    => $_POST['draft_uid'] ?? 0,
        'draft_folder' => $_POST['draft_folder'] ?? 'Drafts',
        'reply_msg'    => $_POST['reply_msg'] ?? 0,
        'folder'       => $_POST['folder'] ?? $currentFolder,
        'from_unified' => $fromUnified,
        'resume_send'  => true,
    ]);
    $composePrefill = sanitizeComposePrefill($prefillData);

    $attachments = [];
    
    // Handle existing attachments to keep (from draft)
    $keepSections = $_POST['keep_attachments'] ?? [];
    $oldDraftUid  = (int)($_POST['draft_uid'] ?? 0);
    $draftFolder  = $_POST['draft_folder'] ?? 'Drafts';
    
    if (!empty($keepSections) && $oldDraftUid > 0) {
        try {
            $imap = $accountMgr->imapConnect($fromAccountId);
            $imap->selectFolder($draftFolder);
            $msgNo = imap_msgno($imap->getConnection(), $oldDraftUid);
            if ($msgNo) {
                $structure = $imap->fetchStructure($msgNo);
                $existingAtts = $imap->getAttachments($msgNo, $structure);
                foreach ($existingAtts as $eAtt) {
                    if (in_array($eAtt['section'], $keepSections)) {
                        $attachments[] = [
                            'name' => $eAtt['filename'],
                            'type' => ($eAtt['type'] ?? 0) . '/' . ($eAtt['subtype'] ?? 'octet-stream'),
                            'data' => $imap->fetchAttachment($msgNo, $eAtt['section']),
                        ];
                    }
                }
            }
            $imap->disconnect();
        } catch (Throwable $e) {
            error_log('Failed to fetch existing attachments for draft: ' . $e->getMessage());
        }
    }

    if (!empty($_FILES['attachments']) && is_array($_FILES['attachments']['name'])) {
        $maxSize = 50 * 1024 * 1024; // 50 MB (requires matching PHP upload_max_filesize/post_max_size)
        $phpUpload = parseIniSize(ini_get('upload_max_filesize'));
        $phpPost   = parseIniSize(ini_get('post_max_size'));
        $limitAdjusted = false;
        if ($phpUpload > 0 && $phpUpload < $maxSize) {
            error_log('Attachment limit reduced to PHP upload_max_filesize: ' . $phpUpload . ' bytes');
            $maxSize = $phpUpload;
            $limitAdjusted = true;
        }
        if ($phpPost > 0 && $phpPost < $maxSize) {
            error_log('Attachment limit reduced to PHP post_max_size: ' . $phpPost . ' bytes');
            $maxSize = $phpPost;
            $limitAdjusted = true;
        }
        if ($limitAdjusted) {
            $mb = round($maxSize / (1024 * 1024), 1);
            flashSet('warning', 'Server limits attachments to ' . $mb . ' MB due to PHP configuration.');
        }
        foreach ($_FILES['attachments']['name'] as $i => $name) {
            if (($_FILES['attachments']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }
            $tmp = $_FILES['attachments']['tmp_name'][$i] ?? '';
            if ($tmp === '' || !is_uploaded_file($tmp)) {
                continue;
            }
            if (filesize($tmp) > $maxSize) {
                continue;
            }

            // Detect the true MIME type server-side; never trust the browser-supplied type
            $detectedMime = 'application/octet-stream';
            if (function_exists('finfo_open')) {
                $fi = finfo_open(FILEINFO_MIME_TYPE);
                if ($fi !== false) {
                    $m = finfo_file($fi, $tmp);
                    if ($m !== false && $m !== '') {
                        $detectedMime = $m;
                    }
                }
            }

            // Block dangerous extensions regardless of MIME type
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $blockedExtensions = [
                'php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar',
                'exe', 'bat', 'cmd', 'com', 'msi', 'vbs', 'vbe', 'js',
                'jse', 'wsf', 'wsh', 'ps1', 'sh', 'bash', 'csh',
                'dll', 'so', 'dylib', 'jar', 'class', 'war',
                'asp', 'aspx', 'cfm', 'cgi', 'pl', 'py', 'rb',
                'htaccess', 'htpasswd',
            ];
            if (in_array($ext, $blockedExtensions, true)) {
                $_SESSION['attachment_rejected'][] = htmlspecialchars($name);
                continue;
            }

            $data = file_get_contents($tmp);
            if ($data === false) {
                continue;
            }
            $attachments[] = [
                'name' => $name,
                'type' => $detectedMime,
                'data' => $data,
            ];
        }
    }
    if (!empty($attachments)) {
        $message['attachments'] = $attachments;
    }

    if (!empty($_SESSION['attachment_rejected'])) {
        $rejected = $_SESSION['attachment_rejected'];
        unset($_SESSION['attachment_rejected']);
        $names = implode(', ', $rejected);
        flashSet('warning', 'The following attachment(s) were removed because their file type is not permitted: ' . $names);
    }

    $isDraft = !empty($_POST['save_draft']);
    $isAjax  = !empty($_POST['ajax']);

    // Require a "to" address only when actually sending (not saving a draft)
    if (!$isDraft && trim($message['to']) === '') {
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'message' => 'A recipient address is required to send a message.']);
            exit;
        }
        $_SESSION['compose_prefill'] = $composePrefill;
        flashSet('danger', 'A recipient address is required to send a message.');
        redirect('?action=compose');
    }

    if ($isDraft) {
        $raw = $smtp->buildRaw($accountFrom['email'], $message);
        $draftsFolder = 'Drafts';
        try {
            $imap = $accountMgr->imapConnect($fromAccountId);
            $draftsFolder = findFolderName($imap->getFolders(), ['Drafts'], 'Drafts');

            // If we are editing an existing draft, delete it first to replace it
            $oldDraftUid = (int)($_POST['draft_uid'] ?? 0);
            if ($oldDraftUid > 0) {
                try {
                    $imap->deleteMessageByUid($draftsFolder, $oldDraftUid);
                } catch (Throwable $e) {
                    // Ignore errors if draft was already deleted
                }
            }

            // Save as unread by only providing \Draft flag (no \Seen)
            $imap->appendToFolder($draftsFolder, $raw, '\\Draft');
            
            // Get the UID of the draft we just saved
            $newDraftUid = $imap->getLastUid($draftsFolder);

            $unreadCount = $imap->getUnreadCount($draftsFolder);
            $imap->disconnect();
            syncFolderUnreadInSession($userId, $fromAccountId, $draftsFolder, $unreadCount);
            
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode([
                    'status' => 'success',
                    'message' => 'Draft saved.',
                    'time' => date('H:i:s'),
                    'folder' => $draftsFolder,
                    'unread_count' => $unreadCount,
                    'draft_uid' => $newDraftUid,
                    'unified_folders' => $_SESSION['unified_folders']['folders'] ?? null,
                    'unified_account_folders' => $_SESSION['unified_account_folders']['accounts'] ?? null,
                ]);
                exit;
            }
            flashSet('success', 'Draft saved.');
        } catch (RuntimeException $e) {
            error_log('Draft save failed for user ' . $userId . ', account ' . $fromAccountId . ': ' . $e->getMessage());
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => 'Could not save draft.']);
                exit;
            }
            flashSet('danger', 'Could not save draft.');
        }
        redirect('?action=inbox&folder=' . urlencode($draftsFolder));
    }

    if ($smtp->send($params, $message)) {
        $raw = $smtp->getLastRaw() ?: $smtp->buildRaw($accountFrom['email'], $message);
        try {
            $imap = $accountMgr->imapConnect($fromAccountId);

            // Delete draft if it exists
            $draftUid = (int)($_POST['draft_uid'] ?? 0);
            if ($draftUid > 0) {
                $draftsFolder = findFolderName($imap->getFolders(), ['Drafts'], 'Drafts');
                try {
                    $imap->deleteMessageByUid($draftsFolder, $draftUid);
                } catch (Throwable $e) {
                    // Ignore
                }
            }

            $sent = findFolderName($imap->getFolders(), ['Sent', 'Sent Items'], 'Sent');
            $imap->appendToFolder($sent, $raw);
            $imap->disconnect();
        } catch (RuntimeException $e) {
            error_log('Sent folder sync failed for account ' . $fromAccountId . ': ' . $e->getMessage());
            // Non-fatal: still consider email sent
        }
        flashSet('success', 'Message sent successfully.');
        if ($fromUnified !== '') {
            redirect('?action=unified&ufolder=' . urlencode($fromUnified));
        }
        redirect('?action=inbox');
        } else {
            $draftSaved = false;
            $draftError = null;
            $newDraftUid = 0;
            $draftsFolder = 'Drafts';
            try {
                $raw = $smtp->buildRaw($accountFrom['email'], $message);
                $imap = $accountMgr->imapConnect($fromAccountId);
                $draftsFolder = findFolderName($imap->getFolders(), ['Drafts'], 'Drafts');

                // Delete existing draft if any, so we don't get duplicates on failed re-sends
                $oldDraftUid = (int)($_POST['draft_uid'] ?? 0);
                if ($oldDraftUid > 0) {
                    try {
                        $imap->deleteMessageByUid($draftsFolder, $oldDraftUid);
                    } catch (Throwable $e) {}
                }

                $imap->appendToFolder($draftsFolder, $raw, '\\Draft');
                $newDraftUid = $imap->getLastUid($draftsFolder);
                $imap->disconnect();
                $draftSaved = true;
            } catch (Throwable $e) {
                $draftError = $e->getMessage();
            }

            // Always redirect to the Drafts folder so the message is never lost.
            // Mark the new draft with the ⚠ indicator if it was saved successfully.
            error_log('Send failed for user ' . $userId . ', account ' . $fromAccountId . ': ' . $smtp->getLog() . ($draftError ? ' Draft error: ' . $draftError : ''));
            if ($draftSaved && $newDraftUid > 0) {
                $_SESSION['last_failed_draft_uid'] = (int)$newDraftUid;
                flashSet('danger', $smtp->getSendErrorForUser() . ' Your message has been saved as a draft.');
            } else {
                $errMsg = $smtp->getSendErrorForUser();
                if ($draftError) {
                    $errMsg .= ' The message could not be saved as a draft — check your IMAP connection.';
                }
                flashSet('danger', $errMsg);
            }
            redirect('?action=inbox&folder=' . urlencode($draftsFolder));
        }
}

// ── Report abuse (spam / phishing) → pre-filled compose ──────────────────────
// Works on a normal message and on an attached .eml (IMAP section id in `section`).
//   report_abuse_analyze  (AJAX GET)  IP candidates of the message, or – with `ip` – RIPEstat abuse contacts
//   report_abuse_eml      (GET)       original message / attached .eml, used to attach it to the report
//   report_abuse_prepare  (POST)      builds the report and opens the normal compose page
if (in_array($action, ['report_abuse_analyze', 'report_abuse_eml', 'report_abuse_prepare'], true)) {
    $raIn      = $action === 'report_abuse_prepare' ? $_POST : $_GET;
    $raMsgNo   = (int) ($raIn['msg'] ?? 0);
    $raFolder  = (string) ($raIn['folder'] ?? 'INBOX');
    $raSection = (string) ($raIn['section'] ?? '');
    $raAccount = resolveTargetAccountId(
        $accountMgr,
        $userId,
        $accountId,
        (isset($raIn['account_id']) && (int) $raIn['account_id'] > 0) ? (int) $raIn['account_id'] : null
    );
    $raBackUrl = '?action=view&folder=' . urlencode($raFolder) . '&msg=' . $raMsgNo
        . ($raAccount !== $accountId ? '&account_id=' . $raAccount : '')
        . ($fromUnified !== '' ? '&from_unified=' . urlencode($fromUnified) : '');

    // Contact lookup for one IP only (no IMAP access needed)
    if ($action === 'report_abuse_analyze' && isAjax() && trim((string) ($_GET['ip'] ?? '')) !== '') {
        $raIp = trim((string) $_GET['ip']);
        if (!AbuseReport::isPublicIp($raIp)) {
            jsonResponse(['ok' => false, 'error' => 'Invalid or non-public IP address.']);
        }
        try {
            jsonResponse(['ok' => true, 'contacts' => AbuseReport::abuseContacts($raIp)]);
        } catch (Throwable $e) {
            error_log('Abuse contact lookup failed for ' . $raIp . ': ' . $e->getMessage());
            jsonResponse(['ok' => true, 'contacts' => [], 'warning' => 'Could not query RIPEstat right now.']);
        }
    }

    $raValid = $raMsgNo > 0 && ($raSection === '' || preg_match('/^[0-9]+(\.[0-9]+)*$/', $raSection) === 1);
    if (!$raValid) {
        if ($action === 'report_abuse_analyze') {
            jsonResponse(['ok' => false, 'error' => 'Invalid message reference.']);
        }
        if ($action === 'report_abuse_eml') {
            http_response_code(400);
            exit('Invalid message reference.');
        }
        flashSet('danger', 'Invalid message reference.');
        redirect('?action=inbox');
    }

    // Original message / attached .eml, to be attached to the report
    if ($action === 'report_abuse_eml') {
        try {
            $imap = $accountMgr->imapConnect($raAccount);
            $raFolder = validateSourceFolder($imap, $raFolder);
            $raw = AbuseReport::loadRaw($imap, $raFolder, $raMsgNo, $raSection);
            $imap->disconnect();
            if (ob_get_level()) ob_clean();
            header('X-Content-Type-Options: nosniff');
            header('Content-Type: message/rfc822');
            header('Content-Disposition: attachment; filename="original-message.eml"');
            header('Content-Length: ' . strlen($raw));
            echo $raw;
            exit;
        } catch (Throwable $e) {
            error_log('Abuse report eml load failed for user ' . $userId . ', account ' . $raAccount . ', msg ' . $raMsgNo . ': ' . $e->getMessage());
            http_response_code(500);
            exit('Error loading message.');
        }
    }

    // Header block of the message / attached .eml
    try {
        $imap = $accountMgr->imapConnect($raAccount);
        $raFolder = validateSourceFolder($imap, $raFolder);
        $raRawHeaders = AbuseReport::loadHeaders($imap, $raFolder, $raMsgNo, $raSection);
        $imap->disconnect();
    } catch (Throwable $e) {
        error_log('Abuse report headers load failed for user ' . $userId . ', account ' . $raAccount . ', msg ' . $raMsgNo . ': ' . $e->getMessage());
        if ($action === 'report_abuse_analyze') {
            jsonResponse(['ok' => false, 'error' => 'Could not load the message headers.']);
        }
        flashSet('danger', 'Could not load the message headers. Please try again later.');
        redirect($raBackUrl);
    }
    $raHeaders = AbuseReport::parseHeaders($raRawHeaders);
    $raPick    = AbuseReport::pickAccount($accounts, $raAccount, $raHeaders);

    if ($action === 'report_abuse_analyze') {
        jsonResponse([
            'ok'             => true,
            'candidates'     => AbuseReport::candidates($raHeaders),
            'sender_account' => $raPick['email'],
            'sender_exact'   => $raPick['exact'],
        ]);
    }

    // report_abuse_prepare (POST; CSRF is already validated by requireAuth())
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        redirect($raBackUrl);
    }
    $raIp     = trim((string) ($_POST['ip'] ?? ''));
    $raType   = AbuseReport::normalizeType((string) ($_POST['type'] ?? 'generic'));
    $raAttach = !empty($_POST['attach']);
    $raStyled = !empty($_POST['html_format']);
    $raLeft   = $raStyled && !empty($_POST['html_left']);
    if (!AbuseReport::isPublicIp($raIp)) {
        flashSet('danger', 'Please enter a valid public IP address to report.');
        redirect($raBackUrl);
    }

    $raNotes    = [];
    $raContacts = [];
    try {
        $raContacts = AbuseReport::abuseContacts($raIp);
        if (!$raContacts) {
            $raNotes[] = '[NO ABUSE CONTACT FOUND ON RIPESTAT FOR ' . $raIp . ' - ADD THE RECIPIENT MANUALLY, THEN DELETE THIS LINE]';
        }
    } catch (Throwable $e) {
        error_log('Abuse contact lookup failed for ' . $raIp . ': ' . $e->getMessage());
        $raNotes[] = '[RIPESTAT LOOKUP FAILED - ADD THE RECIPIENT MANUALLY, THEN DELETE THIS LINE]';
    }
    if (!$raPick['exact']) {
        $raNotes[] = '[CHECK THE FROM ACCOUNT: none of your accounts matches the recipient of this message ('
            . ($raPick['wanted'] ? implode(', ', array_slice($raPick['wanted'], 0, 3)) : 'no recipient found')
            . '); using ' . ($raPick['email'] !== '' ? $raPick['email'] : 'the current account') . '. DELETE THIS LINE BEFORE SENDING]';
    }

    $_SESSION['compose_prefill'] = sanitizeComposePrefill([
        'to'           => implode(', ', $raContacts),
        'subject'      => AbuseReport::buildSubject($raType, $raIp),
        'body_html'    => AbuseReport::buildBodyHtml($raType, $raIp, $raRawHeaders, $raAttach, $raNotes, $raStyled, $raLeft),
        'from_account' => $raPick['id'],
        // The report text goes first, the signature after it (replies keep the signature on top).
        'body_before_signature' => true,
    ]);
    if ($raAttach) {
        $_SESSION['report_abuse_attach'] = [
            'folder'     => $raFolder,
            'msg'        => $raMsgNo,
            'section'    => $raSection,
            'account_id' => $raAccount,
        ];
    } else {
        unset($_SESSION['report_abuse_attach']);
    }
    redirect('?action=compose' . ($fromUnified !== '' ? '&from_unified=' . urlencode($fromUnified) : ''));
}

// ── Settings ──────────────────────────────────────────────────────────────────
if ($action === 'settings') {
    $tab  = $_GET['tab'] ?? 'profile';
    $user = Database::getInstance()->fetch('SELECT * FROM users WHERE id = ?', [$userId]);
    $activeAccount = $accountMgr->get($accountId);
    $tf   = new TwoFactor();

    $totpSecret    = null;
    $recoveryCodes = null;
    $qrUrl         = null;

    // Start 2FA enrollment
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['start_2fa'])) {
        $totpSecret    = $tf->generateSecret();
        $recoveryCodes = $tf->generateRecoveryCodes();
        $qrUrl         = $tf->getOtpauthUrl($totpSecret, $user['email']);
        $tab           = 'security';
        // Stash in session so we can retrieve after verification
        $_SESSION['2fa_enroll'] = [
            'secret' => $totpSecret,
            'codes'  => $recoveryCodes,
        ];
    }

    if ($activeAccount !== null && !empty($activeAccount['signature'])) {
        $activeAccount['signature'] = sanitizeHtml((string) $activeAccount['signature'], true, 'light', false, true);
    }
    if ($user !== null && !empty($user['signature'])) {
        $user['signature'] = sanitizeHtml((string) $user['signature'], true, 'light', false, true);
    }

    render('settings', $layoutCommon + [
        'tab'           => $tab,
        'user'          => $user,
        'account'       => $activeAccount,
        'totpSecret'    => $totpSecret,
        'recoveryCodes' => $recoveryCodes,
        'qrUrl'         => $qrUrl,
        'sessions'      => (new Session())->getAllForUser($userId),
        'pageTitle'     => pageTitle('Settings'),
    ]);
    exit;
}

if ($action === 'settings_save') {
    $tab = $_GET['tab'] ?? 'profile';
    $db  = Database::getInstance();
    $auth = new Auth();
    $account = $accountMgr->get($accountId);

    switch ($tab) {
        case 'profile':
            $name = trim($_POST['display_name'] ?? '');
            if ($account !== null) {
                $accountMgr->update($accountId, $userId, [
                    'label'               => $account['label'],
                    'sender_name'         => $name,
                    'signature'           => $account['signature'] ?? '',
                    'email'               => $account['email'],
                    'imap_host'           => $account['imap_host'],
                    'imap_port'           => (int)$account['imap_port'],
                    'imap_ssl'            => (int)$account['imap_ssl'],
                    'smtp_host'           => $account['smtp_host'],
                    'smtp_port'           => (int)$account['smtp_port'],
                    'smtp_ssl'            => (int)$account['smtp_ssl'],
                    'smtp_starttls'       => (int)$account['smtp_starttls'],
                    'username'            => $account['username'],
                    'allow_insecure_imap' => (int)($account['allow_insecure_imap'] ?? 0),
                    'allow_insecure_smtp' => (int)($account['allow_insecure_smtp'] ?? 0),
                ]);
            }
            flashSet('success', 'Profile saved for this account.');
            redirect('?action=settings&tab=profile');

        case 'signature':
            $sig = sanitizeHtml((string) ($_POST['signature'] ?? ''), true, 'light', false, true);
            if ($account !== null) {
                $accountMgr->update($accountId, $userId, [
                    'label'               => $account['label'],
                    'sender_name'         => $account['sender_name'] ?? '',
                    'signature'           => $sig,
                    'email'               => $account['email'],
                    'imap_host'           => $account['imap_host'],
                    'imap_port'           => (int)$account['imap_port'],
                    'imap_ssl'            => (int)$account['imap_ssl'],
                    'smtp_host'           => $account['smtp_host'],
                    'smtp_port'           => (int)$account['smtp_port'],
                    'smtp_ssl'            => (int)$account['smtp_ssl'],
                    'smtp_starttls'       => (int)$account['smtp_starttls'],
                    'username'            => $account['username'],
                    'allow_insecure_imap' => (int)($account['allow_insecure_imap'] ?? 0),
                    'allow_insecure_smtp' => (int)($account['allow_insecure_smtp'] ?? 0),
                ]);
            }
            flashSet('success', 'Signature saved for this account.');
            redirect('?action=settings&tab=profile');

        case 'enable_2fa':
            $tf     = new TwoFactor();
            $enroll = $_SESSION['2fa_enroll'] ?? null;
            $secret = is_array($enroll) ? (string) ($enroll['secret'] ?? '') : '';
            $codes  = is_array($enroll) && is_array($enroll['codes'] ?? null) ? $enroll['codes'] : [];
            $code   = trim($_POST['verify_code'] ?? '');

            if ($secret === '' || empty($codes) || !$tf->verify($secret, $code)) {
                flashSet('danger', 'Verification code is incorrect or 2FA setup expired. Please try again.');
                redirect('?action=settings&tab=security');
            }

            $auth->enable2FA($userId, $secret, $codes);
            unset($_SESSION['2fa_enroll']);
            flashSet('success', '2FA has been enabled. Please log in again.');
            redirect('?action=login');

        case 'disable_2fa':
            $auth->disable2FA($userId);
            flashSet('success', 'Two-factor authentication has been disabled.');
            redirect('?action=settings&tab=security');

        case 'security':
            $allowFrom = isset($_POST['allow_from_change']) ? 1 : 0;
            $db->query("UPDATE users SET allow_from_change = ? WHERE id = ?", [$allowFrom, $userId]);
            flashSet('success', 'Settings updated.');
            redirect('?action=settings&tab=security');

        case 'revoke_sessions':
            (new Session())->destroyAllExceptCurrent($userId);
            flashSet('success', 'All other sessions have been revoked.');
            redirect('?action=settings&tab=security');

        case 'revoke_session':
            $token = trim((string) ($_POST['token'] ?? ''));
            if ($token !== '' && ctype_xdigit($token) && strlen($token) === 64) {
                $sessionObj = new Session();
                $current = $sessionObj->current();
                if ($current && hash_equals((string) $current['token'], $token)) {
                    $sessionObj->destroy();
                    redirect('?action=login');
                } else {
                    $sessionObj->revoke($token, $userId);
                    flashSet('success', 'Session revoked.');
                }
            }
            redirect('?action=settings&tab=security');

        case 'add_account':
            $mgr = new Account();
            $accEmail = preg_replace('/[\x00-\x1F\x7F]/', '', trim((string) ($_POST['email'] ?? ''))) ?? '';
            if ($accEmail === '' || filter_var($accEmail, FILTER_VALIDATE_EMAIL) === false) {
                $err = 'Please enter a valid email address.';
                if (isAjax()) {
                    jsonResponse(['ok' => false, 'error' => $err]);
                }
                flashSet('danger', $err);
                redirect('?action=settings&tab=accounts');
            }
            $smtpSsl = !empty($_POST['smtp_ssl']);
            $smtpStarttls = !empty($_POST['smtp_starttls']);
            if ($smtpSsl) {
                $smtpStarttls = false;
            }
            try {
                $newId = $mgr->add($userId, [
                    'label'         => trim($_POST['label']      ?? ''),
                    'sender_name'   => trim($_POST['sender_name'] ?? ''),
                    'email'         => $accEmail,
                    'imap_host'     => trim($_POST['imap_host']  ?? ''),
                    'imap_port'     => (int) ($_POST['imap_port'] ?? 993),
                    'imap_ssl'      => !empty($_POST['imap_ssl']),
                    'smtp_host'     => trim($_POST['smtp_host']  ?? ''),
                    'smtp_port'     => (int) ($_POST['smtp_port'] ?? 587),
                    'smtp_ssl'      => $smtpSsl,
                    'smtp_starttls' => $smtpStarttls,
                    'username'      => trim($_POST['username']   ?? ''),
                    'password'      => $_POST['password']        ?? '',
                    'allow_insecure_imap' => !empty($_POST['allow_insecure_imap']),
                    'allow_insecure_smtp' => !empty($_POST['allow_insecure_smtp']),
                ]);
                $newAcc = $mgr->get($newId);
                $isValid = ($newAcc['validation_status'] === 'valid');
                unset($_SESSION['unified_folders'], $_SESSION['unified_account_folders']);

                if (isAjax()) {
                    jsonResponse([
                        'ok' => true, 
                        'message' => $isValid ? 'Account added.' : 'Account added, but connection failed.',
                        'isValid' => $isValid
                    ]);
                }
                if ($isValid) {
                    flashSet('success', 'Account added.');
                } else {
                    flashSet('warning', 'Account added, but IMAP/SMTP connection failed. Please check your settings.');
                }
            } catch (Exception $e) {
                $errorMessage = debugErrorMessage(
                    'Failed to add account. Please check your settings.',
                    'Failed to add account: ' . $e->getMessage()
                );
                error_log(sprintf('Account add failed for user %d: %s', $userId, $e->getMessage()));
                if (isAjax()) {
                    jsonResponse(['ok' => false, 'error' => $errorMessage]);
                }
                flashSet('danger', $errorMessage);
            }
            redirect('?action=settings&tab=accounts');

        case 'edit_account':
            $mgr = new Account();
            $editId = (int) ($_POST['account_id'] ?? 0);
            if (!$mgr->belongsToUser($editId, $userId)) {
                flashSet('danger', 'Account not found.');
                redirect('?action=settings&tab=accounts');
            }
            $existing = $mgr->get($editId);
            $accEmail = preg_replace('/[\x00-\x1F\x7F]/', '', trim((string) ($_POST['email'] ?? $existing['email']))) ?? '';
            if ($accEmail === '' || filter_var($accEmail, FILTER_VALIDATE_EMAIL) === false) {
                $err = 'Please enter a valid email address.';
                if (isAjax()) {
                    jsonResponse(['ok' => false, 'error' => $err]);
                }
                flashSet('danger', $err);
                redirect('?action=settings&tab=accounts');
            }
            $smtpSsl = !empty($_POST['smtp_ssl']);
            $smtpStarttls = !empty($_POST['smtp_starttls']);
            // SSL takes precedence: if both are checked, disable STARTTLS
            if ($smtpSsl) {
                $smtpStarttls = false;
            }
            $updateData = [
                'label'         => trim($_POST['label']       ?? $existing['label']),
                'sender_name'   => trim($_POST['sender_name'] ?? $existing['sender_name'] ?? ''),
                'signature'     => $existing['signature']     ?? '',
                'email'         => $accEmail,
                'imap_host'     => trim($_POST['imap_host']   ?? $existing['imap_host']),
                'imap_port'     => (int) ($_POST['imap_port'] ?? $existing['imap_port']),
                'imap_ssl'      => !empty($_POST['imap_ssl']),
                'smtp_host'     => trim($_POST['smtp_host']   ?? $existing['smtp_host']),
                'smtp_port'     => (int) ($_POST['smtp_port'] ?? $existing['smtp_port']),
                'smtp_ssl'      => $smtpSsl,
                'smtp_starttls' => $smtpStarttls,
                'username'      => trim($_POST['username']    ?? $existing['username']),
                'allow_insecure_imap' => !empty($_POST['allow_insecure_imap']),
                'allow_insecure_smtp' => !empty($_POST['allow_insecure_smtp']),
            ];
            $newPassword = $_POST['password'] ?? '';
            if ($newPassword !== '') {
                $updateData['password'] = $newPassword;
            }
            try {
                $mgr->update($editId, $userId, $updateData);
                $updatedAcc = $mgr->get($editId);
                $isValid = ($updatedAcc['validation_status'] === 'valid');
                unset($_SESSION['unified_folders'], $_SESSION['unified_account_folders']);

                if (isAjax()) {
                    jsonResponse([
                        'ok' => true, 
                        'message' => $isValid ? 'Account updated.' : 'Account updated, but connection failed.',
                        'isValid' => $isValid
                    ]);
                }
                if ($isValid) {
                    flashSet('success', 'Account updated.');
                } else {
                    flashSet('warning', 'Account updated, but IMAP/SMTP connection failed. Please check your settings.');
                }
            } catch (Exception $e) {
                $errorMessage = debugErrorMessage(
                    'Failed to update account. Please check your settings.',
                    'Failed to update account: ' . $e->getMessage()
                );
                error_log(sprintf('Account update failed for user %d, account %d: %s', $userId, $editId, $e->getMessage()));
                if (isAjax()) {
                    jsonResponse(['ok' => false, 'error' => $errorMessage]);
                }
                flashSet('danger', $errorMessage);
            }
            redirect('?action=settings&tab=accounts');

        case 'delete_account':
            $mgr = new Account();
            $mgr->delete((int) ($_POST['account_id'] ?? 0), $userId);
            unset($_SESSION['unified_folders'], $_SESSION['unified_account_folders']);
            flashSet('success', 'Account removed.');
            redirect('?action=settings&tab=accounts');

        case 'appearance':
            $theme = $_POST['theme'] ?? 'system';
            if (!in_array($theme, Config::THEMES, true)) {
                $theme = 'system';
            }
            $db->query('UPDATE users SET theme = ? WHERE id = ?', [$theme, $userId]);
            flashSet('success', 'Theme preference saved.');
            redirect('?action=settings&tab=appearance');

        case 'enable_captcha':
            Config::set('captcha_enabled', true);
            Config::save();
            // Record activation time so the UI shows "in progress" for 3 minutes (see settings.php).
            // The user-facing message says ~5 minutes as a conservative propagation estimate.
            $_SESSION['captcha_activation_time'] = time();
            flashSet('success', 'CAPTCHA Proof-of-Work activation started. Changes should be applied in about 5 minutes.');
            redirect('?action=settings&tab=system');

        case 'dismiss_db_warning':
            if ($userId !== 1) {
                flashSet('danger', 'Administrator privileges are required for this action.');
                redirect('?action=settings&tab=system');
            }
            Config::set('ignore_db_webroot_warning', true);
            Config::save();
            unset($_SESSION['system_check_cache']);
            redirect('?action=settings&tab=system');

        default:
            redirect('?action=settings');
    }
}

// ── Fix permissions ───────────────────────────────────────────────────────────
if ($action === 'fix_permissions' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (Config::fixPermissions()) {
        flashSet('success', 'Permissions have been updated.');
    } else {
        flashSet('warning', 'Some permissions could not be updated. Please check your server configuration.');
    }
    // fixPermissions() already calls checkSystem() which refreshes the session
    // cache, so the banner will reflect the current state on the next page load.
    redirect('?action=settings&tab=system');
}

// ── Move database outside webroot ─────────────────────────────────────────────
if ($action === 'move_database' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($userId !== 1) {
        flashSet('danger', 'Administrator privileges are required for this action.');
        redirect('?action=settings&tab=profile');
    }
    $targetPath = trim($_POST['db_target_path'] ?? '');
    if ($targetPath === '') {
        $targetPath = Config::suggestSafeDbPath();
    }
    $result = Config::moveDatabase($targetPath);
    if ($result['ok']) {
        // Invalidate the DB singleton so the next request re-connects to the new file
        unset($_SESSION['system_check_cache']);
        flashSet('success', 'Database moved successfully to: ' . $result['new'] . '. The original file has been deleted from the webroot.');
    } else {
        flashSet('danger', 'Database move failed: ' . $result['error']);
    }
    redirect('?action=settings&tab=system');
}

// ── View Recovery Codes ───────────────────────────────────────────────────────
if ($action === 'view_recovery_codes' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $rcState = $_SESSION['rc_attempts'] ?? ['count' => 0, 'until' => 0];
    if (($rcState['until'] ?? 0) > time()) {
        jsonResponse(['ok' => false, 'error' => 'Too many failed attempts. Please try again later.']);
    }

    $password = (string) ($_POST['password'] ?? '');
    if ($password === '' && isAjax()) {
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $password = (string) ($body['password'] ?? '');
    }

    $accountMgr = new Account();
    $primary = Database::getInstance()->fetch('SELECT id FROM accounts WHERE user_id = ? AND is_primary = 1', [$userId]);
    if ($primary) {
        $acc = $accountMgr->get((int)$primary['id']);
        $plain = $acc ? (string) ($acc['password_plain'] ?? '') : '';
        if ($acc && $plain !== '' && $password !== '' && hash_equals($plain, $password)) {
            unset($_SESSION['rc_attempts']);
            $user = Database::getInstance()->fetch('SELECT recovery_codes FROM users WHERE id = ?', [$userId]);
            $encrypted = json_decode($user['recovery_codes'] ?? '[]', true);
            $tf = new TwoFactor();
            $codes = $tf->decryptRecoveryCodes($encrypted);
            jsonResponse(['ok' => true, 'codes' => $codes]);
        }
    }

    $count = (int) ($rcState['count'] ?? 0) + 1;
    $until = $count >= 5 ? (time() + 900) : 0;
    $_SESSION['rc_attempts'] = ['count' => $count, 'until' => $until];
    sleep(1);
    jsonResponse(['ok' => false, 'error' => 'Invalid password.']);
}

// ── Check account credentials ─────────────────────────────────────────────────
if ($action === 'check_account_credentials' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $accountId = (int) ($_POST['accountId'] ?? 0);
    if ($accountId === 0 && isAjax()) {
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $accountId = (int) ($body['accountId'] ?? 0);
    }

    if ($accountId === 0) {
        jsonResponse(['ok' => false, 'error' => 'Invalid account ID.']);
    }

    $accountMgr = new Account();
    $status = $accountMgr->checkCredentials($accountId, $userId);
    jsonResponse(['ok' => true, 'status' => $status]);
}

// ── Test account credentials (without saving) ──────────────────────────────────
if ($action === 'test_credentials' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    
    $accountMgr = new Account();
    try {
        $accountMgr->validateCredentials([
            'imap_host'           => trim($body['imap_host']     ?? ''),
            'imap_port'           => (int)($body['imap_port']    ?? 993),
            'imap_ssl'            => !empty($body['imap_ssl']),
            'smtp_host'           => trim($body['smtp_host']     ?? ''),
            'smtp_port'           => (int)($body['smtp_port']    ?? 587),
            'smtp_ssl'            => !empty($body['smtp_ssl']),
            'smtp_starttls'       => !empty($body['smtp_starttls']),
            'username'            => trim($body['username']      ?? ''),
            'password'            => $body['password']           ?? '',
            'allow_insecure_imap' => !empty($body['allow_insecure_imap']),
            'allow_insecure_smtp' => !empty($body['allow_insecure_smtp']),
        ]);
        jsonResponse(['ok' => true, 'message' => 'Connection successful!']);
    } catch (Exception $e) {
        $errorMessage = debugErrorMessage(
            'Connection test failed. Please verify your settings.',
            $e->getMessage()
        );
        error_log('Credential test failed: ' . $e->getMessage());
        jsonResponse(['ok' => false, 'error' => $errorMessage]);
    }
}

// ── Check for updates ─────────────────────────────────────────────────────────
if ($action === 'check_updates') {
    $newer = Config::getNewerVersion(true);
    $latest = Config::getLatestGitHubVersion();
    $ahead = Config::isLocalVersionAheadOfGitHub();
    $avail = Config::isGitHubRepoAvailable();
    jsonResponse([
        'ok' => true,
        'version' => Config::VERSION,
        'newer_available' => $newer,
        'latest_version' => $latest,
        'is_ahead' => $ahead,
        'repo_available' => $avail
    ]);
}

// ── Fallback ──────────────────────────────────────────────────────────────────
redirect('?action=inbox');

ob_end_flush();
