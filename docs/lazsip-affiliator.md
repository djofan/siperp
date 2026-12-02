# Kontributor LAZSIP

Portal daftar/login/profil affiliator publik telah ditutup (halaman 404, API self-service 410). Pengelolaan berada di Admin LAZSIP → Kontributor, khusus superadmin dan role admin LAZSIP. Admin membuat akun login Core untuk kontributor tanpa memberikan role atau akses admin ERP. Login menggunakan kode otomatis KZ001, KZ002, dan seterusnya, bukan email. Data akun affiliator lama tetap disimpan; identitas dan kode lamanya disalin ke data kontributor oleh migration, tanpa menghapus akun atau dokumen.

## Alur admin

1. Tambah kontributor. Isi nama, WhatsApp, password awal beserta konfirmasinya, dan persentase bagian (0–100, maksimal dua desimal). Email, NIK, tempat/tanggal lahir, alamat, pekerjaan, rekening bank, nomor/tanggal SK, catatan, dan dokumen dapat dilengkapi kemudian.
2. Unggah KTP, SK, pendukung, atau bukti transfer. Mendukung beberapa file, maksimal 10 MiB per berkas. Profil sensitif dan file dienkripsi. Dokumen tidak tersedia di upload publik; hanya admin berwenang dapat mengunduh atau menghapusnya. Hapus dokumen menggunakan soft-delete; ciphertext dipertahankan untuk audit.
3. Bagikan kode atau link `/lazsip/r/{code}`. Link mengarah ke `/lazsip/zakat?...#form`. Kode otomatis terisi dan readonly; token terenkripsi terikat kode, berlaku 7 hari. Checkout menolak token diubah/kedaluwarsa dan kode nonaktif. Form zakat biasa menerima kode opsional; kosong tetap dapat membayar.
4. Halaman detail menampilkan transaksi referral, baik lewat link maupun kode manual. Persentase disalin saat transaksi dibuat, sehingga perubahan persentase tidak mengubah transaksi lama. Bagian dibulatkan ke bawah per transaksi dalam rupiah, hanya dari pokok zakat, tanpa biaya admin.
5. Contoh: persentase 2%, zakat lunas produksi Rp100.000.000 → bagian Rp2.000.000. Simulasi, sandbox, pending, dan gagal tidak masuk saldo bagian yang dapat dilunasi.
6. Tim LAZSIP menarik saldo iPaymu dan mentransfer bagian ke kontributor secara manual di luar aplikasi. Setelah transfer, admin memilih transaksi, mengisi tanggal serta catatan/referensi transfer, mengonfirmasi bahwa transfer sudah dilakukan, lalu menandai bagian lunas. Aplikasi hanya mencatat; tidak menarik/mentransfer uang. Satu transaksi hanya dapat dimasukkan ke satu pelunasan. Riwayat dan nominal pembayaran tersimpan.

## Portal pribadi kontributor

- Masuk melalui tombol **Masuk Kontributor** di footer landing LAZSIP atau menu mobile, menuju `/lazsip/kontributor/masuk`.
- Login memakai kode **KZ001, KZ002, dst.** dan password yang dibuat admin. Email opsional sebagai kontak, tidak dipakai untuk login. Kode login berbeda dari kode referral untuk donatur.
- Setelah login, tombol landing berubah menjadi **Dashboard Kontributor**. Dashboard pribadi berada di `/lazsip/kontributor`.
- Ringkasan memuat total zakat lunas produksi, transaksi berhasil, bagian belum/sudah dibayar, persentase saat ini, dan performa bulanan 6/12 bulan.
- Transaksi referral, riwayat pembayaran, bukti transfer yang dibagikan admin, profil dan rekening hanya milik pengguna tersebut. Identitas pembayar, payment ID, KTP/SK, dan catatan internal tidak dikirim ke portal.
- Tidak ada hak mengubah persentase, menandai lunas, atau menarik dana. Koreksi profil/rekening/password melalui admin.
- Admin dapat membuat akses pada profil kontributor lama dengan mengisi password di halaman edit. Reset hanya untuk akun khusus kontributor tanpa role lain; kredensial akun Core bersama/berprivilege tetap dikelola Core. Password minimal 10 karakter, maksimal 72 byte; perubahan mengakhiri sesi akun tersebut.
- Akun affiliator legacy yang sudah ada memperoleh alias kode KZ tanpa mengubah kode utama, password, atau hak Core. Keanggotaan/user nonaktif tidak dapat login; setiap permintaan memeriksa kepemilikan dan status aktif.
- Tidak ada pendaftaran publik. Logout memakai endpoint Core dan mencabut sesi aktif.

## API

- Admin CRUD: GET/POST `/api/v1/lazsip/contributors`, GET/PUT `/{id}`.
- Admin transaksi: GET `/{id}/transactions` (paginated); POST `/{id}/payouts` (maks. 100 ID, tanggal, catatan opsional, confirmed=true).
- Dokumen privat: POST `/{id}/documents` multipart kind/file; GET/DELETE `/{id}/documents/{documentId}`.
- Resolver publik: GET `/api/v1/lazsip/contributors/referrals/{code}` hanya mengembalikan kode serta token, tanpa identitas dan rekening.
- Checkout zakat: tambahan opsional `referralCode`, `referralToken`. Validasi, atribusi, snapshot dan idempotensi diproses server secara atomik. Kode tidak berlaku pada campaign/non-LAZSIP. Perbedaan kontributor tidak boleh memakai ulang transaksi pending yang sama.

- Portal: POST `/api/v1/lazsip/contributor/sessions` (code/password/remember); GET `contributor/me`, `/access`, `/transactions`, `/payouts`, `/proofs`, dan `/proofs/{documentId}`. Core Sanctum/HttpOnly cookie, throttle, no-store. Scope hanya dari user login, semua endpoint data portal readonly.

## Deployment

Jalankan migration Laravel `2026_12_02_000001_create_lazsip_contributors` setelah review/backup, sebelum backend baru menerima checkout. Lanjutkan dengan `2026_12_02_000002_add_lazsip_contributor_login` untuk akun dan kode login. Migration menambah tabel/kolom, tidak menghapus tabel affiliator atau akun lama. Perbarui backend dan frontend, build/restart sesuai prosedur VPS. Kode yang di-merge tidak otomatis berarti VPS sudah memakai build baru.
