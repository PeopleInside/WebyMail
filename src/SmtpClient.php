<?php
declare(strict_types=1);

/**
 * Minimal SMTP client using PHP streams.
 * Supports plain, SSL (port 465) and STARTTLS (port 587).
 * No external dependencies required.
 */
class SmtpClient
{
    /** @var resource|false */
    private $socket = false;
    private string $log   = '';
    private ?string $lastRaw = null;
    private bool $sslVerify = true;

    public function setSslVerify(bool $verify): void
    {
        $this->sslVerify = $verify;
    }

    public function send(array $account, array $message): bool
    {
        $host      = $account['smtp_host'];
        $port      = (int)   $account['smtp_port'];
        $ssl       = (bool)  $account['smtp_ssl'];
        $starttls  = (bool)  $account['smtp_starttls'];
        $username  = $account['username'];
        $password  = $account['smtp_password'] ?? $account['password'] ?? '';
        $from      = $account['email'];

        try {
            $this->connect($host, $port, $ssl, $starttls);
            $this->authenticate($username, $password);
            $this->sendMessage($from, $message);
            $this->quit();
            return true;
        } catch (RuntimeException $e) {
            $this->log .= 'Error: ' . $e->getMessage() . "\n";
            $this->close();
            return false;
        }
    }

    public function getLog(): string
    {
        return $this->log;
    }

    /**
     * Return a safe, user-facing error message for a failed send.
     *
     * If the server issued a 5xx rejection (e.g. 550 spam policy), the
     * descriptive reason text is extracted and returned so the user understands
     * why the message was refused.  All other server detail (hostnames, banner
     * text, EHLO responses, authentication lines) is stripped.
     */
    public function getSendErrorForUser(): string
    {
        // Walk the log lines looking for the last 5xx server response
        $reason = null;
        foreach (explode("\n", $this->log) as $line) {
            // Lines received from server start with "< "
            if (str_starts_with($line, '< ') && preg_match('/^< (5\d{2})[-\s](.+)$/', $line, $m)) {
                $code = $m[1];
                $text = trim($m[2]);
                // Strip enhanced status codes like "5.7.1 " at the start of the text
                $text = preg_replace('/^\d+\.\d+\.\d+\s+/', '', $text);
                // Keep only printable ASCII, collapse whitespace
                $text = preg_replace('/[^\x20-\x7E]/', '', $text);
                $text = trim((string) preg_replace('/\s{2,}/', ' ', $text));
                if ($text !== '') {
                    $reason = $code . ': ' . $text;
                }
            }
        }

        if ($reason !== null) {
            return 'Message rejected by server — ' . $reason;
        }

        return 'Failed to send message. Please check your account settings or try again later.';
    }

    public function getLastRaw(): ?string
    {
        return $this->lastRaw;
    }

    // -------------------------------------------------------------------------
    // Connection
    // -------------------------------------------------------------------------

