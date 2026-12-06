<?php
// config/mailer.php - Email Notification Engine (SMTP, PHP mail(), & Delivery Logs)

/**
 * Ensures email_settings, email_logs tables and users.email_notifications column exist.
 */
function ensure_email_tables(PDO $pdo) {
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;

    try {
        $chk = $pdo->query("SHOW COLUMNS FROM users LIKE 'email_notifications'");
        if (!$chk->fetch()) {
            $pdo->exec("ALTER TABLE `users` ADD COLUMN `email_notifications` TINYINT(1) NOT NULL DEFAULT 1 AFTER `profile_photo`");
        }
    } catch (Exception $e) {
        // Ignore if table not ready
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `email_settings` (
              `id` INT PRIMARY KEY DEFAULT 1,
              `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
              `transport_mode` ENUM('smtp', 'phpmail', 'log_only') NOT NULL DEFAULT 'log_only',
              `smtp_host` VARCHAR(150) NULL DEFAULT 'smtp.gmail.com',
              `smtp_port` INT NOT NULL DEFAULT 587,
              `smtp_encryption` ENUM('tls', 'ssl', 'none') NOT NULL DEFAULT 'tls',
              `smtp_username` VARCHAR(150) NULL,
              `smtp_password` VARCHAR(255) NULL,
              `from_email` VARCHAR(150) NOT NULL DEFAULT 'no-reply@ctu.edu.ph',
              `from_name` VARCHAR(150) NOT NULL DEFAULT 'CTU QueueEase - Daanbantayan Campus',
              `notify_on_welcome` TINYINT(1) NOT NULL DEFAULT 1,
              `notify_on_ticket_issued` TINYINT(1) NOT NULL DEFAULT 1,
              `notify_on_ticket_called` TINYINT(1) NOT NULL DEFAULT 1,
              `notify_on_ticket_completed` TINYINT(1) NOT NULL DEFAULT 1,
              `notify_on_ticket_cancelled` TINYINT(1) NOT NULL DEFAULT 1,
              `notify_on_request_submitted` TINYINT(1) NOT NULL DEFAULT 1,
              `notify_on_request_updated` TINYINT(1) NOT NULL DEFAULT 1,
              `notify_staff_on_request` TINYINT(1) NOT NULL DEFAULT 1,
              `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB
        ");

        $exists = $pdo->query("SELECT id FROM email_settings WHERE id = 1")->fetchColumn();
        if (!$exists) {
            $pdo->exec("INSERT INTO `email_settings` (`id`) VALUES (1)");
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `email_logs` (
              `id` INT AUTO_INCREMENT PRIMARY KEY,
              `user_id` INT NULL,
              `recipient_email` VARCHAR(150) NOT NULL,
              `recipient_name` VARCHAR(150) NULL,
              `subject` VARCHAR(200) NOT NULL,
              `body_html` MEDIUMTEXT NOT NULL,
              `event_type` VARCHAR(50) NOT NULL DEFAULT 'general',
              `status` ENUM('sent', 'logged', 'failed', 'skipped') NOT NULL DEFAULT 'logged',
              `error_message` TEXT NULL,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
              INDEX `idx_email_logs_created` (`created_at`)
            ) ENGINE=InnoDB
        ");
    } catch (Exception $e) {
        // Fail silently to avoid disrupting core portal requests
    }
}

/**
 * Fetches current email notification settings.
 */
function get_email_settings(PDO $pdo) {
    ensure_email_tables($pdo);
    try {
        $stmt = $pdo->query("SELECT * FROM email_settings WHERE id = 1 LIMIT 1");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }
    } catch (Exception $e) {
    }

    return [
        'id' => 1,
        'is_enabled' => 1,
        'transport_mode' => 'log_only',
        'smtp_host' => 'smtp.gmail.com',
        'smtp_port' => 587,
        'smtp_encryption' => 'tls',
        'smtp_username' => '',
        'smtp_password' => '',
        'from_email' => 'no-reply@ctu.edu.ph',
        'from_name' => 'CTU QueueEase - Daanbantayan Campus',
        'notify_on_welcome' => 1,
        'notify_on_ticket_issued' => 1,
        'notify_on_ticket_called' => 1,
        'notify_on_ticket_completed' => 1,
        'notify_on_ticket_cancelled' => 1,
        'notify_on_request_submitted' => 1,
        'notify_on_request_updated' => 1,
        'notify_staff_on_request' => 1,
    ];
}

/**
 * Builds absolute URL for links inside emails.
 */
function email_portal_url($path = '') {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $rel = function_exists('base_url') ? base_url($path) : '/' . ltrim($path, '/');
    return $scheme . '://' . $host . $rel;
}

/**
 * Renders a branded CTU QueueEase HTML email and plain-text alternative.
 */
function render_email_template($title, $recipientName, $message, $meta = [], $badge = null, $ctaPath = 'student/notifications.php', $ctaLabel = 'Open CTU QueueEase') {
    $safeTitle   = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $safeName    = htmlspecialchars($recipientName ?: 'Student', ENT_QUOTES, 'UTF-8');
    $safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
    $portalUrl   = email_portal_url($ctaPath);
    $safeUrl     = htmlspecialchars($portalUrl, ENT_QUOTES, 'UTF-8');
    $safeCta     = htmlspecialchars($ctaLabel, ENT_QUOTES, 'UTF-8');

    $badgeHtml = '';
    if (!empty($badge['text'])) {
        $tone = $badge['tone'] ?? 'blue';
        $colors = [
            'emerald' => ['bg' => '#dcfce7', 'border' => '#86efac', 'text' => '#166534'],
            'amber'   => ['bg' => '#fef3c7', 'border' => '#fcd34d', 'text' => '#92400e'],
            'rose'    => ['bg' => '#ffe4e6', 'border' => '#fda4af', 'text' => '#9f1239'],
            'blue'    => ['bg' => '#dbeafe', 'border' => '#93c5fd', 'text' => '#1e3a8a'],
        ];
        $c = $colors[$tone] ?? $colors['blue'];
        $badgeText = htmlspecialchars($badge['text'], ENT_QUOTES, 'UTF-8');
        $badgeSub  = !empty($badge['sublabel']) ? '<div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1px;opacity:0.8;margin-bottom:4px;">' . htmlspecialchars($badge['sublabel'], ENT_QUOTES, 'UTF-8') . '</div>' : '';
        $badgeHtml = "
          <div style=\"margin:20px 0;padding:16px 20px;background:{$c['bg']};border:1px solid {$c['border']};border-radius:12px;text-align:center;color:{$c['text']};\">
            {$badgeSub}
            <div style=\"font-size:24px;font-weight:800;font-family:monospace;letter-spacing:1px;\">{$badgeText}</div>
          </div>
        ";
    }

    $metaHtml = '';
    $metaPlain = '';
    if (!empty($meta) && is_array($meta)) {
        $rows = '';
        foreach ($meta as $label => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $sLabel = htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8');
            $sVal   = nl2br(htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'));
            $rows .= "
              <tr>
                <td style=\"padding:8px 12px;border-bottom:1px solid #e2e8f0;font-size:12px;font-weight:700;color:#64748b;width:36%;vertical-align:top;\">{$sLabel}</td>
                <td style=\"padding:8px 12px;border-bottom:1px solid #e2e8f0;font-size:13px;font-weight:600;color:#0f172a;vertical-align:top;\">{$sVal}</td>
              </tr>
            ";
            $metaPlain .= "{$label}: {$value}\n";
        }
        if ($rows !== '') {
            $metaHtml = "
              <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" style=\"margin:18px 0;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;border-collapse:collapse;\">
                {$rows}
              </table>
            ";
        }
    }

    $year = date('Y');
    $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$safeTitle}</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:'Segoe UI',Arial,Helvetica,sans-serif;color:#1e293b;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9;padding:28px 12px;">
    <tr>
      <td align="center">
        <table width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background-color:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #cbd5e1;">
          <!-- Header -->
          <tr>
            <td style="background-color:#991b1b;padding:24px 28px;border-bottom:4px solid #f59e0b;">
              <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:#fcd34d;margin-bottom:4px;">
                Cebu Technological University • Daanbantayan Campus
              </div>
              <div style="font-size:20px;font-weight:800;color:#ffffff;line-height:1.3;">
                QueueEase Notification
              </div>
            </td>
          </tr>
          <!-- Body -->
          <tr>
            <td style="padding:28px;">
              <p style="margin:0 0 14px 0;font-size:14px;color:#475569;">Hello <strong style="color:#0f172a;">{$safeName}</strong>,</p>
              <h1 style="margin:0 0 12px 0;font-size:18px;font-weight:800;color:#991b1b;">{$safeTitle}</h1>
              {$badgeHtml}
              <p style="margin:0 0 16px 0;font-size:14px;line-height:1.65;color:#334155;">{$safeMessage}</p>
              {$metaHtml}
              <div style="margin-top:24px;text-align:center;">
                <a href="{$safeUrl}" style="display:inline-block;padding:12px 24px;background-color:#991b1b;color:#ffffff;text-decoration:none;font-size:13px;font-weight:700;border-radius:10px;border-bottom:3px solid #f59e0b;">
                  {$safeCta}
                </a>
              </div>
            </td>
          </tr>
          <!-- Footer -->
          <tr>
            <td style="background-color:#f8fafc;padding:18px 28px;border-top:1px solid #e2e8f0;text-align:center;">
              <p style="margin:0 0 4px 0;font-size:11px;color:#64748b;">
                This is an automated notification from CTU QueueEase Student Services Portal.
              </p>
              <p style="margin:0;font-size:11px;color:#94a3b8;">
                &copy; {$year} CTU Daanbantayan Campus. You can manage email alerts in your portal profile.
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

    $plain = "CTU QueueEase - Daanbantayan Campus\n"
           . "=====================================\n"
           . "Hello {$recipientName},\n\n"
           . "{$title}\n\n"
           . (!empty($badge['text']) ? (($badge['sublabel'] ?? 'Reference') . ": {$badge['text']}\n\n") : '')
           . "{$message}\n\n"
           . ($metaPlain !== '' ? $metaPlain . "\n" : '')
           . "Portal Link: {$portalUrl}\n";

    return ['html' => $html, 'plain' => $plain];
}

/**
 * Reads a complete single- or multi-line SMTP response.
 */
function smtp_read_response($socket) {
    $response = '';
    while (!feof($socket)) {
        $line = fgets($socket, 1024);
        if ($line === false) {
            break;
        }
        $response .= $line;
        if (strlen($line) >= 4 && $line[3] === ' ') {
            break;
        }
    }
    return $response;
}

/**
 * Sends an SMTP command and verifies the expected 3-digit status code(s).
 */
function smtp_command($socket, $command, array $expectedCodes, $label = null) {
    if ($command !== null) {
        fwrite($socket, $command . "\r\n");
    }
    $response = smtp_read_response($socket);
    $code = (int)substr(trim($response), 0, 3);
    if (!in_array($code, $expectedCodes, true)) {
        $cmdLabel = $label ?? ($command ? strtok($command, ' ') : 'CONNECT');
        throw new RuntimeException('SMTP error (' . $cmdLabel . '): ' . trim($response));
    }
    return $response;
}

/**
 * Formats an email address header safely.
 */
function format_mail_address($email, $name = '') {
    $cleanEmail = str_replace(["\r", "\n"], '', trim($email));
    $cleanName  = str_replace(["\r", "\n"], '', trim($name));
    if ($cleanName === '') {
        return '<' . $cleanEmail . '>';
    }
    return '=?UTF-8?B?' . base64_encode($cleanName) . '?= <' . $cleanEmail . '>';
}

/**
 * Sends a MIME multipart/alternative email directly over SMTP sockets.
 */
function smtp_send_raw(array $settings, $toEmail, $toName, $subject, $htmlBody, $plainBody) {
    $host       = trim($settings['smtp_host'] ?? '');
    $port       = (int)($settings['smtp_port'] ?? 587);
    $encryption = strtolower(trim($settings['smtp_encryption'] ?? 'tls'));
    $username   = trim($settings['smtp_username'] ?? '');
    $password   = (string)($settings['smtp_password'] ?? '');
    $fromEmail  = trim($settings['from_email'] ?? '') ?: $username ?: 'no-reply@ctu.edu.ph';
    $fromName   = trim($settings['from_name'] ?? 'CTU QueueEase');

    if ($host === '' || $port <= 0) {
        throw new RuntimeException('SMTP host or port is not configured.');
    }

    $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $context = stream_context_create([
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
        ],
    ]);

    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client($remote, $errno, $errstr, 8, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        throw new RuntimeException("Could not connect to SMTP server {$host}:{$port} ({$errstr}).");
    }

    stream_set_timeout($socket, 8);

    try {
        smtp_command($socket, null, [220]);

        $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', $_SERVER['SERVER_NAME'] ?? 'localhost') ?: 'localhost';
        try {
            $ehloResp = smtp_command($socket, "EHLO {$ehloHost}", [250]);
        } catch (RuntimeException $e) {
            $ehloResp = smtp_command($socket, "HELO {$ehloHost}", [250]);
        }

        if ($encryption === 'tls') {
            smtp_command($socket, 'STARTTLS', [220]);
            $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT
                | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0);
            $cryptoOk = @stream_socket_enable_crypto($socket, true, $cryptoMethod);
            if (!$cryptoOk) {
                throw new RuntimeException('Failed to enable STARTTLS encryption on SMTP connection.');
            }
            $ehloResp = smtp_command($socket, "EHLO {$ehloHost}", [250]);
        }

        if ($username !== '' || $password !== '') {
            if (stripos($ehloResp, 'LOGIN') !== false || stripos($ehloResp, 'PLAIN') === false) {
                smtp_command($socket, 'AUTH LOGIN', [334], 'AUTH LOGIN');
                smtp_command($socket, base64_encode($username), [334], 'AUTH USERNAME');
                smtp_command($socket, base64_encode($password), [235], 'AUTH PASSWORD');
            } else {
                $token = base64_encode("\0" . $username . "\0" . $password);
                smtp_command($socket, "AUTH PLAIN {$token}", [235], 'AUTH PLAIN');
            }
        }

        $cleanFrom = str_replace(["\r", "\n"], '', $fromEmail);
        $cleanTo   = str_replace(["\r", "\n"], '', $toEmail);

        smtp_command($socket, "MAIL FROM:<{$cleanFrom}>", [250]);
        smtp_command($socket, "RCPT TO:<{$cleanTo}>", [250, 251]);
        smtp_command($socket, 'DATA', [354]);

        $boundary = '=_CTUQ_' . bin2hex(random_bytes(12));
        $encodedSubject = '=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n"], '', $subject)) . '?=';
        $messageId = '<' . bin2hex(random_bytes(8)) . '@' . $ehloHost . '>';

        $headers = [
            'Date: ' . date('r'),
            'Message-ID: ' . $messageId,
            'From: ' . format_mail_address($cleanFrom, $fromName),
            'To: ' . format_mail_address($cleanTo, $toName),
            'Subject: ' . $encodedSubject,
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];

        $body = "--{$boundary}\r\n"
              . "Content-Type: text/plain; charset=UTF-8\r\n"
              . "Content-Transfer-Encoding: base64\r\n\r\n"
              . chunk_split(base64_encode($plainBody)) . "\r\n"
              . "--{$boundary}\r\n"
              . "Content-Type: text/html; charset=UTF-8\r\n"
              . "Content-Transfer-Encoding: base64\r\n\r\n"
              . chunk_split(base64_encode($htmlBody)) . "\r\n"
              . "--{$boundary}--\r\n";

        $rawMessage = implode("\r\n", $headers) . "\r\n\r\n" . $body;
        // Dot-stuff lines beginning with '.' per RFC 5321
        $rawMessage = preg_replace('/^\./m', '..', $rawMessage);

        fwrite($socket, $rawMessage . "\r\n.\r\n");
        smtp_command($socket, null, [250]);
        @fwrite($socket, "QUIT\r\n");
    } finally {
        @fclose($socket);
    }
}

