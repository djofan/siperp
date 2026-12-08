# Verifikasi SIP Zakat lokal — 7 Desember 2026

Lingkup: modul internal sesuai permintaan; tidak melakukan deploy atau impor VPS.

- Sumber diperiksa dari backup cPanel lokal, tanpa menjalankan PHP/SQL lama.
- SQL aplikasi disaring menjadi data literal privat. Sesi, password, token,
  kredensial, kunci hosting dan konfigurasi aplikasi lama tidak diimpor.
- 179 muzakki dan 192 penerimaan dipertahankan sebagai catatan terpisah. Kode
  bukti lama yang rangkap tidak diubah. Tidak ada lampiran penerimaan dalam sumber.
- Seluruh 8.669 baris bisnis/referensi sumber disalin ke penyimpanan asal
  terenkripsi pada tabel SIP Zakat; salinan backup asli tetap utuh.
- Impor lokal hanya pada `sipmodular_laravel_dev` di localhost. Jumlah muzakki,
  penerimaan dan total nominal cocok dengan sumber. Modul lokal masih nonaktif;
  preview langsung tersedia untuk Superadmin. Tidak membuat akun lama sebagai
  akun Core baru dan tidak mengubah tabel transaksi modul lain.
- 7 tes backend khusus SIP Zakat, 67 assertions: lolos pada SQLite dalam memori,
  termasuk fixture backup asli privat. Mencakup akses, privasi, versi koreksi,
  audit, idempotensi, filter, paginasi dan kecocokan nominal impor.
- 4 tes parser Python: lolos. Literal kutip/escape dan teks SQL tetap sebagai
  data; ekspresi SQL ditolak; data autentikasi tidak diekspor.
- TypeScript dan lint berkas frontend modul baru: lolos.
- Build Next.js produksi berhasil; pengujian build di sandbox sempat terhalang
  Google Fonts/izin `.next`, lalu berhasil dengan izin eksekusi yang sesuai.
- Tes akun Core dan isolasi runtime yang dijalankan: lolos. Smoke migration
  lintas modul membutuhkan GD pada PHP lokal; GD diaktifkan hanya pada proses tes,
  lalu 4 tes smoke tersebut lolos (572 assertions).
- Pemeriksaan arsitektur statis frontend: 5 dari 6 lolos. Pemeriksaan backend
  menemukan ketergantungan Payment `CheckoutService` ke LAZSIP yang sudah ada,
  di luar perubahan SIP Zakat. Tidak mengubah implementasi tersebut dalam tugas ini.
- Kontrak OpenAPI diekspor melalui generator dan diperiksa konsistensinya.
- Preview lokal di `http://127.0.0.1:3010/admin/sipzakat`; backend hanya di
  `127.0.0.1:8000`. Port 3000 milik proses sebelumnya tidak diganti. Tambahan
  origin preview 3010 hanya di environment proses backend, bukan `.env` persisten.
  Health preview 200/database connected; halaman privat mengarahkan ke login
  (307); API JSON SIP Zakat tanpa autentikasi mengembalikan 401.

Data/artefak sumber lokal ada di `.tmp-uat/sipzakat`, yang diabaikan Git. Jangan
memindahkan folder tersebut ke `public/` atau memasukkannya ke commit. Untuk VPS,
buat backup target, review migration, deploy backend/frontend bersama, review
JSON privat/checksum, jalankan impor eksplisit, verifikasi jumlah/nominal, lalu
aktifkan modul dan tetapkan akses akun melalui Core.

## Bukti setor, kalkulator dan petugas — 8 Desember 2026

- Backend: 12 tes lolos, 136 assertions, seluruhnya SQLite dalam memori. Satu
  tes fixture backup privat dilewati karena fixture tidak diberikan pada run ini.
  Mencakup petugas terenkripsi, koreksi parsial, nama yang tidak diizinkan,
  kalkulator pembaca tanpa penulisan transaksi, haul/utang, ambang bulanan tepat,
  pembulatan, fitrah, input salah, dan modul/peran yang tidak berhak.
- Frontend: 4 tes format angka/terbilang lolos, termasuk batas 9 triliun rupiah
  dan penolakan nominal pecahan/negatif. ESLint berkas berubah dan TypeScript lolos.
- Browser lokal dengan data sintetis: mal, penghasilan, fitrah, perubahan input
  yang membatalkan hasil lama, prefill penerimaan berstatus Menunggu, penyimpanan
  pilihan petugas, serta desktop/ponsel tanpa overflow halaman lolos.
- Cetak Chromium A4 normal dan draf masing-masing satu halaman. Nama
  petugas, nominal dan terbilang diverifikasi pada teks PDF. Catatan lama tanpa
  petugas tetap kosong. Nama/alamat/keterangan panjang dapat menjadi dua halaman
  tanpa terpotong; jeda halaman dan gambar hasil render diperiksa.
- NPWP lembaga tetap kosong sesuai arahan pengguna. PDF contoh memakai data
  simulasi, bukan identitas dari backup atau referensi pengguna.
- Pint, konsistensi generator OpenAPI, whitespace, dan build produksi akhir lolos.
  Tidak menambah migration, mengubah database pengguna, deploy, atau impor VPS.

### Penyesuaian petugas dan template tanda tangan

- Petugas aktif dibatasi ke Muhamad Irfandi. Formulir baru mengisi pilihan ini;
  catatan lama tanpa nama tetap kosong. Nama historis lain tetap dapat dibaca dan
  koreksi bidang lain tidak mengganti petugas, tetapi tidak tersedia untuk pilihan baru.
- Template asli tersimpan di storage lokal privat dan diabaikan Git. Pratinjau
  PDF bertanda tangan juga diabaikan Git. Gambar tidak dimodifikasi/dibundel di
  direktori publik. Saat deploy, file harus dipasang terpisah pada storage persisten.
- Tes menggunakan PNG sintetis dan Storage::fake, mencakup izin peran/modul,
  cookie sesi browser, header privat/nosniff, status Lunas, nama petugas, template
  hilang, serta petugas lama. Tidak membaca gambar asli untuk tes backend.
- Uji browser memakai transaksi simulasi dan gambar asli yang diberikan pengguna:
  posisi stempel di atas nama, default petugas baru, preservasi catatan lama,
  tidak memuat gambar pada draf/tanpa nama/petugas lain, fallback muat gagal,
  ponsel, dan PDF A4 satu halaman lolos. Dokumen panjang dua halaman tetap rapi.
