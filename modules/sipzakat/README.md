# SIP Zakat

Ruang kerja internal `/admin/sipzakat`: data muzakki, penerimaan manual,
laporan Excel dan bukti cetak. Peran admin/operator/pembaca mengikuti Core.
Modul didaftarkan nonaktif; Superadmin dapat menguji dengan membuka URL langsung.

`api/` di folder ini hanya klien API. Semua persistensi, validasi, otorisasi,
audit dan impor berada di Laravel `api/app/Modules/Sipzakat`.

Lihat [PRD dan migrasi data](../../docs/prd-sipzakat.md). Backup, JSON impor,
konfigurasi dan data pribadi tidak boleh masuk repository publik.