    public function connect(string $host, int $port, bool $ssl, bool $starttls): void
    {
        $safeHost = HostValidator::validateHostAndPort($host, $port);
        $proto    = $ssl ? 'ssl' : 'tcp';
        $ctx      = stream_context_create([
            'ssl' => [
                'verify_peer'      => $this->sslVerify,
                'verify_peer_name' => $this->sslVerify,
            ],
        ]);
        $this->socket = @stream_socket_client(
            "{$proto}://{$safeHost}:{$port}",
            $errno,
            $errstr,
            15,
            STREAM_CLIENT_CONNECT,
            $ctx
        );

        if ($this->socket === false) {
            throw new RuntimeException("Cannot connect to {$safeHost}:{$port}: {$errstr}");
        }

        stream_set_timeout($this->socket, 15);
        $this->expect('220');

        // Send EHLO
        $domain = gethostname() ?: 'localhost';
        $this->cmd("EHLO {$domain}");
        $this->expect('250');

        if ($starttls && !$ssl) {
            $this->cmd('STARTTLS');
            $this->expect('220');

            $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }
            if (!stream_socket_enable_crypto($this->socket, true, $cryptoMethod)) {
                throw new RuntimeException('STARTTLS failed.');
            }

            // Re-send EHLO after STARTTLS
            $this->cmd("EHLO {$domain}");
            $this->expect('250');
        }
    }

    public function authenticate(string $username, string $password): void
    {
        $this->cmd('AUTH LOGIN');
        $this->expect('334');
        $this->cmd(base64_encode($username));
        $this->expect('334');
        $this->cmd(base64_encode($password));
        $this->expect('235');
    }

    // -------------------------------------------------------------------------
    // Message transmission
    // -------------------------------------------------------------------------

    private function sendMessage(string $from, array $msg): void
    {
        $fromAddr = $this->extractAddress($from);
        $this->cmd("MAIL FROM:<{$fromAddr}>");
        $this->expect('250');

        $recipients = $this->parseRecipients($msg);
        foreach ($recipients as $addr) {
            $this->cmd("RCPT TO:<{$addr}>");
            $this->expect('250');
        }

        $this->cmd('DATA');
        $this->expect('354');

        $raw = $this->buildRaw($from, $msg);
        // Dot-stuffing: lines starting with '.' need an extra '.' (RFC 5321)
        $raw = preg_replace('/^\./m', '..', $raw);
        $this->write($raw . "\r\n.\r\n");
        $this->expect('250');
    }

    /**
     * Build the raw MIME message (used for sending and mailbox appends).
     * Caller should pass a validated sender address string.
     */
    public function buildRaw(string $from, array $msg): string
    {
        $date     = date('r');
        $msgId    = '<' . bin2hex(random_bytes(16)) . '@webymail>';
        $cleanFrom = $this->sanitizeHeader($this->extractAddress($from));
        $fromFmt   = !empty($msg['from_name'])
            ? '=?UTF-8?B?' . base64_encode($this->sanitizeHeader((string) $msg['from_name'])) . '?= <' . $cleanFrom . '>'
            : $cleanFrom;

        $headers  = "Date: {$date}\r\n";
        $headers .= "Message-ID: {$msgId}\r\n";
        $headers .= "From: {$fromFmt}\r\n";
        $headers .= "To: " . $this->sanitizeHeader($msg['to']) . "\r\n";
        if (!empty($msg['cc'])) {
            $headers .= "Cc: " . $this->sanitizeHeader($msg['cc']) . "\r\n";
        }
        $headers .= "Subject: =?UTF-8?B?" . base64_encode($msg['subject']) . "?=\r\n";
        if (!empty($msg['reply_to'])) {
            $headers .= "Reply-To: " . $this->sanitizeHeader($msg['reply_to']) . "\r\n";
        }
        if (!empty($msg['in_reply_to'])) {
            $headers .= "In-Reply-To: " . $this->sanitizeHeader($msg['in_reply_to']) . "\r\n";
            $headers .= "References: " . $this->sanitizeHeader($msg['in_reply_to']) . "\r\n";
        }
        $headers .= "MIME-Version: 1.0\r\n";

        if (!empty($msg['priority'])) {
            $p = $msg['priority'];
            if ($p === 'high') {
                $headers .= "X-Priority: 1 (Highest)\r\n";
                $headers .= "Importance: High\r\n";
            } elseif ($p === 'low') {
                $headers .= "X-Priority: 5 (Lowest)\r\n";
                $headers .= "Importance: Low\r\n";
            }
        }
        if (!empty($msg['request_read_receipt'])) {
            $headers .= "Disposition-Notification-To: {$fromFmt}\r\n";
        }

        $attachments = $msg['attachments'] ?? [];
        $hasAttachments = !empty($attachments);

        $boundaryAlt   = '---=_WebyMail_ALT_' . bin2hex(random_bytes(8));
        $boundaryMixed = '---=_WebyMail_MIX_' . bin2hex(random_bytes(8));

        if ($hasAttachments) {
            $headers .= "Content-Type: multipart/mixed; boundary=\"{$boundaryMixed}\"\r\n";
        } else {
            $headers .= "Content-Type: multipart/alternative; boundary=\"{$boundaryAlt}\"\r\n";
        }

        $plainText = $msg['body_text'] ?? strip_tags($msg['body_html'] ?? '');
        $htmlBody  = $msg['body_html'] ?? nl2br(htmlspecialchars($plainText));

        // Abuse report (3.6.3): clean text part + dark-mode aware HTML document
        if (!isset($msg['body_text']) && isset($msg['body_html']) && AbuseReport::isReportHtml((string) $msg['body_html'])) {
            $plainText = AbuseReport::toPlainText((string) $msg['body_html']);
            $htmlBody  = AbuseReport::toHtmlDocument((string) $msg['body_html']);
        }

        $body = '';

        if ($hasAttachments) {
            $body .= "--{$boundaryMixed}\r\n";
            $body .= "Content-Type: multipart/alternative; boundary=\"{$boundaryAlt}\"\r\n\r\n";
        }

        $body .= "--{$boundaryAlt}\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($plainText)) . "\r\n";

        $body .= "--{$boundaryAlt}\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($htmlBody)) . "\r\n";

        $body .= "--{$boundaryAlt}--\r\n";

        if ($hasAttachments) {
            foreach ($attachments as $att) {
                $data = chunk_split(base64_encode($att['data']));
                $type = $att['type'] ?? '';
                if (!preg_match('#^[a-zA-Z0-9.+-]+/[a-zA-Z0-9.+-]+$#', $type)) {
                    $type = 'application/octet-stream';
                }
                $rawName = str_replace(["\r", "\n", "\0"], '', $att['name'] ?? 'attachment') ?: 'attachment';
                $name = addcslashes($rawName, "\"\\");
                $body .= "--{$boundaryMixed}\r\n";
                $body .= "Content-Type: {$type}; name=\"{$name}\"\r\n";
                $body .= "Content-Transfer-Encoding: base64\r\n";
                $body .= "Content-Disposition: attachment; filename=\"{$name}\"\r\n\r\n";
                $body .= $data . "\r\n";
            }
            $body .= "--{$boundaryMixed}--\r\n";
        }

        $this->lastRaw = $headers . "\r\n" . $body;
        return $this->lastRaw;
    }

    private function parseRecipients(array $msg): array
    {
        $all   = ($msg['to'] ?? '') . ',' . ($msg['cc'] ?? '') . ',' . ($msg['bcc'] ?? '');
        $addrs = [];
        foreach (explode(',', $all) as $raw) {
            $a = $this->extractAddress(trim($raw));
            if ($a !== '') {
                $addrs[] = $a;
            }
        }
        return array_unique($addrs);
    }

    private function extractAddress(string $str): string
    {
        // Strip CR/LF/NUL first so a crafted "To"/"Cc"/"Bcc" value can never
        // inject extra SMTP commands (e.g. "victim@x>\r\nRCPT TO:<attacker@y").
        $str = str_replace(["\r", "\n", "\0"], '', $str);
        if (preg_match('/<([^>]+)>/', $str, $m)) {
            return $m[1];
        }
        return trim($str);
    }

    private function sanitizeHeader(string $value): string
    {
        return str_replace(["\r", "\n", "\0"], '', $value);
    }

    // -------------------------------------------------------------------------
    // I/O helpers
    // -------------------------------------------------------------------------

    private function cmd(string $command): void
    {
        $this->write($command . "\r\n");
    }

    private function write(string $data): void
    {
        if ($this->socket === false) {
            throw new RuntimeException('Not connected.');
        }
        fwrite($this->socket, $data);
        $this->log .= '> ' . substr($data, 0, 80) . "\n";
    }

    private function read(): string
    {
        $response = '';
        while ($this->socket !== false && !feof($this->socket)) {
            $line      = fgets($this->socket, 512);
            if ($line === false) {
                break;
            }
            $response .= $line;
            $this->log .= '< ' . $line;
            // Continue reading multi-line responses (4th char is '-')
            if (strlen($line) >= 4 && $line[3] === ' ') {
                break;
            }
        }
        return $response;
    }

    private function expect(string $code): string
    {
        $response = $this->read();
        if (strpos($response, $code) !== 0) {
            throw new RuntimeException("Expected {$code}, got: " . trim($response));
        }
        return $response;
    }

    public function quit(): void
    {
        $this->cmd('QUIT');
        $this->close();
    }

    public function close(): void
    {
        if ($this->socket !== false) {
            fclose($this->socket);
            $this->socket = false;
        }
    }
}
