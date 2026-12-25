
<?php

require_once __DIR__ . '/../config.php';
require_admin();

// Proses pembaruan data motor dan tarif.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $id = (int) ($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $brand = trim($_POST['brand'] ?? '');
    $cat = trim($_POST['category'] ?? '');

    $year = (int) ($_POST['year_model'] ?? 0) ?: null;

    $ownership = ($_POST['ownership_type'] ?? '') === 'consignment'
        ? 'consignment'
        : 'rental';

    $owner = trim($_POST['owner_name'] ?? '');

    $share = max(
        0,
        min(100, (float) ($_POST['owner_share_percent'] ?? 0))
    );

    $active = isset($_POST['is_active']) ? 1 : 0;

    // Perbarui data motor.
    $q = $pdo->prepare("
        UPDATE motors
        SET
            name = ?,
            brand = ?,
            category = ?,
            year_model = ?,
            ownership_type = ?,
            owner_name = ?,
            owner_share_percent = ?,
            is_active = ?
        WHERE id = ?
    ");

    $q->execute([
        $name,
        $brand,
        $cat,
        $year,
        $ownership,
        $owner ?: null,
        $share,
        $active,
        $id
    ]);

    // Perbarui tarif setiap jenis durasi.
    foreach (['hour', 'day', 'month'] as $type) {
        $price = (int) ($_POST['price_' . $type] ?? 0);

        $activeRate = isset($_POST['rate_' . $type]) ? 1 : 0;

        $min = $type === 'hour' ? 4 : 1;

        $q = $pdo->prepare("
            INSERT INTO motor_rates (
                motor_id,
                duration_type,
                price,
                minimum_units,
                is_active
            )
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                price = VALUES(price),
                minimum_units = VALUES(minimum_units),
                is_active = VALUES(is_active)
        ");

        $q->execute([
            $id,
            $type,
            $price,
            $min,
            $activeRate
        ]);
    }

    flash('Data motor dan tarif berhasil diperbarui.');

    header('Location: motors.php');
    exit;
}

// Ambil seluruh data motor.
$rows = $pdo->query("
    SELECT *
    FROM motors
    ORDER BY id
")->fetchAll();


include __DIR__ . '/../header.php';
?>

<div class="section" style="padding-top:35px">

    <span class="eyebrow">PENGELOLAAN ARMADA</span>

    <h1 style="font-size:38px">
        Motor dan tarif
    </h1>

    <div class="admin-nav">
        <a href="index.php">Dashboard</a>
        <a href="bookings.php">Booking</a>
    
        <a href="customers.php">Pelanggan</a>
        <a href="deliveries.php">Antar/Kembali</a>
        <a href="reports.php">Laporan</a>
        <a href="settings.php">Pengaturan</a>
    </div>

    <p class="note">
        Informasi pemilik dan pembagian hasil motor titipan hanya
        tampil di panel admin. Tarif bulanan yang belum ditentukan
        dibiarkan tidak aktif.
    </p>

    <div class="table-wrap">

        <table>
            <thead>
                <tr>
                    <th>Data motor</th>
                    <th>Kepemilikan</th>
                    <th>Tarif (Rp)</th>
                    <th>Aktif</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>

                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="5">
                            Belum ada data motor.
                        </td>
                    </tr>
                <?php else: ?>

                    <?php foreach ($rows as $m): ?>

                        <?php
                        // Ambil tarif berdasarkan motor.
                        $rates = [];

                        $q = $pdo->prepare("
                            SELECT *
                            FROM motor_rates
                            WHERE motor_id = ?
                        ");

                        $q->execute([$m['id']]);

                        foreach ($q->fetchAll() as $r) {
                            $rates[$r['duration_type']] = $r;
                        }
                        ?>

                        <tr>
                            <form method="post">

                                <input
                                    type="hidden"
                                    name="csrf"
                                    value="<?= e(csrf_token()) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= (int) $m['id'] ?>"
                                >

                                <td>
                                    <b><?= e($m['code']) ?></b>

                                    <div class="field">
                                        <input
                                            type="text"
                                            name="name"
                                            value="<?= e($m['name']) ?>"
                                            required
                                        >
                                    </div>

                                    <div class="field">
                                        <input
                                            type="text"
                                            name="brand"
                                            value="<?= e($m['brand']) ?>"
                                            placeholder="Merek"
                                        >
                                    </div>

                                    <div class="field">
                                        <input
                                            type="text"
                                            name="category"
                                            value="<?= e($m['category']) ?>"
                                            placeholder="Tipe"
                                            required
                                        >
                                    </div>

                                    <div class="field">
                                        <input
                                            type="number"
                                            name="year_model"
                                            value="<?= e($m['year_model']) ?>"
                                            placeholder="Tahun"
                                        >
                                    </div>
                                </td>

                                <td>
                                    <div class="field">
                                        <select name="ownership_type">

                                            <option
                                                value="rental"
                                                <?= $m['ownership_type'] === 'rental'
                                                    ? 'selected'
                                                    : '' ?>
                                            >
                                                Milik rental
                                            </option>

                                            <option
                                                value="consignment"
                                                <?= $m['ownership_type'] === 'consignment'
                                                    ? 'selected'
                                                    : '' ?>
                                            >
                                                Motor titipan
                                            </option>

                                        </select>
                                    </div>

                                    <div class="field">
                                        <input
                                            type="text"
                                            name="owner_name"
                                            value="<?= e($m['owner_name']) ?>"
                                            placeholder="Nama pemilik (internal)"
                                        >
                                    </div>

                                    <div class="field">
                                        <label>Bagi hasil pemilik %</label>

                                        <input
                                            type="number"
                                            name="owner_share_percent"
                                            min="0"
                                            max="100"
                                            step="0.01"
                                            value="<?= e($m['owner_share_percent']) ?>"
                                        >
                                    </div>
                                </td>

                                <td>
                                    <?php
                                    $durationLabels = [
                                        'hour' => 'Per jam',
                                        'day' => 'Per hari',
                                        'month' => 'Per bulan'
                                    ];
                                    ?>

                                    <?php foreach ($durationLabels as $type => $label): ?>

                                        <div class="field">

                                            <label>
                                                <?= e($label) ?>
                                            </label>

                                            <input
                                                type="number"
                                                min="0"
                                                name="price_<?= e($type) ?>"
                                                value="<?= e($rates[$type]['price'] ?? 0) ?>"
                                            >

                                            <label class="checkbox-row">
                                                <input
                                                    type="checkbox"
                                                    name="rate_<?= e($type) ?>"
                                                    <?= !empty($rates[$type]['is_active'])
                                                        ? 'checked'
                                                        : '' ?>
                                                >
                                                Tarif aktif
                                            </label>

                                        </div>

                                    <?php endforeach; ?>
                                </td>

                                <td>
                                    <label class="checkbox-row">
                                        <input
                                            type="checkbox"
                                            name="is_active"
                                            <?= $m['is_active'] ? 'checked' : '' ?>
                                        >
                                        Tampilkan
                                    </label>
                                </td>

                                <td>
                                    <button type="submit" class="small-btn">
                                        Simpan
                                    </button>
                                </td>

                            </form>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

            </tbody>
        </table>

    </div>

</div>

<?php include __DIR__ . '/../footer.php'; ?>
