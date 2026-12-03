# Persiapan domain publik SIP dan LAZSIP

Status 3 Desember 2026: persiapan dan pengujian **lokal**. DNS, hosting lama,
VPS, database, upload dan akun email tidak diubah. Fitur domain terpisah default
nonaktif; memasang kode ini tanpa mengaktifkan flag mempertahankan perilaku ERP.

## Pembagian alamat

| Domain | Tujuan setelah aktivasi yang terpisah |
| --- | --- |
| `https://insanpeduli.org` | Halaman publik Solidaritas Insan Peduli, dimulai dari `/` |
| `https://lazsip.or.id` | Halaman publik LAZSIP, dimulai dari `/`; contoh `/zakat`, `/donasi`, `/artikel` |
| `https://erp.lazsip.or.id` | Login, admin, modul operasional, Academy dan PWA yang sudah ada |

`www` diarahkan ke apex masing-masing. Path publik lama ERP berpindah ke domain
yang sesuai hanya ketika flag diaktifkan. Query referral dan anchor tautan tetap
dipertahankan, sedangkan canonical dan sitemap tidak memuat query/anchor.
`/kontak` dan `/berita` pada dua domain publik menampilkan modul masing-masing.
Halaman modul lain tetap memakai path ERP yang sudah ada.

Tautan kontributor/affiliator dari navigasi publik menuju ERP. Path callback,
checkout `/payment/*`, API `/api/*`, upload `/uploads/*`, dan referral
`/lazsip/r/*` tidak dipindahkan oleh routing domain. Request POST tidak dialihkan
antar-domain. Server Action halaman LAZSIP dipetakan secara internal pada host
yang sama. Autentikasi dan pemeriksaan akses backend tetap berlaku; cookie akun
tidak dibagikan ke seluruh subdomain.

## Inventaris DNS lokal

Seluruh halaman Zone Editor cPanel dibaca tanpa menekan Edit/Save/Delete:

- `lazsip.or.id`: **36 record**.
- `insanpeduli.org`: **346 record** dari empat halaman.
- Total **382 record**, mencakup nama, TTL, tipe dan nilai A/CNAME/MX/SRV/TXT.
- Arsip lokal: `.tmp-uat/dns-inventory-20261203.json` dan
  `.tmp-uat/dns-inventory-20261203.csv`; direktori ini diabaikan Git.
- NS publik keduanya: `ns1.niagahoster.com` dan `ns2.niagahoster.com`.
  Hasil pembacaan NS/SOA dan pemeriksaan tambahan disimpan terpisah di
  `.tmp-uat/domain-preparation-20261203/`.
- Pada pemeriksaan ini, kedua apex tidak memiliki jawaban AAAA, CAA atau DS,
  dan `_dmarc` tidak ditemukan. Ini catatan saat diperiksa, bukan jaminan
  konfigurasi tidak berubah; periksa kembali sebelum cutover. Respons SOA pada
  bagian authority tidak dihitung sebagai record AAAA/CAA/DS.

Arsip merupakan catatan tampilan cPanel, bukan file zona BIND untuk langsung
diimpor. Khusus TXT DKIM yang panjang, batas segmen/whitespace tampilan perlu
divalidasi terhadap hasil DNS sebelum digunakan untuk pemulihan. Arsip DNS
juga bukan backup isi web, database atau kotak email. Jangan memasukkan token
validasi DNS, daftar akun email atau arsip zona mentah ke repositori publik.

Ringkasan record yang perlu diperhatikan sebelum perpindahan:

