<?php
/**
 * Report abuse (3.6.3) – compose page hook. If the report asked for the original message
 * to be attached, loads assets/js/report-abuse-compose.js (one-shot: the reference is consumed).
 */
$raAttach = $_SESSION['report_abuse_attach'] ?? null;
unset($_SESSION['report_abuse_attach']);
if (is_array($raAttach) && !empty($raAttach['msg'])):
    $raUrl = '?action=report_abuse_eml&folder=' . urlencode((string) ($raAttach['folder'] ?? 'INBOX'))
        . '&msg=' . (int) $raAttach['msg']
        . (($raAttach['section'] ?? '') !== '' ? '&section=' . urlencode((string) $raAttach['section']) : '')
        . ((int) ($raAttach['account_id'] ?? 0) > 0 ? '&account_id=' . (int) $raAttach['account_id'] : '');
?>
<div id="report-abuse-attach" data-url="<?= htmlspecialchars($raUrl) ?>" hidden></div>
<script nonce="<?= $cspNonce ?>" src="assets/js/report-abuse-compose.js?v=<?= urlencode(Config::VERSION) ?>" defer></script>
<?php endif; ?>
