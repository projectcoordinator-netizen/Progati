<?php
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$body = json_decode($raw, true);
if (!is_array($body)) {
    $body = $_POST;
}

function clean_text($val, $max = 1000) {
    $str = trim((string)($val ?? ''));
    $str = strip_tags($str);
    return mb_substr($str, 0, $max, 'UTF-8');
}

function clean_header_val($val, $max = 160) {
    $str = clean_text($val, $max);
    return str_replace(["\r", "\n", "%0a", "%0d"], ' ', $str);
}

$name = clean_header_val($body['name'] ?? '', 120);
$phone = clean_header_val($body['phone'] ?? '', 40);
$email = clean_header_val($body['email'] ?? '', 160);
$company = clean_header_val($body['company'] ?? '', 160);
$location = clean_header_val($body['location'] ?? '', 160);
$service = clean_header_val($body['service'] ?? '', 160);
$message = clean_text($body['message'] ?? '', 2500);

if ($name === '' || $phone === '' || $service === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Please provide your name, phone number, and required service.']);
    exit;
}

$dataDir = __DIR__ . '/data';
if (!is_dir($dataDir)) {
    @mkdir($dataDir, 0755, true);
}

$dataFile = $dataDir . '/inquiries.json';
$items = [];
if (file_exists($dataFile)) {
    $decoded = json_decode((string)@file_get_contents($dataFile), true);
    if (is_array($decoded)) {
        $items = $decoded;
    }
}

$ticketId = 'PSS-' . date('Y') . '-' . str_pad((string)(1001 + count($items)), 4, '0', STR_PAD_LEFT);
$entry = [
    'ticketId' => $ticketId,
    'name' => $name,
    'phone' => $phone,
    'email' => $email,
    'company' => $company,
    'location' => $location,
    'service' => $service,
    'message' => $message,
    'createdAt' => gmdate('c'),
    'status' => 'Received — PSS Engineering Desk Notified',
];

array_unshift($items, $entry);
@file_put_contents($dataFile, json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);

// Attempt email notification on shared hosting mail server
$to = 'progati-sales-services@hotmail.com';
$subject = "[PSS Website $ticketId] $service - $name";
$mailBody = "New Website Inquiry ($ticketId)\n\n"
    . "Name: $name\n"
    . "Phone: $phone\n"
    . "Email: " . ($email ?: '-') . "\n"
    . "Organization: " . ($company ?: '-') . "\n"
    . "Location: " . ($location ?: '-') . "\n"
    . "Service: $service\n\n"
    . "Details:\n" . ($message ?: '-') . "\n";

$host = preg_replace('/[^a-zA-Z0-9.\-]/', '', $_SERVER['HTTP_HOST'] ?? 'progatiss.com');
$headers = "From: no-reply@$host\r\n"
    . ($email !== '' ? "Reply-To: $email\r\n" : '')
    . "Content-Type: text/plain; charset=UTF-8\r\n";

@mail($to, $subject, $mailBody, $headers);

http_response_code(201);
echo json_encode([
    'success' => true,
    'inquiry' => $entry,
]);