| Record | Kondisi tercatat | Perlakuan saat cutover kelak |
| --- | --- | --- |
| A apex kedua domain | `153.92.13.40` (hosting lama) | Baru diarahkan ke VPS setelah persiapan web, TLS dan email selesai |
| MX kedua domain | Prioritas 0, menuju apex sendiri | Pisahkan target email dari apex sebelum apex dipindah |
| `mail` kedua domain | CNAME menuju apex sendiri | Jangan dibiarkan mengikuti apex ke VPS |
| `www` kedua domain | CNAME menuju apex sendiri | Ikut web; siapkan TLS dan redirect apex |
| `ftp` kedua domain | CNAME menuju apex sendiri | Tinjau agar akses FTP hosting lama tidak salah menuju VPS |
| `erp.lazsip.or.id` | A `103.217.226.154` | Pertahankan |
| `ojol-mengaji.lazsip.or.id`, `tanwir-qurani.lazsip.or.id` | A `145.79.9.247` | Pertahankan; bukan target perpindahan ini |
| SPF/DKIM, alias pengirim, SRV dan layanan cPanel | Tercatat di arsip lengkap | Pertahankan dan periksa ketergantungan ke apex |
| Subdomain aplikasi lama `insanpeduli.org` | Banyak record aplikasi beserta subdomain layanannya | Jangan dihapus atau diarahkan massal |

TTL LAZSIP umumnya 14.400 detik; SIP banyak memakai 300 detik dengan beberapa
pengecualian. Perubahan nantinya tidak serentak di semua resolver.

## Email tetap di hosting lama

Mengubah A apex saja saat ini akan ikut memindahkan tujuan MX dan alias `mail`
ke VPS. Karena itu urutan berikut perlu disiapkan dan disetujui **sebelum**
perubahan DNS, bukan dijalankan pada tahap lokal:

1. Konfirmasi IP/hostname mail resmi dan sertifikatnya dengan penyedia cPanel.
   IP web lama yang tercatat adalah `153.92.13.40`; pastikan penyedia memang
   mengizinkannya sebagai endpoint email sebelum membuat record.
2. Contoh pemisahan jika disetujui penyedia: ganti CNAME `mail.<domain>` menjadi
   A ke server email lama, lalu MX apex menuju `mail.<domain>` dengan prioritas
   yang dikonfirmasi. Jangan membuat A dan CNAME bersamaan pada nama `mail`.
3. Pertahankan **Local Mail Exchanger** di cPanel bila email tetap diterima
   di sana. Pastikan konfigurasi pengiriman/penerimaan serta SSL klien email
   sudah benar setelah target MX dipisahkan.
4. Pertahankan DKIM dan alias layanan pengirim yang sudah ada. SPF saat ini
   memuat `+a`, `+mx`, IP pengirim dan MailChannels; `+a` akan berubah artinya
   ketika apex dipindah. Tinjau seluruh pengirim sebenarnya sebelum menyusun
   SPF baru; jangan menambahkan record SPF kedua atau menebak IP pengirim.
5. Pertahankan layanan `webmail`, `autoconfig`, `autodiscover`, kontak/kalender,
   forwarder dan akun email yang ada. Uji kirim/terima dari luar untuk dua domain.
6. Hosting lama harus tetap aktif selama email masih berada di sana. Akun email
   baru tetap dibuat melalui cPanel/penyedia email; memindah web ke VPS tidak
   otomatis memasang layanan email di VPS.

