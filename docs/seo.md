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
   Vercel preview otomatis noindex. Pastikan staging tidak mengarahkan canonical ke staging.
4. Opsional: `GOOGLE_SITE_VERIFICATION` / `BING_SITE_VERIFICATION` berisi token verifikasi
   yang diberikan masing-masing layanan. Jangan mengisi token contoh.
5. Build dan restart Next.js; pastikan domain HTTPS, pengalihan host dan sertifikat benar.
   Robots dan sitemap harus dapat dibuka tanpa login dengan respons 200/XML yang valid.
6. Verifikasi kepemilikan domain di Google Search Console dan Bing Webmaster Tools,
   kirim `https://erp.lazsip.or.id/sitemap.xml`, lalu gunakan URL Inspection untuk halaman
   LAZSIP, zakat, donasi dan artikel. Langkah ini memerlukan akses pemilik situs.

## Konten dan pemantauan

Publikasikan panduan asli yang menjawab kebutuhan zakat, infak, sedekah dan layanan
Bogor, sertakan penulis/sumber yang nyata, serta jaga kontak dan informasi campaign
tetap akurat. Jangan menjejalkan keyword, membuat kota/layanan fiktif atau rating palsu.
Optimalkan foto publik sebelum upload dan tetap isi teks alternatif yang menjelaskan foto.
Pantau indexing, halaman gagal, Core Web Vitals, impressions dan query di Search Console.
SEO tidak menjamin semua keyword atau peringkat pertama; Google menentukan perayapan,
pengindeksan dan peringkat. Perubahan lokal belum berarti VPS sudah diperbarui atau diindeks.

## Hasil verifikasi lokal 2 Desember 2026

- 38 halaman statis modul aktif: HTTP 200, title, description, canonical dan index/follow valid.
- 5 sampel detail berita/program/campaign: metadata dan canonical tanpa query referral valid.
- Sitemap index dan sitemap anak: HTTP 200, XML, domain canonical benar; 47 URL konten dinamis.
- Academy sedang nonaktif pada database lokal: sekarang HTTP 404, tidak masuk sitemap.
- 14 tes frontend terkait SEO/security/PWA dan 3 tes backend sitemap (19 assertions) lolos.
- TypeScript sumber, lint file berubah, pemeriksaan whitespace dan kontrak OpenAPI lolos.
- Build produksi belum lolos: paket MapLibre lokal terpasang 5.24.0, sedangkan proyek
  mengharapkan 6.x dan worker `maplibre-gl-worker.mjs`; Next lokal juga 16.3.5 sedangkan
  manifest mengharapkan 16.4.6. Sinkronkan dependensi dari lockfile sebelum build rilis.
- Audit suite frontend lengkap menemukan tes lama affiliator/referral dan aturan arsitektur
  integrasi kontributor yang belum diselaraskan dengan pekerjaan kontributor sebelumnya.
  Ini terpisah dari tes SEO yang telah lolos; jangan menganggap seluruh suite proyek hijau.
