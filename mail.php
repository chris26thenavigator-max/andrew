<?php

function crms_mail_config(): array {
    $host = getenv('CRMS_SMTP_HOST') ?: 'smtp.gmail.com';
    $port = (int) (getenv('CRMS_SMTP_PORT') ?: 587);
    $username = getenv('CRMS_SMTP_USERNAME') ?: 'chris26thenavigator@gmail.com';
    $password = getenv('CRMS_SMTP_PASSWORD') ?: 'itep qwuo rwxd avct';
    $fromEmail = getenv('CRMS_SMTP_FROM_EMAIL') ?: $username;
    $fromName = getenv('CRMS_SMTP_FROM_NAME') ?: 'CRMS';
    $encryption = strtolower((string) (getenv('CRMS_SMTP_ENCRYPTION') ?: 'tls'));

    return [
        'host' => $host,
        'port' => $port,
        'username' => $username,
        'password' => $password,
        'from_email' => $fromEmail,
        'from_name' => $fromName,
        'encryption' => $encryption,
    ];
}

function crms_smtp_is_configured(): bool {
    $config = crms_mail_config();
    return !empty($config['username'])
        && $config['username'] !== 'your-email@gmail.com'
        && !empty($config['password'])
        && $config['password'] !== 'your-app-password';
}

function crms_smtp_read_response($socket): string {
    $response = '';
    while (!feof($socket)) {
        $line = fgets($socket, 515);
        if ($line === false) {
            break;
        }
        $response .= $line;
        if (strlen($line) < 3 || substr($line, 3, 1) !== '-') {
            break;
        }
    }

    return trim($response);
}

function crms_smtp_send_email(string $to, string $subject, string $message, string $fromName = 'CRMS'): bool {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log('CRMS email failed: invalid recipient email -> ' . $to);
        return false;
    }

    if (!crms_smtp_is_configured()) {
        error_log('CRMS SMTP is not configured. Set CRMS_SMTP_USERNAME and CRMS_SMTP_PASSWORD in the environment.');
        return false;
    }

    $config = crms_mail_config();
    $socket = @fsockopen($config['host'], $config['port'], $errno, $errstr, 30);
    if (!$socket) {
        error_log('CRMS SMTP connection failed: ' . $errstr . ' (' . $errno . ')');
        return false;
    }

    stream_set_timeout($socket, 30);
    $reply = crms_smtp_read_response($socket);
    if (strpos($reply, '220') !== 0) {
        fclose($socket);
        return false;
    }

    $smtpCommands = [
        'EHLO ' . $config['host'],
    ];
    if ($config['encryption'] === 'tls') {
        $smtpCommands[] = 'STARTTLS';
    }

    foreach ($smtpCommands as $command) {
        fwrite($socket, $command . "\r\n");
        $reply = crms_smtp_read_response($socket);

        if ($command === 'STARTTLS') {
            if (strpos($reply, '220') !== 0) {
                fclose($socket);
                return false;
            }
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($socket);
                return false;
            }
            fwrite($socket, 'EHLO ' . $config['host'] . "\r\n");
            $reply = crms_smtp_read_response($socket);
            if (strpos($reply, '250') !== 0) {
                fclose($socket);
                return false;
            }
        } elseif (strpos($reply, '250') !== 0) {
            fclose($socket);
            return false;
        }
    }

    fwrite($socket, "AUTH LOGIN\r\n");
    $reply = crms_smtp_read_response($socket);
    if (strpos($reply, '334') !== 0) {
        fclose($socket);
        return false;
    }

    fwrite($socket, base64_encode($config['username']) . "\r\n");
    $reply = crms_smtp_read_response($socket);
    if (strpos($reply, '334') !== 0) {
        fclose($socket);
        return false;
    }

    fwrite($socket, base64_encode($config['password']) . "\r\n");
    $reply = crms_smtp_read_response($socket);
    if (strpos($reply, '235') !== 0) {
        fclose($socket);
        return false;
    }

    fwrite($socket, 'MAIL FROM:<' . $config['from_email'] . ">\r\n");
    $reply = crms_smtp_read_response($socket);
    if (strpos($reply, '250') !== 0) {
        fclose($socket);
        return false;
    }

    fwrite($socket, 'RCPT TO:<' . $to . ">\r\n");
    $reply = crms_smtp_read_response($socket);
    if (strpos($reply, '250') !== 0 && strpos($reply, '251') !== 0) {
        fclose($socket);
        return false;
    }

    fwrite($socket, "DATA\r\n");
    $reply = crms_smtp_read_response($socket);
    if (strpos($reply, '354') !== 0) {
        fclose($socket);
        return false;
    }

    $data = "From: \"" . ($config['from_name'] ?: $fromName) . "\" <" . $config['from_email'] . ">\r\n";
    $data .= "To: <" . $to . ">\r\n";
    $data .= "Subject: " . $subject . "\r\n";
    $data .= "MIME-Version: 1.0\r\n";
    $data .= "Content-Type: text/html; charset=UTF-8\r\n";
    $data .= "Date: " . date('D, d M Y H:i:s O') . "\r\n";
    $data .= "Message-ID: <" . md5((string) time() . $to) . "@crms.local>\r\n\r\n";
    $data .= $message . "\r\n." . "\r\n";

    fwrite($socket, $data);
    $reply = crms_smtp_read_response($socket);
    if (strpos($reply, '250') !== 0 && strpos($reply, '251') !== 0) {
        fclose($socket);
        return false;
    }

    fwrite($socket, "QUIT\r\n");
    crms_smtp_read_response($socket);
    fclose($socket);

    return true;
}

