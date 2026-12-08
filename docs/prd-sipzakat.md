# SIP Zakat — modul internal ERP

SIP Zakat menggantikan penggunaan aplikasi lama sipzakat.id untuk pengelolaan
internal. Lingkup yang disepakati: data muzakki, penerimaan, laporan dan cetak
bukti. Portal muzakki, registrasi publik, pengiriman WhatsApp otomatis,
kalkulator publik dan pembayaran online tidak termasuk lingkup ini.

Frontend `/admin/sipzakat` berada di `modules/sipzakat`, backend Laravel di
`api/app/Modules/Sipzakat`, API privat `/api/v1/sipzakat`. Modul didaftarkan
nonaktif; aktivasi dan pemberian akun lewat Core setelah impor direview.
Superadmin dapat preview lokal. Admin dan operator mencatat serta mengoreksi;
pembaca hanya melihat laporan dan mencetak. Master hanya ditambah oleh admin.

## Perilaku

- Daftar/pencarian muzakki, profil perorangan/lembaga, kontak, identitas, alamat,
  pekerjaan, nomor zakat/pajak dan tanggal pengingat haul yang sudah tercatat.
- Penerimaan memakai muzakki, jenis dana, program, tanggal, rupiah bulat,
  keterangan dan status Lunas/Menunggu/Dibatalkan/Tidak valid.
- Ringkasan dan laporan mengikuti filter tanggal, jenis dana, status dan pencarian.
  Hanya Lunas dihitung sebagai dana diterima; ini bukan saldo kas/bank.
- Laporan Excel berkolom, header berwarna, filter dan baris berselang. Maksimal
  20.000 baris per unduhan; gunakan rentang tanggal untuk laporan lebih besar.
- Bukti cetak privat menyertakan tanggal, muzakki, jenis dana, program, NPWZ,
  alamat, nominal dan catatan. Status selain Lunas diberi penanda draf. Tidak ada
  URL cetak publik atau bukti pembayaran bank yang dibuat otomatis.
- Koreksi memerlukan versi terbaru dan alasan. Audit sebelum/sesudah terenkripsi;
  tidak ada penghapusan transaksi. Request UUID mencegah duplikasi saat retry.
- Data dan penerimaan dipisah dari LAZSIP/Keuangan/Core. Impor tidak menambah
  transaksi gateway atau menghitung ulang saldo lama sebagai saldo kas baru.

## Data lama

Gunakan backup asli hanya sebagai masukan privat. Jangan menjalankan kode,
SQL, cron, konfigurasi `.env`, kunci, sesi atau token aplikasi lama.

1. `python tools/sipzakat/prepare_import.py <backup.tar.gz> <file-privat.json>`
   membaca SQL sebagai literal data, tanpa mengeksekusinya dan tanpa mengekstrak
   seluruh backup. Dapat menerima dump `sipzakat_laz.sql` secara langsung.
2. `php artisan sipzakat:import <file-privat.json>` hanya memvalidasi dan memberi
   jumlah/checksum; tidak menulis database.
3. Setelah jumlah, relasi, total nominal dan checksum diperiksa, gunakan
   `php artisan sipzakat:import <file-privat.json> --apply --sha256=<checksum>`
   pada target yang telah dipasang migration SIP Zakat. Backup target dahulu.

Importer hanya menulis tabel berawalan `sipzakat_`. Muzakki dan penerimaan diberi
ID sumber terpisah. Kode penerimaan lama yang rangkap dipertahankan, bukan
diganti atau digabung. ID dipakai untuk membedakan bukti. Pengulangan input sama
dilewati; sumber berbeda pada ID sama membatalkan seluruh transaksi impor.
Koreksi ERP tidak ditimpa impor ulang. Baris asli tabel bisnis/referensi tersimpan
terenkripsi untuk mempertahankan kolom lama yang belum ditampilkan di formulir.
Akun/password/hak akses aplikasi lama tidak dibuat menjadi akun ERP.

Lampiran penerimaan lama yang tidak kosong menghentikan impor sampai pemetaan
file privat direview. Backup yang diperiksa tidak memiliki lampiran penerimaan.
Logo, foto profil, file website dan konfigurasi lama tetap ada di backup asli;
tidak diekspos sebagai direktori publik ERP atau disalin ke repo publik.

Migration menambah tabel baru dan registri modul; tidak mengubah data modul lain.
`down()` hanya menonaktifkan SIP Zakat dan mempertahankan catatan keuangan.
Rollback kode tidak membatalkan impor atau memulihkan database.

## Verifikasi

