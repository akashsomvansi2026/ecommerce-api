<?php

declare(strict_types=1);

namespace App\Services;

final class SmtpService
{
    public function send(string $to, string $subject, string $html, string $name = 'Akash Dreamer', ?array $attachment = null): bool
    {
        $host = $_ENV['SMTP_HOST'] ?? '';
        $user = $_ENV['SMTP_USERNAME'] ?? '';
        $password = $_ENV['SMTP_PASSWORD'] ?? '';
        $from = $_ENV['SMTP_FROM'] ?? $user;
        $port = filter_var($_ENV['SMTP_PORT'] ?? '587', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);
        if (!preg_match('/^[a-zA-Z0-9.-]+$/D', $host) || $password === '' || $user === '' || !$port
            || !filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $encoded = static fn (string $value): string => '=?UTF-8?B?' . base64_encode($value) . '?=';
        $headers = [
            'Date: ' . gmdate('D, d M Y H:i:s +0000'),
            'From: ' . $encoded($name) . " <$from>",
            "To: <$to>",
            'Subject: ' . $encoded($subject),
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $message = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($html));
        if ($attachment !== null) {
            $boundary = 'portfolio-' . bin2hex(random_bytes(16));
            $bodyHeaders = array_slice($headers, 0, 5);
            $bodyHeaders[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';
            $fileName = rawurlencode($attachment['name']);
            $message = implode("\r\n", $bodyHeaders) . "\r\n\r\n"
                . "--$boundary\r\n" . implode("\r\n", array_slice($headers, 5)) . "\r\n\r\n"
                . chunk_split(base64_encode($html))
                . "--$boundary\r\nContent-Type: application/pdf\r\nContent-Transfer-Encoding: base64\r\n"
                . "Content-Disposition: attachment; filename*=UTF-8''$fileName\r\n\r\n"
                . chunk_split(base64_encode($attachment['data'])) . "--$boundary--\r\n";
        }
        $offset = 0;
        $scheme = $port === 465 ? 'smtps' : 'smtp';
        $curl = curl_init("$scheme://$host:$port");
        curl_setopt_array($curl, [
            CURLOPT_USERNAME => $user, CURLOPT_PASSWORD => $password,
            CURLOPT_USE_SSL => CURLUSESSL_ALL,
            CURLOPT_MAIL_FROM => "<$from>", CURLOPT_MAIL_RCPT => ["<$to>"],
            CURLOPT_UPLOAD => true, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_INFILESIZE => strlen($message),
            CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 10,
            CURLOPT_READFUNCTION => static function ($handle, $stream, int $length) use ($message, &$offset): string {
                $chunk = substr($message, $offset, $length);
                $offset += strlen($chunk);
                return $chunk;
            },
        ]);
        return curl_exec($curl) !== false;
    }
}
