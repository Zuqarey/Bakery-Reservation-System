<?php
/**
 * Persistent website notifications, Gmail SMTP email delivery, and Telegram Bot alerts.
 * All external channels are best-effort and never roll back saved orders or reservations.
 */
require_once __DIR__ . '/smtp_mailer.php';

function bakeryDefaultEmailEvents(): array {
    return [
        'new_order' => true,
        'new_reservation' => true,
        'order_status' => true,
        'reservation_status' => true,
    ];
}

function bakeryDefaultTelegramEvents(): array {
    return [
        'new_order' => true,
        'new_reservation' => true,
        'order_status' => false,
        'reservation_status' => false,
    ];
}

function bakeryLoadEmailConfig(): array {
    $defaults = [
        'enabled' => false,
        'smtp_host' => 'smtp.gmail.com',
        'smtp_port' => 587,
        'smtp_encryption' => 'tls',
        'smtp_username' => '',
        'smtp_password' => '',
        'from_email' => '',
        'from_name' => 'Cozy Bake',
        'events' => bakeryDefaultEmailEvents(),
    ];

    $cfg = __DIR__ . '/email_config.php';
    if (!is_file($cfg)) {
        return $defaults;
    }

    $loaded = require $cfg;
    if (!is_array($loaded)) {
        return $defaults;
    }

    $merged = array_merge($defaults, $loaded);
    $merged['events'] = array_merge(
        bakeryDefaultEmailEvents(),
        is_array($loaded['events'] ?? null) ? $loaded['events'] : []
    );

    // Backward compatibility: if an older email_config.php didn't define 'enabled', infer it.
    if (!array_key_exists('enabled', $loaded)) {
        $hasSmtp = trim((string)$merged['smtp_username']) !== '' && trim((string)$merged['smtp_password']) !== '';
        $hasFrom = trim((string)$merged['from_email']) !== '' && !str_contains((string)$merged['from_email'], 'your-domain.example');
        $merged['enabled'] = $hasSmtp || $hasFrom;
    }

    return $merged;
}

function bakeryLoadTelegramConfig(): array {
    $defaults = [
        'enabled' => false,
        'bot_token' => '',
        'chat_id' => '',
        'events' => bakeryDefaultTelegramEvents(),
    ];

    $cfg = __DIR__ . '/telegram_config.php';
    if (!is_file($cfg)) {
        return $defaults;
    }

    $loaded = require $cfg;
    if (!is_array($loaded)) {
        return $defaults;
    }

    $merged = array_merge($defaults, $loaded);
    $merged['events'] = array_merge(
        bakeryDefaultTelegramEvents(),
        is_array($loaded['events'] ?? null) ? $loaded['events'] : []
    );

    if (!array_key_exists('enabled', $loaded)) {
        $token = trim((string)$merged['bot_token']);
        $chatId = trim((string)$merged['chat_id']);
        $merged['enabled'] = $token !== '' && $chatId !== '' && !str_contains($token, 'YOUR_');
    }

    return $merged;
}

function bakerySendEmail(string $toEmail, string $title, string $message, ?array $overrideConfig = null): array {
    $toEmail = trim($toEmail);
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'Recipient email address is invalid.'];
    }

    $settings = $overrideConfig ?? bakeryLoadEmailConfig();
    $subject = 'Cozy Bake: ' . $title;
    $plainBody = $message . "\n\nThank you,\nCozy Bake";
    $htmlBody = bakeryBuildEmailHtml($title, $message);

    $smtpUser = trim((string)($settings['smtp_username'] ?? ''));
    $smtpPass = trim((string)($settings['smtp_password'] ?? ''));

    if ($smtpUser !== '' && $smtpPass !== '') {
        $result = bakerySmtpSend($settings, $toEmail, $subject, $plainBody, $htmlBody);
        if (!$result['success']) {
            error_log('Gmail SMTP notification failed for ' . $toEmail . ': ' . $result['message']);
        }
        return $result;
    }

    // Fallback to PHP mail() if a sender address was configured without SMTP credentials.
    $from = trim((string)($settings['from_email'] ?? ''));
    $fromName = trim((string)($settings['from_name'] ?? 'Cozy Bake'));
    if ($from !== '' && filter_var($from, FILTER_VALIDATE_EMAIL) && !str_contains($from, 'your-domain.example')) {
        $headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
        $headers .= 'From: ' . sprintf('"%s" <%s>', addcslashes($fromName, '"\\'), $from) . "\r\n";
        if (@mail($toEmail, $subject, $plainBody, $headers)) {
            return ['success' => true, 'message' => 'Email handed off to PHP mail() transport.'];
        }
        error_log('Email notification could not be handed to the configured mail transport for ' . $toEmail);
        return ['success' => false, 'message' => 'PHP mail() transport failed. Configure Gmail SMTP credentials in the Admin Portal.'];
    }

    return ['success' => false, 'message' => 'Gmail SMTP is not configured yet.'];
}

