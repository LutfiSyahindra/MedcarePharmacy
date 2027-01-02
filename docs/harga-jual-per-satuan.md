# Harga jual per satuan dan batch

Di **Stok → Stok Barang → Stok Per Batch**, klik ikon **Ubah harga jual** pada kolom Aksi. Pilih **Satuan Harga**, metode **Input manual** atau **Sesuai dengan margin**, lalu isi alasan dan simpan. Nilai yang diisi adalah harga akhir satu satuan, termasuk biaya lain.

Contoh: satuan stok Pieces, konversi 1 Box = 100 Pieces, harga Pieces Rp500, dan harga Box Rp9.660. Di kasir pilih Pieces untuk eceran atau Box untuk kemasan. Dua Pieces berharga Rp1.000; dua Box berharga Rp19.320 dan mengurangi stok 200 Pieces. Memasukkan 100 Pieces tetap memakai harga eceran; harga kemasan berlaku ketika memilih Box dengan jumlah box utuh.

Saat harga satuan stok diubah melalui formulir ini, harga kemasan yang ada dipertahankan. Harga kemasan dapat diubah sendiri tanpa mengganti harga eceran. Harga diatur per batch; pengaturan batch lain dan penerimaan baru perlu diperiksa tersendiri. Batch yang belum diatur tetap memakai harga satuan stok dikali konversi.

Harga kemasan merupakan harga akhir tersendiri, sehingga diskon penerimaan tidak diterapkan lagi. Biaya beli, stok, transaksi yang telah selesai, dan nilai faktur tetap mengikuti catatannya. Perubahan dicatat pada Riwayat Harga Jual dengan nama satuan di alasan. Harga kemasan tetap dibawa jika koreksi konversi memindahkan stok ke lapisan biaya baru.

Tampilan tabel dan ringkasan memakai susunan semula. Harga jual dan kolom **Nilai Jual** menampilkan baris teks singkat untuk setiap satuan: satuan stok berwarna hijau dan kemasan berwarna biru, dengan label serta angka tebal. Contoh stok 100 Pieces: nilai eceran Rp50.000, sedangkan nilai per Box Rp9.660. Kedua nilai ini tidak dijumlahkan. Nilai kemasan dihitung dari jumlah setara stok (qty stok / konversi), sehingga 150 Pieces setara 1,5 Box bernilai Rp14.490 untuk perbandingan nilai stok; aturan penjualan Box utuh di kasir tetap berlaku. Keterangan jumlah setara dan cakupan ringkasan tersedia saat mengarahkan kursor ke angkanya. Ringkasan kemasan hanya mencakup barang yang memiliki satuan tersebut, mengikuti cabang serta filter yang aktif, dan mencakup seluruh halaman tabel.

## Penerapan

Jalankan migrasi sebelum menggunakan fitur:

```bash
php artisan migrate --path=database/migrations/2027_01_02_000001_add_unit_selling_prices_to_stock_batches.php --force
```

Migrasi menambahkan kolom JSON nullable `stok_batches.harga_jual_satuan`, berisi harga akhir kemasan menurut ID satuan. `stok_batches.harga_jual` tetap menyimpan harga satuan stok. POS mengambil harga dari server sesuai satuan dan alokasi FEFO, kemudian menyimpan harga transaksi serta pilihan harga batch secara terpisah dalam snapshot alokasi. Perubahan harga tidak menambah mutasi stok.

## Pengujian

```bash
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit --filter 'BatchUnitSellingPriceTest|PenjualanPosUnitConversionTest|StockDataTableTest|KonversiSatuanTransactionSyncTest'
node --test tests/js/stock-unit-prices.test.mjs tests/js/pos-cart-prices.test.mjs
```

Pemeriksaan regresi terpisah pada `PenjualanPosHistoryTest` menemukan tujuh kegagalan lama: lima pengujian belum menyiapkan jam operasional yang diwajibkan POS, dan dua pengujian belum mengisi koordinat profil apotek. Kegagalan yang sama juga terjadi saat menjalankan kode dari commit sebelum perubahan fitur ini; perbandingannya tercatat di `output/unit-price-history-baseline.log`.
