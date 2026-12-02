<?php
/**
 * Lightweight, zero-dependency SMTP client for Cozy Bake (supports Gmail SMTP STARTTLS/SSL).
 * Uses PHP's built-in openssl stream sockets — no Composer or php.ini sendmail edits required.
 */

if (!function_exists('bakeryBuildEmailHtml')) {
    function bakeryBuildEmailHtml(string $title, string $message): string {
        $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
        $year = date('Y');
        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>
<body style="margin:0;padding:24px;background-color:#F5EDE3;font-family:'Segoe UI',Arial,sans-serif;color:#2C1A11;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;margin:0 auto;background:#FFFFFF;border-radius:16px;overflow:hidden;border:1px solid #EFE6DC;box-shadow:0 6px 20px rgba(92,44,22,0.08);">
    <tr>
      <td style="background:#5C2C16;padding:24px 28px;color:#FFFFFF;">
        <div style="font-size:12px;letter-spacing:1.6px;text-transform:uppercase;color:#EB9E55;font-weight:600;">Cozy Bake</div>
        <h1 style="margin:6px 0 0;font-size:21px;font-weight:700;line-height:1.3;color:#FFFFFF;">{$safeTitle}</h1>
      </td>
    </tr>
    <tr>
      <td style="padding:28px;font-size:15px;line-height:1.65;color:#2C1A11;">
        <p style="margin:0 0 18px;">{$safeMessage}</p>
        <p style="margin:24px 0 0;font-size:13px;color:#8C7A6B;border-top:1px solid #EFE6DC;padding-top:16px;">
          Thank you for choosing <strong>Cozy Bake</strong>.<br>
          &copy; {$year} Cozy Bake Bakery &amp; Reservation System
        </p>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
    }
}