function send_email(string $to, string $subject, string $message, string $fromName = 'CRMS Admin'): bool {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log('CRMS email failed: invalid recipient email -> ' . $to);
        return false;
    }

    if (crms_smtp_is_configured()) {
        $smtpSent = crms_smtp_send_email($to, $subject, $message, $fromName);
        if ($smtpSent) {
            return true;
        }
        error_log('CRMS SMTP send failed for ' . $to . '. Falling back to PHP mail().');
    }

    $config = crms_mail_config();
    $headers = [
        'MIME-Version: 1.0',
        'Content-type: text/html; charset=UTF-8',
        'From: ' . ($config['from_name'] ?: $fromName) . ' <' . $config['from_email'] . '>',
        'Reply-To: ' . $config['from_email'],
        'X-Mailer: PHP/' . phpversion(),
    ];

    $success = @mail($to, $subject, $message, implode("\r\n", $headers));
    if (!$success) {
        error_log('CRMS email failed for: ' . $to . ' Subject: ' . $subject);
    }

    return $success;
}

function build_status_email_html(string $fullName, string $statusText, string $bodyText): string {
    return '<!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>' . htmlspecialchars($statusText) . '</title>
        </head>
        <body style="margin:0;padding:0;background:#f4f7fb;font-family:Arial,sans-serif;">
            <div style="max-width:640px;margin:30px auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e5e7eb;">
                <div style="padding:24px 28px;background:#0f172a;color:#ffffff;">
                    <h2 style="margin:0;font-size:24px;">CRMS</h2>
                </div>
                <div style="padding:28px; color:#111827;">
                    <p style="margin:0 0 12px; font-size:16px;">Hello ' . htmlspecialchars($fullName) . ',</p>
                    <p style="margin:0 0 18px; font-size:16px; line-height:1.6;">' . $bodyText . '</p>
                    <div style="padding:16px 18px;background:#eef2ff;border-radius:8px;border:1px solid #c7d2fe;">
                        <strong style="color:#312e81;">Status:</strong> ' . htmlspecialchars($statusText) . '
                    </div>
                </div>
            </div>
        </body>
        </html>';
}

function get_admin_emails(): array {
    if (!isset($GLOBALS['pdo']) || !($GLOBALS['pdo'] instanceof PDO)) {
        $fallbackEmail = getenv('CRMS_ADMIN_EMAIL');
        return $fallbackEmail ? [trim($fallbackEmail)] : [];
    }

    try {
        $stmt = $GLOBALS['pdo']->query("SELECT email FROM users WHERE role = 'admin' AND email IS NOT NULL AND email != ''");
        $emails = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
        $emails = array_map('trim', $emails);
        $emails = array_values(array_filter($emails, fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL)));

        if (!empty($emails)) {
            return $emails;
        }
    } catch (Throwable $e) {
        error_log('CRMS failed to load admin emails: ' . $e->getMessage());
    }

    $fallbackEmail = getenv('CRMS_ADMIN_EMAIL');
    return $fallbackEmail ? [trim($fallbackEmail)] : [];
}

function send_admin_new_owner_registration_alert(string $fullName, string $ownerEmail, string $username): bool {
    $adminEmails = get_admin_emails();
    if (empty($adminEmails)) {
        error_log('CRMS admin alert skipped: no admin email configured.');
        return false;
    }

    $subject = 'New Car Owner Registration Pending Approval';
    $bodyText = 'A new car owner has submitted a registration request and is waiting for admin approval.<br><br>'
        . '<strong>Full Name:</strong> ' . htmlspecialchars($fullName) . '<br>'
        . '<strong>Email:</strong> ' . htmlspecialchars($ownerEmail) . '<br>'
        . '<strong>Username:</strong> ' . htmlspecialchars($username) . '<br><br>'
        . 'Please log in to the admin dashboard to review and approve this request.';

    $message = build_status_email_html('Admin', 'New Registration', $bodyText);

    $success = false;
    foreach ($adminEmails as $adminEmail) {
        if (send_email($adminEmail, $subject, $message, 'CRMS Admin')) {
            $success = true;
        }
    }

    return $success;
}

function send_owner_approval_email(string $fullName, string $email, bool $approved): bool {
    $subject = $approved ? 'Your Car Owner account has been approved' : 'Your Car Owner account is pending approval';

    if ($approved) {
        $bodyText = 'Your Car Owner registration has been approved by the admin. You can now log in to your dashboard and start listing vehicles on CRMS.';
    } else {
        $bodyText = 'Your Car Owner registration has been received and is currently under admin review. After approval, you will receive a confirmation email in your inbox and you can then log in to start listing vehicles.';
    }

    $message = build_status_email_html($fullName, $approved ? 'Approved' : 'Pending Review', $bodyText);

    return send_email($email, $subject, $message, 'CRMS');
}