Referensi: [cPanel: email lokal ketika domain menuju server lain](https://support.cpanel.net/hc/en-us/articles/7442535004695-How-to-host-email-locally-when-the-domain-resolves-to-a-different-server)
dan [Email Routing](https://docs.cpanel.net/cpanel/email/email-routing/).

## Konfigurasi untuk aktivasi mendatang

Contoh nilai berikut adalah rencana, **belum diterapkan ke `.env` atau VPS**:

```dotenv
NEXT_PUBLIC_PUBLIC_DOMAINS_ENABLED=true
NEXT_PUBLIC_SITE_URL=https://erp.lazsip.or.id
SITE_URL=https://erp.lazsip.or.id
SEO_INDEXING_ENABLED=true
```

Flag `NEXT_PUBLIC_*` dibaca sebelum build frontend. Nilai canonical publik
diizinkan secara eksplisit dalam `lib/public-sites.ts`, bukan diambil dari
`X-Forwarded-Host` atau host sembarang. `NEXT_PUBLIC_SITE_URL`/`SITE_URL` tetap
alamat ERP; jangan diganti dengan salah satu apex publik. Staging/preview tetap
`SEO_INDEXING_ENABLED=false`. Aset/OG image masih dapat memakai alamat ERP.

Saat aktivasi benar-benar disetujui:

1. Selesaikan backup konten dan inventaris URL web lama. Pemetaan URL lama
   WordPress/hosting lama ke konten baru masih perlu ditentukan dari data nyata.
2. Siapkan Nginx untuk kedua apex dan `www`, sertifikat HTTPS, penerusan `Host`
   yang benar, serta penolakan host yang tidak dikenal. Tidak ada konfigurasi
   Nginx yang dipasang oleh perubahan lokal ini.
3. Tambahkan kedua origin HTTPS publik ke `FRONTEND_ORIGINS` dan
   `CORS_ALLOWED_ORIGINS` Laravel, sambil mempertahankan origin ERP dan origin
   lain yang memang diperlukan. Gunakan daftar origin spesifik, bukan wildcard.
   Pertahankan `LARAVEL_API_URL` internal berakhiran `/api/v1` dan konfigurasi
   callback payment gateway yang sudah terdaftar.
4. Build backend/frontend yang kompatibel bersama dengan flag tersebut;
   perubahan ini tidak memerlukan migration. Uji dengan resolusi host lokal
   sebelum DNS publik dialihkan, termasuk formulir dan redirect payment.
5. Pisahkan DNS email sebagaimana di atas, periksa AAAA/CAA/DNSSEC bila ada,
   baru ubah record web setelah seluruh pemeriksaan lolos. Nameserver tidak
   perlu dipindah hanya untuk memindahkan tujuan web.
6. Periksa beranda/detail kedua domain, tautan, canonical/JSON-LD, robots,
   sitemap tiap domain, API, login ERP, PWA, checkout dan kirim/terima email.
   Kirim sitemap domain masing-masing ke Search Console setelah verifikasi
   kepemilikan. Pengindeksan tidak otomatis terjadi karena kode selesai dibuat.

## Pemeriksaan lokal

Tes domain mencakup mode nonaktif, routing berdasarkan host, konflik path SIP
dan LAZSIP, referral, canonical, sitemap per domain, host palsu, request POST,
pengecualian API/payment/upload, guard admin, dan header permukaan PWA Academy.
Pengujian HTTP/browser menggunakan API fixture lokal tanpa mengakses data VPS.
Hasil eksekusi disimpan di `.tmp-uat/domain-preparation-20261203/`.

Hasil verifikasi 3 Desember 2026:

- **45 tes terkait lolos**, termasuk pengujian matcher Next.js yang memastikan
  suffix `.js`/`.svg` pada path admin tidak melewati penjagaan akses.
- Build produksi dengan mode domain terpisah lolos, termasuk TypeScript;
  lint file berubah dan pemeriksaan whitespace juga lolos.
- Uji HTTP/browser dengan tiga header Host berbeda memeriksa tujuh halaman
  publik, tujuh pengalihan, sitemap/robots per domain, canonical/Open Graph,
  login ERP, worker PWA, API pada origin yang sama, serta desktop dan mobile.
  Seluruh request situs pada pengujian ini dilayani server/API tiruan lokal.
- Pemeriksaan suite frontend lengkap masih menemukan tiga kegagalan lama:
  satu aturan dependensi antar-modul pada Payment dan dua tes kontrak
  affiliator yang belum sesuai kontrak saat ini. Implementasi backend dan tes
  tersebut tidak berubah pada pekerjaan domain ini; seluruh suite belum hijau.
- TLS/Nginx sebenarnya, pembayaran produksi, kirim/terima email, propagasi DNS,
  dan pengindeksan mesin pencari **belum diuji pada domain/VPS produksi**.