/**
 * Records an email delivery attempt in email_logs.
 */
function log_email_delivery(PDO $pdo, $userId, $toEmail, $toName, $subject, $htmlBody, $eventType, $status, $errorMessage = null) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO email_logs (user_id, recipient_email, recipient_name, subject, body_html, event_type, status, error_message)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $userId ?: null,
            substr((string)$toEmail, 0, 150),
            $toName ? substr((string)$toName, 0, 150) : null,
            substr((string)$subject, 0, 200),
            $htmlBody,
            substr((string)$eventType, 0, 50),
            $status,
            $errorMessage,
        ]);
    } catch (Exception $e) {
        // Ignore logging failure
    }
}

/**
 * Dispatches an email using configured transport and logs the result.
 */
function send_system_email(PDO $pdo, $toEmail, $toName, $subject, $htmlBody, $plainBody = '', $eventType = 'general', $userId = null) {
    ensure_email_tables($pdo);
    $settings = get_email_settings($pdo);

    $toEmail = trim((string)$toEmail);
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        log_email_delivery($pdo, $userId, $toEmail ?: 'invalid', $toName, $subject, $htmlBody, $eventType, 'skipped', 'Invalid recipient email address.');
        return ['ok' => false, 'status' => 'skipped', 'error' => 'Invalid recipient email address.'];
    }

    if ($plainBody === '') {
        $plainBody = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $htmlBody));
    }

    $mode = $settings['transport_mode'] ?? 'log_only';

    if ($mode === 'log_only') {
        log_email_delivery($pdo, $userId, $toEmail, $toName, $subject, $htmlBody, $eventType, 'logged', 'Simulated in Log-Only mode (configure SMTP in Email Settings to deliver externally).');
        return ['ok' => true, 'status' => 'logged', 'error' => null];
    }

    if ($mode === 'phpmail') {
        $fromEmail = trim($settings['from_email'] ?? 'no-reply@ctu.edu.ph');
        $fromName  = trim($settings['from_name'] ?? 'CTU QueueEase');
        $encodedSubject = '=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n"], '', $subject)) . '?=';
        $headers = implode("\r\n", [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . format_mail_address($fromEmail, $fromName),
            'Reply-To: ' . $fromEmail,
        ]);
        $sent = @mail($toEmail, $encodedSubject, $htmlBody, $headers);
        if ($sent) {
            log_email_delivery($pdo, $userId, $toEmail, $toName, $subject, $htmlBody, $eventType, 'sent', null);
            return ['ok' => true, 'status' => 'sent', 'error' => null];
        }
        $err = 'PHP mail() returned false. Check XAMPP php.ini / sendmail configuration or switch to SMTP.';
        log_email_delivery($pdo, $userId, $toEmail, $toName, $subject, $htmlBody, $eventType, 'failed', $err);
        return ['ok' => false, 'status' => 'failed', 'error' => $err];
    }

    // SMTP Mode
    try {
        smtp_send_raw($settings, $toEmail, $toName, $subject, $htmlBody, $plainBody);
        log_email_delivery($pdo, $userId, $toEmail, $toName, $subject, $htmlBody, $eventType, 'sent', null);
        return ['ok' => true, 'status' => 'sent', 'error' => null];
    } catch (Throwable $e) {
        log_email_delivery($pdo, $userId, $toEmail, $toName, $subject, $htmlBody, $eventType, 'failed', $e->getMessage());
        return ['ok' => false, 'status' => 'failed', 'error' => $e->getMessage()];
    }
}

