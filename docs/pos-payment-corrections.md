# Koreksi metode pembayaran POS

Di **Riwayat Transaksi Kasir**, buka detail transaksi selesai lalu pilih **Koreksi pembayaran** pada bagian **Pembayaran & Total**. Pilih metode yang benar pada pembayaran terkait, isi alasan, lalu simpan. Pembayaran campuran dapat dikoreksi dalam satu penyimpanan.

Sistem menghitung ulang penjualan tunai, kas seharusnya, dan selisih pada shift asal, termasuk shift yang sudah ditutup. Nominal pembayaran, total penjualan, kembalian, stok, kas aktual, waktu penutupan, dan status shift mengikuti catatan semula. Koreksi tidak membuat mutasi kas baru.

Riwayat koreksi di detail transaksi menampilkan metode sebelum dan sesudah, nominal, alasan, pengguna, waktu, serta perubahan kas seharusnya. Snapshot ringkasan shift sebelum dan sesudah juga disimpan dalam tabel `penjualan_payment_corrections`.

Hak akses mengikuti cabang POS yang dapat diakses pengguna. Transaksi batal/draft, transaksi tanpa shift asal, dan transaksi dengan retur draft/terposting tidak dapat dikoreksi melalui fitur ini. Pembayaran bernominal nol serta pembayaran pelunasan dari modul Keuangan tidak dapat diedit. Pelunasan tunai yang sudah dicatat sebagai mutasi kas tidak dihitung lagi sebagai penjualan tunai POS.

Perubahan pembayaran, perhitungan shift, dan log koreksi disimpan dalam satu transaksi database. Permintaan dengan metode asal yang sudah berubah ditolak agar formulir lama tidak menimpa koreksi pengguna lain.

## Penerapan di server

Setelah kode rilis dipasang, jalankan migrasi ini dari direktori aplikasi pada server, kemudian perbarui cache aplikasi sesuai proses deployment:

```bash
php artisan migrate --path=database/migrations/2027_01_01_000001_create_penjualan_payment_corrections_table.php --force
php artisan optimize
```

Migrasi membuat tabel riwayat koreksi. Data transaksi yang sudah ada tidak dikonversi atau dikoreksi otomatis. Sebelum migrasi dipasang, riwayat dan transaksi POS tetap dapat digunakan, sementara koreksi pembayaran belum diaktifkan.

## Pengujian

```bash
php artisan test --filter='PosPaymentCorrectionTest|CashierShiftTest|FinanceModuleTest|SalesReportTest|RevenueAnalysisTest'
node --test tests/js/pos-payment-correction.test.mjs
```

Pengujian PHP memakai database SQLite sementara sesuai `phpunit.xml` dan membutuhkan ekstensi PDO SQLite.
