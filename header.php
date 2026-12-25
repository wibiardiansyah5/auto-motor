
<?php
$pageTitle = $pageTitle ?? 'Auto Motor';
$base = '/Auto_Motor_V2';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link rel="stylesheet" href="<?= $base ?>/assets/style.css">
</head>
<body>

<?php
// Jangan tampilkan navbar di halaman login dan pendaftaran.
$currentPage = basename($_SERVER['PHP_SELF']);
$authPages = ['login.php', 'register.php'];

if (!in_array($currentPage, $authPages, true)):
    $isLogin = function_exists('is_logged_in') && is_logged_in();
    $isAdmin = function_exists('is_admin') && is_admin();
?>

<header class="site-header">
    <a class="brand" href="<?= $base ?>/index.php">
        <span class="brand-mark">AM</span>
        <span>
            AUTO <b>MOTOR</b>
            <small>RENTAL MAHASISWA</small>
        </span>
    </a>

    <nav class="nav">
        <?php if ($isLogin && $isAdmin): ?>
            <a href="<?= $base ?>/admin/index.php">Dashboard Admin</a>
            <a href="<?= $base ?>/index.php">Lihat Website</a>
            <a href="<?= $base ?>/logout.php"
               onclick="return confirm('Yakin ingin keluar?')">Keluar</a>


<?php elseif ($isLogin): ?>
    <a href="<?= $base ?>/index.php#motor">Daftar Motor</a>
    <a href="<?= $base ?>/aturan.php">Cara &amp; Aturan</a>
    <a href="<?= $base ?>/services.php">Travel &amp; Pindahan</a>
    <a href="<?= $base ?>/riwayat.php">Riwayat Booking</a>
    <a href="<?= $base ?>/kerusakan.php">Laporan Kerusakan</a>
    <a href="<?= $base ?>/pelunasan.php">Pelunasan</a>
    <a href="<?= $base ?>/profile.php">Profil Saya</a>
    <a href="<?= $base ?>/logout.php"
       onclick="return confirm('Yakin ingin keluar?')">Keluar</a>
<?php endif; ?>

    </nav>
</header>

<?php endif; ?>

<main class="container">
