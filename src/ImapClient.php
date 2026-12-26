<?php
declare(strict_types=1);

/**
 * IMAP client wrapper using PHP's built-in imap_* extension.
 * Handles connection, folder listing, message retrieval, and mutations.
 */
class ImapClient
{
    /** @var resource|false */
    private $conn = false;
    private string $host  = '';
    private string $user  = '';
    private const ENC_NONE = 0;
    private const ENC_BASE64 = 3;
    private const ENC_QPRINT = 4;
    private const CHARSET_PATTERN = '/^[A-Za-z0-9_-]+$/';

    public function connect(
        string $host,
        int    $port,
        bool   $ssl,
        string $username,
        string $password,
        bool   $allowInsecure = false
    ): void {
        if (!extension_loaded('imap')) {
            throw new RuntimeException('PHP IMAP extension is not installed.');
        }

        $safeHost = HostValidator::validateHostAndPort($host, $port);

        $flags = '/imap';
        if ($ssl) {
            $flags .= '/ssl';
        }
        $flags .= '/norsh';
        if ($allowInsecure) {
            $flags .= '/novalidate-cert';
        }

        $mailbox = '{' . $safeHost . ':' . $port . $flags . '}';
        $this->host = $mailbox;
        $this->user = $username;

        // Set shorter timeouts for validation
        if (function_exists('imap_timeout')) {
            imap_timeout(IMAP_OPENTIMEOUT, 15);
            imap_timeout(IMAP_READTIMEOUT, 15);
            imap_timeout(IMAP_WRITETIMEOUT, 15);
            imap_timeout(IMAP_CLOSETIMEOUT, 15);
        }

        // Suppress warnings; check result manually
        $conn = @imap_open($mailbox, $username, $password, 0, 1);
        if ($conn === false) {
            $err = imap_last_error();
            throw new RuntimeException($err ?: 'Unknown IMAP error');
        }
        $this->conn = $conn;
    }

    public function disconnect(bool $expunge = true): void
    {
        if ($this->conn !== false) {
            imap_close($this->conn, $expunge ? CL_EXPUNGE : 0);
            $this->conn = false;
        }
    }

    /** @return resource|false */
    public function getConnection()
    {
        return $this->conn;
    }

    // -------------------------------------------------------------------------
    // Folders
    // -------------------------------------------------------------------------

    public function getFolders(): array
    {
        $this->assertConnected();
        $list = imap_list($this->conn, $this->host, '*');
        if (!is_array($list)) {
            return [];
        }
        return array_map(function (string $raw): array {
            $name = str_replace($this->host, '', $raw);
            $name = mb_convert_encoding($name, 'UTF-8', 'UTF7-IMAP');
            return ['raw' => $raw, 'name' => $name, 'display' => $this->friendlyName($name)];
        }, $list);
    }

    // -------------------------------------------------------------------------
    // Message listing
    // -------------------------------------------------------------------------