if (!function_exists('bakerySmtpReadResponse')) {
    function bakerySmtpReadResponse($socket): array {
        $lines = [];
        $code = 0;
        while (($line = fgets($socket, 515)) !== false) {
            $lines[] = rtrim($line, "\r\n");
            if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
                $code = (int)$m[1];
                if ($m[2] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }
        return ['code' => $code, 'text' => implode(' | ', $lines)];
    }
}

if (!function_exists('bakerySmtpCommand')) {
    function bakerySmtpCommand($socket, string $command, array $expectedCodes): array {
        fwrite($socket, $command . "\r\n");
        $resp = bakerySmtpReadResponse($socket);
        if (!in_array($resp['code'], $expectedCodes, true)) {
            return ['ok' => false, 'code' => $resp['code'], 'text' => $resp['text']];
        }
        return ['ok' => true, 'code' => $resp['code'], 'text' => $resp['text']];
    }
}

if (!function_exists('bakerySmtpSend')) {
    /**
     * Send an email via SMTP (Gmail STARTTLS on 587 or SSL on 465).
     * Returns ['success' => bool, 'message' => string].
     */
    function bakerySmtpSend(array $config, string $toEmail, string $subject, string $plainBody, ?string $htmlBody = null): array {
        $host = trim((string)($config['smtp_host'] ?? 'smtp.gmail.com'));
        $port = (int)($config['smtp_port'] ?? 587);
        $encryption = strtolower(trim((string)($config['smtp_encryption'] ?? 'tls')));
        $username = trim((string)($config['smtp_username'] ?? ''));
        // Google displays 16-character App Passwords with spaces; strip whitespace safely.
        $password = preg_replace('/\s+/', '', (string)($config['smtp_password'] ?? ''));
        $fromEmail = trim((string)($config['from_email'] ?? $username));
        $fromName = trim((string)($config['from_name'] ?? 'Cozy Bake'));

        if ($host === '' || $port <= 0) {
            return ['success' => false, 'message' => 'Invalid SMTP host or port.'];
        }
        if ($username === '' || $password === '') {
            return ['success' => false, 'message' => 'Gmail address and App Password are required.'];
        }
        if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Invalid sender email address.'];
        }
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Invalid recipient email address.'];
        }

        // Prevent header injection
        $fromEmail = str_replace(["\r", "\n"], '', $fromEmail);
        $fromName = str_replace(["\r", "\n"], '', $fromName);
        $toEmail = str_replace(["\r", "\n"], '', $toEmail);
        $subject = str_replace(["\r", "\n"], ' ', $subject);

        $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $context);
        if (!$socket) {
            return ['success' => false, 'message' => "Could not connect to {$host}:{$port} ({$errstr})."];
        }

        stream_set_timeout($socket, 10);

        try {
            $greeting = bakerySmtpReadResponse($socket);
            if ($greeting['code'] !== 220) {
                return ['success' => false, 'message' => 'SMTP server rejected connection: ' . $greeting['text']];
            }

            $heloHost = 'localhost';
            $ehlo = bakerySmtpCommand($socket, 'EHLO ' . $heloHost, [250]);
            if (!$ehlo['ok']) {
                return ['success' => false, 'message' => 'EHLO failed: ' . $ehlo['text']];
            }

            if ($encryption === 'tls') {
                $starttls = bakerySmtpCommand($socket, 'STARTTLS', [220]);
                if (!$starttls['ok']) {
                    return ['success' => false, 'message' => 'STARTTLS failed: ' . $starttls['text']];
                }
                $cryptoMethod = STREAM_CRYPTO_METHOD_TLS_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                    $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
                }
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                    $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
                }
                if (!@stream_socket_enable_crypto($socket, true, $cryptoMethod)) {
                    return ['success' => false, 'message' => 'TLS encryption handshake failed with ' . $host . '.'];
                }
                $ehlo2 = bakerySmtpCommand($socket, 'EHLO ' . $heloHost, [250]);
                if (!$ehlo2['ok']) {
                    return ['success' => false, 'message' => 'Post-TLS EHLO failed: ' . $ehlo2['text']];
                }
            }

            $auth = bakerySmtpCommand($socket, 'AUTH LOGIN', [334]);
            if (!$auth['ok']) {
                return ['success' => false, 'message' => 'SMTP AUTH LOGIN failed: ' . $auth['text']];
            }
            $userResp = bakerySmtpCommand($socket, base64_encode($username), [334]);
            if (!$userResp['ok']) {
                return ['success' => false, 'message' => 'SMTP username rejected: ' . $userResp['text']];
            }
            $passResp = bakerySmtpCommand($socket, base64_encode($password), [235]);
            if (!$passResp['ok']) {
                return ['success' => false, 'message' => 'Gmail authentication failed. Use a Google App Password (16 characters). Details: ' . $passResp['text']];
            }

            $mailFrom = bakerySmtpCommand($socket, 'MAIL FROM:<' . $fromEmail . '>', [250]);
            if (!$mailFrom['ok']) {
                return ['success' => false, 'message' => 'MAIL FROM rejected: ' . $mailFrom['text']];
            }
            $rcptTo = bakerySmtpCommand($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
            if (!$rcptTo['ok']) {
                return ['success' => false, 'message' => 'Recipient rejected: ' . $rcptTo['text']];
            }
            $dataCmd = bakerySmtpCommand($socket, 'DATA', [354]);
            if (!$dataCmd['ok']) {
                return ['success' => false, 'message' => 'SMTP DATA rejected: ' . $dataCmd['text']];
            }

            $boundary = 'cozybake_' . bin2hex(random_bytes(12));
            $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
            $messageId = '<' . bin2hex(random_bytes(12)) . '@cozybake.local>';

            $headers = [
                'Date: ' . date('r'),
                'Message-ID: ' . $messageId,
                'From: ' . $encodedFromName . ' <' . $fromEmail . '>',
                'To: <' . $toEmail . '>',
                'Subject: ' . $encodedSubject,
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            ];

            $mimeBody = "--{$boundary}\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($plainBody)) . "\r\n";

            if ($htmlBody !== null && $htmlBody !== '') {
                $mimeBody .= "--{$boundary}\r\n"
                    . "Content-Type: text/html; charset=UTF-8\r\n"
                    . "Content-Transfer-Encoding: base64\r\n\r\n"
                    . chunk_split(base64_encode($htmlBody)) . "\r\n";
            }
            $mimeBody .= "--{$boundary}--\r\n";

            $rawMessage = implode("\r\n", $headers) . "\r\n\r\n" . $mimeBody;
            // Dot-stuff lines beginning with a period per RFC 5321
            $rawMessage = preg_replace('/^\./m', '..', $rawMessage);

            fwrite($socket, $rawMessage . "\r\n.\r\n");
            $endResp = bakerySmtpReadResponse($socket);
            if ($endResp['code'] !== 250) {
                return ['success' => false, 'message' => 'SMTP message rejected: ' . $endResp['text']];
            }

            bakerySmtpCommand($socket, 'QUIT', [221]);
            return ['success' => true, 'message' => 'Email sent successfully via SMTP.'];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => 'SMTP error: ' . $e->getMessage()];
        } finally {
            if (is_resource($socket)) {
                fclose($socket);
            }
        }
    }
}
?>
