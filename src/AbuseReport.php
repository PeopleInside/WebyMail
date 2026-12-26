<?php
declare(strict_types=1);

/**
 * AbuseReport – helpers for the "Report abuse" feature (added in 3.6.3).
 *
 * Works on the raw headers of a message (or of an attached .eml) to:
 *   - detect the IP address the spam/phishing came from (SPF / Authentication-Results first,
 *     then the Received chain from the oldest hop);
 *   - look up the abuse contact of that IP on RIPEstat (server side, so the CSP is untouched);
 *   - pick the WebyMail account that received the message (used as the "From" of the report);
 *   - build the subject and the English HTML body of the report e-mail.
 *
 * Nothing here sends mail: the result is only used to pre-fill the normal compose page.
 */
final class AbuseReport
{
    private const RIPE_ABUSE_URL = 'https://stat.ripe.net/data/abuse-contact-finder/data.json?resource=';
    private const RIPE_UI_URL    = 'https://stat.ripe.net/app/launchpad/';

    /** Text blocks per report type. The data block is identical for every type. */
    public const TYPES = [
        'generic' => [
            'label'   => 'Generic (spam / phishing / abuse)',
            'subject' => 'Abuse report',
            'intro'   => 'I am writing to report abusive email (spam / phishing / fraudulent content) that was sent from an IP address within your network.',
            'closing' => 'Please investigate this incident, take the appropriate action against the responsible customer or system, and let me know the outcome if possible.',
        ],
        'spam' => [
            'label'   => 'Spam',
            'subject' => 'Spam report',
            'intro'   => 'I am writing to report unsolicited bulk email (spam) that was sent from an IP address within your network. I did not subscribe to or request this email.',
            'closing' => 'Please investigate this incident and take the appropriate action under your Acceptable Use Policy to stop further abuse.',
        ],
        'phishing' => [
            'label'   => 'Phishing',
            'subject' => 'Phishing report',
            'intro'   => 'I am writing to report a phishing email that was sent from an IP address within your network. The message attempts to deceive recipients into disclosing credentials or personal/financial information.',
            'closing' => 'Please investigate this incident urgently, take the appropriate action to stop the abuse, and, where applicable, have any related phishing content removed.',
        ],
    ];

    // ── Source loading ────────────────────────────────────────────────────────

    /**
     * Raw header block of a message ($section === '') or of an attached .eml (IMAP section id).
     */
    public static function loadHeaders(ImapClient $imap, string $folder, int $msgNo, string $section): string
    {
        if ($section === '') {
            return $imap->getRawHeaders($folder, $msgNo);
        }
        $data = self::loadRaw($imap, $folder, $msgNo, $section);
        $parsed = EmlParser::parse($data);
        return (string) ($parsed['raw_headers'] ?? '');
    }

    /**
     * Full RFC 822 source of a message, or of an attached .eml when $section is given.
     */
    public static function loadRaw(ImapClient $imap, string $folder, int $msgNo, string $section): string
    {
        if ($section === '') {
            return $imap->getRawMessage($folder, $msgNo);
        }
        $imap->selectFolder($folder);
        $data = $imap->fetchAttachment($msgNo, $section);
        if ($data === '') {
            throw new RuntimeException('EML attachment data is empty or could not be retrieved.');
        }
        return $data;
    }

    // ── Header parsing ────────────────────────────────────────────────────────

    /**
     * @return array<string, string[]> lower-case header name => list of unfolded values (top first)
     */
    public static function parseHeaders(string $raw): array
    {
        $raw  = str_replace(["\r\n", "\r"], "\n", $raw);
        $out  = [];
        $name = null;
        $val  = '';
        foreach (explode("\n", $raw) as $line) {
            if ($line === '') {
                if ($name !== null) {
                    break; // end of the header block
                }
                continue;
            }
            if (($line[0] === ' ' || $line[0] === "\t") && $name !== null) {
                $val .= ' ' . trim($line);
                continue;
            }
            if (preg_match('/^([!-9;-~]+):[ \t]*(.*)$/', $line, $m)) {
                if ($name !== null) {
                    $out[$name][] = trim($val);
                }
                $name = strtolower($m[1]);
                $val  = $m[2];
            }
        }
        if ($name !== null) {
            $out[$name][] = trim($val);
        }
        return $out;
    }

    private static function first(array $h, string $key): string
    {
        return isset($h[$key][0]) && $h[$key][0] !== '' ? $h[$key][0] : 'n/a';
    }

