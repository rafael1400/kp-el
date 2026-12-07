USE db_penjualan;

ALTER TABLE produk
    ADD COLUMN aktif TINYINT(1) NOT NULL DEFAULT 1 AFTER stok;
