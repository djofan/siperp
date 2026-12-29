# SIP Zakat

Ruang kerja internal `/admin/sipzakat`: data muzakki, penerimaan manual,
laporan Excel dan bukti cetak. Peran admin/operator/pembaca mengikuti Core.
Modul didaftarkan nonaktif; Superadmin dapat menguji dengan membuka URL langsung.

`api/` di folder ini hanya klien API. Semua persistensi, validasi, otorisasi,
audit dan impor berada di Laravel `api/app/Modules/Sipzakat`.

Lihat [PRD dan migrasi data](../../docs/prd-sipzakat.md). Backup, JSON impor,
konfigurasi dan data pribadi tidak boleh masuk repository publik.

## Format bukti setor

Cetak A4 mengikuti format Form Zakat Kosongan yang diberikan pengelola: kop
Kemenag/BAZNAS/LAZSIP, kontak dan izin operasional, garis oranye, identitas muzakki,
tabel setoran hijau, watermark, serta tanda tangan penerima dan penyetor.
NIK, NPWZ, NPWP, alamat dan telepon mengikuti data muzakki. Nomor, tanggal, jenis
dana, program dan nominal mengikuti penerimaan; terbilang tetap tersedia.
Dasar pengenaan dan kadar yang tersimpan pada penerimaan ditampilkan apa adanya.
Untuk setoran zakat selain fitrah tanpa dasar pengenaan, bukti menampilkan dasar
sebelum zakat sebesar 40 kali nominal setor jika kadar tercatat atau tersirat 2,5%.
Zakat fitrah dan dana nonzakat tidak diberi kadar 2,5% secara otomatis.
Penerimaan bukan zakat memakai judul Bukti Setor Dana. Status belum Lunas tetap
ditandai DRAF; tanda tangan privat hanya untuk Lunas dengan petugas yang sesuai.

`public/sipzakat/receipt/` hanya berisi potongan kop logo dan path watermark yang
diambil dari bagian tanpa tanda tangan pada PDF contoh. PDF asli dan gambar
tanda tangan tidak menjadi aset publik. Tidak ada perubahan data atau migration.
