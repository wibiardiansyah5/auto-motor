
<?php
require_once __DIR__ . '/../config.php';
require_admin();

$period = $_GET['period'] ?? 'monthly';
$valid = ['daily', 'weekly', 'monthly', 'yearly', 'custom'];

if (!in_array($period, $valid, true)) $period = 'monthly';

$today = new DateTimeImmutable('today');

switch ($period) {
    case 'daily':
        $from = $today->format('Y-m-d');
        $to = $from;
        break;

    case 'weekly':
        $from = $today->modify('monday this week')->format('Y-m-d');
        $to = $today->modify('sunday this week')->format('Y-m-d');
        break;

    case 'yearly':
        $from = $today->format('Y-01-01');
        $to = $today->format('Y-12-31');
        break;

    case 'custom':
        $from = $_GET['from'] ?? $today->modify('first day of this month')->format('Y-m-d');
        $to = $_GET['to'] ?? $today->format('Y-m-d');
        break;

    default:
        $from = $today->modify('first day of this month')->format('Y-m-d');
        $to = $today->format('Y-m-d');
        $period = 'monthly';
}

$validDate = static function ($v) {
    if (!is_string($v) || $v === '') return false;
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    return $d && $d->format('Y-m-d') === $v;
};

if (!$validDate($from) || !$validDate($to) || $from > $to) {
    $from = $today->modify('first day of this month')->format('Y-m-d');
    $to = $today->format('Y-m-d');
    $period = 'monthly';
}