/**
 * Creates an in-app notification AND sends an email notification if enabled for the event and user.
 *
 * @param PDO    $pdo
 * @param int    $userId
 * @param string $title
 * @param string $message
 * @param string $type         'queue' | 'request' | 'system'
 * @param string $eventKey     Setting key e.g. 'notify_on_ticket_called'
 * @param array  $emailOptions ['subject' => ..., 'meta' => [...], 'badge' => [...], 'cta_path' => ..., 'cta_label' => ...]
 */
function notify_user_with_email(PDO $pdo, $userId, $title, $message, $type = 'queue', $eventKey = '', array $emailOptions = []) {
    // 1. Always store the in-app notification
    try {
        $notifStmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)");
        $notifStmt->execute([(int)$userId, $title, $message, $type]);
    } catch (Exception $e) {
        return ['ok' => false, 'status' => 'failed', 'error' => $e->getMessage()];
    }

    // 2. Check global & event email settings
    ensure_email_tables($pdo);
    $settings = get_email_settings($pdo);
    if (empty($settings['is_enabled'])) {
        return ['ok' => false, 'status' => 'skipped', 'error' => 'Email notifications are globally disabled.'];
    }
    if ($eventKey !== '' && isset($settings[$eventKey]) && empty($settings[$eventKey])) {
        return ['ok' => false, 'status' => 'skipped', 'error' => "Event trigger '{$eventKey}' is disabled."];
    }

    // 3. Look up recipient email & opt-in preference
    try {
        $uStmt = $pdo->prepare("SELECT id, full_name, email, email_notifications FROM users WHERE id = ? LIMIT 1");
        $uStmt->execute([(int)$userId]);
        $recipient = $uStmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return ['ok' => false, 'status' => 'failed', 'error' => $e->getMessage()];
    }

    if (!$recipient || empty($recipient['email'])) {
        return ['ok' => false, 'status' => 'skipped', 'error' => 'Recipient has no email address.'];
    }
    if (isset($recipient['email_notifications']) && (int)$recipient['email_notifications'] === 0) {
        return ['ok' => false, 'status' => 'skipped', 'error' => 'User opted out of email notifications.'];
    }

    $subject   = $emailOptions['subject'] ?? ('[CTU QueueEase] ' . $title);
    $meta      = $emailOptions['meta'] ?? [];
    $badge     = $emailOptions['badge'] ?? null;
    $ctaPath   = $emailOptions['cta_path'] ?? 'student/notifications.php';
    $ctaLabel  = $emailOptions['cta_label'] ?? 'View in Portal';
    $eventType = $emailOptions['event_type'] ?? ($eventKey ?: $type);

    $rendered = render_email_template($title, $recipient['full_name'], $message, $meta, $badge, $ctaPath, $ctaLabel);
    return send_system_email($pdo, $recipient['email'], $recipient['full_name'], $subject, $rendered['html'], $rendered['plain'], $eventType, (int)$recipient['id']);
}