Tes backend memakai SQLite dalam memori melalui `api/phpunit.xml`. Fixture publik
hanya data sintetis. Uji backup asli opsional melalui `SIPZAKAT_IMPORT_FIXTURE`
berisi path JSON privat; tidak mencetak identitas/nomor kontak/isi dump.
Perubahan lokal tidak berarti kode, migration atau impor telah diterapkan di VPS.

## Bukti setor, petugas, dan kalkulator (8 Desember 2026)

- Bukti cetak A4 mengikuti format Form Zakat Kosongan: kop logo, kontak dan izin
  operasional, garis oranye, identitas muzakki (termasuk NIK dan telepon), tabel
  hijau, watermark dan tanda tangan penerima/penyetor. NPWP mengikuti muzakki;
  nomor, tanggal, program, nominal, terbilang dan catatan mengikuti penerimaan.
  Dasar pengenaan/kadar yang belum tersimpan tetap kosong, tanpa menghitung balik
  nominal atau mengasumsikan 2,5%. Bukti selain Lunas tetap ditandai draf.
- Petugas penerima aktif hanya Muhamad Irfandi. Nama diisikan untuk penerimaan baru;
  data lama tetap memerlukan pemilihan petugas secara eksplisit. Nama disimpan pada payload terenkripsi dan mengikuti koreksi berversi/audit.
  Catatan lama tetap null; tidak diisi berdasarkan akun yang sedang login.
  Pilihan ini tidak membuat akun login baru. Tidak memerlukan migration.
- Menu Kalkulator zakat memakai POST privat `/api/v1/sipzakat/calculations`.
  Semua peran yang boleh membaca SIP Zakat dapat menghitung; kalkulator tidak
  menyimpan isian harta dan tidak membuat transaksi.
- Mal: max(harta dikurangi utang jatuh tempo, 0); nisab 85 gram emas dan haul.
  Penghasilan: total utama dan tambahan, nisab 85 gram emas per tahun atau
  seperduabelasnya untuk bulanan. Kadar 2,5%; hasil pecahan rupiah dibulatkan
  ke atas. Ambang bulanan dibandingkan sebelum pembulatan agar tidak meloloskan
  penghasilan di bawah nisab. Harga emas diisi pengguna, bukan kutipan otomatis.
- Fitrah uang: jumlah jiwa dikali nilai per jiwa yang dimasukkan pengguna sesuai
  acuan wilayah/tahun. Tidak mengunci angka fitrah tertentu.
- Pengguna dengan hak tulis dapat meneruskan nominal ke formulir penerimaan
  berstatus Menunggu. Pengguna tetap memilih muzakki, memeriksa petugas dan
  pembayaran, lalu menyimpan; hasil hitung tidak otomatis menandai Lunas.

Acuan perhitungan: [BAZNAS](https://baznas.go.id/kalkulatorzakat) dan
[Bimas Islam Kemenag](https://simbi.kemenag.go.id/tools/kalkulator-zakat).
Desain dokumen tidak menjamin kelengkapan bukti untuk pengurang penghasilan bruto.

## Template stempel dan tanda tangan privat

- Gambar asli yang diberikan pengelola dipertahankan tanpa perubahan, disimpan
  di disk Laravel `local`: `sipzakat/templates/irfandi-signature.png`, yaitu
  `api/storage/app/private/sipzakat/templates/irfandi-signature.png`.
- Gambar tidak disimpan di `public/` atau Git. Pemasangan VPS memerlukan transfer
  file privat terpisah dari deploy kode, pada storage persisten yang ditautkan rilis.
  Gunakan direktori milik siperp/grup www-data 2750 dan file 0640 agar PHP dapat
  membacanya tanpa akses publik. Jangan mengganti izin modul lain.
- `GET /api/v1/sipzakat/incomes/{id}/signature` memakai autentikasi dan izin baca
  SIP Zakat yang sama seperti bukti. Hanya Lunas dengan petugas Muhamad Irfandi
  dan file tersedia yang mengembalikan PNG privat/no-store/nosniff. Draf, catatan
  tanpa petugas, petugas lain, dan file yang hilang menghasilkan 404.
- Income mengirim `signatureAvailable` read-only. Halaman cetak memakai gambar
  autentikasi tanpa cache optimizer Next.js. Gambar diletakkan di atas nama petugas;
  kegagalan muat menampilkan keterangan tanpa gambar rusak.
- Nama petugas lama tetap dipertahankan, tidak diganti massal. Nama yang dinonaktifkan
  tidak dapat dipilih untuk penerimaan baru; koreksi bidang lain tidak menimpanya.
