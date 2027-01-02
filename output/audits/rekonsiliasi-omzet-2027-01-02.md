# Rekonsiliasi omzet 2 Januari 2027

Cabang: Apotek Medcare Pharmacy Sidokumpul (APMP).
Waktu pemeriksaan UTC: 2027-01-02 16:21:34.
Sumber: pembacaan database dalam transaksi READ ONLY; tidak mengubah transaksi atau saldo.

## Temuan

Tidak ditemukan kesalahan penjumlahan pada data tersimpan untuk 27 transaksi selesai dan 55 baris item. Kekurangan berasal dari perbedaan antara kas yang diharapkan berdasarkan catatan transaksi dan angka kas aktual yang diinput saat tutup shift. Penyebab penerimaan fisik berbeda dari catatan belum dapat dipastikan tanpa bukti pembayaran dan kembalian sebenarnya.

| Komponen | Nominal |
|---|---:|
| Omzet selesai | Rp540.502,32 |
| Pembayaran tercatat sebelum kembalian | Rp961.217,38 |
| Kembalian tercatat | Rp420.715,06 |
| Penerimaan neto | Rp540.502,32 |
| Sisa tagihan | Rp0,00 |

## Rekap tutup shift

| Shift | Transaksi | Modal awal | Penjualan tercatat | Kas seharusnya | Kas aktual diinput | Selisih |
|---|---:|---:|---:|---:|---:|---:|
| KS-20270102-001-0001 | 5 | Rp500.000,00 | Rp53.687,69 | Rp553.687,69 | Rp553.500,00 | -Rp187,69 |
| KS-20270102-001-0003 | 22 | Rp500.000,00 | Rp486.814,63 | Rp986.814,63 | Rp982.815,00 | -Rp3.999,63 |

Gabungan selisih yang tercatat pada kedua rekap: **-Rp4.187,32**. Angka kas aktual adalah input pengguna, bukan hasil penghitungan uang fisik yang diverifikasi audit ini.

## Pemeriksaan integritas

- Jumlah detail sesuai subtotal header, diskon, pajak, dan grand total setiap transaksi.
- Jumlah pembayaran sesuai total bayar; pembayaran dikurangi kembalian ditambah sisa tagihan sama dengan grand total.
- Kuantitas satuan jual dan alokasi batch konsisten; total alokasi batch sesuai subtotal item.
- Penjualan tunai, modal awal, kas masuk/keluar, kas seharusnya, dan selisih kedua shift cocok saat dihitung ulang.
- Tidak ada mutasi kas pada kedua shift dan tidak ada retur penjualan tanggal ini.
- Jumlah ketidaksesuaian yang ditemukan: 0.

## Hal yang perlu dicocokkan dengan kejadian sebenarnya

Pengguna mengonfirmasi bahwa PJ-20270102-APMP-0026 dibayar melalui transfer, tetapi diinput sebagai tunai. Nilai pembayaran yang tersimpan adalah Rp121.696,18, tanpa kembalian. Pembacaan ulang database mengonfirmasi bahwa metode masih tunai. Audit ini tidak mengubah metode pembayaran atau angka tutup shift.

Dengan mengelompokkan pembayaran tersebut sebagai transfer, berdasarkan nominal yang tersimpan:

| Komponen | Nominal |
|---|---:|
| Omzet seluruh hari | Rp540.502,32 |
| Penjualan tunai seluruh hari | Rp418.806,14 |
| Penjualan transfer seluruh hari | Rp121.696,18 |
| Penjualan tunai shift 0003 | Rp365.118,45 |
| Modal awal shift 0003 | Rp500.000,00 |
| Kas fisik seharusnya shift 0003 | Rp865.118,45 |

Pengguna sebelumnya menyatakan transfer sudah ikut dihitung. Jika angka kas aktual Rp982.815 pada tutup shift 0003 sudah mencakup transfer Rp121.696,18, komponen uang fisiknya adalah Rp861.118,82. Dibanding kas fisik seharusnya Rp865.118,45, kekurangan tetap Rp3.999,63. Dengan demikian, memperbaiki klasifikasi metode pembayaran saja tidak menghilangkan kekurangan tersebut.

Jika Rp982.815 ternyata hanya uang fisik, setelah mengeluarkan transfer dari target kas hasilnya justru lebih Rp117.696,55. Karena itu, pembagian uang fisik dan transfer harus dipastikan sebelum mengubah angka kas aktual. Nominal transfer yang benar-benar masuk bank juga perlu dicocokkan dengan Rp121.696,18 yang tercatat; bukti bank belum diperiksa.

Empat pembayaran pada database tercatat sebagai tunai persis sebesar total dengan pecahan rupiah dan tanpa kembalian. PJ-20270102-APMP-0026 telah dikonfirmasi pengguna sebagai transfer. Tiga pembayaran lainnya belum dikonfirmasi; nominal pecahan saja bukan bukti transaksi salah. Rincian:

| Nomor transaksi | Waktu tersimpan | Pembayaran tercatat |
|---|---|---:|
| PJ-20270102-APMP-0010 | 2027-01-02 17:00:00 | Rp7.856,40 |
| PJ-20270102-APMP-0015 | 2027-01-02 18:35:00 | Rp6.793,20 |
| PJ-20270102-APMP-0021 | 2027-01-02 19:57:00 | Rp1.871,60 |
| PJ-20270102-APMP-0026 | 2027-01-02 20:39:00 | Rp121.696,18 |

Pembulatan rupiah pada tampilan omzet mengubah Rp540.502,32 menjadi Rp540.502 (beda Rp0,32). Ini tidak menjelaskan kekurangan sekitar Rp4.000. Pembulatan penerimaan atau kembalian di lapangan perlu ditelusuri terpisah, karena nilai aktual per transaksi tidak dicatat terpisah dari pembayaran sistem.

Rincian seluruh transaksi tersedia pada file CSV dengan nama yang sama.
