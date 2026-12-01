<?php
/**
 * Persistent website notifications and best-effort email.
 * Email delivery is optional until SMTP/sendmail is configured in PHP.
 */
function bakeryNotify(mysqli $conn, string $audience, int $recipientId, string $title, string $message, string $email = ''): void {
    try {
        $stmt = $conn->prepare('INSERT INTO website_notification (audience, recipient_id, title, message) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('siss', $audience, $recipientId, $title, $message);
        $stmt->execute();
    } catch (Throwable $e) {
        // Notifications must never undo a successfully saved order/reservation.
        error_log('Website notification insert failed: ' . $e->getMessage());
    }

    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $cfg = __DIR__ . '/email_config.php';
        $settings = file_exists($cfg) ? require $cfg : [];
        $from = is_array($settings) ? trim((string)($settings['from_email'] ?? '')) : '';
        $fromName = is_array($settings) ? trim((string)($settings['from_name'] ?? 'Cozy Bake')) : 'Cozy Bake';
        if ($from !== '' && filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $subject = 'Cozy Bake: ' . $title;
            $body = $message . "\n\nThank you,\nCozy Bake";
            $headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
            $headers .= 'From: ' . sprintf('"%s" <%s>', addcslashes($fromName, '"\\'), $from) . "\r\n";
            // PHP mail() requires a working sendmail/SMTP relay configured in php.ini.
            if (!@mail($email, $subject, $body, $headers)) {
                error_log('Email notification could not be handed to the configured mail transport for ' . $email);
            }
        }
    }
}


function bakeryTelegramNotify(string $message): void {
    $cfg = __DIR__ . '/telegram_config.php';
    if (!file_exists($cfg)) return;
    $settings = require $cfg;
    if (!is_array($settings)) return;
    $token = trim((string)($settings['bot_token'] ?? ''));
    $chatId = trim((string)($settings['chat_id'] ?? ''));
    if ($token === '' || $chatId === '' || str_contains($token, 'YOUR_')) return;
    $url = 'https://api.telegram.org/bot' . rawurlencode($token) . '/sendMessage';
    $payload = http_build_query(['chat_id'=>$chatId, 'text'=>$message]);
    $context = stream_context_create(['http'=>[
        'method'=>'POST',
        'header'=>"Content-Type: application/x-www-form-urlencoded\r\n",
        'content'=>$payload,
        'timeout'=>4,
        'ignore_errors'=>true
    ]]);
    try {
        $result = @file_get_contents($url, false, $context);
        if ($result === false) error_log('Telegram notification request failed.');
    } catch (Throwable $e) {
        error_log('Telegram notification error: ' . $e->getMessage());
    }
}

function bakeryNotifyActiveStaff(mysqli $conn, string $title, string $message): void {
    try {
        $result = $conn->query("SELECT u.user_id, u.email FROM staff s INNER JOIN `user` u ON u.user_id=s.user_id WHERE LOWER(TRIM(s.status))='active'");
        while ($staff = $result->fetch_assoc()) {
            bakeryNotify($conn, 'staff', (int)$staff['user_id'], $title, $message, (string)$staff['email']);
        }
    } catch (Throwable $e) {
        error_log('Staff notification query failed: ' . $e->getMessage());
    }
    bakeryTelegramNotify($title . "\\n" . $message);
}
?>
