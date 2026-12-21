# Build SIPERP di GitHub Actions

Workflow **SIPERP release build** dijalankan manual dari `main` pada repo publik,
dengan runner Linux standar. Hasil build disimpan satu hari. Workflow tidak
mengakses VPS, database, storage, atau environment produksi.

## Persiapan sekali

1. Setelah perubahan direview dan merge, pasang versi yang sama dari
   `release.sh`, `routine.cjs`, dan `ci-build.cjs` di
   `/usr/local/lib/siperp-release`. Simpan salinan helper yang terpasang
   sebelumnya. Installer rutin VPS dan rilis aktif tidak perlu dijalankan ulang.
2. Pastikan VPS dan runner memakai Node 24 pada arsitektur Linux yang kompatibel.
   Pasang `age` di VPS. Buat identitas khusus untuk paket build dari sesi root:

   ```bash
   umask 077
   install -d -m 0700 /root/.config/siperp-ci
   age-keygen -o /root/.config/siperp-ci/identity.txt
   age-keygen -y /root/.config/siperp-ci/identity.txt
   ```

3. Di **Settings → Secrets and variables → Actions → Variables**, set
   `SIPERP_BUILD_RECIPIENT` ke alamat publik `age1…`. Simpan identitas privat di VPS.
   Set `SIPERP_PUBLIC_BUILD_ENV` ke objek JSON berisi pengaturan publik frontend
   yang efektif pada rilis aktif, seperti `NEXT_PUBLIC_SITE_URL`,
   `NEXT_PUBLIC_PUBLIC_DOMAINS_ENABLED` dan `SEO_INDEXING_ENABLED`.
   Gunakan nilai string, termasuk untuk boolean. Penyiapan kandidat membandingkan
   konfigurasi ini dengan konfigurasi VPS setelah Next membaca file dotenv.
   Jangan memasukkan kredensial API atau isi `.env` ke variabel GitHub.

## Siapkan kandidat

1. Di VPS, jalankan `bash /usr/local/lib/siperp-release/release.sh ci-port`.
2. Di GitHub Actions, jalankan workflow dari `main` dengan port tersebut.
   Unduh artefak, ekstrak ZIP unduhan di komputer operator, lalu kirim
   `bundle.age` ke VPS menggunakan kanal SSH yang sudah dipakai tim.
3. Salin SHA commit lengkap dan SHA256 dari **run GitHub yang sama**. Jalankan:

   ```bash
   bash /usr/local/lib/siperp-release/release.sh prepare-ci SHA_COMMIT /root/bundle.age SHA256_DARI_RUN
   ```

   Port dan ID diperlukan saat build karena Next menyimpan port API dan ID
   deployment dalam outputnya. Jika ada deploy lain yang sudah memakai port itu,
   ambil ulang port dan buat build baru. Paket dienkripsi karena output server
   Next mengandung kunci Server Actions. Enkripsi saja tidak membuktikan sumber
   paket. Ambil checksum langsung dari run di repo sendiri.
4. Jika muncul `MIGRATION_REVIEW_REQUIRED`, ikuti prosedur review dan
   `migrate … --reviewed-compatible` di [ROUTINE.md](ROUTINE.md), lalu jalankan
   `release.sh build ID`. Kandidat dari CI memakai hasil build yang sudah
   dipasang. Jika tiga rilis siap/aktif/retained sudah tercatat, ikuti kebijakan
   retensi yang ada sebelum menyiapkan kandidat.
5. Setelah `RELEASE_READY`, jalankan `release.sh activate ID` secara terpisah.
   Aktivasi lama tetap menangani backup, pemeriksaan, dan rollback. Periksa
   health ERP dan halaman publik setelah aktivasi. Kandidat pertama perlu uji
   login, navigasi, dan Server Actions sebelum menjadikan alur ini rutin.

VPS masih memasang dependensi Node dan Composer, menyiapkan Laravel, dan
menjalankan kandidat. Penghematan RAM berasal dari pemindahan `next build`.
Kandidat tetap membutuhkan ruang disk dan RAM untuk proses runtime.