function bakeryTelegramApiRequest(string $token, string $method, array $params = []): array {
    $token = trim($token);
    if ($token === '' || str_contains($token, 'YOUR_')) {
        return ['success' => false, 'message' => 'Telegram bot token is missing.', 'data' => null];
    }

    $url = 'https://api.telegram.org/bot' . rawurlencode($token) . '/' . $method;
    $raw = false;
    $transportError = '';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($params),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $raw = curl_exec($ch);
        if ($raw === false) {
            $transportError = curl_error($ch);
        }
        curl_close($ch);
    } else {
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query($params),
            'timeout' => 8,
            'ignore_errors' => true,
        ]]);
        $raw = @file_get_contents($url, false, $context);
        if ($raw === false) {
            $transportError = 'HTTP request failed.';
        }
    }

    if ($raw === false) {
        return ['success' => false, 'message' => 'Could not reach Telegram API: ' . $transportError, 'data' => null];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return ['success' => false, 'message' => 'Unexpected response from Telegram API.', 'data' => null];
    }

    if (empty($decoded['ok'])) {
        $desc = (string)($decoded['description'] ?? 'Telegram rejected the request.');
        return ['success' => false, 'message' => $desc, 'data' => $decoded];
    }

    return ['success' => true, 'message' => 'OK', 'data' => $decoded['result'] ?? null];
}

function bakerySendTelegram(string $title, string $message, ?array $overrideConfig = null): array {
    $settings = $overrideConfig ?? bakeryLoadTelegramConfig();
    $token = trim((string)($settings['bot_token'] ?? ''));
    $chatId = trim((string)($settings['chat_id'] ?? ''));

    if ($token === '' || $chatId === '' || str_contains($token, 'YOUR_')) {
        return ['success' => false, 'message' => 'Telegram Bot Token and Chat ID are required.'];
    }

    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    $formatted = "<b>Cozy Bake — {$safeTitle}</b>\n\n{$safeMessage}";

    $res = bakeryTelegramApiRequest($token, 'sendMessage', [
        'chat_id' => $chatId,
        'text' => $formatted,
        'parse_mode' => 'HTML',
        'disable_web_page_preview' => 'true',
    ]);

    if (!$res['success']) {
        error_log('Telegram notification failed: ' . $res['message']);
    }

    return [
        'success' => $res['success'],
        'message' => $res['success'] ? 'Telegram message sent successfully.' : $res['message'],
    ];
}

function bakeryNotify(mysqli $conn, string $audience, int $recipientId, string $title, string $message, string $email = '', string $event = ''): void {
    try {
        $stmt = $conn->prepare('INSERT INTO website_notification (audience, recipient_id, title, message) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('siss', $audience, $recipientId, $title, $message);
        $stmt->execute();
    } catch (Throwable $e) {
        // Notifications must never undo a successfully saved order/reservation.
        error_log('Website notification insert failed: ' . $e->getMessage());
    }

    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $emailCfg = bakeryLoadEmailConfig();
        $eventAllowed = $event === '' || !empty($emailCfg['events'][$event]);
        if (!empty($emailCfg['enabled']) && $eventAllowed) {
            bakerySendEmail($email, $title, $message, $emailCfg);
        }
    }
}

function bakeryTelegramNotify(string $message, string $title = 'Notification', string $event = ''): void {
    $tgCfg = bakeryLoadTelegramConfig();
    $eventAllowed = $event === '' || !empty($tgCfg['events'][$event]);
    if (empty($tgCfg['enabled']) || !$eventAllowed) {
        return;
    }
    bakerySendTelegram($title, $message, $tgCfg);
}

function bakeryNotifyActiveStaff(mysqli $conn, string $title, string $message, string $event = ''): void {
    try {
        $result = $conn->query("SELECT u.user_id, u.email FROM staff s INNER JOIN `user` u ON u.user_id=s.user_id WHERE LOWER(TRIM(s.status))='active'");
        while ($staff = $result->fetch_assoc()) {
            bakeryNotify($conn, 'staff', (int)$staff['user_id'], $title, $message, (string)$staff['email'], $event);
        }
    } catch (Throwable $e) {
        error_log('Staff notification query failed: ' . $e->getMessage());
    }
    bakeryTelegramNotify($message, $title, $event);
}
?>
