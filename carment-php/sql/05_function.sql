CREATE OR REPLACE FUNCTION fn_hitung_denda(p_reservasi_id INT, p_persen NUMERIC DEFAULT 0.5)
RETURNS INT
LANGUAGE sql STABLE AS $$
    SELECT COALESCE(
        (SELECT ROUND(GREATEST(0, CURRENT_DATE - r.tgl_selesai) * b.harga * p_persen)::int
         FROM reservasi r JOIN barang b ON b.id = r.barang_id
         WHERE r.id = p_reservasi_id), 0);
$$;

-- Supabase membuka function di schema public ke API publik secara default.
REVOKE EXECUTE ON FUNCTION fn_hitung_denda(INT, NUMERIC) FROM PUBLIC, anon, authenticated;
