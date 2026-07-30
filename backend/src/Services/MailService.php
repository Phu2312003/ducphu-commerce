<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class MailService
{
    public function sendPasswordReset(array $user, string $token, string $expiresAt): array
    {
        $to = trim((string) ($user['email'] ?? ''));

        if ($to === '') {
            return ['sent' => false, 'skipped' => true, 'error' => 'Tai khoan khong co email.'];
        }

        $frontendUrl = rtrim((string) config('app.frontend_url', ''), '/');
        $resetUrl = $frontendUrl . '/forgot-password?token=' . rawurlencode($token);
        $subject = 'Dat lai mat khau ' . (string) config('app.name', 'DucPhu Commerce');
        $text = sprintf(
            "Xin chao %s,\n\nBan da yeu cau dat lai mat khau. Vui long mo lien ket sau truoc %s:\n%s\n\nNeu ban khong yeu cau, hay bo qua email nay.",
            (string) ($user['full_name'] ?? $to),
            $expiresAt,
            $resetUrl
        );
        $html = nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'));

        return $this->send($to, $subject, $html, $text);
    }

    public function sendContactNotification(array $contact): array
    {
        $to = trim((string) env('CONTACT_NOTIFY_EMAIL', ''));

        if ($to === '') {
            $to = trim((string) env('MAIL_FROM_ADDRESS', ''));
        }

        if ($to === '') {
            return ['sent' => false, 'skipped' => true, 'error' => 'Chưa cấu hình CONTACT_NOTIFY_EMAIL.'];
        }

        $subject = 'Liên hệ mới từ ' . ($contact['name'] ?? 'khách hàng');
        $message = sprintf(
            "Bạn có liên hệ mới từ website.\n\nHọ tên: %s\nEmail: %s\nSĐT: %s\nChủ đề: %s\n\nNội dung:\n%s",
            (string) ($contact['name'] ?? ''),
            (string) ($contact['email'] ?? ''),
            (string) ($contact['phone'] ?? ''),
            (string) ($contact['subject'] ?? 'Không có chủ đề'),
            (string) ($contact['message'] ?? '')
        );

        return $this->send($to, $subject, nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')), $message, $contact['email'] ?? null);
    }

    public function sendContactReply(array $contact, string $subject, string $message): array
    {
        $to = trim((string) ($contact['email'] ?? ''));

        if ($to === '') {
            return ['sent' => false, 'skipped' => true, 'error' => 'Liên hệ này không có email để phản hồi.'];
        }

        return $this->send($to, $subject, nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')), $message);
    }

    public function send(string $to, string $subject, string $html, ?string $text = null, ?string $replyTo = null): array
    {
        $host = trim((string) env('MAIL_HOST', ''));
        $username = trim((string) env('MAIL_USERNAME', ''));
        $password = (string) env('MAIL_PASSWORD', '');
        $fromAddress = trim((string) env('MAIL_FROM_ADDRESS', $username));
        $fromName = trim((string) env('MAIL_FROM_NAME', (string) config('app.name', 'DucPhu Commerce')));
        $port = (int) env('MAIL_PORT', 587);
        $encryption = strtolower(trim((string) env('MAIL_ENCRYPTION', 'tls')));

        if ($host === '' || $username === '' || $password === '' || $fromAddress === '') {
            return ['sent' => false, 'skipped' => true, 'error' => 'Chưa cấu hình SMTP đầy đủ.'];
        }

        try {
            $to = $this->normalizeEmail($to);
            $fromAddress = $this->normalizeEmail($fromAddress);
            $replyTo = $replyTo ? $this->normalizeEmail($replyTo) : null;

            $this->sendSmtp($host, $port, $encryption, $username, $password, $fromAddress, $fromName, $to, $subject, $html, $text, $replyTo);
            return ['sent' => true, 'skipped' => false, 'error' => null];
        } catch (\Throwable $exception) {
            return ['sent' => false, 'skipped' => false, 'error' => $exception->getMessage()];
        }
    }

    private function sendSmtp(
        string $host,
        int $port,
        string $encryption,
        string $username,
        string $password,
        string $fromAddress,
        string $fromName,
        string $to,
        string $subject,
        string $html,
        ?string $text,
        ?string $replyTo
    ): void {
        $remote = ($encryption === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
        $socket = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT);

        if (!$socket) {
            throw new RuntimeException('Không kết nối được SMTP: ' . ($errstr ?: (string) $errno));
        }

        stream_set_timeout($socket, 20);

        try {
            $this->expect($socket, [220]);
            $serverName = parse_url((string) config('app.url', 'localhost'), PHP_URL_HOST) ?: 'localhost';
            $this->command($socket, 'EHLO ' . $serverName, [250]);

            if ($encryption === 'tls') {
                $this->command($socket, 'STARTTLS', [220]);

                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('Không bật được TLS cho SMTP.');
                }

                $this->command($socket, 'EHLO ' . $serverName, [250]);
            }

            $this->command($socket, 'AUTH LOGIN', [334]);
            $this->command($socket, base64_encode($username), [334]);
            $this->command($socket, base64_encode($password), [235]);
            $this->command($socket, 'MAIL FROM:<' . $fromAddress . '>', [250]);
            $this->command($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
            $this->command($socket, 'DATA', [354]);

            fwrite($socket, $this->buildMessage($fromAddress, $fromName, $to, $subject, $html, $text, $replyTo) . "\r\n.\r\n");
            $this->expect($socket, [250]);
            $this->command($socket, 'QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }

    private function buildMessage(string $fromAddress, string $fromName, string $to, string $subject, string $html, ?string $text, ?string $replyTo): string
    {
        $boundary = 'b' . bin2hex(random_bytes(12));
        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'Message-ID: ' . $this->makeMessageId($fromAddress),
            'From: ' . $this->formatMailbox($fromAddress, $fromName),
            'To: <' . $to . '>',
            'Subject: ' . $this->encodeHeader($subject),
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            'X-Mailer: DucPhu Commerce MailService',
        ];

        if ($replyTo) {
            $headers[] = 'Reply-To: <' . $replyTo . '>';
        }

        $plain = $text ?: trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html)));

        return implode("\r\n", $headers)
            . "\r\n\r\n--" . $boundary
            . "\r\nContent-Type: text/plain; charset=UTF-8"
            . "\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($plain))
            . "\r\n--" . $boundary
            . "\r\nContent-Type: text/html; charset=UTF-8"
            . "\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($html))
            . "\r\n--" . $boundary . '--';
    }

    private function formatMailbox(string $email, string $name): string
    {
        return $this->encodeHeader($name) . ' <' . $email . '>';
    }

    private function encodeHeader(string $value): string
    {
        $value = trim((string) preg_replace('/[\r\n]+/', ' ', $value));

        return function_exists('mb_encode_mimeheader')
            ? mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n")
            : '=?UTF-8?B?' . base64_encode($value) . '?=';
    }

    private function normalizeEmail(string $email): string
    {
        $email = trim((string) preg_replace('/[\r\n]+/', '', $email));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Email khong hop le: ' . $email);
        }

        return $email;
    }

    private function makeMessageId(string $fromAddress): string
    {
        $domain = substr(strrchr($fromAddress, '@') ?: '', 1);

        if ($domain === '') {
            $domain = parse_url((string) config('app.url', ''), PHP_URL_HOST) ?: 'localhost.localdomain';
        }

        $domain = preg_replace('/[^A-Za-z0-9.-]/', '', $domain) ?: 'localhost.localdomain';

        return '<' . bin2hex(random_bytes(16)) . '.' . time() . '@' . $domain . '>';
    }

    private function command(mixed $socket, string $command, array $expectedCodes): string
    {
        fwrite($socket, $command . "\r\n");
        return $this->expect($socket, $expectedCodes);
    }

    private function expect(mixed $socket, array $expectedCodes): string
    {
        $response = '';

        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;

            if (preg_match('/^\d{3}\s/', $line)) {
                break;
            }
        }

        $code = (int) substr($response, 0, 3);

        if (!in_array($code, $expectedCodes, true)) {
            throw new RuntimeException('SMTP trả về lỗi: ' . trim($response));
        }

        return $response;
    }
}