    /**
     * Return paginated message summaries for a folder.
     *
     * @param string $folder Folder name
     * @param int    $page   1-based page number
     * @param int    $perPage Items per page
     * @param string $filter 'all' | 'unread_first' | 'unread_only'
     */
    public function getMessages(string $folder, int $page = 1, int $perPage = 30, string $filter = 'all'): array
    {
        $this->reopenFolder($folder);

        $filter = in_array($filter, ['all', 'unread_first', 'unread_only'], true) ? $filter : 'all';
        $page   = max(1, $page);
        $perPage = max(1, $perPage);

        $total = imap_num_msg($this->conn);
        if ($total === 0) {
            return ['messages' => [], 'total' => 0, 'page' => 1, 'pages' => 0];
        }

        if ($filter === 'all') {
            $pages = (int) ceil($total / $perPage);
            $page  = min($page, $pages);

            // Messages are numbered 1..N; we list newest first
            $from  = max(1, $total - ($page * $perPage) + 1);
            $to    = max(1, $total - (($page - 1) * $perPage));

            $overview = imap_fetch_overview($this->conn, "{$from}:{$to}", 0);
            if (!is_array($overview)) {
                return ['messages' => [], 'total' => $total, 'page' => $page, 'pages' => $pages];
            }

            $messages = array_map([$this, 'summaryFromOverview'], $overview);
            $this->enrichMessageSummaries($messages);
            $messages = array_reverse($messages);

            return [
                'messages' => $messages,
                'total'    => $total,
                'page'     => $page,
                'pages'    => $pages,
            ];
        }

        // Unread-first or Unread-only across the entire folder via IMAP UNSEEN search
        $unseenRaw = @imap_search($this->conn, 'UNSEEN');
        @imap_errors();
        $unseenMsgNos = is_array($unseenRaw) ? array_values(array_map('intval', $unseenRaw)) : [];
        rsort($unseenMsgNos, SORT_NUMERIC);
        $unreadTotal = count($unseenMsgNos);

        if ($filter === 'unread_only') {
            if ($unreadTotal === 0) {
                return ['messages' => [], 'total' => 0, 'page' => 1, 'pages' => 0];
            }
            $pages        = (int) ceil($unreadTotal / $perPage);
            $page         = min($page, $pages);
            $offset       = ($page - 1) * $perPage;
            $targetMsgNos = array_slice($unseenMsgNos, $offset, $perPage);
            $filteredTotal = $unreadTotal;
        } else {
            // unread_first: all unread (newest first), followed by all read (newest first)
            $pages        = (int) ceil($total / $perPage);
            $page         = min($page, $pages);
            $offset       = ($page - 1) * $perPage;
            $takeUnseen   = ($offset < $unreadTotal) ? array_slice($unseenMsgNos, $offset, $perPage) : [];
            $needRead     = $perPage - count($takeUnseen);
            $takeRead     = [];

            if ($needRead > 0) {
                $unseenSet  = array_flip($unseenMsgNos);
                $readOffset = max(0, $offset - $unreadTotal);
                $skipped    = 0;
                for ($m = $total; $m >= 1; $m--) {
                    if (isset($unseenSet[$m])) {
                        continue;
                    }
                    if ($skipped < $readOffset) {
                        $skipped++;
                        continue;
                    }
                    $takeRead[] = $m;
                    if (count($takeRead) >= $needRead) {
                        break;
                    }
                }
            }

            $targetMsgNos  = array_merge($takeUnseen, $takeRead);
            $filteredTotal = $total;
        }

        if (empty($targetMsgNos)) {
            return ['messages' => [], 'total' => $filteredTotal, 'page' => $page, 'pages' => $pages];
        }

        $fetchNums = $targetMsgNos;
        sort($fetchNums, SORT_NUMERIC);
        $overview = imap_fetch_overview($this->conn, implode(',', $fetchNums), 0);
        if (!is_array($overview)) {
            return ['messages' => [], 'total' => $filteredTotal, 'page' => $page, 'pages' => $pages];
        }

        $rawSummaries = array_map([$this, 'summaryFromOverview'], $overview);
        $this->enrichMessageSummaries($rawSummaries);

        $byMsgNo = [];
        foreach ($rawSummaries as $summary) {
            $byMsgNo[(int) $summary['msg_no']] = $summary;
        }

        $messages = [];
        foreach ($targetMsgNos as $no) {
            if (isset($byMsgNo[$no])) {
                $messages[] = $byMsgNo[$no];
            }
        }

        return [
            'messages' => $messages,
            'total'    => $filteredTotal,
            'page'     => $page,
            'pages'    => $pages,
        ];
    }

    private function enrichMessageSummaries(array &$messages): void
    {
        foreach ($messages as &$msg) {
            $rawHeaders = imap_fetchheader($this->conn, $msg['msg_no']) ?: '';
            $msg['priority'] = $this->parsePriority($rawHeaders);

            if (!$msg['has_attachments']) {
                $struct = imap_fetchstructure($this->conn, $msg['msg_no']);
                if ($struct && isset($struct->parts)) {
                    foreach ($struct->parts as $part) {
                        if ($this->isAttachment($part)) {
                            $msg['has_attachments'] = true;
                            break;
                        }
                    }
                }
            }
        }
        unset($msg);
    }

