<?php
/**
 * Receives the contact form (JSON or POST) and stores it in the `leads` table.
 * Responds with JSON.
 */
header('Content-Type: application/json');
require __DIR__ . '/db.php';
require __DIR__ . '/mail-config.php';
require __DIR__ . '/smtp-mailer.php';
require __DIR__ . '/contact-emails.php';
require __DIR__ . '/crm-webhook.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed']);
    exit;
}

// Accept either JSON body or normal form POST.
$raw   = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

function clean($v) { return trim((string)($v ?? '')); }

$name    = clean($input['name']    ?? '');
$phone   = clean($input['phone']   ?? '');
$email   = clean($input['email']   ?? '');
$city    = clean($input['city']    ?? '');
$service = clean($input['service'] ?? '');
$bill    = clean($input['bill']    ?? '');
$message = clean($input['message'] ?? '');
$source  = clean($input['source']  ?? '');

// Email is optional on the homepage contact form (source 'homepage') and was
// never collected by the old homepage popup (source 'popup'). If one is typed,
// it must still be valid; without one, no auto-reply is sent.
// The Home Solar page form (source 'home-solar') only requires name + phone;
// email, city and bill are all optional there.
$nameAndPhoneOnly = $source === 'home-solar';
$emailOptional    = $nameAndPhoneOnly || in_array($source, ['popup', 'homepage'], true);

// Server-side validation
$errors = [];
if ($name === '')                                      $errors[] = 'Name is required.';
if (!preg_match('/^[0-9]{10}$/', preg_replace('/\D/', '', $phone)))
                                                       $errors[] = 'Valid 10-digit phone is required.';
if ($email !== '' || !$emailOptional) {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))    $errors[] = 'Valid email is required.';
}
if (!$nameAndPhoneOnly) {
    if ($city === '')                                  $errors[] = 'City is required.';
    if ($bill === '')                                  $errors[] = 'Monthly bill is required.';
}

if ($errors) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => implode(' ', $errors)]);
    exit;
}

// The user's typed message, kept separate from the auto-appended attachment
// links so the notification email can show it cleanly.
$typedMessage = $message;

// Handle optional resume / file uploads (e.g. from the careers form).
// Files are stored under uploads/resumes/ and their links appended to $message.
// $savedFiles keeps name+path so we can attach them to the notification email.
$savedFiles = [];
if (!empty($_FILES['resume']) && is_array($_FILES['resume']['name'])) {
    $allowedExt  = ['pdf', 'doc', 'docx', 'rtf', 'txt', 'png', 'jpg', 'jpeg', 'webp'];
    $maxBytes    = 5 * 1024 * 1024; // 5 MB
    $uploadDir   = __DIR__ . '/uploads/resumes';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }

    $savedLinks = [];
    $count = count($_FILES['resume']['name']);
    for ($i = 0; $i < $count && $i < 5; $i++) {
        if (($_FILES['resume']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            continue;
        }
        if (($_FILES['resume']['size'][$i] ?? 0) > $maxBytes) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => 'Each file must be 5 MB or smaller.']);
            exit;
        }
        $origName = $_FILES['resume']['name'][$i];
        $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => 'Unsupported file type. Allowed: ' . implode(', ', $allowedExt) . '.']);
            exit;
        }
        // Safe, unique filename; keep a readable slug of the original name.
        $slug     = preg_replace('/[^a-zA-Z0-9_-]+/', '-', pathinfo($origName, PATHINFO_FILENAME));
        $slug     = trim(substr($slug, 0, 60), '-') ?: 'file';
        $newName  = $slug . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest     = $uploadDir . '/' . $newName;
        if (move_uploaded_file($_FILES['resume']['tmp_name'][$i], $dest)) {
            $savedLinks[] = 'uploads/resumes/' . $newName;
            $savedFiles[] = ['name' => $origName, 'path' => $dest];
        }
    }

    if ($savedLinks) {
        $message = trim($message . "\n\nAttachments:\n" . implode("\n", $savedLinks));
    }
}

try {
    $stmt = $pdo->prepare(
        'INSERT INTO leads (name, phone, email, city, service, bill, message, created_at)
         VALUES (:name, :phone, :email, :city, :service, :bill, :message, NOW())'
    );
    $stmt->execute([
        ':name'    => $name,
        ':phone'   => $phone,
        ':email'   => $email,
        ':city'    => $city,
        ':service' => $service,
        ':bill'    => $bill,
        ':message' => $message,
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Could not save your request. Please try again.']);
    exit;
}

// --- Email notifications (best-effort — a saved lead is never lost on mail) ---
$isCareer    = stripos($service, 'Career Application') === 0;
$phoneDigits = preg_replace('/\D/', '', $phone);

if (mail_is_configured()) {
    try {
        // Attach any uploaded resumes to the owner notification.
        $attachments = [];
        foreach ($savedFiles as $f) {
            $bytes = @file_get_contents($f['path']);
            if ($bytes !== false) {
                $attachments[] = ['name' => $f['name'], 'type' => 'application/octet-stream', 'data' => $bytes];
            }
        }

        // 1) Notify the owner.
        smtp_send_mail(
            SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASSWORD,
            SMTP_USER, MAIL_FROM_NAME, SMTP_USER,
            ($isCareer ? 'New Career Application — ' : 'New Solar Inquiry — ') . $name,
            contact_owner_email($name, $phoneDigits, $email, $city, $service, $bill, $typedMessage, '91' . $phoneDigits, $isCareer, $savedFiles),
            $attachments, MAIL_SALES_BCC
        );

        // 2) Auto-reply to the submitter — only when they gave us an address.
        if ($email !== '') {
            smtp_send_mail(
                SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASSWORD,
                SMTP_USER, MAIL_FROM_NAME, $email,
                $isCareer ? 'We received your application — Clans Machina Solar'
                          : 'We received your request — Clans Machina Solar',
                contact_autoreply_email($name, $isCareer)
            );
        }
    } catch (Exception $e) {
        // Best-effort: the lead is already saved; ignore mail failures.
    }
}

// --- Copy to the CRM (best-effort; job applications are not sales leads) ---
if (!$isCareer) {
    // The popup sends its PIN code in `city` as "PIN 751001".
    $postalCode = preg_match('/^PIN\s+(\d{6})$/', $city, $m) ? $m[1] : '';
    crm_webhook_send([
        'full_name'     => $name,
        'phone_number'  => '+91' . $phoneDigits,
        'email_address' => $email,
        'city'          => $postalCode === '' ? $city : '',
        'postal_code'   => $postalCode,
        'country'       => 'India',
        'service'       => $service,
        'monthly_bill'  => $bill,
        'message'       => $typedMessage,
        'source'        => $source === 'popup' ? 'Website popup' : 'Website contact form',
    ]);
}

echo json_encode(['ok' => true, 'message' => 'We will contact you within 2 hours!']);