$start = $from . ' 00:00:00';
$finish = (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';


/* =====================================================
   DATA LAPORAN
===================================================== */

$sql = "SELECT
    b.id,
    b.booking_code,
    b.total_price,
    b.paid_amount,
    b.late_minutes,
    b.late_fee_amount,
    b.damage_fee_amount,
    b.final_total,
    b.status,
    b.created_at,
    b.start_at,
    b.end_at,
    m.name motor_name,
    m.code motor_code,
    u.name customer_name,
    u.phone,

    COALESCE((
        SELECT SUM(amount)
        FROM payments p
        WHERE p.booking_id = b.id
        AND p.status IN ('verified','paid')
        AND p.created_at >= ?
        AND p.created_at < ?
    ), 0) period_received,

    COALESCE((
        SELECT SUM(fee_amount)
        FROM damage_reports dr
        WHERE dr.booking_id = b.id
        AND dr.status IN ('approved','settled')
    ), 0) damage_total

FROM bookings b
LEFT JOIN motors m ON m.id = b.motor_id
JOIN users u ON u.id = b.user_id

WHERE b.created_at >= ?
AND b.created_at < ?
AND b.status <> 'cancelled'

ORDER BY b.created_at DESC";

$q = $pdo->prepare($sql);
$q->execute([$start, $finish, $start, $finish]);
$rows = $q->fetchAll();


/* =====================================================
   RINGKASAN KEUANGAN
===================================================== */

$totalBookings = count($rows);

$gross = 0;
$lateTotal = 0;
$damageTotal = 0;
$received = 0;
$billed = 0;
$paidOverall = 0;

foreach ($rows as &$r) {
    $r['damage_total'] = (int)$r['damage_total'];

    $r['final_total'] =
        (int)$r['total_price']
        + (int)$r['late_fee_amount']
        + $r['damage_total'];

    $gross += (int)$r['total_price'];
    $lateTotal += (int)$r['late_fee_amount'];
    $damageTotal += $r['damage_total'];
    $received += (int)$r['period_received'];
    $billed += (int)$r['final_total'];
    $paidOverall += (int)$r['paid_amount'];
}

unset($r);

$remaining = max(0, $billed - $paidOverall);


/* =====================================================
   EXPORT EXCEL (.XLS)
   Tampilan website tidak diubah.
===================================================== */

$export = $_GET['export'] ?? '';

if ($export === 'xls') {

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $escape = static function ($value) {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_XML1 | ENT_COMPAT,
            'UTF-8'
        );
    };

    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";

    $xml .= '
    <Workbook
        xmlns="urn:schemas-microsoft-com:office:spreadsheet"
        xmlns:o="urn:schemas-microsoft-com:office:office"
        xmlns:x="urn:schemas-microsoft-com:office:excel"
        xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">

    <DocumentProperties xmlns="urn:schemas-microsoft-com:office:office">
        <Author>Auto Motor</Author>
        <Title>Laporan Keuangan Auto Motor</Title>
    </DocumentProperties>

    <Styles>

        <Style ss:ID="Title">
            <Font ss:FontName="Arial" ss:Size="16"
                  ss:Bold="1" ss:Color="#FFFFFF"/>
            <Interior ss:Color="#0D4936" ss:Pattern="Solid"/>
            <Alignment ss:Vertical="Center"/>
        </Style>

        <Style ss:ID="Subtitle">
            <Font ss:FontName="Arial" ss:Size="10"
                  ss:Italic="1" ss:Color="#52665B"/>
        </Style>

        <Style ss:ID="Section">
            <Font ss:Bold="1" ss:Color="#FFFFFF"/>
            <Interior ss:Color="#176B50" ss:Pattern="Solid"/>
        </Style>

        <Style ss:ID="Header">
            <Font ss:Bold="1" ss:Color="#FFFFFF"/>
            <Interior ss:Color="#176B50" ss:Pattern="Solid"/>
            <Alignment ss:Horizontal="Center"
                       ss:Vertical="Center"
                       ss:WrapText="1"/>
        </Style>

        <Style ss:ID="Text">
            <Alignment ss:Vertical="Center"/>
        </Style>

        <Style ss:ID="TextAlt">
            <Interior ss:Color="#F0F6F1" ss:Pattern="Solid"/>
            <Alignment ss:Vertical="Center"/>
        </Style>

        <Style ss:ID="Money">
            <NumberFormat ss:Format="&quot;Rp&quot; #,##0"/>
            <Alignment ss:Horizontal="Right"/>
        </Style>

        <Style ss:ID="MoneyAlt">
            <NumberFormat ss:Format="&quot;Rp&quot; #,##0"/>
            <Interior ss:Color="#F0F6F1" ss:Pattern="Solid"/>
            <Alignment ss:Horizontal="Right"/>
        </Style>

        <Style ss:ID="SummaryLabel">
            <Font ss:Bold="1"/>
            <Interior ss:Color="#EAF2EB" ss:Pattern="Solid"/>
        </Style>

        <Style ss:ID="SummaryMoney">
            <Font ss:Bold="1" ss:Color="#0D4936"/>
            <NumberFormat ss:Format="&quot;Rp&quot; #,##0"/>
            <Interior ss:Color="#EAF2EB" ss:Pattern="Solid"/>
        </Style>

    </Styles>

    <Worksheet ss:Name="Laporan Keuangan">
    <Table>
    ';

    // Lebar kolom Excel.
    $widths = [
        155, 145, 85, 125, 110,
        135, 135, 135, 110, 100,
        110, 110, 120, 120, 150,
        120, 100
    ];

    foreach ($widths as $width) {
        $xml .= '<Column ss:Width="' . $width . '"/>';
    }

    // Membuat cell teks.
    $textCell = static function ($value, $style = 'Text')
        use (&$xml, $escape) {

        $xml .= '<Cell ss:StyleID="' . $style . '">
            <Data ss:Type="String">' . $escape($value) . '</Data>
        </Cell>';
    };

    // Membuat cell angka.
    $numberCell = static function ($value, $style = 'Money')
        use (&$xml) {

        $value = is_numeric($value) ? $value : 0;

        $xml .= '<Cell ss:StyleID="' . $style . '">
            <Data ss:Type="Number">' . $value . '</Data>
        </Cell>';
    };

    // Judul laporan.
    $xml .= '
    <Row ss:Height="35">
        <Cell ss:MergeAcross="16" ss:StyleID="Title">
            <Data ss:Type="String">
                AUTO MOTOR - LAPORAN KEUANGAN PENYEWAAN
            </Data>
        </Cell>
    </Row>';

    // Periode laporan.
    $xml .= '
    <Row ss:Height="24">
        <Cell ss:MergeAcross="16" ss:StyleID="Subtitle">
            <Data ss:Type="String">
                Periode: ' . $escape($from) . ' sampai ' . $escape($to) . '
            </Data>
        </Cell>
    </Row>';

    $xml .= '<Row/>';

    // Ringkasan keuangan.
    $xml .= '
    <Row>
        <Cell ss:MergeAcross="1" ss:StyleID="Section">
            <Data ss:Type="String">RINGKASAN KEUANGAN</Data>
        </Cell>
    </Row>';

    $summary = [
        ['Jumlah booking', $totalBookings, false],
        ['Nilai sewa', $gross, true],
        ['Denda keterlambatan', $lateTotal, true],
        ['Biaya kerusakan', $damageTotal, true],
        ['Total tagihan', $billed, true],
        ['Pembayaran terverifikasi pada periode', $received, true],
        ['Total sudah dibayar pada booking', $paidOverall, true],
        ['Sisa tagihan', $remaining, true]
    ];

    foreach ($summary as $item) {
        $xml .= '<Row>';

        $textCell($item[0], 'SummaryLabel');

        if ($item[2]) {
            $numberCell($item[1], 'SummaryMoney');
        } else {
            $numberCell($item[1], 'SummaryLabel');
        }

        $xml .= '</Row>';
    }

    $xml .= '<Row/>';

    // Header rincian penyewaan.
    $xml .= '
    <Row ss:Height="35">
        <Cell ss:MergeAcross="16" ss:StyleID="Section">
            <Data ss:Type="String">RINCIAN PENYEWAAN</Data>
        </Cell>
    </Row>';

    $headers = [
        'Kode Booking',
        'Motor',
        'Kode Motor',
        'Pelanggan',
        'Telepon',
        'Tanggal Booking',
        'Mulai Sewa',
        'Jadwal Kembali',
        'Biaya Sewa',
        'Menit Terlambat',
        'Denda',
        'Kerusakan',
        'Total Tagihan',
        'Sudah Dibayar',
        'Pembayaran Terverifikasi Periode',
        'Sisa Tagihan',
        'Status'
    ];

    $xml .= '<Row ss:Height="40">';

    foreach ($headers as $header) {
        $textCell($header, 'Header');
    }

    $xml .= '</Row>';

    // Isi transaksi.
    foreach ($rows as $index => $r) {

        $textStyle = ($index % 2 === 0) ? 'Text' : 'TextAlt';
        $moneyStyle = ($index % 2 === 0) ? 'Money' : 'MoneyAlt';

        $xml .= '<Row>';

        $textCell($r['booking_code'], $textStyle);
        $textCell($r['motor_name'] ?? '-', $textStyle);
        $textCell($r['motor_code'] ?? '-', $textStyle);
        $textCell($r['customer_name'], $textStyle);
        $textCell($r['phone'], $textStyle);
        $textCell($r['created_at'], $textStyle);
        $textCell($r['start_at'], $textStyle);
        $textCell($r['end_at'], $textStyle);

        $numberCell($r['total_price'], $moneyStyle);
        $numberCell($r['late_minutes'], $textStyle);
        $numberCell($r['late_fee_amount'], $moneyStyle);
        $numberCell($r['damage_total'], $moneyStyle);
        $numberCell($r['final_total'], $moneyStyle);
        $numberCell($r['paid_amount'], $moneyStyle);
        $numberCell($r['period_received'], $moneyStyle);

        $numberCell(
            max(0, $r['final_total'] - $r['paid_amount']),
            $moneyStyle
        );

        $textCell(
            str_replace('_', ' ', $r['status']),
            $textStyle
        );

        $xml .= '</Row>';
    }

    if (!$rows) {
        $xml .= '
        <Row>
            <Cell ss:MergeAcross="16" ss:StyleID="Text">
                <Data ss:Type="String">
                    Tidak ada transaksi pada periode ini.
                </Data>
            </Cell>
        </Row>';
    }

    $xml .= '
    </Table>

    <WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel">
        <FreezePanes/>
        <FrozenNoSplit/>
        <SplitHorizontal>5</SplitHorizontal>
        <TopRowBottomPane>5</TopRowBottomPane>
        <ActivePane>2</ActivePane>
    </WorksheetOptions>

    </Worksheet>
    </Workbook>';

    $filename = 'laporan-auto-motor-' . $from . '-' . $to . '.xls';

    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');

    header(
        'Content-Disposition: attachment; filename="' . $filename . '"'
    );

    header('Cache-Control: max-age=0');

    echo $xml;
    exit;
}


