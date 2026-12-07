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