    /**
     * Fetch and parse a full message.
     */
    public function getMessage(string $folder, int $msgNo): array
    {
        $this->reopenFolder($folder);

        $header  = imap_headerinfo($this->conn, $msgNo) ?: null;
        $body    = $this->getBody($msgNo);
        $struct  = imap_fetchstructure($this->conn, $msgNo) ?: null;
        $rawHeaders = imap_fetchheader($this->conn, $msgNo) ?: '';

        // Mark as read
        imap_setflag_full($this->conn, (string) $msgNo, '\\Seen');

        $fromAddress = $this->addressToString($header?->from ?? []);

        return [
            'uid'         => imap_uid($this->conn, $msgNo),
            'msg_no'      => $msgNo,
            'subject'     => $this->decodeHeader($header?->subject ?? '(no subject)'),
            'from'        => $fromAddress,
            'to'          => $this->addressToString($header?->to ?? []),
            'cc'          => $this->addressToString($header?->cc ?? []),
            'reply_to'    => $this->addressToString($header?->reply_to ?? []),
            'date'        => date('D, d M Y H:i', $header?->udate ?? time()),
            'body_html'   => $body['html'],
            'body_text'   => $body['text'],
            'attachments' => $struct ? $this->getAttachments($msgNo, $struct) : [],
            'is_read'     => (bool) ($header?->Seen ?? false),
            'priority'    => $this->parsePriority($rawHeaders),
            'read_receipt_to' => $this->parseReadReceipt($rawHeaders),
            'auth_status' => EmailAuthAnalyzer::analyze($rawHeaders, $fromAddress),
        ];
    }

    // -------------------------------------------------------------------------
    // Mutations
    // -------------------------------------------------------------------------

    public function deleteMessage(string $folder, int $msgNo): bool
    {
        $this->reopenFolder($folder);
        imap_delete($this->conn, (string) $msgNo);
        return imap_expunge($this->conn);
    }

    public function deleteMessageByUid(string $folder, int $uid): bool
    {
        $this->reopenFolder($folder);
        imap_delete($this->conn, (string) $uid, FT_UID);
        return imap_expunge($this->conn);
    }

    public function moveMessage(string $folder, int $msgNo, string $dest): bool
    {
        $this->reopenFolder($folder);
        $destRaw = mb_convert_encoding($dest, 'UTF7-IMAP', 'UTF-8');
        return (bool) imap_mail_move($this->conn, (string) $msgNo, $destRaw);
    }

    public function copyMessage(string $folder, int $msgNo, string $dest): bool
    {
        $this->reopenFolder($folder);
        $destRaw = mb_convert_encoding($dest, 'UTF7-IMAP', 'UTF-8');
        return (bool) imap_mail_copy($this->conn, (string) $msgNo, $destRaw);
    }

    public function moveMessageByUid(string $folder, int $uid, string $dest): bool
    {
        $this->reopenFolder($folder);
        $destRaw = mb_convert_encoding($dest, 'UTF7-IMAP', 'UTF-8');
        return (bool) imap_mail_move($this->conn, (string) $uid, $destRaw, CP_UID);
    }

    public function copyMessageByUid(string $folder, int $uid, string $dest): bool
    {
        $this->reopenFolder($folder);
        $destRaw = mb_convert_encoding($dest, 'UTF7-IMAP', 'UTF-8');
        return (bool) imap_mail_copy($this->conn, (string) $uid, $destRaw, CP_UID);
    }

    public function markRead(string $folder, int $msgNo, bool $read): bool
    {
        $this->reopenFolder($folder);
        if ($read) {
            imap_setflag_full($this->conn, (string) $msgNo, '\\Seen');
        } else {
            imap_clearflag_full($this->conn, (string) $msgNo, '\\Seen');
        }
        return true;
    }

