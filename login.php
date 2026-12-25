
<?php
require_once 'config.php';

if (is_logged_in()) {
    header('Location: ' . (is_admin() ? 'admin/index.php' : 'index.php'));
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $identity = trim($_POST['identity'] ?? '');
    $password = $_POST['password'] ?? '';

    $q = $pdo->prepare(
        'SELECT id, name, email, phone, university, nim, password, role
         FROM users
         WHERE email = ? OR phone = ?
         LIMIT 1'
    );
    $q->execute([$identity, $identity]);
    $u = $q->fetch();

    if ($u && password_verify($password, $u['password'])) {
        session_regenerate_id(true);

        $_SESSION['user'] = [
            'id' => $u['id'],
            'name' => $u['name'],
            'email' => $u['email'],
            'phone' => $u['phone'],
            'university' => $u['university'],
            'nim' => $u['nim'],
            'role' => $u['role']
        ];

        header('Location: ' . (is_admin() ? 'admin/index.php' : 'index.php'));
        exit;
    }

    $error = 'Email/nomor HP atau kata sandi tidak sesuai.';
}

$pageTitle = 'Masuk — Auto Motor';
include 'header.php';
?>

<div class="form-wrap">
    <div class="form-panel">
        <span class="eyebrow">SELAMAT DATANG</span>
        <h1>Masuk akun</h1>

        <?php if ($error): ?>
            <div class="alert error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

            <div class="field">
                <label>Email admin / Nomor HP pelanggan</label>
                <input
                    type="text"
                    name="identity"
                    required
                    autocomplete="username"
                    placeholder="Masukkan email atau nomor HP"
                >
            </div>

            <div class="field">
                <label>Kata sandi</label>
                <input
                    type="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    placeholder="Masukkan kata sandi"
                >
            </div>

            <button type="submit" class="btn full">Masuk</button>
        </form>

        <p style="margin-top: 18px">
            Belum punya akun?
            <a class="text-link" href="register.php">Daftar pelanggan</a>
        </p>
    </div>
</div>

<?php include 'footer.php'; ?>
