<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SipDivisionNewsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            'lazsip' => ['LAZSIP', ['Zakat dan Kepedulian untuk Sesama', 'Program Sedekah Air Bersih', 'Bantuan Pendidikan untuk Dhuafa', 'Berbagi Paket Pangan Ramadan', 'Kabar Penyaluran Bantuan LAZSIP', 'Transparansi Dana dan Amanah Donatur', 'Santunan untuk Keluarga Dhuafa', 'Kolaborasi Kebaikan Bersama Mitra', 'Menjaga Amanah, Menebar Manfaat']],
            'pendidikan' => ['Divisi Pendidikan', ['Kelas Belajar SIP Resmi Dibuka', 'Prestasi Murid di Semester Ini', 'Belajar Konsisten untuk Masa Depan', 'Kegiatan Literasi dan Pengembangan Diri', 'Cerita Inspiratif Para Murid', 'Pelatihan Guru dan Pengajar', 'Apresiasi untuk Murid Berprestasi', 'Kelas Kreatif dan Eksplorasi Bakat', 'Pendidikan sebagai Jalan Kebaikan']],
            'sarsip' => ['SARSIP', ['SARSIP Siaga Membantu Masyarakat', 'Pelatihan Pertolongan Pertama', 'Simulasi Tanggap Darurat', 'Aksi Kemanusiaan Bersama Relawan', 'Tim SARSIP Turun ke Lapangan', 'Edukasi Keselamatan untuk Warga', 'Kolaborasi Relawan dan Mitra', 'Kabar Kegiatan SARSIP', 'Bersiap Menolong dengan Amanah']],
        ];

        foreach ($items as $division => [$label, $titles]) {
            foreach ($titles as $index => $title) {
                $demoTitle = '[DEMO] '.$title;
                if (DB::table('sip_news')->where('division', $division)->where('title', $demoTitle)->exists()) {
                    continue;
                }

                DB::table('sip_news')->insert([
                    'id' => (string) Str::ulid(),
                    'title' => $demoTitle,
                    'content' => "Contoh berita untuk {$label}. Konten ini dapat diubah dari menu admin divisi.",
                    'image' => null,
                    'is_pinned' => $index === 0,
                    'status' => 'published',
                    'division' => $division,
                    'news_date' => now()->subDays(8 - $index)->toDateString(),
                    'created_at' => now()->subDays(8 - $index),
                ]);
            }
        }
    }
}
