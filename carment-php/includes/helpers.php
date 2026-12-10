<?php
// pengaturan lokal opsional (SMTP/email/WhatsApp) tanpa mengubah file inti 
if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}
const DENDA_PERSEN = 0.5; // denda/hari = 50% harga sewa (konfirmasi ke Owner) tidak dipakai lagi; sumber rumus ada di fn_hitung_denda (default p_persen)
function e($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
function rp($n)
{
    return 'Rp' . number_format((float)$n, 0, ',', '.');
}
function redirect($p)
{
    header('Location: ' . BASE_URL . $p);
    exit;
}
function flash($m = null)
{
    if ($m !== null) {
        $_SESSION['flash'] = $m;
        return;
    }
    $f = $_SESSION['flash'] ?? '';
    unset($_SESSION['flash']);
    return $f;
}
function badge($s)
{
    return '<span class="badge ' . e($s) . '">' . e($s) . '</span>';
}
function hari($a, $b)
{
    return (int)round((strtotime($b) - strtotime($a)) / 86400);
}
function tgl_valid($d)
{
    return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
}

// seluruh blok di bawah ini kode baru 
const TOKO_ALAMAT = 'Jl. Kyai Parseh Jaya 49-56, Bumiayu, kec. Kedungkandang, Kota Malang, Jawa Timur 65135'; // GANTI dengan alamat asli toko
const TOKO_LAT = -8.01424023945318;
const TOKO_LNG = 112.63522689975508; // GANTI koordinat toko (klik kanan di Google Maps)
const REK_BANK = 'BCA';
const REK_NO = '1234567890';
const REK_AN = 'CARMENT Rental'; // GANTI rekening toko
const BATAS_BAYAR_MENIT = 10;
defined('MODE_DEMO_EMAIL') || define('MODE_DEMO_EMAIL', true); // R7 #4: true = kode verifikasi pemulihan tampil di layar (tanpa email). Produksi: false + isi SMTP_* di includes/config.local.php
function info_rekening()
{
    return '<div class="info">Pembayaran via transfer ke <b>' . e(REK_BANK) . ' ' . e(REK_NO) . '</b> a.n. <b>' . e(REK_AN) . '</b>. Pelunasan (sewa + deposit) harus masuk dalam <b>' . 
    BATAS_BAYAR_MENIT . ' menit</b> setelah reservasi diajukan; lewat dari itu reservasi dibatalkan otomatis.</div>';
}
function daftar_kategori()
{
    global $pdo;
    return $pdo->query('SELECT nama FROM kategori ORDER BY nama')->fetchAll(PDO::FETCH_COLUMN);
}
function sedang_disewa($id)
{
    global $pdo;
    $s = $pdo->prepare("SELECT 1 FROM reservasi WHERE barang_id=? AND (status='Dipinjam' OR (status='Dikonfirmasi' AND CURRENT_DATE BETWEEN tgl_mulai AND tgl_selesai)) LIMIT 1");
    $s->execute([$id]);
    return (bool)$s->fetchColumn();
}
// foto produk disimpan di Cloudinary; kolom foto_nama berisi public_id, mis. carment/1a2b3c
defined('CLOUD_NAME') || define('CLOUD_NAME', getenv('CLOUD_NAME') ?: '');
defined('CLOUD_KEY') || define('CLOUD_KEY', getenv('CLOUD_KEY') ?: '');
defined('CLOUD_SECRET') || define('CLOUD_SECRET', getenv('CLOUD_SECRET') ?: '');

function foto_url_cloud($n, $lebar)
{ // f_auto = format teringan, q_auto = kompres otomatis, c_limit = tidak diperbesar
    return $n ? 'https://res.cloudinary.com/' . CLOUD_NAME . "/image/upload/f_auto,q_auto,c_limit,w_$lebar/" . $n : '';
}
function foto_thumb($n)
{
    return foto_url_cloud($n, 320);
}
function foto_asli($n)
{
    return foto_url_cloud($n, 1200);
}
function cloud_kirim($aksi, $params, $file = null)
{ // $aksi: upload | destroy. Return array respons, atau null jika gagal
    $params['timestamp'] = time();
    ksort($params);
    $teks = [];
    foreach ($params as $k => $v) {
        $teks[] = "$k=$v";
    }
    $params['signature'] = sha1(implode('&', $teks) . CLOUD_SECRET);
    $params['api_key'] = CLOUD_KEY;
    if ($file) {
        $params['file'] = new CURLFile($file);
    }
    $c = curl_init('https://api.cloudinary.com/v1_1/' . CLOUD_NAME . "/image/$aksi");
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $params, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
    $res = curl_exec($c);
    $kode = curl_getinfo($c, CURLINFO_HTTP_CODE);
    return $res !== false && $kode === 200 ? json_decode($res, true) : null;
}
function simpan_foto($f)
{ // return [public_id|null, pesan_error|null]
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    $info = $f['error'] === UPLOAD_ERR_OK ? @getimagesize($f['tmp_name']) : false;
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $f['size'] > 3 * 1024 * 1024) {
        return [null, 'Foto harus jpg/png/webp, maks 3 MB.'];
    }
    $r = cloud_kirim('upload', ['public_id' => 'carment/' . bin2hex(random_bytes(8))], $f['tmp_name']);
    if (empty($r['public_id'])) {
        return [null, 'Gagal mengunggah foto (cek konfigurasi Cloudinary / koneksi).'];
    }
    return [$r['public_id'], null];
}
function hapus_foto($n)
{
    if (preg_match('#^carment/[a-f0-9]+$#', (string)$n)) {
        cloud_kirim('destroy', ['public_id' => $n]);
    }
}