    private static function decodeMime(string $v): string
    {
        if ($v === '' || strpos($v, '=?') === false) {
            return $v;
        }
        if (function_exists('iconv_mime_decode')) {
            $d = @iconv_mime_decode($v, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if (is_string($d) && $d !== '') {
                return $d;
            }
        }
        return $v;
    }

    // ── IP detection ──────────────────────────────────────────────────────────

    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        if (strpos($ip, ':') === false) {
            [$a, $b] = array_map('intval', explode('.', $ip));
            if ($a >= 224) {
                return false; // multicast / reserved
            }
            if ($a === 100 && $b >= 64 && $b <= 127) {
                return false; // carrier-grade NAT
            }
        }
        return true;
    }

    /** @return string[] */
    private static function extractIps(string $text): array
    {
        $out = [];
        if (preg_match_all('/\b(?:\d{1,3}\.){3}\d{1,3}\b/', $text, $m)) {
            foreach ($m[0] as $ip) {
                $out[] = $ip;
            }
        }
        if (preg_match_all('/[\[(](?:IPv6:)?([0-9a-f]{0,4}(?::[0-9a-f]{0,4}){2,7})[\])]/i', $text, $m)) {
            foreach ($m[1] as $ip) {
                $out[] = $ip;
            }
        }
        return $out;
    }

    /**
     * @param array<string, string[]> $h parsed headers
     * @return array<int, array{ip: string, source: string}>
     */
    public static function candidates(array $h): array
    {
        $list = [];
        $add = static function (?string $ip, string $source) use (&$list): void {
            if ($ip === null || $ip === '') {
                return;
            }
            $ip = rtrim($ip, ';,)]');
            if (!self::isPublicIp($ip)) {
                return;
            }
            foreach ($list as $c) {
                if ($c['ip'] === $ip) {
                    return;
                }
            }
            $list[] = ['ip' => $ip, 'source' => $source];
        };
        $grab = static function (string $pattern, string $text): ?string {
            return preg_match($pattern, $text, $m) ? $m[1] : null;
        };

        $spf = implode(' ', $h['received-spf'] ?? []);
        $add($grab('/client-ip=([^;\s]+)/i', $spf), 'Received-SPF');
        $add($grab('/(?:does not designate|designates)\s+([0-9a-f:.]+)/i', $spf), 'Received-SPF');

        $auth = implode(' ', $h['authentication-results'] ?? []);
        $add($grab('/smtp\.remote-ip=([^;\s]+)/i', $auth), 'Authentication-Results');
        $add($grab('/sender IP is ([0-9a-f:.]+)/i', $auth), 'Authentication-Results');
        $add($grab('/client-ip=([^;\s]+)/i', $auth), 'Authentication-Results');

        $received = $h['received'] ?? [];
        for ($i = count($received) - 1; $i >= 0; $i--) {
            $txt  = preg_replace('/\s+/', ' ', $received[$i]) ?? $received[$i];
            $from = preg_match('/^from\s(.*?)\sby\s/is', $txt, $m) ? $m[1] : $txt;
            foreach (self::extractIps($from) as $ip) {
                $add($ip, 'Received (hop ' . (count($received) - $i) . ' from the oldest)');
            }
        }
        return $list;
    }

    // ── Which account received the message? ──────────────────────────────────

    /**
     * All plausible address variants found in one header value. Handles <addr>, "local@dom"@server,
     * a@b@server, VERP/SRS (local=dom@server) and +tags.
     *
     * @return string[]
     */
    public static function addressVariants(string $value): array
    {
        $out  = [];
        $push = static function (string $a) use (&$out): void {
            $a = strtolower(trim($a));
            $a = preg_replace('/^[<"\']+|[>"\'.]+$/', '', $a) ?? $a;
            if (preg_match('/^[^\s@]+@[^\s@]+$/', $a) && !in_array($a, $out, true)) {
                $out[] = $a;
            }
        };
        if (preg_match_all('/"([^"]+)"@([^\s<>,;]+)/', $value, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $push(strpos($x[1], '@') !== false ? $x[1] : $x[1] . '@' . $x[2]);
            }
        }
        if (preg_match_all('/[^\s<>"\',;()]+@[^\s<>"\',;()]+/', $value, $m)) {
            foreach ($m[0] as $tok) {
                $parts = explode('@', $tok);
                if (count($parts) === 2) {
                    $push($tok);
                    $eq = strrpos($parts[0], '=');
                    if ($eq !== false && $eq > 0) {
                        $push(substr($parts[0], 0, $eq) . '@' . substr($parts[0], $eq + 1));
                    }
                } elseif (count($parts) > 2) {
                    $push(implode('@', array_slice($parts, 0, -1)));
                }
            }
        }
        foreach ($out as $a) {
            [$l, $d] = explode('@', $a, 2);
            if (strpos($l, '+') !== false) {
                $push(explode('+', $l, 2)[0] . '@' . $d);
            }
        }
        return $out;
    }

