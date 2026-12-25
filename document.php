
<?php

require_once __DIR__ . '/../config.php';
require_admin();

// Ambil ID booking dan jenis dokumen.
$id = (int) ($_GET['id'] ?? 0);
$type = $_GET['type'] ?? '';

// Validasi jenis dokumen.
if (!in_array($type, ['ktp', 'ktm'], true)) {
    http_response_code(400);
    exit('Dokumen tidak valid.');
}

// Tentukan kolom dokumen berdasarkan jenisnya.
$column = $type . '_path';

// Ambil nama file dari database.
$q = $pdo->prepare("
    SELECT $column
    FROM bookings
    WHERE id = ?
");

$q->execute([$id]);

$file = $q->fetchColumn();

if (!$file) {
    http_response_code(404);
    exit('Dokumen tidak ditemukan.');
}

// Tentukan lokasi file di folder privat.
$path = __DIR__ . '/../private_uploads/' . basename($file);

if (!is_file($path)) {
    http_response_code(404);
    exit('File tidak tersedia.');
}

// Deteksi tipe file.
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);

// Kirim file sebagai unduhan.
header('Content-Type: ' . $mime);
header(
    'Content-Disposition: attachment; filename="'
    . $type . '_' . $id . '"'
);
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . filesize($path));

readfile($path);
exit;
