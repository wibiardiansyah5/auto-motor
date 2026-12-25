<?php
require_once __DIR__ . '/../config.php';
require_admin();

$id = (int) ($_GET['id'] ?? 0);
if ($id < 1) {
    http_response_code(400);
    exit('ID pembayaran tidak valid.');
}

$stmt = $pdo->prepare("
    SELECT payment_type, proof_path
    FROM payments
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$payment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$payment || empty($payment['proof_path'])) {
    http_response_code(404);
    exit('Bukti pembayaran tidak ditemukan di database.');
}

$filename = basename(str_replace('\\', '/', $payment['proof_path']));
$folder = realpath(__DIR__ . '/../private_uploads');

if ($folder === false) {
    http_response_code(404);
    exit('Folder private_uploads tidak ditemukan.');
}

$path = realpath($folder . DIRECTORY_SEPARATOR . $filename);
if ($path === false || dirname($path) !== $folder ||
    !is_file($path) || !is_readable($path)) {
    http_response_code(404);
    exit('File tidak ditemukan di private_uploads: ' .
        htmlspecialchars($filename, ENT_QUOTES, 'UTF-8'));
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($path);
$allowed = ['image/jpeg', 'image/png', 'application/pdf'];

if (!in_array($mime, $allowed, true)) {
    http_response_code(415);
    exit('Format file bukti tidak didukung.');
}

// Hapus buffer output agar byte HTML/PHP tidak merusak gambar.
while (ob_get_level() > 0) {
    ob_end_clean();
}

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . $filename . '"');

readfile($path);
exit;
