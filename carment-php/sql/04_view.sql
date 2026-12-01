-- =============================================================================
-- CARMENT - View (PostgreSQL / Supabase)
--
-- Jalankan SETELAH 01_schema.sql (dan 02, 03). Hanya MENAMBAH satu objek baru:
-- tidak mengubah tabel, data, atau kode PHP yang sudah berjalan. Aman diulang.
-- Urutan pemasangan: 01_schema -> 02_data_awal -> 03_data_demo -> 04_view
-- (01_schema.sql memakai DROP ... CASCADE sehingga view ikut terhapus; jalankan 04 lagi.)
-- Untuk membatalkan: jalankan 05_hapus_view.sql
-- =============================================================================

BEGIN;

-- VIEW: reservasi aktif untuk staf (dasar kueri Q5).
-- Memuat SEMUA kolom tabel reservasi + nama unit, nama pelanggan, dan sisa waktu bayar,
-- sehingga bisa menggantikan query di reservasi/list.php.
CREATE OR REPLACE VIEW v_reservasi_aktif
WITH (security_invoker = true) AS
SELECT r.id, r.user_id, r.barang_id,
       b.nama AS barang, u.nama AS pelanggan,
       r.tgl_mulai, r.tgl_selesai, r.sewa, r.deposit, r.denda, r.status, r.batas_bayar,
       r.bukti, r.bukti_lama, r.catatan_customer, r.alasan_tolak,
       r.refund_bank, r.refund_rekening, r.refund_nama, r.bukti_refund, r.created_at,
       EXTRACT(EPOCH FROM (r.batas_bayar - NOW()))::int AS sisa
FROM reservasi r
JOIN barang b ON b.id = r.barang_id
JOIN users  u ON u.id = r.user_id
WHERE r.status IN ('Menunggu', 'Perlu Perbaikan', 'Menunggu Refund', 'Dikonfirmasi', 'Dipinjam');

-- Supabase: cegah view terbuka lewat Data API (anon / authenticated).
-- Aplikasi PHP tersambung langsung lewat PDO, jadi tidak terpengaruh.
-- (Pastikan DB_USER aplikasi bukan anon/authenticated.)
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon') THEN
        EXECUTE 'REVOKE ALL ON v_reservasi_aktif FROM anon';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
        EXECUTE 'REVOKE ALL ON v_reservasi_aktif FROM authenticated';
    END IF;
END $$;

COMMIT;