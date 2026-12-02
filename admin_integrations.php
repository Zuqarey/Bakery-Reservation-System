<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (empty($_SESSION['admin_logged_in']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Administrator login required.']);
    exit;
}

require_once __DIR__ . '/notification_helpers.php';

function integrationsReply(int $code, array $payload): void {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function maskSecret(string $secret): string {
    $secret = trim($secret);
    if ($secret === '' || str_contains($secret, 'YOUR_')) {
        return '';
    }
    $len = strlen($secret);
    if ($len <= 6) {
        return str_repeat('•', $len);
    }
    return substr($secret, 0, 4) . str_repeat('•', min(12, $len - 8)) . substr($secret, -4);
}

function writePhpConfigFile(string $path, array $data, string $headerComment): bool {
    $exported = var_export($data, true);
    $content = "<?php\n// {$headerComment}\n// Managed via Admin Portal > Integrations. Keep this file private.\nreturn {$exported};\n?>\n";
    $bytes = @file_put_contents($path, $content, LOCK_EX);
    if ($bytes === false) {
        return false;
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($path, true);
    }
    return true;
}

function buildPublicState(): array {
    $email = bakeryLoadEmailConfig();
    $tg = bakeryLoadTelegramConfig();

    $hasPass = trim((string)$email['smtp_password']) !== '' && !str_contains((string)$email['smtp_password'], 'YOUR_');
    $hasSmtpUser = trim((string)$email['smtp_username']) !== '' && filter_var($email['smtp_username'], FILTER_VALIDATE_EMAIL);
    $gmailConfigured = $hasSmtpUser && $hasPass;

    $hasToken = trim((string)$tg['bot_token']) !== '' && !str_contains((string)$tg['bot_token'], 'YOUR_');
    $hasChat = trim((string)$tg['chat_id']) !== '' && !str_contains((string)$tg['chat_id'], 'YOUR_');
    $tgConfigured = $hasToken && $hasChat;

    return [
        'gmail' => [
            'enabled' => !empty($email['enabled']),
            'configured' => $gmailConfigured,
            'smtp_host' => (string)$email['smtp_host'],
            'smtp_port' => (int)$email['smtp_port'],
            'smtp_encryption' => (string)$email['smtp_encryption'],
            'smtp_username' => (string)$email['smtp_username'],
            'has_password' => $hasPass,
            'password_masked' => maskSecret((string)$email['smtp_password']),
            'from_email' => (string)$email['from_email'],
            'from_name' => (string)$email['from_name'],
            'events' => [
                'new_order' => !empty($email['events']['new_order']),
                'new_reservation' => !empty($email['events']['new_reservation']),
                'order_status' => !empty($email['events']['order_status']),
                'reservation_status' => !empty($email['events']['reservation_status']),
            ],
        ],
        'telegram' => [
            'enabled' => !empty($tg['enabled']),
            'configured' => $tgConfigured,
            'has_token' => $hasToken,
            'token_masked' => maskSecret((string)$tg['bot_token']),
            'chat_id' => $hasChat ? (string)$tg['chat_id'] : '',
            'events' => [
                'new_order' => !empty($tg['events']['new_order']),
                'new_reservation' => !empty($tg['events']['new_reservation']),
                'order_status' => !empty($tg['events']['order_status']),
                'reservation_status' => !empty($tg['events']['reservation_status']),
            ],
        ],
    ];
}

$action = (string)($_GET['action'] ?? 'get');

try {
    if ($action === 'get' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        integrationsReply(200, array_merge(['success' => true], buildPublicState()));
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        integrationsReply(405, ['success' => false, 'message' => 'POST request required.']);
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = [];
    }

    if ($action === 'save_gmail') {
        $existing = bakeryLoadEmailConfig();
        $enabled = !empty($input['enabled']);
        $smtpHost = trim((string)($input['smtp_host'] ?? 'smtp.gmail.com')) ?: 'smtp.gmail.com';
        $smtpPort = (int)($input['smtp_port'] ?? 587);
        $smtpEncryption = strtolower(trim((string)($input['smtp_encryption'] ?? 'tls')));
        if (!in_array($smtpEncryption, ['tls', 'ssl', 'none'], true)) {
            $smtpEncryption = 'tls';
        }
        if ($smtpPort < 1 || $smtpPort > 65535) {
            integrationsReply(400, ['success' => false, 'message' => 'Please enter a valid SMTP port (e.g., 587 or 465).']);
        }

        $smtpUsername = trim((string)($input['smtp_username'] ?? ''));
        $rawPassword = trim((string)($input['smtp_password'] ?? ''));
        $smtpPassword = $rawPassword !== ''
            ? preg_replace('/\s+/', '', $rawPassword)
            : (string)$existing['smtp_password'];

        $fromEmail = trim((string)($input['from_email'] ?? '')) ?: $smtpUsername;
        $fromName = trim((string)($input['from_name'] ?? 'Cozy Bake')) ?: 'Cozy Bake';

        if ($enabled) {
            if (!filter_var($smtpUsername, FILTER_VALIDATE_EMAIL)) {
                integrationsReply(400, ['success' => false, 'message' => 'Please enter a valid Gmail address.']);
            }
            if ($smtpPassword === '' || str_contains($smtpPassword, 'YOUR_')) {
                integrationsReply(400, ['success' => false, 'message' => 'Please enter your 16-character Gmail App Password.']);
            }
            if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
                integrationsReply(400, ['success' => false, 'message' => 'Please enter a valid sender email address.']);
            }
        }

        $eventsIn = is_array($input['events'] ?? null) ? $input['events'] : [];
        $newConfig = [
            'enabled' => $enabled,
            'smtp_host' => $smtpHost,
            'smtp_port' => $smtpPort,
            'smtp_encryption' => $smtpEncryption,
            'smtp_username' => $smtpUsername,
            'smtp_password' => $smtpPassword,
            'from_email' => $fromEmail,
            'from_name' => mb_substr($fromName, 0, 80),
            'events' => [
                'new_order' => !empty($eventsIn['new_order']),
                'new_reservation' => !empty($eventsIn['new_reservation']),
                'order_status' => !empty($eventsIn['order_status']),
                'reservation_status' => !empty($eventsIn['reservation_status']),
            ],
        ];

        if (!writePhpConfigFile(__DIR__ . '/email_config.php', $newConfig, 'Cozy Bake Gmail SMTP Configuration')) {
            integrationsReply(500, ['success' => false, 'message' => 'Could not write email_config.php. Check folder permissions.']);
        }

        integrationsReply(200, array_merge(
            ['success' => true, 'message' => 'Gmail notification settings saved.'],
            buildPublicState()
        ));
    }

    if ($action === 'save_telegram') {
        $existing = bakeryLoadTelegramConfig();
        $enabled = !empty($input['enabled']);
        $rawToken = trim((string)($input['bot_token'] ?? ''));
        $botToken = $rawToken !== '' ? $rawToken : (string)$existing['bot_token'];
        $chatId = trim((string)($input['chat_id'] ?? ''));

        if ($enabled) {
            if ($botToken === '' || str_contains($botToken, 'YOUR_')) {
                integrationsReply(400, ['success' => false, 'message' => 'Please enter your Telegram Bot Token from @BotFather.']);
            }
            if (!preg_match('/^\d+:[A-Za-z0-9_-]{20,}$/', $botToken)) {
                integrationsReply(400, ['success' => false, 'message' => 'That Bot Token format looks invalid. Expected format: 123456789:ABCdef...']);
            }
            if ($chatId === '' || !preg_match('/^-?\d+$/', $chatId)) {
                integrationsReply(400, ['success' => false, 'message' => 'Please enter a valid numeric Chat ID (use "Detect Chat ID" if unsure).']);
            }
        }

        $eventsIn = is_array($input['events'] ?? null) ? $input['events'] : [];
        $newConfig = [
            'enabled' => $enabled,
            'bot_token' => $botToken,
            'chat_id' => $chatId,
            'events' => [
                'new_order' => !empty($eventsIn['new_order']),
                'new_reservation' => !empty($eventsIn['new_reservation']),
                'order_status' => !empty($eventsIn['order_status']),
                'reservation_status' => !empty($eventsIn['reservation_status']),
            ],
        ];

        if (!writePhpConfigFile(__DIR__ . '/telegram_config.php', $newConfig, 'Cozy Bake Telegram Bot Configuration')) {
            integrationsReply(500, ['success' => false, 'message' => 'Could not write telegram_config.php. Check folder permissions.']);
        }

        integrationsReply(200, array_merge(
            ['success' => true, 'message' => 'Telegram notification settings saved.'],
            buildPublicState()
        ));
    }

    if ($action === 'detect_telegram_chats') {
        $existing = bakeryLoadTelegramConfig();
        $rawToken = trim((string)($input['bot_token'] ?? ''));
        $token = $rawToken !== '' ? $rawToken : (string)$existing['bot_token'];
        if ($token === '' || str_contains($token, 'YOUR_')) {
            integrationsReply(400, ['success' => false, 'message' => 'Enter or save a Telegram Bot Token first.']);
        }

        $me = bakeryTelegramApiRequest($token, 'getMe');
        if (!$me['success']) {
            integrationsReply(400, ['success' => false, 'message' => 'Invalid bot token: ' . $me['message']]);
        }

        $updates = bakeryTelegramApiRequest($token, 'getUpdates', ['limit' => 25]);
        if (!$updates['success']) {
            integrationsReply(400, ['success' => false, 'message' => 'Could not fetch recent chats: ' . $updates['message']]);
        }

        $chats = [];
        foreach ((array)$updates['data'] as $upd) {
            $chat = $upd['message']['chat']
                ?? $upd['channel_post']['chat']
                ?? $upd['my_chat_member']['chat']
                ?? $upd['callback_query']['message']['chat']
                ?? null;
            if (!is_array($chat) || !isset($chat['id'])) {
                continue;
            }
            $id = (string)$chat['id'];
            if (isset($chats[$id])) {
                continue;
            }
            $label = trim((string)($chat['title'] ?? ''));
            if ($label === '') {
                $label = trim((string)($chat['first_name'] ?? '') . ' ' . (string)($chat['last_name'] ?? ''));
            }
            if ($label === '' && !empty($chat['username'])) {
                $label = '@' . $chat['username'];
            }
            $chats[$id] = [
                'chat_id' => $id,
                'type' => (string)($chat['type'] ?? 'chat'),
                'label' => $label !== '' ? $label : ('Chat ' . $id),
            ];
        }

        $botUsername = (string)($me['data']['username'] ?? '');
        integrationsReply(200, [
            'success' => true,
            'bot_username' => $botUsername,
            'chats' => array_values($chats),
            'message' => count($chats) > 0
                ? 'Found ' . count($chats) . ' chat(s) for @' . $botUsername . '.'
                : 'Bot @' . $botUsername . ' verified, but no messages found yet. Send /start to @' . $botUsername . ' (or add it to your staff group and send a message), then click Detect again.',
        ]);
    }

    if ($action === 'test_gmail') {
        $existing = bakeryLoadEmailConfig();
        $rawPassword = trim((string)($input['smtp_password'] ?? ''));
        $testConfig = [
            'smtp_host' => trim((string)($input['smtp_host'] ?? $existing['smtp_host'])) ?: 'smtp.gmail.com',
            'smtp_port' => (int)($input['smtp_port'] ?? $existing['smtp_port'] ?: 587),
            'smtp_encryption' => strtolower(trim((string)($input['smtp_encryption'] ?? $existing['smtp_encryption'] ?: 'tls'))),
            'smtp_username' => trim((string)($input['smtp_username'] ?? $existing['smtp_username'])),
            'smtp_password' => $rawPassword !== '' ? preg_replace('/\s+/', '', $rawPassword) : (string)$existing['smtp_password'],
            'from_email' => trim((string)($input['from_email'] ?? $existing['from_email'])) ?: trim((string)($input['smtp_username'] ?? $existing['smtp_username'])),
            'from_name' => trim((string)($input['from_name'] ?? $existing['from_name'])) ?: 'Cozy Bake',
        ];

        $recipient = trim((string)($input['test_email'] ?? '')) ?: $testConfig['smtp_username'];
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            integrationsReply(400, ['success' => false, 'message' => 'Enter a valid test recipient email address.']);
        }

        $res = bakerySendEmail(
            $recipient,
            'Gmail Integration Test',
            "This is a test notification from your Cozy Bake Admin Portal.\n\nIf you received this email, Gmail SMTP notifications are connected and working properly!\nSent at: " . date('Y-m-d H:i:s'),
            $testConfig
        );

        integrationsReply($res['success'] ? 200 : 400, [
            'success' => $res['success'],
            'message' => $res['success'] ? ('Test email sent to ' . $recipient . '.') : $res['message'],
        ]);
    }

    if ($action === 'test_telegram') {
        $existing = bakeryLoadTelegramConfig();
        $rawToken = trim((string)($input['bot_token'] ?? ''));
        $testConfig = [
            'bot_token' => $rawToken !== '' ? $rawToken : (string)$existing['bot_token'],
            'chat_id' => trim((string)($input['chat_id'] ?? $existing['chat_id'])),
        ];

        $res = bakerySendTelegram(
            'Telegram Integration Test',
            "Your Cozy Bake website is successfully connected to Telegram!\nSent at: " . date('Y-m-d H:i:s'),
            $testConfig
        );

        integrationsReply($res['success'] ? 200 : 400, $res);
    }

    integrationsReply(400, ['success' => false, 'message' => 'Unknown action.']);
} catch (Throwable $e) {
    error_log('Admin integrations API error: ' . $e->getMessage());
    integrationsReply(500, ['success' => false, 'message' => 'Integration request failed. Check the PHP error log.']);
}
?>
