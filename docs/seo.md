# SEO halaman publik SIPERP

SEO diterapkan pada halaman publik SIP, LAZSIP, SARSIP, Academy, Tanwir, Ojol dan
Teknisi. Modul operasional seperti Pengajuan, Rapat, Keuangan, Core serta halaman
akun/pembayaran/transaksi tidak ditargetkan ke mesin pencari. Default metadata
adalah noindex; halaman publik yang terdaftar mengaktifkan indeks secara eksplisit.
Autentikasi tetap menjadi pengaman data, bukan robots.txt.

## Yang tersedia

- Judul/deskripsi per halaman, canonical tanpa query/referral/hash, Open Graph dan Twitter.
- Metadata berita/artikel/campaign/program dari API anonim, tanpa cookie admin.
- JSON-LD organisasi, artikel dan breadcrumb berdasarkan informasi yang tampil.
- `/robots.txt`, `/sitemap.xml` dan sitemap anak `/sitemaps/1.xml` dan seterusnya.
- Sitemap dinamis, maksimal 1.000 konten per bagian, hanya modul aktif dan konten publik.
  Draft, preview, simulasi, penerima bantuan pribadi dan kelas angkatan dikecualikan.
- Halaman layanan `/lazsip/zakat-bogor` dengan kontak kantor yang sama seperti Konten Umum,
  pembayaran zakat, kalkulator, donasi, artikel dan panduan, terhubung dari footer layanan.
- Header X-Robots-Tag untuk endpoint API, admin, portal pribadi dan halaman belajar.

## Deployment

1. Deploy backend dan frontend bersama. Endpoint backend baru `GET /api/v1/seo/sitemap`
   tidak memerlukan migration. Jangan menghapus database/storage untuk memasang SEO.
2. Set `NEXT_PUBLIC_SITE_URL=https://erp.lazsip.or.id` sesuai domain canonical sebenarnya
   **sebelum build**. `SITE_URL` menjadi fallback server; hindari nilai yang berbeda.
   `LARAVEL_API_URL` tetap alamat backend internal yang diakhiri `/api/v1`.
3. Production: `SEO_INDEXING_ENABLED=true`. Staging: `SEO_INDEXING_ENABLED=false`;
   flag kosong atau tidak dikenal juga noindex. Vercel preview otomatis noindex.
   Pastikan staging tetap memakai domain canonical produksi.
4. Opsional: `GOOGLE_SITE_VERIFICATION` / `BING_SITE_VERIFICATION` berisi token verifikasi
   yang diberikan masing-masing layanan. Jangan mengisi token contoh.
5. Build dan restart Next.js; pastikan domain HTTPS, pengalihan host dan sertifikat benar.
   Robots dan sitemap harus dapat dibuka tanpa login dengan respons 200/XML yang valid.
6. Verifikasi kepemilikan domain di Google Search Console dan Bing Webmaster Tools,
   kirim `https://erp.lazsip.or.id/sitemap.xml`, lalu gunakan URL Inspection untuk halaman
   LAZSIP, zakat, donasi dan artikel. Langkah ini memerlukan akses pemilik situs.

### Rilis dengan helper VPS

Helper di `/usr/local/lib/siperp-release` harus memakai versi terbaru dari
`ops/releases/routine.cjs` dan `runtime.cjs`. Helper lama hanya mempertahankan
`NEXT_PUBLIC_*` sehingga flag SEO server dapat hilang saat proses berganti rilis.
Perbarui helper mengikuti `ops/releases/ROUTINE.md` sebelum prepare/update, lalu
berikan nilai ini pada proses update (jangan hanya pada terminal build terpisah):

```bash
NEXT_PUBLIC_SITE_URL=https://erp.lazsip.or.id \
SITE_URL=https://erp.lazsip.or.id \
SEO_INDEXING_ENABLED=true \
bash /usr/local/lib/siperp-release/release.sh update
```

Helper mempertahankan empat variabel server SEO yang disebut di atas beserta
`NEXT_PUBLIC_*` dalam konfigurasi kandidat untuk build dan proses Next.js, serta
rilis berikutnya. Kredensial Laravel, database, pembayaran, dan flag privat tetap
tidak disalin. Token Google/Bing hanya diisi jika sudah diberikan pemilik situs.
SEO tidak memerlukan perubahan database atau pengaktifan modul yang nonaktif.

API mengirim `X-Robots-Tag` melalui middleware Laravel agar tetap berlaku jika
Nginx/proxy melayani backend langsung. Header tidak mengubah autentikasi, cache
privat atau sandbox dokumen. URL sitemap memakai canonical yang sama dengan
metadata, membuang query/referral/hash, dan menolak URL privat, preview, serta
domain lain. Ukuran halaman dinamis menyisakan ruang untuk halaman statis agar
setiap sitemap anak maksimal 1.000 URL. Saat indeks dinonaktifkan, sitemap index
kosong dan anak 404 tanpa membaca API; kegagalan backend saat indeks aktif
dikembalikan sebagai 503 sementara, bukan sitemap kosong yang tampak berhasil.

## Konten dan pemantauan

Publikasikan panduan asli yang menjawab kebutuhan zakat, infak, sedekah dan layanan
Bogor, sertakan penulis/sumber yang nyata, serta jaga kontak dan informasi campaign
tetap akurat. Jangan menjejalkan keyword, membuat kota/layanan fiktif atau rating palsu.
Optimalkan foto publik sebelum upload dan tetap isi teks alternatif yang menjelaskan foto.
Pantau indexing, halaman gagal, Core Web Vitals, impressions dan query di Search Console.
SEO tidak menjamin semua keyword atau peringkat pertama; Google menentukan perayapan,
pengindeksan dan peringkat. Perubahan lokal belum berarti VPS sudah diperbarui atau diindeks.

## Verifikasi lokal 2 Desember 2026

- Dependency lokal sudah sesuai lockfile: Next.js 16.4.6 dan MapLibre 6.20.0;
  build produksi berhasil, termasuk aset worker peta.
- 18 tes frontend SEO/security/PWA lulus: metadata seluruh halaman terdaftar,
  canonical, JSON-LD, filter sitemap, batas 1.000 URL, staging/preview, dan 503 API.
- 30 tes helper rilis lulus, termasuk penerusan konfigurasi SEO tanpa kredensial.
- 34 tes backend terkait sitemap, header noindex/error dan privasi donatur lulus
  (266 assertions), termasuk respons anonim, 401, 404, dan validasi.
- Pemeriksaan HTTP/Chrome: empat halaman metadata, sitemap XML dengan 85 URL
  fixture, robots.txt, header privat, serta Academy nonaktif (404) lulus.
- Filter query database sitemap diuji melalui Laravel dengan SQLite dalam memori.
  MySQL lokal tidak tersedia pada pemeriksaan ulang ini; uji HTTP menggunakan
  API fixture terisolasi, bukan klaim atas isi database pengguna atau VPS.
- Suite frontend lengkap: 356 lulus, 6 gagal yang sudah ada pada kontrak lama
  affiliator/referral dan batas integrasi modul backend kontributor. Tidak ada
  aturan arsitektur yang dilonggarkan; seluruh suite belum dinyatakan hijau.