    public function markReadByUid(string $folder, int $uid, bool $read): bool
    {
        $this->reopenFolder($folder);
        if ($read) {
            imap_setflag_full($this->conn, (string) $uid, '\\Seen', ST_UID);
        } else {
            imap_clearflag_full($this->conn, (string) $uid, '\\Seen', ST_UID);
        }
        return true;
    }

    public function emptyFolder(string $folder): bool
    {
        $this->reopenFolder($folder);
        $total = imap_num_msg($this->conn);
        if ($total === 0) {
            return true;
        }
        // Mark all messages for deletion
        imap_delete($this->conn, '1:*');
        return imap_expunge($this->conn);
    }

    public function getAllUids(string $folder): array
    {
        $this->reopenFolder($folder);
        $raw = @imap_search($this->conn, 'ALL', SE_UID);
        @imap_errors();
        if (!is_array($raw)) {
            return [];
        }
        $uids = array_values(array_filter(array_map('intval', $raw), static fn(int $u): bool => $u > 0));
        sort($uids, SORT_NUMERIC);
        return $uids;
    }

    public function getUidValidity(string $folder): int
    {
        $this->assertConnected();
        $status = @imap_status($this->conn, $this->host . mb_convert_encoding($folder, 'UTF7-IMAP', 'UTF-8'), SA_UIDVALIDITY);
        @imap_errors();
        return $status ? (int) ($status->uidvalidity ?? 0) : 0;
    }

    public function moveMessagesByUids(string $folder, array $uids, string $dest): int
    {
        $cleanUids = array_values(array_unique(array_filter(array_map('intval', $uids), static fn(int $u): bool => $u > 0)));
        if (empty($cleanUids)) {
            return 0;
        }
        $this->reopenFolder($folder);
        $destRaw = mb_convert_encoding($dest, 'UTF7-IMAP', 'UTF-8');
        $movedCount = 0;
        foreach (array_chunk($cleanUids, 200) as $chunk) {
            $sequence = implode(',', $chunk);
            if (@imap_mail_move($this->conn, $sequence, $destRaw, CP_UID)) {
                $movedCount += count($chunk);
            }
        }
        if ($movedCount > 0) {
            @imap_expunge($this->conn);
        }
        return $movedCount;
    }

    public function getMessageUid(string $folder, int $msgNo): int
    {
        if ($msgNo <= 0) {
            return 0;
        }
        $this->reopenFolder($folder);
        $uid = (int) @imap_uid($this->conn, $msgNo);
        @imap_errors();
        return max(0, $uid);
    }

    public function getUnreadCount(string $folder): int
    {
        $this->assertConnected();
        $status = imap_status($this->conn, $this->host . mb_convert_encoding($folder, 'UTF7-IMAP', 'UTF-8'), SA_UNSEEN);
        return $status ? (int) $status->unseen : 0;
    }

    // -------------------------------------------------------------------------
    // Body parsing
    // -------------------------------------------------------------------------

    private function getBody(int $msgNo): array
    {
        $struct = imap_fetchstructure($this->conn, $msgNo);
        if ($struct === false) {
            error_log(sprintf('IMAP warning: fetchstructure failed for message %d (possibly malformed/DSN) - using raw body fallback.', $msgNo));
            $rawBody = imap_body($this->conn, $msgNo);
            // Headers are often still retrievable even when the structure cannot be parsed.
            $rawHeaders = imap_fetchheader($this->conn, $msgNo) ?: '';
            $encoding = $this->detectContentTransferEncoding($rawHeaders);
            $fallback = $this->decodeBodyPart($rawBody ?: '', $encoding);
            return ['html' => '', 'text' => $fallback ?: ''];
        }
        $html   = '';
        $text   = '';

        if (!isset($struct->parts)) {
            // Single-part message
            $body = imap_body($this->conn, $msgNo);
            $body = $this->decodeBodyPart($body, $struct->encoding ?? 0);
            $body = $this->convertCharset($body, $struct->parameters ?? [], "msg {$msgNo}");
            if (strtolower($struct->subtype ?? 'plain') === 'html') {
                $html = $body;
            } else {
                $text = $body;
            }
        } else {
            $this->walkParts($msgNo, $struct->parts, '0', $html, $text);
        }

        if ($html === '' && $text === '') {
            $fallback = $this->decodeBodyPart(imap_body($this->conn, $msgNo), $struct->encoding ?? 0);
            $text = $this->convertCharset($fallback, $struct->parameters ?? [], "msg {$msgNo}");
        }

        return ['html' => $html, 'text' => $text];
    }