    /**
     * Recipient addresses of the message, most reliable first (delivery headers, then To/Cc).
     *
     * @param array<string, string[]> $h
     * @return string[]
     */
    public static function wantedAddresses(array $h): array
    {
        $wanted = [];
        foreach (['delivered-to', 'x-original-to', 'envelope-to', 'x-envelope-to', 'to', 'cc'] as $key) {
            foreach ($h[$key] ?? [] as $v) {
                foreach (self::addressVariants($v) as $a) {
                    if (!in_array($a, $wanted, true)) {
                        $wanted[] = $a;
                    }
                }
            }
        }
        return $wanted;
    }

    /**
     * Account whose e-mail matches a recipient of the message. Falls back to the account the
     * message was opened from.
     *
     * @param array<int, array<string, mixed>> $accounts rows of Account::getForUser()
     * @param array<string, string[]>          $h
     * @return array{id: int, exact: bool, wanted: string[], email: string}
     */
    public static function pickAccount(array $accounts, int $ownId, array $h): array
    {
        $wanted = self::wantedAddresses($h);
        $ordered = $accounts;
        usort($ordered, static fn(array $a, array $b): int => ((int) ($b['id'] ?? 0) === $ownId) <=> ((int) ($a['id'] ?? 0) === $ownId));

        foreach ($wanted as $addr) {
            foreach ($ordered as $acc) {
                if (strtolower((string) ($acc['email'] ?? '')) === $addr) {
                    return ['id' => (int) $acc['id'], 'exact' => true, 'wanted' => $wanted, 'email' => (string) $acc['email']];
                }
            }
        }
        $email = '';
        foreach ($accounts as $acc) {
            if ((int) ($acc['id'] ?? 0) === $ownId) {
                $email = (string) ($acc['email'] ?? '');
                break;
            }
        }
        return ['id' => $ownId, 'exact' => false, 'wanted' => $wanted, 'email' => $email];
    }

    // ── RIPEstat ──────────────────────────────────────────────────────────────

