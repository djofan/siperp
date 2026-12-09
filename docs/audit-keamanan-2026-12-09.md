# Audit keamanan aplikasi — 9 Desember 2026

Lingkup: kode autentikasi, otorisasi antar modul, upload/download privat, webhook
pembayaran, header respons, dependency dan pengamanan konfigurasi rilis. Tes backend
menggunakan SQLite sementara; tidak mengubah data pengguna. Bukan penetration test VPS.

## Temuan dan perbaikan

- Role CMS tidak dikenal sebelumnya bisa mencapai endpoint privat. Sekarang hanya
  admin atau role yang terdaftar di konfigurasi; editor sah tetap bekerja.
- Token mobile Bantuan, termasuk wildcard lama milik superadmin, dibatasi ke Bantuan
  dan pengelolaan akun sendiri. Metadata sesi tidak memberikan grants Core.
- Login memakai batas 5/account+IP/menit dan 30/IP/menit agar pergantian kode akun
  tidak melewati pembatas percobaan password.
- Respons API sensitif memakai no-store. API juga memakai nosniff, anti-frame, referrer policy, CSP terbatas, serta HSTS hanya pada production HTTPS.
- Dependency ditambal: unzipper 0.12.5, websocket-driver 0.8.3, glob 14.0.9.
  Override glob terbatas pada archiver-utils: pemeriksaan kode menunjukkan kedua
  salinannya menggunakan glob.sync, bukan callback API. Tes memakai direktori literal
  yang mengandung kurung kurawal untuk memastikan file privat tetap dikecualikan.
  Ekspor biasa dan streaming Excel diuji ulang. Tidak memakai npm audit fix --force.
- ExcelJS dieksternalkan pada bundel server Next sesuai panduan versi terpasang agar adapter S3 opsional pada unzipper tidak diwajibkan bundler; bundel browser tetap memakai entry browser ExcelJS.
- security:check memeriksa konfigurasi production tanpa menampilkan nilainya:
  APP_ENV, debug, URL publik HTTPS, Secure cookie, origin eksplisit, rate limiter
  persisten dan validitas kunci enkripsi. Perintah tidak mengganti kunci/data/env.
- Release manager menjalankan check setelah config:cache pada kandidat baru dan
  sebelum aktivasi kandidat yang memiliki pemeriksa ini. Kegagalan menahan rilis;
  rollback rilis lama dipertahankan. Pemeriksa tidak mengaudit OS atau firewall.
- Workflow GitHub mengaudit lockfile npm dan Composer pada PR/push main. Checkout
  dipin ke commit, permissions hanya contents:read, kredensial tidak dipersistenkan,
  tanpa production secrets atau menjalankan script/plugin proyek saat audit.
  Workflow belum dijalankan GitHub karena perubahan belum dipush.

## Verifikasi

- Backend keseluruhan: 1.193 passed, 3 skipped (9.899 assertions), sebelum tambahan terakhir header API.
- Batas akses, header API dan konfigurasi keamanan terbaru: 33 passed (126 assertions).
- Regresi arsip dan ekspor Excel LAZSIP/Tanwir: 10 passed.
- Header keamanan frontend: 4 passed.
- Release manager: 30 passed; bash -n lulus (memerlukan proses di luar sandbox MSYS).
- npm audit seluruh lockfile, termasuk development dependencies: 0 vulnerabilities.
- Composer audit seluruh lockfile termasuk development: tidak ada advisory.
- Audit dependency memakai TLS terverifikasi, tanpa mematikan verifikasi sertifikat.
- Pemeriksaan TypeScript sumber pada tahap awal lulus; OpenAPI check lulus.

Suite frontend luas pada Node 22.17 menghasilkan 365 passed, 11 failed. Kegagalan
mencakup harness lama Academy/config navbar, loader ekstensi TypeScript, assertion
arsitektur Payment/Lazsip, stub label Bantuan dan kontrak affiliator lama. Tidak
mengubah fitur-fitur tersebut atau menghapus tes untuk menutupi hasil. Suite rilis
terpisah dan tes yang menyentuh patch ini lulus. Jangan menyatakan seluruh npm test
lulus sebelum kegagalan suite luas tersebut ditangani.

## Batas pemeriksaan

Tidak ditemukan bypass yang dibuktikan pada pemeriksaan upload privat, Origin cookie
mutasi dan rekonsiliasi webhook pembayaran. Ini tidak membuktikan semua jalur bebas
celah. Nol advisory berarti tidak ada advisory yang dilaporkan audit saat pemeriksaan,
bukan jaminan tidak ada kerentanan baru.

HEAD read-only ke halaman login publik VPS mengonfirmasi HSTS, nosniff, anti-frame, CSP dan no-store sudah ada. HEAD /api/health belum memiliki header tersebut; patch middleware API disiapkan, belum diterapkan ke VPS. Tidak ada login, pengambilan data privat atau perubahan server dalam pemeriksaan ini.

Konfigurasi VPS internal, SSH, firewall, patch OS, rotasi secret, izin storage,
backup/restore, log akses dan proxy belum diverifikasi. Perubahan baru berlaku di
VPS setelah deployment dan instalasi dependency sesuai lockfile. Jalankan dari api/:

    php artisan security:check

Jika gagal, perbaiki konfigurasi yang disebutkan dan muat ulang config cache sebelum
mencoba rilis kembali. Jangan membuat ulang APP_KEY pada server berisi data.
Jangan menaruh token, .env, dokumen privat, atau dump database dalam laporan publik.

Referensi: https://github.com/advisories/GHSA-c6wh-w8c3-cv3g

Pemeriksaan tambahan setelah header API: 64 tes error/payment/galeri lulus
(390 assertions). ESLint file konfigurasi Next dan tes keamanan/arsip lulus.
Build melewati kompilasi, TypeScript dan generate 213 halaman setelah adapter
ExcelJS server dieksternalkan serta satu file cache tipe preview lama dipindahkan.
Tidak mematikan TLS untuk melewati kegagalan sertifikat font.

Build production akhir: npm run build lulus (exit 0), termasuk kompilasi,
TypeScript, generate 213 halaman dan pengumpulan build traces. Perubahan belum
Dipush atau diterapkan ke VPS.