// profil toko + jam operasional
const TOKO_NAMA = 'CARMENT';
const TOKO_DESKRIPSI = 'CARMENT (Camera Rent and Equipment) menyewakan kamera, lensa, dan aksesori fotografi untuk kebutuhan foto, video, dan produksi konten. Pilih unit, atur tanggal, dan ambil di toko kami.'; // GANTI sesuai profil toko
const TOKO_JAM = [1 => ['09:00', '20:00'], 2 => ['09:00', '20:00'], 3 => ['09:00', '20:00'], 4 => ['09:00', '20:00'], 5 => ['09:00', '20:00'], 6 => ['09:00', '20:00'], 7 => ['10:00', '16:00']]; // 1=Senin ... 7=Minggu; null = tutup. GANTI sesuai jam asli
const NAMA_HARI = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
function toko_status()

{ // [bool buka, teks status] berdasarkan jam server (Asia/Jakarta)
// jam diambil dari database 
    $j = jam_toko()[(int)date('N')];
    $now = date('H:i');
    if ($j && $now >= $j[0] && $now < $j[1]) {
        return [true, 'Buka sekarang, tutup pukul ' . str_replace(':', '.', $j[1])];
    }
    return [false, 'Tutup sekarang' . ($j && $now < $j[0] ? ', buka pukul ' . str_replace(':', '.', $j[0]) : '')];
}

// nama bulan + jadwal buka toko dari database
const NAMA_BULAN = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
function jam_toko()
{ // [1..7 => ['HH:MM','HH:MM'] | null(libur)]; diatur staff di toko/jam.php, fallback ke TOKO_JAM jika tabel belum ada
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    global $pdo;
    try {
        $rows = $pdo->query('SELECT hari, buka, tutup FROM jam_toko ORDER BY hari')->fetchAll();
    } catch (PDOException $e) {
        $rows = [];
    }
    if (count($rows) !== 7) {
        return $cache = TOKO_JAM;
    }
    $cache = [];
    foreach ($rows as $r) {
        $cache[(int)$r['hari']] = $r['buka'] ? [substr($r['buka'], 0, 5), substr($r['tutup'], 0, 5)] : null;
    }
    return $cache;
}

// batas waktu pelanggan memperbaiki pembayaran yang ditolak staff
const BATAS_PERBAIKAN_JAM = 24; // selama itu tanggal tetap terkunci (abu-abu); lewat batas -> otomatis jadi "Menunggu Refund"

// WhatsApp staff, pengaturan email/SMTP, aturan kode verifikasi, helper
defined('WA_STAFF') || define('WA_STAFF', '6285179738659');          // GANTI: nomor WhatsApp staff, format internasional tanpa tanda +
defined('SMTP_HOST') || define('SMTP_HOST', '');                      // kosong = pakai mail() bawaan PHP; isi mis. smtp.gmail.com untuk SMTP
defined('SMTP_PORT') || define('SMTP_PORT', 587);
defined('SMTP_USER') || define('SMTP_USER', '');
defined('SMTP_PASS') || define('SMTP_PASS', '');                      // untuk Gmail: sandi aplikasi (App Password)
defined('SMTP_SECURE') || define('SMTP_SECURE', 'tls');               // 'tls' (STARTTLS, port 587), 'ssl' (port 465), atau '' tanpa enkripsi
defined('EMAIL_DARI') || define('EMAIL_DARI', 'no-reply@carment.local');
const KODE_BERLAKU_MENIT = 10;
const KODE_JEDA_DETIK = 60;
const KODE_MAKS_SALAH = 5;
function wa_link($pesan)
{
    return 'https://wa.me/' . preg_replace('/\D/', '', WA_STAFF) . '?text=' . rawurlencode($pesan);
}
function panjang($s)
{
    return (int)preg_match_all('/./us', (string)$s);
} // jumlah karakter (aman untuk UTF-8 tanpa ekstensi mbstring)