    private function walkParts(int $msgNo, array $parts, string $prefix, string &$html, string &$text): void
    {
        foreach ($parts as $i => $part) {
            $section = $prefix === '0' ? (string)($i + 1) : $prefix . '.' . ($i + 1);
            $type    = strtolower($part->subtype ?? 'plain');

            if (isset($part->parts)) {
                $this->walkParts($msgNo, $part->parts, $section, $html, $text);
                continue;
            }

            // Skip attachments (those with a filename/name)
            if ($this->isAttachment($part)) {
                continue;
            }

            if ($part->type === 0) { // text/*
                $raw  = imap_fetchbody($this->conn, $msgNo, $section);
                $body = $this->decodeBodyPart($raw, $part->encoding ?? 0);
                $body = $this->convertCharset($body, $part->parameters ?? [], "msg {$msgNo} section {$section}");
                if ($type === 'html') {
                    $html = $body;
                } else {
                    $text = $body;
                }
            }
        }
    }

    private function decodeBodyPart(string|bool $body, int $encoding): string
    {
        if ($body === false) return '';
        return match ($encoding) {
            self::ENC_BASE64 => base64_decode($body),
            self::ENC_QPRINT => quoted_printable_decode($body),
            default => $body,
        };
    }

    private function detectContentTransferEncoding(string $rawHeaders): int
    {
        if (preg_match('/^Content-Transfer-Encoding:\\s*([a-z0-9_-]+)/mi', $rawHeaders, $matches)) {
            return match (strtolower($matches[1])) {
                'base64' => self::ENC_BASE64,
                'quoted-printable' => self::ENC_QPRINT,
                default => self::ENC_NONE,
            };
        }
        return self::ENC_NONE;
    }

    private function sanitizeCharsetValue(string $value): string
    {
        $withoutQuotes = trim($value, " \t\n\r\0\x0B\"");
        // Strip any extra parameters, e.g. "UTF-8; format=flowed"
        $withoutParams = explode(';', $withoutQuotes, 2)[0];
        return trim($withoutParams);
    }

    private function gatherParameters(object $part): array
    {
        $params = [];
        foreach (['parameters', 'dparameters'] as $prop) {
            if (!isset($part->$prop)) continue;
            $raw = $part->$prop;
            if (is_array($raw)) {
                $params = array_merge($params, $raw);
            } elseif ($raw instanceof \stdClass) {
                $vars = get_object_vars($raw);
                if (empty($vars)) continue;
                foreach ($vars as $v) {
                    if (is_object($v)) {
                        $params[] = $v;
                    } elseif (is_array($v)) {
                        $params = array_merge($params, $v);
                    }
                }
            }
        }
        return $params;
    }

    private function convertCharset(string $body, array $params, string $context = ''): string
    {
        foreach ($params as $p) {
            if (isset($p->attribute) && strtolower($p->attribute) === 'charset') {
                $charset = $this->sanitizeCharsetValue((string) ($p->value ?? ''));
                if ($charset === '') {
                    continue;
                }
                $charsetUpper = strtoupper($charset);
                if ($charsetUpper === 'UTF-8' || $charsetUpper === 'UTF8') {
                    return $body;
                }
                if (!preg_match(self::CHARSET_PATTERN, $charset)) {
                    $ctx = $context ? " while decoding {$context}" : '';
                    error_log(sprintf('IMAP: unsupported charset "%s"%s', $charset, $ctx));
                    return $body;
                }
                try {
                    // mb_convert_encoding may return false (older PHP) or throw (PHP 8+) on invalid charsets
                    $converted = mb_convert_encoding($body, 'UTF-8', $charset);
                    if ($converted === false) return $body;
                    // Treat an unexpected empty result from non-empty input as a failure
                    if ($body !== '' && ($converted === '' || $converted === null)) return $body;
                    return $converted;
                } catch (\Throwable $e) {
                    $ctx = $context ? " in {$context}" : '';
                    error_log(sprintf('IMAP: mb_convert_encoding failed for "%s"%s: %s', $charset, $ctx, $e->getMessage()));
                    return $body;
                }
            }
        }
        return $body;
    }