/**
 * Emails assigned office staff when a student submits a new service request.
 */
function notify_office_staff_new_request(PDO $pdo, $officeId, $trackingCode, $studentName, $studentIdNum, $serviceName, $officeName, $requestDetails) {
    ensure_email_tables($pdo);
    $settings = get_email_settings($pdo);
    if (empty($settings['is_enabled']) || empty($settings['notify_staff_on_request'])) {
        return;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT id, full_name, email, email_notifications
            FROM users
            WHERE role = 'staff' AND office_id = ? AND email IS NOT NULL AND email != ''
        ");
        $stmt->execute([(int)$officeId]);
        $staffMembers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($staffMembers as $staff) {
            if (isset($staff['email_notifications']) && (int)$staff['email_notifications'] === 0) {
                continue;
            }
            $title = 'New Service Request: ' . $trackingCode;
            $msg = "A student has submitted a new online service request for {$officeName}. Please review and update its status in the Service Requests Desk.";
            $rendered = render_email_template(
                $title,
                $staff['full_name'],
                $msg,
                [
                    'Tracking Code' => $trackingCode,
                    'Student'       => $studentName . ' (' . $studentIdNum . ')',
                    'Office'        => $officeName,
                    'Service'       => $serviceName,
                    'Details'       => $requestDetails,
                ],
                ['text' => $trackingCode, 'sublabel' => 'New Request', 'tone' => 'amber'],
                'admin/requests.php',
                'Review in Staff Desk'
            );
            send_system_email(
                $pdo,
                $staff['email'],
                $staff['full_name'],
                '[CTU QueueEase] ' . $title,
                $rendered['html'],
                $rendered['plain'],
                'staff_new_request',
                (int)$staff['id']
            );
        }
    } catch (Exception $e) {
        // Ignore staff email failures
    }
}
