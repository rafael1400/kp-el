USE db_penjualan;

ALTER TABLE penjualan
    ADD COLUMN status_pembayaran ENUM(
        'belum_dibayar',
        'lunas',
        'gagal',
        'kedaluwarsa'
    ) NOT NULL DEFAULT 'belum_dibayar' AFTER status;