    /**
     * Abuse contact e-mail addresses for an IP (RIPEstat covers RIPE, ARIN, APNIC, LACNIC, AFRINIC).
     *
     * @return string[]
     */
    public static function abuseContacts(string $ip): array
    {
        if (!self::isPublicIp($ip)) {
            throw new InvalidArgumentException('Not a public IP address.');
        }
        $url  = self::RIPE_ABUSE_URL . rawurlencode($ip);
        $body = self::httpGet($url);
        $json = json_decode($body, true);
        if (!is_array($json) || !isset($json['data']) || !is_array($json['data'])) {
            throw new RuntimeException('Unexpected RIPEstat response.');
        }
        $contacts = [];
        foreach ((array) ($json['data']['abuse_contacts'] ?? []) as $mail) {
            $mail = trim((string) $mail);
            if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL) !== false && !in_array($mail, $contacts, true)) {
                $contacts[] = $mail;
            }
        }
        return $contacts;
    }

    private static function httpGet(string $url): string
    {
        $ua = 'WebyMail-AbuseReport';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_USERAGENT      => $ua,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $res  = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if (!is_string($res) || $code !== 200) {
                throw new RuntimeException('RIPEstat request failed (HTTP ' . $code . ').');
            }
            return $res;
        }

        $ctx = stream_context_create(['http' => [
            'method'        => 'GET',
            'header'        => ['User-Agent: ' . $ua],
            'timeout'       => 8,
            'ignore_errors' => true,
        ]]);
        $res = @file_get_contents($url, false, $ctx);
        $code = 0;
        $responseHeaders = function_exists('http_get_last_response_headers')
            ? http_get_last_response_headers()
            : ($http_response_header ?? []);
        if (!empty($responseHeaders) && is_array($responseHeaders)
            && preg_match('#HTTP/[\d.]+ (\d{3})#', (string) $responseHeaders[0], $m)) {
            $code = (int) $m[1];
        }
        if ($res === false || $code !== 200) {
            throw new RuntimeException('RIPEstat request failed (HTTP ' . $code . ').');
        }
        return $res;
    }

    // ── Report text ───────────────────────────────────────────────────────────

    public static function normalizeType(string $type): string
    {
        return isset(self::TYPES[$type]) ? $type : 'generic';
    }

    public static function buildSubject(string $type, string $ip): string
    {
        $t = self::TYPES[self::normalizeType($type)];
        return $t['subject'] . ': abuse originating from ' . $ip . ' (' . gmdate('Y-m-d') . ')';
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * English HTML body for the compose editor (the same data block for every report type).
     *
     * The report is wrapped in <div class="wm-ar"> (marker used when the mail is built: readable
     * plain-text part, dark-mode head). Two layouts, both deliberately simple so that ticket
     * systems (Zendesk, Freshdesk, OTRS, RT, osTicket...) that strip CSS or convert the HTML to
     * text still show clean, readable lines: plain tags (h2, p, b, br, pre), "Label: value" lines
     * instead of table layouts, no images, no scripts, no remote resources.
     *
     * @param string[] $notes  reminders shown in bold at the top (the user deletes them before sending)
     * @param bool     $styled optional light styling (inline CSS + dark-mode rules added when sending)
     * @param bool     $left   styled layout only: align to the left instead of centering the card
     */
    public static function buildBodyHtml(string $type, string $ip, string $rawHeaders, bool $attached, array $notes = [], bool $styled = false, bool $left = false): string
    {
        $t = self::TYPES[self::normalizeType($type)];
        $h = self::parseHeaders($rawHeaders);

        $dateRaw = self::first($h, 'date');
        $ts      = $dateRaw !== 'n/a' ? strtotime($dateRaw) : false;
        $dateOut = $ts !== false ? gmdate('D, d M Y H:i:s', $ts) . ' UTC' : $dateRaw;

        $fields = [
            'Source IP address' => $ip,
            'Whois / RIPEstat'  => self::RIPE_UI_URL . rawurlencode($ip),
            'Date'              => $dateOut,
            'From'              => self::decodeMime(self::first($h, 'from')),
            'Return-Path'       => self::first($h, 'return-path'),
            'Subject'           => self::decodeMime(self::first($h, 'subject')),
            'Message-ID'        => self::first($h, 'message-id'),
            'SPF'               => self::first($h, 'received-spf'),
        ];

        $rows = '';
        foreach ($fields as $label => $value) {
            $val = $label === 'Whois / RIPEstat'
                ? '<a href="' . self::e($value) . '">' . self::e($value) . '</a>'
                : self::e($value);
            $rows .= '<b>' . self::e($label) . ':</b> ' . $val . '<br>';
        }

        $received = [];
        foreach ($h['received'] ?? [] as $i => $r) {
            $received[] = '#' . ($i + 1) . ' ' . (preg_replace('/\s+/', ' ', $r) ?? $r);
        }
        $receivedTxt = $received ? implode("\n", $received) : 'n/a';
        // Header block only (defensive: stop at the first blank line)
        $headersTxt  = trim(explode("\n\n", str_replace(["\r\n", "\r"], "\n", $rawHeaders), 2)[0]);

        $notesHtml = '';
        foreach ($notes as $n) {
            $notesHtml .= '<p><strong>' . self::e($n) . '</strong></p>';
        }

        $headersNote = $attached
            ? 'The original message is attached (.eml) and its full headers are included below.'
            : 'The full headers of the original message are included below.';

        if (!$styled) {
            return $notesHtml . '<div class="wm-ar">'
                . '<p>Hello,</p>'
                . '<p>' . self::e($t['intro']) . '</p>'
                . '<p><b>INCIDENT DETAILS</b><br>' . $rows . '</p>'
                . '<p>' . self::e($t['closing']) . '</p>'
                . '<p>' . $headersNote . '</p>'
                . '<p>Thank you,</p><p><br></p>'
                . '<p><b>RECEIVED CHAIN (most recent first)</b></p>'
                . '<pre>' . self::e($receivedTxt) . '</pre>'
                . '<p><b>FULL HEADERS</b></p>'
                . '<pre>' . self::e($headersTxt !== '' ? $headersTxt : 'n/a') . '</pre>'
                . '</div>';
        }

        // Simple styled layout: ONE container (a div), standard tags inside. NO background and NO
        // text colour are set: the message takes the background and text colour of the client or
        // system theme (light or dark), so it can never end up as a white box in dark mode.
        // Greys are semi-transparent (readable on both), the accent is a mid red.
        $margin = $left ? '0' : '0 auto';
        $card = 'max-width: 680px; margin: ' . $margin . '; padding: 18px 22px; border: 1px solid rgba(128,128,128,0.35); border-left: 4px solid #e5484d; '
            . 'font-family: Segoe UI, Helvetica, Arial, sans-serif; font-size: 14px; line-height: 1.55; text-align: left';
        $pre  = 'margin: 0 0 12px 0; padding: 10px 12px; background-color: rgba(128,128,128,0.14); border: 1px solid rgba(128,128,128,0.3); '
            . 'font-family: Consolas, Menlo, Monaco, Courier New, monospace; font-size: 12px; line-height: 1.45; white-space: pre-wrap; word-break: break-all';

        return $notesHtml
            . '<div class="wm-ar wm-ar-card" style="' . $card . '">'
            . '<h2 class="wm-ar-title" style="margin: 0 0 14px 0; padding: 0 0 10px 0; border-bottom: 1px solid rgba(128,128,128,0.3); color: #e5484d; font-size: 18px; line-height: 1.3">'
            . self::e($t['subject']) . ': abuse originating from ' . self::e($ip) . '</h2>'
            . '<p style="margin: 0 0 12px 0">Hello,</p>'
            . '<p style="margin: 0 0 12px 0">' . self::e($t['intro']) . '</p>'
            . '<p style="margin: 0 0 12px 0"><b>INCIDENT DETAILS</b><br>' . $rows . '</p>'
            . '<p style="margin: 0 0 12px 0">' . self::e($t['closing']) . '</p>'
            . '<p style="margin: 0 0 12px 0">' . $headersNote . '</p>'
            . '<p style="margin: 0 0 16px 0">Thank you,</p>'
            . '<p style="margin: 0 0 6px 0"><b>RECEIVED CHAIN (most recent first)</b></p>'
            . '<pre style="' . $pre . '">' . self::e($receivedTxt) . '</pre>'
            . '<p style="margin: 0 0 6px 0"><b>FULL HEADERS</b></p>'
            . '<pre style="' . $pre . '">' . self::e($headersTxt !== '' ? $headersTxt : 'n/a') . '</pre>'
            . '</div>';
    }

    // ── Mail assembly helpers (called by SmtpClient when the message is built) ─────────────────

    /** True when the HTML contains a report built by buildBodyHtml(). */
    public static function isReportHtml(string $html): bool
    {
        return strpos($html, 'class="wm-ar') !== false;
    }

    /**
     * Readable text/plain alternative: one line per field, blank line between paragraphs
     * (plain strip_tags() would glue "<b>Label:</b> value<br>" lines together). Ticket systems
     * that prefer the text part get a clean report.
     */
    public static function toPlainText(string $html): string
    {
        $t = preg_replace('~<\s*br\s*/?>~i', "\n", $html) ?? $html;
        $t = preg_replace('~</\s*(p|div|h[1-6]|pre)\s*>~i', "\n\n", $t) ?? $t;
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace("/[ \t]+\n/", "\n", $t) ?? $t;
        $t = preg_replace("/\n{3,}/", "\n\n", $t) ?? $t;
        return trim($t) . "\n";
    }

    /**
     * Full HTML document for the outgoing report: adds <meta color-scheme> and a fixed, server-side
     * <style> block with the dark-mode rules (@media prefers-color-scheme for Apple Mail,
     * Thunderbird, Outlook, mobile clients...; [data-ogsc]/[data-ogsb] for Outlook.com). The CSS is a
     * constant (never user input). The inline colours stay as the light default, so clients and
     * ticket systems that ignore or strip <style> simply show the light version.
     */
    public static function toHtmlDocument(string $bodyHtml): string
    {
        // The report has no background / text colour of its own, so the client's light or dark theme
        // applies. These meta tags / color-scheme tell the client the message supports both schemes
        // (Apple Mail, Thunderbird, Outlook... then paint a dark page with light text instead of
        // forcing a white one). The CSS is a constant (never user input).
        $css = ':root { color-scheme: light dark; supported-color-schemes: light dark } '
            . '@media (prefers-color-scheme: dark) { .wm-ar-card h2 { color: #fda29b !important } } '
            . '[data-ogsc] .wm-ar-card h2 { color: #fda29b !important }';

        return '<!DOCTYPE html><html><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="color-scheme" content="light dark">'
            . '<meta name="supported-color-schemes" content="light dark">'
            . '<style>' . $css . '</style></head><body>' . $bodyHtml . '</body></html>';
    }
}
