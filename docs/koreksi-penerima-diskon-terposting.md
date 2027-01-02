# Koreksi penerima diskon barang terposting

Buka **Stok → Stok Barang → Atur Diskon Barang Terposting**. Pilih cabang, target **Per Barang**, **Per Golongan**, **Per Main Golongan**, atau **Per Sub Golongan**, lalu cari satu atau beberapa referensi. Pilih penerima diskon **Pasien** atau **Apotek**.

Klik **Pratinjau Perubahan** untuk melihat seluruh batch yang akan diproses, penerima diskon sebelum/sesudah, HPP, dan harga jual per satuan. Isi alasan, kemudian klik **Simpan Perubahan Diskon**. Target hanya mencakup batch yang masih memiliki stok dan memiliki sumber penerimaan terposting pada cabang yang dapat diakses pengguna. Kelompok dipakai sebagai filter operasi ini; pilihan tersebut tidak membuat aturan untuk penerimaan berikutnya.

HPP pasien dihitung dari harga beli setelah diskon, sedangkan HPP apotek memakai harga sebelum diskon. PPN dan biaya lain tetap memakai catatan batch. Harga yang masih sesuai faktor margin batch dihitung ulang memakai faktor tersebut. Harga manual dan harga kemasan yang telah ditetapkan tetap dipertahankan. Contohnya, harga eceran Lancets Rp500 dan harga Box Rp9.660 tetap sesuai pengaturan manualnya, sementara HPP dan keterangan penerima diskonnya mengikuti koreksi.

Perubahan disimpan sebagai pilihan aktif pada batch. Dokumen penerimaan asli, nilai faktur, pembayaran, jumlah stok, serta snapshot transaksi penjualan terdahulu tidak ditulis ulang. Koreksi tidak membuat mutasi qty. Pratinjau yang sudah kedaluwarsa karena perubahan stok/harga akan ditolak dan harus dimuat ulang.

Alasan serta harga sebelum/sesudah terlihat pada **Riwayat Harga Jual**. Snapshot lengkap penerima diskon, HPP, harga manual/kemasan, qty, lingkup, dan pengguna tersimpan dalam `stock_discount_adjustments` dengan nomor operasi bersama. Seluruh batch dalam satu penyimpanan diproses secara atomik. Koreksi penerima diskon tetap dipertahankan bila konversi penerimaan kemudian diubah; penerimaan baru tetap memakai pilihan diskonnya sendiri.

## Penerapan

```bash
php artisan migrate --path=database/migrations/2027_01_02_000002_add_posted_stock_discount_adjustments.php --force
```

Migrasi menambahkan `stok_batches.diskon_untuk` nullable dan tabel audit. Data lama tetap memakai penerima diskon dari penerimaan terposting sampai ada koreksi yang disimpan melalui fitur ini.

## Pengujian

```bash
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit --filter 'PostedStockDiscountRecipientTest|PenerimaanDiscountRecipientTest|KonversiSatuanTransactionSyncTest|BatchUnitSellingPriceTest|StockDataTableTest'
node --test tests/js/stock-unit-prices.test.mjs
```
