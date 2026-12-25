
<?php
ob_start();

require_once __DIR__ . '/config.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);
$isAdmin = is_admin();
$userId = (int) ($_SESSION['user']['id'] ?? 0);

// Ambil data bukti dan pemilik booking.
$q = $pdo->prepare("
    SELECT
        dr.id,
        dr.evidence_path,
        b.user_id
    FROM damage_reports dr
    INNER JOIN bookings b ON b.id = dr.booking_id
    WHERE dr.id = ?
    LIMIT 1
");

$q->execute([$id]);
$report = $q->fetch(PDO::FETCH_ASSOC);

// Periksa apakah laporan tersedia.
if (!$report || empty($report['evidence_path'])) {
    http_response_code(404);
    exit('Bukti laporan tidak ditemukan.');
}

// Admin dapat melihat semua bukti.
// Pelanggan hanya dapat melihat bukti milik booking-nya.
if (!$isAdmin && (int) $report['user_id'] !== $userId) {
    http_response_code(403);
    exit('Kamu tidak memiliki akses untuk melihat bukti ini.');
}

// Ambil nama file dengan aman.
$fileName = basename((string) $report['evidence_path']);

// Lokasi folder penyimpanan bukti.
$filePath = __DIR__ . DIRECTORY_SEPARATOR
    . 'private_uploads' . DIRECTORY_SEPARATOR
    . $fileName;

// Pastikan file benar-benar tersedia.
if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit(
        'File bukti tidak ditemukan di folder private_uploads. '
        . 'Nama file: ' . htmlspecialchars($fileName, ENT_QUOTES, 'UTF-8')
    );
}

// Deteksi tipe file berdasarkan isi file.
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($filePath);

// Format yang diperbolehkan.
$allowedMime = [
    'image/jpeg',
    'image/png',
    'application/pdf'
];

if (!in_array($mime, $allowedMime, true)) {
    http_response_code(415);
    exit('Format file bukti tidak didukung.');
}

// Validasi tambahan untuk file gambar.
if (str_starts_with($mime, 'image/')) {
    $imageInfo = @getimagesize($filePath);

    if ($imageInfo === false) {
        http_response_code(415);
        exit('File gambar rusak atau tidak dapat dibaca.');
    }
}

// Bersihkan output buffer agar tidak ada teks/HTML
// yang ikut terkirim sebelum data gambar atau PDF.
while (ob_get_level() > 0) {
    ob_end_clean();
}

// Kirim file ke browser.
$extension = $mime === 'image/png'
    ? 'png'
    : ($mime === 'image/jpeg' ? 'jpg' : 'pdf');

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($filePath));
header('Content-Disposition: inline; filename="bukti-kerusakan-' . $id . '.' . $extension . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');

readfile($filePath);
exit;
