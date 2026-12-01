# Transfer salinan Keuangan ke VPS

Tool terpisah dari importer SQL lokal. Tidak mengubah guard importer lokal,
konfigurasi aplikasi, release aktif, migration, Nginx, worker atau web lama.
Tidak menyediakan endpoint HTTP. Implementasi yang direview disertakan dalam
paket privat sehingga tidak perlu mengedit source release yang sedang aktif.

Tool v1 adalah transfer historis, bukan alat sinkronisasi ke database yang sudah
dipakai. Migration terbaru mengisi katalog sumber dana/kategori secara otomatis;
katalog tersebut tetap dihitung sebagai data yang sudah ada. Preflight sekarang
memeriksa seluruh tabel `keuangan_*`, termasuk program dan riwayat yang tidak
tercantum dalam allowlist paket lama, serta menampilkan petunjuk konflik.
Tool berhenti tanpa menghapus katalog, membuka kembali role Ketua yang telah
dipensiunkan, atau menggabungkan transaksi. Jangan mengosongkan tabel pada VPS
untuk meloloskan preflight. Transfer ulang ke sistem aktif memerlukan rekonsiliasi
dan mapping sesuai schema/peran saat ini, bukan menjalankan ulang paket v1.
Migration penghentian role Ketua diperiksa tersendiri: walaupun katalog kosong,
paket v1 ditolak setelah role itu dipensiunkan. Verifikasi v1 juga tidak menyatakan
paket tersebut cocok dengan kebijakan akses yang baru.

## Persiapan lokal

Sumber harus salinan SQLite yang sudah lolos rekonsiliasi dan uji akses/impor ulang.
Exporter hanya membuka SQLite `mode=ro`, memeriksa integritas/FK, memeriksa checksum
seluruh baris hasil impor, serta memastikan tiga akun non-superadmin hanya memiliki
akses Keuangan. Akun lain, `.env`, sesi, token dan kata sandi teks tidak diekspor.
Hash password tiga akun Core yang secara eksplisit diminta dipindahkan dipertahankan;
ini bukan pemindahan hash akun Laravel lama.

```powershell
python tools/keuangan/build_transfer.py .keuangan-import/LOKAL/keuangan-import-accounts.sqlite --output .keuangan-import/PAKET-BARU
```

Nama output baru wajib dipakai agar paket/hasil review lama tidak ditimpa. Paket
berisi JSONL per tabel, manifest jumlah/checksum, service PHP, wrapper CLI dan
`run.sh`. JSONL dibaca bertahap; tidak memuat dump SQL yang akan dieksekusi.
Arsip dan semua data tetap dalam `.keuangan-import/` yang diabaikan Git.

## Unggah dan jalankan

Unggah arsip privat melalui SFTP/Termius ke `/root/`, bukan webroot, GitHub,
penyimpanan publik atau folder unduhan publik. Cocokkan SHA256 arsip dengan hasil
exporter sebelum ekstraksi. Ekstrak sebagai root, lalu jalankan `bash run.sh` di
direktori paket. Paket menyertakan file mode 0600 dan runner mode 0700.

Runner memegang lock deployment, memilih API dari symlink release aktif, memeriksa
checksum paket, dan memakai konfigurasi Laravel production yang sudah ada.
Target dibatasi pada database MySQL `siperp` di localhost. Tidak ada override
APP_ENV/DB_DATABASE dan tidak ada perubahan connection produksi.

Urutan:

1. Preflight baca saja: schema sesuai, Keuangan aktif, tiga kode/ID/email belum
   digunakan, serta tabel bisnis Keuangan masih kosong. Nama akun tidak dipakai
   untuk mengambil alih identitas. Kode SIP-1/2/3 yang sudah dimiliki akun lain
   menghentikan transfer; tidak diubah/digabung otomatis.
2. Backup **seluruh database** memakai mysqldump online `--single-transaction`,
   gzip dan checksum. Backup disimpan privat di direktori paket.
3. Ulangi preflight di dalam transaksi dengan lock modul Keuangan yang juga dipakai
   workflow native. Jika hasil berubah, berhenti sebelum menulis.
4. Buat tepat tiga akun melalui model Core dan registrasi kode login Core; role
   masing-masing finance_admin, treasurer, approver, hanya pada Keuangan.
5. Salin data hanya ke tabel Keuangan allowlist. Tidak mengubah akun yang sudah
   ada, grant modul lain, saldo, Core Finance, Payment atau tabel modul lainnya.
   Satu catatan audit Core ditambahkan untuk mencatat transfer.
6. Verifikasi setiap baris, jumlah, timestamp/JSON, registrasi kode dan scope akun
   sebelum commit. Kegagalan membatalkan seluruh transaksi termasuk akun/grant.
7. Verifikasi ulang setelah commit, health publik dan worker. Tidak restart layanan.

Tabel historis mempertahankan keputusan/nominal/catatan dan ID asal. Aturan tetap
nonaktif; assignment historis tetap ditutup. Tidak memutar ulang notifikasi, tugas
approval, pembayaran atau posting ledger. Persetujuan historis bukan bukti transfer
bank. Akun SIP-1/2/3 memakai kata sandi awal yang sama dengan salinan lokal.

Jika paket yang sama sudah masuk seluruhnya, preflight melakukan verifikasi penuh
dan runner berhenti sebagai `TRANSFER_ALREADY_COMPLETE` tanpa penambahan akun,
event, grant atau transaksi. Jika data tujuan berisi transaksi native, impor parsial
atau revisi yang berbeda, transfer ditolak, bukan overwrite. Migrasi delta untuk
tujuan yang sudah aktif bertransaksi merupakan proses rekonsiliasi tersendiri.

## Hasil dan kegagalan

`preflight.json` hanya berisi scope, jumlah, kode konflik dan hash review; tidak
mengandung penerima, catatan, hash password atau kredensial. `receipt.json` dan
`verification.json` mencatat hasil. Semua tetap privat. Saat mengirim diagnostik,
gunakan pesan error dan preflight, jangan paket data/backup/credentials.

Pada kegagalan sebelum commit, transaksi di-rollback. Setelah transfer berhasil,
jangan me-restore seluruh backup database untuk membatalkan Keuangan: itu dapat
menimpa transaksi modul lain yang masuk setelah backup. Pemulihan setelah commit
memerlukan review batch/relasi dan perubahan baru, bukan penghapusan tabel atau
restore database secara otomatis. Backup dan arsip tidak dihapus otomatis.

Pengujian otomatis memakai fixture sintetis pada SQLite memory sesuai phpunit.xml.
Skenario target kosong mengosongkan katalog bawaan hanya di fixture SQLite memory
setelah memeriksa environment dan driver. Tes terpisah mempertahankan katalog
bawaan serta program native dan memastikan transfer menolaknya tanpa perubahan.
Skenario v1 mengisolasi catatan migration role di database tes; skenario kebijakan
terbaru memastikan transfer tidak membuat akun/grant Ketua yang telah dipensiunkan.
Rehearsal paket lengkap dilakukan terpisah pada SQLite memory dengan akun native
pembanding, verifikasi seluruh baris, dan pemeriksaan tabel di luar lingkup transfer.
Rehearsal bukan bukti bahwa preflight server sudah lolos: benturan/isi database VPS
baru diperiksa oleh runner setelah unggahan SFTP.
