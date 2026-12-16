<?php
$judul = 'Laporan';
require __DIR__ . '/../includes/header.php';
wajib_login(['owner', 'staff']);

// filter rentang tanggal
$dari = tgl_valid($_GET['dari'] ?? '') ? $_GET['dari'] : '';
$sampai = tgl_valid($_GET['sampai'] ?? '') ? $_GET['sampai'] : '';
$rng = [$dari ?: '1900-01-01', $sampai ?: '2999-12-31'];

// pendapatan termasuk transaksi yang sudah dibayar (status Menunggu) 
$q1 = $pdo->prepare("SELECT COALESCE(SUM(sewa),0) AS sewa, COALESCE(SUM(denda),0) AS denda, COUNT(*) AS n FROM reservasi WHERE status IN ('Menunggu','Dikonfirmasi','Dipinjam','Selesai') AND tgl_mulai BETWEEN ? AND ?");
$q1->execute($rng);
$t = $q1->fetch();

$inv = $pdo->query('SELECT status, COUNT(*) AS n FROM barang GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);

// >>> grafik mengikuti rentang 
// >>> grafik: sama seperti di atas 
$q2 = $pdo->prepare("SELECT TO_CHAR(tgl_mulai,'YYYY-MM') AS bln, SUM(sewa) AS total FROM reservasi WHERE status IN ('Menunggu','Dikonfirmasi','Dipinjam','Selesai') AND tgl_mulai BETWEEN ? AND ? GROUP BY bln ORDER BY bln");
$q2->execute($rng);
$bln = $q2->fetchAll();
$mx = max(1, ...array_map(fn($x) => (float)$x['total'], $bln ?: [['total' => 1]]));

// tabel transaksi mengikuti rentang 
$q3 = $pdo->prepare('SELECT r.*, b.nama AS barang, u.nama AS pelanggan FROM reservasi r JOIN barang b ON b.id=r.barang_id JOIN users u ON u.id=r.user_id WHERE r.tgl_mulai BETWEEN ? AND ? ORDER BY r.id DESC');
$q3->execute($rng);
$trx = $q3->fetchAll();

// >>> CTE: unit paling sering disewa (dipakai fitur laporan)
$q4 = $pdo->prepare("WITH sewa_unit AS (
        SELECT b.nama AS unit, COUNT(*) AS n, SUM(r.sewa) AS total
        FROM reservasi r JOIN barang b ON b.id = r.barang_id
        WHERE r.status IN ('Menunggu','Dikonfirmasi','Dipinjam','Selesai')
          AND r.tgl_mulai BETWEEN ? AND ?
        GROUP BY b.nama
    )
    SELECT * FROM sewa_unit ORDER BY n DESC, total DESC");
$q4->execute($rng);
$laris = $q4->fetchAll();

// >>> GROUP BY + HAVING: pelanggan setia 3+ transaksi
$q5 = $pdo->prepare("SELECT u.nama, u.email, COUNT(*) AS n, COALESCE(SUM(r.sewa + r.denda),0) AS total
    FROM reservasi r JOIN users u ON u.id = r.user_id
    WHERE r.status IN ('Menunggu','Dikonfirmasi','Dipinjam','Selesai')
      AND r.tgl_mulai BETWEEN ? AND ?
    GROUP BY u.nama, u.email
    HAVING COUNT(*) >= 3
    ORDER BY n DESC, total DESC");
$q5->execute($rng);
$setia = $q5->fetchAll();

?>

<h1>Laporan manajerial</h1>

<?php /* >>> form rentang tanggal + tombol ekspor */ ?>
<?php /* >>> tombol laporan dibuat minimalis (kecil, outline)  */ ?>
<form method="get" class="lap-bar">
    <label>Dari <input type="date" name="dari" value="<?= e($dari) ?>"></label>
    <label>Sampai <input type="date" name="sampai" value="<?= e($sampai) ?>"></label>
    <button class="btn-min">Terapkan</button>
    <a class="btn-min" href="index.php">Reset</a>
    <a class="btn-min" href="ekspor.php?dari=<?= e($dari) ?>&amp;sampai=<?= e($sampai) ?>">Ekspor Excel</a>
</form>
<?php ?>

<?php /* label pendapatan  */ ?>
<div class="stat">
    <div class="card">Pendapatan sewa (sudah dibayar)<br><b><?= rp($t['sewa']) ?></b></div>
    <div class="card">Denda keterlambatan<br><b><?= rp($t['denda']) ?></b></div>
    <div class="card">Total transaksi<br><b><?= (int)$t['n'] ?></b></div>
    <div class="card">Inventaris<br><b><?= (int)($inv['Available'] ?? 0) ?></b> tersedia, <?= (int)($inv['Rented'] ?? 0) ?> disewa, <?= (int)($inv['Maintenance'] ?? 0) 
    ?> maintenance</div>
</div>
<div class="card" style="margin-bottom:2rem">
    <h3>Pendapatan per bulan</h3>
    <div class="bars">
        <?php foreach ($bln as $x): ?>
            <div style="height:<?= $x['total'] / $mx * 100 ?>%" title="<?= rp($x['total']) ?>"><span><?= e($x['bln']) ?></span></div>
        <?php endforeach; ?>
    </div>
    <p style="margin-top:1.5rem" class="mut">Tinggi batang proporsional terhadap bulan tertinggi.</p>
</div>

<?php /* >>> unit terlaris: CTE (WITH ... AS) */ ?>
<div class="card" style="margin-bottom:2rem">
    <h3>Unit terlaris</h3>
    <div class="wrap">
        <table class="tbl">
            <tr><th>Unit</th><th>Jumlah sewa</th><th>Total sewa</th></tr>
            <?php foreach ($laris as $x): ?>
                <tr><td><?= e($x['unit']) ?></td><td><?= (int)$x['n'] ?></td><td><?= rp($x['total']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$laris): ?><tr><td colspan="3">Belum ada data.</td></tr><?php endif; ?>
        </table>
    </div>
</div>

<?php /* >>> pelanggan setia: GROUP BY + HAVING */ ?>
<div class="card" style="margin-bottom:2rem">
    <h3>Pelanggan setia (3+ transaksi)</h3>
    <div class="wrap">
        <table class="tbl">
            <tr><th>Pelanggan</th><th>Email</th><th>Transaksi</th><th>Total nilai</th></tr>
            <?php foreach ($setia as $x): ?>
                <tr><td><?= e($x['nama']) ?></td><td><?= e($x['email']) ?></td><td><?= (int)$x['n'] ?></td><td><?= rp($x['total']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$setia): ?><tr><td colspan="4">Belum ada pelanggan dengan 3+ transaksi.</td></tr><?php endif; ?>
        </table>
    </div>
</div>


<?php /* kolom bukti pembayaran */ ?>
<h2>Transaksi rental</h2>
<div class="wrap">
    <table class="tbl">
        <tr><th>Tanggal</th><th>Pelanggan</th><th>Unit</th><th>Sewa</th><th>Denda</th><th>Status</th><th>Bukti</th></tr>

        <?php /* tautan bukti per transaksi */ ?>
        <?php foreach ($trx as $r): ?>
            <tr>
                <td><?= e($r['tgl_mulai']) ?></td>
                <td><?= e($r['pelanggan']) ?></td>
                <td><?= e($r['barang']) ?></td>
                <td><?= rp($r['sewa']) ?></td>
                <td><?= rp($r['denda']) ?></td>
                <td><?= badge($r['status']) ?></td>
                <td><?php if ($r['bukti']): ?><a href="../reservasi/bukti.php?id=<?= $r['id'] ?>" target="_blank" rel="noopener">Lihat</a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>