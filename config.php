
<?php

// =====================================================
// 1. SESSION
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


// =====================================================
// 2. KONFIGURASI DATABASE
// =====================================================

$host = 'localhost';
$db   = 'db_auto_motor';
$user = 'root';
$pass = '';

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$db;charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

} catch (PDOException $e) {

    http_response_code(500);

    echo '<h2>Database belum terhubung</h2>';
    echo '<p>Import database/db_auto_motor.sql melalui phpMyAdmin.</p>';

    exit;
}


// =====================================================
// 3. MENGAMANKAN OUTPUT HTML
// =====================================================

function e($s)
{
    return htmlspecialchars(
        (string) $s,
        ENT_QUOTES,
        'UTF-8'
    );
}


// =====================================================
// 4. URL FOTO MOTOR
// =====================================================

function motor_photo_url_local($photo, $motorName = '')
{
    // Jika database tidak memiliki foto.
    if (empty($photo)) {
        return '';
    }

    // Rapikan format alamat file.
    $photo = trim(str_replace('\\', '/', $photo));

    // Jika menggunakan gambar dari URL eksternal.
    if (preg_match('~^https?://~i', $photo)) {
        return $photo;
    }

    // Tentukan lokasi file berdasarkan nilai database.
    if (stripos($photo, 'Foto motor/') === 0) {

        $relativePath = $photo;

    } elseif (
        strpos($photo, '/') !== false
        || strpos($photo, '\\') !== false
    ) {

        $relativePath = ltrim($photo, '/');

    } else {

        // Jika hanya nama file, cari di folder Foto motor.
        $relativePath = 'Foto motor/' . $photo;
    }

    // Lokasi lengkap file pada komputer.
    $filePath = __DIR__ . '/' . $relativePath;

    // Pastikan file benar-benar ada.
    $realFile = realpath($filePath);
    $basePath = realpath(__DIR__);

    if (
        $realFile === false
        || $basePath === false
        || !is_file($realFile)
    ) {
        return '';
    }

    // Mencegah akses file di luar folder website.
    if (
        strpos(
            $realFile,
            $basePath . DIRECTORY_SEPARATOR
        ) !== 0
    ) {
        return '';
    }

    // Ubah alamat lokal menjadi URL relatif.
    $relativePath = str_replace(
        DIRECTORY_SEPARATOR,
        '/',
        substr($realFile, strlen($basePath) + 1)
    );

    // Encode setiap bagian URL agar spasi aman.
    $parts = explode('/', $relativePath);

    return implode(
        '/',
        array_map('rawurlencode', $parts)
    );
}


// =====================================================
// 5. FORMAT RUPIAH
// =====================================================

function rupiah($n)
{
    return 'Rp' . number_format(
        (float) $n,
        0,
        ',',
        '.'
    );
}


// =====================================================
// 6. STATUS LOGIN
// =====================================================

function is_logged_in()
{
    return !empty($_SESSION['user']);
}


// =====================================================
// 7. STATUS ADMIN
// =====================================================

function is_admin()
{
    return is_logged_in()
        && ($_SESSION['user']['role'] ?? '') === 'admin';
}


// =====================================================
// 8. WAJIB LOGIN
// =====================================================

function require_login()
{
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}


// =====================================================
// 9. WAJIB ADMIN
// =====================================================

function require_admin()
{
    if (!is_admin()) {

        http_response_code(403);

        exit(
            'Akses ditolak. Halaman khusus admin.'
        );
    }
}


// =====================================================
// 10. LINK WHATSAPP
// =====================================================

function whatsapp_url($message)
{
    global $pdo;

    $q = $pdo->query("
        SELECT setting_value
        FROM settings
        WHERE setting_key = 'whatsapp_number'
    ");

    $num = $q->fetchColumn();

    if (!$num) {
        $num = '6287850287441';
    }

    // Hapus karakter selain angka.
    $num = preg_replace('/\D/', '', $num);

    return 'https://wa.me/' . $num
        . '?text=' . rawurlencode($message);
}


// =====================================================
// 11. NOTIFIKASI FLASH
// =====================================================

function flash($message, $type = 'success')
{
    $_SESSION['flash'] = [
        'message' => $message,
        'type'    => $type,
    ];
}


// =====================================================
// 12. TOKEN CSRF
// =====================================================

function csrf_token()
{
    if (empty($_SESSION['csrf'])) {

        $_SESSION['csrf'] = bin2hex(
            random_bytes(32)
        );
    }

    return $_SESSION['csrf'];
}


// =====================================================
// 13. VALIDASI CSRF
// =====================================================

function verify_csrf()
{
    if (
        !hash_equals(
            $_SESSION['csrf'] ?? '',
            $_POST['csrf'] ?? ''
        )
    ) {

        http_response_code(403);

        exit(
            'Permintaan tidak valid. '
            . 'Muat ulang halaman lalu coba lagi.'
        );
    }
}


// =====================================================
// 14. MENGAMBIL PENGATURAN DATABASE
// =====================================================

function setting($key, $default = '')
{
    global $pdo;

    $q = $pdo->prepare("
        SELECT setting_value
        FROM settings
        WHERE setting_key = ?
    ");

    $q->execute([$key]);

    $value = $q->fetchColumn();

    return $value === false ? $default : $value;
}


// =====================================================
// 15. MENGAMBIL TARIF MOTOR
// =====================================================

function price_for($motorId, $type)
{
    global $pdo;

    $q = $pdo->prepare("
        SELECT price, minimum_units
        FROM motor_rates
        WHERE motor_id = ?
          AND duration_type = ?
          AND is_active = 1
    ");

    $q->execute([
        $motorId,
        $type,
    ]);

    return $q->fetch();
}


// =====================================================
// 16. UPLOAD DOKUMEN PELANGGAN
// =====================================================

function customer_upload($key, $prefix)
{
    // Tidak ada file yang diunggah.
    if (
        empty($_FILES[$key])
        || $_FILES[$key]['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    // Periksa kesalahan upload.
    if ($_FILES[$key]['error'] !== UPLOAD_ERR_OK) {

        throw new RuntimeException(
            'Upload gagal.'
        );
    }

    // Batas ukuran file 5 MB.
    if ($_FILES[$key]['size'] > 5 * 1024 * 1024) {

        throw new RuntimeException(
            'Ukuran dokumen maksimal 5 MB.'
        );
    }

    // Periksa tipe file berdasarkan MIME.
    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $mime = $finfo->file(
        $_FILES[$key]['tmp_name']
    );

    $allowed = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'application/pdf' => 'pdf',
    ];

    if (!isset($allowed[$mime])) {

        throw new RuntimeException(
            'Dokumen harus JPG, PNG, atau PDF.'
        );
    }

    // Folder penyimpanan dokumen.
    $dir = __DIR__ . '/private_uploads';

    if (!is_dir($dir)) {

        if (
            !mkdir($dir, 0700, true)
            && !is_dir($dir)
        ) {

            throw new RuntimeException(
                'Folder penyimpanan dokumen gagal dibuat.'
            );
        }
    }

    // Buat nama file acak.
    $name = $prefix
        . '_'
        . bin2hex(random_bytes(16))
        . '.'
        . $allowed[$mime];

    // Simpan file.
    if (
        !move_uploaded_file(
            $_FILES[$key]['tmp_name'],
            $dir . '/' . $name
        )
    ) {

        throw new RuntimeException(
            'Tidak dapat menyimpan dokumen.'
        );
    }

    return $name;
}

?>