    // -------------------------------------------------------------------------
    // Attachments
    // -------------------------------------------------------------------------

    public function selectFolder(string $folder): void
    {
        $this->reopenFolder($folder);
    }

    public function fetchStructure(int $msgNo): object
    {
        $this->assertConnected();
        $struct = imap_fetchstructure($this->conn, $msgNo);
        if (!$struct) {
            throw new RuntimeException('Could not fetch structure for message ' . $msgNo);
        }
        return $struct;
    }

    public function getAttachments(int $msgNo, object $struct, string $prefix = ''): array
    {
        $attachments = [];
        if (!isset($struct->parts)) {
            return $attachments;
        }

        foreach ($struct->parts as $i => $part) {
            $section = $prefix === '' ? (string)($i + 1) : $prefix . '.' . ($i + 1);
            
            if ($this->isAttachment($part)) {
                $filename = '';
                foreach (($part->dparameters ?? []) as $dp) {
                    if (strtolower($dp->attribute) === 'filename') {
                        $filename = $this->decodeHeader($dp->value);
                    }
                }
                foreach (($part->parameters ?? []) as $p) {
                    if (strtolower($p->attribute) === 'name') {
                        $filename = $filename ?: $this->decodeHeader($p->value);
                    }
                }

                // Fallback for message/rfc822 which might not have a filename but is an .eml
                if (!$filename && strtolower($part->subtype ?? '') === 'rfc822') {
                    // Try to get subject from encapsulated headers
                    $encHeaders = imap_fetchbody($this->conn, $msgNo, $section . '.0');
                    if ($encHeaders) {
                        if (preg_match('/^Subject: (.*)$/mi', $encHeaders, $matches)) {
                            $filename = $this->decodeHeader(trim($matches[1]));
                            if ($filename) {
                                // Basic cleaning for filesystem safety
                                $filename = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '_', $filename);
                                if (!str_ends_with(strtolower($filename), '.eml')) {
                                    $filename .= '.eml';
                                }
                            }
                        }
                    }
                    
                    if (!$filename && !empty($part->description)) {
                        $filename = $this->decodeHeader($part->description);
                        if ($filename) {
                            $filename = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '_', $filename);
                            if (!str_ends_with(strtolower($filename), '.eml')) {
                                $filename .= '.eml';
                            }
                        }
                    }
                    
                    if (!$filename) {
                        $filename = 'message.eml';
                    }
                }

                $attachments[] = [
                    'section'  => $section,
                    'filename' => $filename ?: 'attachment-' . $section,
                    'size'     => $part->bytes ?? 0,
                    'type'     => $part->type ?? 0,
                    'subtype'  => $part->subtype ?? 'octet-stream',
                ];
            } elseif (isset($part->parts)) {
                // Recursively look for attachments in nested parts (common in SpamAssassin emails)
                $attachments = array_merge($attachments, $this->getAttachments($msgNo, $part, $section));
            }
        }
        return $attachments;
    }

    public function getRawHeaders(string $folder, int $msgNo): string
    {
        $this->reopenFolder($folder);
        return imap_fetchheader($this->conn, $msgNo) ?: '';
    }

    public function getRawMessage(string $folder, int $msgNo): string
    {
        $this->reopenFolder($folder);
        return imap_fetchbody($this->conn, $msgNo, "");
    }

    public function fetchAttachment(int $msgNo, string $section): string
    {
        $this->assertConnected();
        $struct = imap_fetchstructure($this->conn, $msgNo);
        if ($struct === false) {
            throw new RuntimeException(sprintf('IMAP: could not fetch structure for message %d (section %s - MIME part identifier)', $msgNo, $section));
        }
        $part   = $this->findPartBySection($struct, $section);
        
        if ($part && $part->type === 2 && strtolower($part->subtype ?? '') === 'rfc822') {
            // For message/rfc822 parts, imap_fetchbody(..., section) only returns the body.
            // We need to fetch section.0 to get the encapsulated headers.
            $headers = imap_fetchbody($this->conn, $msgNo, $section . '.0');
            $body    = imap_fetchbody($this->conn, $msgNo, $section);
            
            if ($headers === false) $headers = '';
            if ($body === false) $body = '';
            
            $decodedBody = $this->decodeBodyPart($body, $part->encoding ?? 0);
            if ($headers !== '') {
                return rtrim($headers, "\r\n") . "\r\n\r\n" . ltrim($decodedBody, "\r\n");
            }
            return $decodedBody;
        }

        $encoding = $part ? ($part->encoding ?? 0) : 0;
        $raw = imap_fetchbody($this->conn, $msgNo, $section);
        return $this->decodeBodyPart($raw, $encoding);
    }

    private function findPartBySection(object $struct, string $section): ?object
    {
        $parts = explode('.', $section);
        $current = $struct;
        foreach ($parts as $p) {
            $idx = (int)$p - 1;
            if (!isset($current->parts[$idx])) {
                return null;
            }
            $current = $current->parts[$idx];
        }
        return $current;
    }

    public function appendToFolder(string $folder, string $raw, string $flags = "\\Seen"): bool
    {
        $this->assertConnected();
        $folderRaw = $this->host . mb_convert_encoding($folder, 'UTF7-IMAP', 'UTF-8');
        $ok = imap_append($this->conn, $folderRaw, $raw, $flags);
        if ($ok === false) {
            throw new RuntimeException('Failed to append message to folder ' . $folder);
        }
        return true;
    }

    public function getLastUid(string $folder): int
    {
        $this->reopenFolder($folder);
        $total = imap_num_msg($this->conn);
        if ($total === 0) return 0;
        return (int) imap_uid($this->conn, $total);
    }

    public function createFolder(string $name): bool
    {
        $this->assertConnected();
        $nameRaw = $this->host . mb_convert_encoding($name, 'UTF7-IMAP', 'UTF-8');
        $ok = imap_createmailbox($this->conn, $nameRaw);
        if ($ok === false) {
            throw new RuntimeException('Failed to create folder: ' . $name);
        }
        return true;
    }

    public function renameFolder(string $oldName, string $newName): bool
    {
        $this->assertConnected();
        $oldRaw = $this->host . mb_convert_encoding($oldName, 'UTF7-IMAP', 'UTF-8');
        $newRaw = $this->host . mb_convert_encoding($newName, 'UTF7-IMAP', 'UTF-8');
        $ok = imap_renamemailbox($this->conn, $oldRaw, $newRaw);
        if ($ok === false) {
            throw new RuntimeException('Failed to rename folder: ' . $oldName);
        }
        return true;
    }

    public function deleteFolder(string $name): bool
    {
        $this->assertConnected();
        $nameRaw = $this->host . mb_convert_encoding($name, 'UTF7-IMAP', 'UTF-8');
        $ok = imap_deletemailbox($this->conn, $nameRaw);
        if ($ok === false) {
            throw new RuntimeException('Failed to delete folder: ' . $name);
        }
        return true;
    }

    private function isAttachment(object $part): bool
    {
        // Explicit attachment disposition
        if (isset($part->disposition) && strtolower($part->disposition) === 'attachment') {
            return true;
        }

        // Check for filename in parameters or dparameters
        $params = $this->gatherParameters($part);
        foreach ($params as $p) {
            if (isset($p->attribute) && (strtolower($p->attribute) === 'filename' || strtolower($p->attribute) === 'name')) {
                return true;
            }
        }

        // SpamAssassin often wraps original email as message/rfc822
        if (isset($part->subtype) && strtolower($part->subtype) === 'rfc822') {
            return true;
        }

        // Some parts might be marked as inline but have a filename, treat them as attachments too
        if (isset($part->disposition) && strtolower($part->disposition) === 'inline') {
            foreach ($params as $p) {
                if (isset($p->attribute) && (strtolower($p->attribute) === 'filename' || strtolower($p->attribute) === 'name')) {
                    return true;
                }
            }
        }

        return false;
    }

    // -------------------------------------------------------------------------
    // Header helpers
    // -------------------------------------------------------------------------

    private function summaryFromOverview(object $ov): array
    {
        // Try to detect attachments from overview if possible (some servers support it)
        $hasAttachments = (bool) ($ov->has_attachment ?? false);

        return [
            'msg_no'  => $ov->msgno,
            'uid'     => $ov->uid,
            'subject' => $this->decodeHeader($ov->subject ?? '(no subject)'),
            'from'    => $this->decodeHeader($ov->from ?? ''),
            'date'    => isset($ov->udate) ? date('d M Y H:i', $ov->udate) : '',
            'timestamp' => (int) ($ov->udate ?? 0),
            'is_read' => (bool) $ov->seen,
            'is_flagged' => (bool) ($ov->flagged ?? false),
            'size'    => (int) ($ov->size ?? 0),
            'has_attachments' => $hasAttachments,
            'priority' => 'normal', // Will be updated in getMessages loop
        ];
    }

    private function parsePriority(string $headers): string
    {
        if (preg_match('/^X-Priority:\s*([1-5])/mi', $headers, $m)) {
            return match ((int)$m[1]) {
                1, 2 => 'high',
                4, 5 => 'low',
                default => 'normal'
            };
        }
        if (preg_match('/^Importance:\s*(high|normal|low)/mi', $headers, $m)) {
            return strtolower($m[1]);
        }
        return 'normal';
    }

    private function parseReadReceipt(string $headers): ?string
    {
        if (preg_match('/^Disposition-Notification-To:\s*(.*)$/mi', $headers, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    private function decodeHeader(string $str): string
    {
        $decoded = imap_mime_header_decode($str);
        $out     = '';
        foreach ($decoded as $part) {
            $charset = $part->charset === 'default' ? 'UTF-8' : $part->charset;
            $text    = @mb_convert_encoding($part->text, 'UTF-8', $charset);
            $out    .= $text !== false ? $text : $part->text;
        }
        return $out;
    }

    private function addressToString(array $addresses): string
    {
        return implode(', ', array_map(function (object $a): string {
            $name = $this->decodeHeader($a->personal ?? '');
            $addr = ($a->mailbox ?? '') . '@' . ($a->host ?? '');
            return $name ? "{$name} <{$addr}>" : $addr;
        }, $addresses));
    }

    public function appendMessage(string $folder, string $rawMessage): bool
    {
        $this->assertConnected();
        $folderRaw = $this->host . mb_convert_encoding($folder, 'UTF7-IMAP', 'UTF-8');
        return imap_append($this->conn, $folderRaw, $rawMessage);
    }

    public function getFriendlyName(string $name): string
    {
        return $this->friendlyName($name);
    }

    private function friendlyName(string $name): string
    {
        $map = [
            'INBOX'       => 'Inbox',
            'Sent'        => 'Sent',
            'Sent Items'  => 'Sent',
            'Drafts'      => 'Drafts',
            'Trash'       => 'Trash',
            'Deleted'     => 'Trash',
            'Deleted Items' => 'Trash',
            'Spam'        => 'Spam',
            'Junk'        => 'Spam',
            'Junk E-mail' => 'Spam',
        ];
        return $map[$name] ?? $name;
    }

    private function reopenFolder(string $folder): void
    {
        $this->assertConnected();
        $folderRaw = $this->host . mb_convert_encoding($folder, 'UTF7-IMAP', 'UTF-8');
        if (!imap_reopen($this->conn, $folderRaw)) {
            throw new RuntimeException('Cannot open folder: ' . $folder);
        }
    }

    private function assertConnected(): void
    {
        if ($this->conn === false) {
            throw new RuntimeException('Not connected to IMAP server.');
        }
    }
}