/* =====================================================
   TAMPILAN ASLI WEBSITE - TIDAK DIUBAH
===================================================== */

$pageTitle = 'Laporan Admin';
include __DIR__ . '/../header.php';
?>

<style>
.customer-admin-nav{display:flex;gap:8px;padding:8px;background:#fff;border:1px solid #e2eae4;border-radius:15px;margin-bottom:25px;overflow-x:auto}
.customer-admin-nav a{text-decoration:none;color:#68776f;font-size:13px;font-weight:600;padding:11px 16px;border-radius:9px;white-space:nowrap}
.customer-admin-nav a.active,.customer-admin-nav a:hover{background:#176b50;color:#fff}
.report-actions{display:flex;gap:10px;flex-wrap:wrap;margin:16px 0}
@media print{header,.customer-admin-nav,.report-filter,.report-actions,footer{display:none!important}.section{padding:0!important}.form-panel{box-shadow:none;border:0;padding:0}.table-wrap{overflow:visible}table{font-size:10px}body{background:#fff}}
</style>

<div class="section" style="padding-top:35px">

<span class="eyebrow">LAPORAN USAHA</span>
<h1 style="font-size:38px">Laporan keuangan Auto Motor</h1>

<div class="customer-admin-nav">
    <a href="index.php">Dashboard</a>
    <a href="bookings.php">Booking</a>
    <a href="verifikasi_pelunasan.php">Verifikasi Pelunasan</a>
    <a href="customers.php">Pelanggan</a>
    <a href="deliveries.php">Antar/Kembali</a>
    <a href="rentals.php">Riwayat Sewa</a>
    <a href="damages.php">Kerusakan</a>
    <a class="active" href="reports.php">Laporan</a>
    <a href="settings.php">Pengaturan</a>
</div>

<div class="form-panel report-filter">

<form method="get">

<div class="field">
    <label>Periode laporan</label>

    <select name="period" id="period" onchange="toggleDates()">
        <option value="daily" <?=$period==='daily'?'selected':''?>>Harian</option>
        <option value="weekly" <?=$period==='weekly'?'selected':''?>>Mingguan</option>
        <option value="monthly" <?=$period==='monthly'?'selected':''?>>Bulanan</option>
        <option value="yearly" <?=$period==='yearly'?'selected':''?>>Tahunan</option>
        <option value="custom" <?=$period==='custom'?'selected':''?>>Tanggal khusus</option>
    </select>
</div>

<div class="form-grid" id="customDates" style="<?=$period==='custom'?'':'display:none'?>">

    <div class="field">
        <label>Dari tanggal</label>
        <input type="date" name="from" value="<?=e($from)?>">
    </div>

    <div class="field">
        <label>Sampai tanggal</label>
        <input type="date" name="to" value="<?=e($to)?>">
    </div>

</div>

<button class="btn">Tampilkan Laporan</button>

</form>
</div>


<div class="report-actions">

<button type="button" class="btn" onclick="window.print()">
    Cetak / Simpan PDF
</button>

<a class="btn btn-outline"
href="?period=<?=e($period)?>&from=<?=e($from)?>&to=<?=e($to)?>&export=xls">
    Download Excel
</a>

</div>


<div id="printArea">

<p class="muted">
    Periode laporan:
    <strong><?=e($from)?> sampai <?=e($to)?></strong>
</p>


<div class="dashboard-cards">

    <div class="dash-card">
        <span>Booking</span>
        <strong><?=$totalBookings?></strong>
    </div>

    <div class="dash-card">
        <span>Biaya sewa</span>
        <strong><?=rupiah($gross)?></strong>
    </div>

    <div class="dash-card">
        <span>Denda keterlambatan</span>
        <strong><?=rupiah($lateTotal)?></strong>
    </div>

    <div class="dash-card">
        <span>Biaya kerusakan</span>
        <strong><?=rupiah($damageTotal)?></strong>
    </div>

    <div class="dash-card">
        <span>Total tagihan</span>
        <strong><?=rupiah($billed)?></strong>
    </div>

    <div class="dash-card">
        <span>Pembayaran periode</span>
        <strong><?=rupiah($received)?></strong>
    </div>

    <div class="dash-card">
        <span>Sisa tagihan</span>
        <strong><?=rupiah($remaining)?></strong>
    </div>

</div>


<div class="note">
    Data booking difilter berdasarkan tanggal dibuat.
    Pembayaran terverifikasi dihitung berdasarkan tanggal pembayaran.
    Total tagihan merupakan biaya sewa + denda + kerusakan;
    sisa tagihan dikurangi total pembayaran yang tercatat pada booking.
</div>


<h2 style="font-size:24px;margin-top:30px">
    Rincian penyewaan
</h2>

<div class="table-wrap">

<table>

<thead>
<tr>
    <th>Booking / Pelanggan</th>
    <th>Motor & Jadwal</th>
    <th>Sewa</th>
    <th>Denda</th>
    <th>Kerusakan</th>
    <th>Total Tagihan</th>
    <th>Terbayar</th>
    <th>Sisa</th>
    <th>Status</th>
</tr>
</thead>

<tbody>

<?php foreach($rows as $r): ?>

<tr>

    <td>
        <b><?=e($r['booking_code'])?></b><br>
        <?=e($r['customer_name'])?><br>
        <small><?=e($r['phone'])?></small>
    </td>

    <td>
        <?=e($r['motor_name']??'-')?>
        (<?=e($r['motor_code']??'-')?>)<br>
        <?=e($r['start_at'])?><br>
        s/d <?=e($r['end_at'])?>
    </td>

    <td><?=rupiah($r['total_price'])?></td>

    <td>
        <?=rupiah($r['late_fee_amount'])?><br>
        <small><?= (int)$r['late_minutes']?> menit</small>
    </td>

    <td><?=rupiah($r['damage_total'])?></td>

    <td><?=rupiah($r['final_total'])?></td>

    <td><?=rupiah($r['paid_amount'])?></td>

    <td>
        <?=rupiah(max(0,$r['final_total']-$r['paid_amount']))?>
    </td>

    <td><?=e(str_replace('_',' ',$r['status']))?></td>

</tr>

<?php endforeach; ?>

<?php if(!$rows): ?>
<tr>
    <td colspan="9">Tidak ada transaksi pada periode ini.</td>
</tr>
<?php endif; ?>

</tbody>
</table>
</div>
</div>
</div>


<script>
function toggleDates() {
    document.getElementById('customDates').style.display =
        document.getElementById('period').value === 'custom'
        ? 'grid'
        : 'none';
}
</script>

<?php include __DIR__ . '/../footer.php'; ?>
