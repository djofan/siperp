# SIP Modular

Lihat [arsitektur aktif](docs/arsitektur.md) untuk batas frontend/backend dan [alur kerja Git](ALUR.md) untuk kolaborasi tim.

Platform SIP memakai satu repositori dengan dua aplikasi yang terpisah:

- Next.js di root hanya menangani halaman, komponen, dan server action tipis yang memanggil API.
- Laravel di `api/` menangani autentikasi, otorisasi, validasi, database, pembayaran, upload, backup, queue, dan seluruh aturan bisnis.
- Folder `modules/<modul>` tetap menjadi batas modul frontend. Backend memakai batas yang sama di `api/app/Modules/<Modul>`.

Browser tetap memanggil `/api/*` pada origin Next.js. Rewrite di `next.config.ts` meneruskannya ke `LARAVEL_API_URL`, sehingga cookie HttpOnly dan URL formulir lama tetap bekerja.

## Menjalankan lokal

Persyaratan: Node.js 24+, PHP 8.3+, Composer, dan MySQL/MariaDB.

1. Siapkan frontend:

   ```bash
   npm install
   ```

   Buat `.env.local` bila Laravel tidak memakai URL default:

   ```env
   LARAVEL_API_URL=http://127.0.0.1:8000/api/v1
   ```

2. Siapkan backend:

   ```bash
   cd api
   composer install
   cp .env.example .env
   php artisan key:generate
   ```

   Isi koneksi MySQL pada `api/.env`. Dalam mode `local`, nama database wajib `sipmodular_laravel_dev` agar perintah pengembangan tidak salah menyentuh database lain.

3. Buat tabel dan registri modul:

   ```bash
   php artisan migrate
   php artisan db:seed
   ```

   Migration memakai tabel lama bila sudah ada dan hanya membuat tabel yang belum ada. Simpan backup sebelum mengarahkannya ke salinan database lama.

4. Jalankan dua proses:

   ```bash
   # terminal backend, dari api/
   php artisan serve

   # terminal frontend, dari root
   npm run dev
   ```

Untuk membuat superadmin pertama, gunakan Tinker agar password tidak tercatat di riwayat shell:

```bash
cd api
php artisan tinker
```

```php
$account = app(\App\Modules\Core\Services\UserService::class)->create([
    'name' => 'Administrator',
    'email' => 'admin@example.com',
    'password' => 'ganti-dengan-password-kuat',
    'isSuperadmin' => true,
    'moduleIds' => [],
]);
$account->code; // Simpan kode ini untuk login bersama password.
```

Semua modul menggunakan kode akun + password. Email hanya untuk kontak. Lihat [panduan login kode akun](docs/login-kode-akun.md) untuk migrasi dan kode akun lama.

## Pemeriksaan

```bash
npm run typecheck
npm run lint
npm test
npm run build
npm run api:test
cd api && composer lint
```

Test backend menggunakan SQLite `:memory:` dan tidak mengakses database lokal/produksi.

`npm run build` memakai Webpack secara eksplisit. Ini menghindari kegagalan worker
PostCSS Turbopack pada lingkungan Windows lokal tanpa mengubah routing atau kontrak
aplikasi. Untuk diagnosis Turbopack secara terpisah, gunakan `npx next build --turbopack`.

Header keamanan browser berlaku pada halaman publik, ruang kerja modul, dan PWA
melalui `next.config.ts`. CSP membatasi penyematan ke origin sendiri, URL dasar,
tujuan form, dan konten plugin; ini belum merupakan CSP skrip berbasis nonce.
Pratinjau PDF dari origin sendiri, video materi eksternal, peta, dan audio tetap
mengikuti sumber yang sudah digunakan aplikasi. HSTS satu tahun hanya dikirim
pada build produksi, tanpa `includeSubDomains` atau preload. Aturan cache dan
scope service worker PWA tetap berlaku. Proxy yang melewati Next.js perlu
mempertahankan perlindungan respons backend, khususnya CSP sandbox file privat.

Audit dependency dijalankan tanpa mengubah paket secara otomatis:

```bash
npm audit
cd api && composer audit --locked
```

Gunakan lockfile saat instalasi (`npm ci`, `composer install`); jangan memakai
`npm audit fix --force`, karena saran otomatis dapat menurunkan versi library
atau mengubah API yang dipakai modul. Pembaruan keamanan harus lulus tes modul,
typecheck, dan build sebelum deployment. Audit bersih bukan pengganti pengujian
otorisasi antarperan dan pemeriksaan konfigurasi VPS.

Override npm dibatasi pada gRPC milik Firestore (patch sertifikat/pesan error)
dan UUID milik ExcelJS. ExcelJS hanya memakai `v4()` tanpa buffer; UUID seri 11
tetap menyediakan ekspor CommonJS/browser yang kompatibel, sekaligus menutup
advisory buffer. Pertahankan uji ekspor XLSX dan push PWA saat override diperbarui;
hapus override ketika dependency induk sudah menyertakan versi aman.

Peta Tanwir, Ojol, dan Bantuan memuat MapLibre melalui `lib/maplibre.ts`.
Worker MapLibre 6 diterbitkan oleh bundler sebagai aset dari origin sendiri;
jangan kembali memakai URL worker yang ditebak relatif terhadap chunk aplikasi.

## Data runtime

Upload Laravel berada di `api/storage/app/private` dan `api/storage/app/public/uploads`. Backup terenkripsi berada di `api/storage/app/backups`. Folder upload dan backup lama di root sudah disalin ke lokasi tersebut untuk kompatibilitas data yang ada.

Worker queue dan scheduler wajib aktif di deployment:

```bash
php artisan queue:work
php artisan schedule:work
```

Atur `PAYMENT_GATEWAY`, kredensial iPaymu (`IPAYMU_API_KEY` dan `IPAYMU_VA`), `PAYMENT_API_URL`, Resend, `ERP_BACKUP_KEY`, dan `CORS_ALLOWED_ORIGINS` di `api/.env`. Gunakan `PAYMENT_GATEWAY=ipaymu_sandbox` untuk sandbox, `PAYMENT_GATEWAY=ipaymu` untuk transaksi produksi, atau `simulation` untuk simulasi lokal. Konfigurasi produksi dijelaskan di [`docs/ipaymu-production.md`](docs/ipaymu-production.md). Restore backup hanya tersedia lewat CLI dan memerlukan database serta folder target kosong:

```bash
php artisan erp:backup list
php artisan erp:backup verify <file.sipbak>
php artisan erp:backup restore <file.sipbak> --confirm-empty-target --files-dir=/path/kosong
```

## Deployment

Persiapan pemisahan web publik `insanpeduli.org` dan `lazsip.or.id`, inventaris
DNS lokal, serta pemisahan tujuan web/email dijelaskan di
[`docs/public-domains.md`](docs/public-domains.md). Dukungan domain ini default
nonaktif; tidak ada perubahan DNS atau VPS hanya dengan memasang kode.

Deploy frontend dan backend sebagai dua proses. Arahkan `LARAVEL_API_URL` frontend ke endpoint Laravel yang berakhiran `/api/v1`. Proxy publik perlu meneruskan `/api/*` ke Laravel atau mempertahankan rewrite Next.js. Laravel memerlukan storage persisten, HTTPS, queue worker, scheduler, dan batas upload PHP minimal 50 MB untuk materi Academy.

Schema Prisma serta migration SQL lama disimpan hanya sebagai referensi di `api/database/legacy`; keduanya bukan runtime dan tidak boleh dijalankan.
