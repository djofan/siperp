import { ORGANIZATION_CONTACT } from "@/lib/organization-contact";
import type { SipSiteContentSectionKey } from "@/modules/sip/api/siteContent";

// Salinan persis dari teks yang tampil di halaman publik (Hero, section, tentang, footer, dst)
// saat admin belum pernah mengisi Konten Umum. Dipakai untuk (1) mengisi form admin dengan
// konten yang SEKARANG benar-benar tampil, dan (2) fallback per-field di halaman publik
// lewat getMergedSiteContent(). Toggle disimpan sebagai string "true"/"false".
export const SIP_SITE_CONTENT_DEFAULTS: Record<SipSiteContentSectionKey, Record<string, string>> = {
  layanan: {
    title: "Layanan & Program SIP",
    description: "Temukan cara untuk berbagi, mendukung aksi kemanusiaan, dan mengikuti pembelajaran bersama SIP.",
    lazsipTitle: "LAZSIP",
    lazsipDescription: "Layanan zakat, infak, sedekah, dan donasi untuk mendukung program bantuan bagi masyarakat yang membutuhkan.",
    lazsipActivities: "Menghitung dan menunaikan zakat\nMenyalurkan infak dan donasi melalui program bantuan\nMelihat dokumentasi penyaluran dan transparansi dana",
    sarsipTitle: "SARSIP",
    sarsipDescription: "Tim SAR Solidaritas Insan Peduli yang bergerak dalam pencarian, pertolongan, dan aksi kemanusiaan.",
    sarsipActivities: "Mengenal kegiatan pencarian dan pertolongan\nMendukung campaign bantuan kemanusiaan\nMengikuti berita kegiatan dan dokumentasi penyaluran",
    academyTitle: "Divisi Pendidikan",
    academyDescription: "Program pembelajaran yang menyediakan materi teks dan audio, evaluasi belajar, serta ruang tanya jawab dengan pengajar.",
    academyActivities: "Menyimak materi dan menyimpan catatan belajar\nMengikuti ujian harian, mingguan, dan per bab\nBertanya kepada pengajar dan melihat hasil belajar",
    academyNews: "",
    academyAchievements: "",
    academyRegistration: "Informasi pendaftaran akan diumumkan melalui halaman ini.",
    faq: "Apa perbedaan SIP, LAZSIP, dan SARSIP? | SIP adalah portal yayasan. LAZSIP menyediakan layanan zakat, infak, dan donasi; SARSIP berfokus pada pencarian, pertolongan, dan aksi kemanusiaan.\nBagaimana cara mendukung program bantuan? | Pilih program atau campaign pada layanan LAZSIP maupun SARSIP, lalu ikuti petunjuk donasi yang tersedia.\nDi mana saya dapat melihat penyaluran dan laporan? | Dokumentasi tersedia pada halaman Penyaluran Bantuan. Dokumen laporan bulanan dan tahunan tersedia pada halaman Laporan.\nBagaimana cara mengikuti Insan Academy? | Buka program Insan Academy untuk melihat informasi pembelajaran, kemudian gunakan halaman pendaftaran jika penerimaan peserta sedang dibuka.\nBagaimana cara menghubungi SIP? | Informasi kontak yayasan tersedia pada halaman Hubungi Kami. Untuk pertanyaan tentang program tertentu, gunakan kontak layanan terkait.",
  },
  hero: {
    badge: "Yayasan Solidaritas Insan Peduli",
    backgroundImage: "",
    title: "Bahagia dengan Membahagiakan Orang Lain",
    subtitle:
      "Solidaritas Insan Peduli menyalurkan bantuan dana infaq, sedekah, dan zakat kepada mereka yang membutuhkan secara cepat dan tepat sasaran.",
    infaqLabel: "Infaq Sekarang",
    infaqUrl: "",
    bantuanLabel: "Pengajuan Bantuan",
    whatsappUrl: "",
    values: ["Amanah", "Transparan", "Tepat Sasaran", "Terverifikasi"].join("\n"),
    profilVisible: "true",
    profilProgramCount: "",
    profilPenyaluranCount: "",
    profilEyebrow: "Profil",
    profilTitle: "Menyalurkan kepedulian secara amanah dan tepat sasaran.",
    profilBody: "Dari verifikasi lapangan sampai penyaluran, SIP menjaga setiap bantuan sampai ke tangan yang membutuhkan.",
  },
  berita: {
    visible: "true",
    eyebrow: "Berita",
    title: "Kabar *Terbaru* dari SIP",
    description: "Update kegiatan, kajian, dan informasi seputar Solidaritas Insan Peduli.",
    seeAllLabel: "Lihat Semua",
  },
  program: {
    visible: "true",
    eyebrow: "Program",
    title: "Program Bantuan yang *Tersedia*",
    description:
      "Pilihan program bantuan SIP berdasarkan verifikasi lapangan — kesehatan, pendidikan, kebutuhan pokok, dan santunan.",
    seeAllLabel: "Lihat Semua",
  },
  penyaluranBantuan: {
    visible: "true",
    eyebrow: "Penyaluran Bantuan",
    title: "Sudah Tersalurkan ke *Mana Saja*",
    description: "Dokumentasi realisasi penyaluran bantuan oleh tim verifikator SIP di lapangan.",
    seeAllLabel: "Lihat Semua",
  },
  tentang: {
    visible: "true",
    eyebrow: "Tentang Kami",
    title: "Tentang Solidaritas Insan Peduli",
    body: "Solidaritas Insan Peduli (SIP) adalah yayasan sosial, kemanusiaan, dan keagamaan yang berdiri di Cileungsi, Bogor. SIP menyalurkan bantuan darurat berupa infaq, sedekah, dan zakat kepada masyarakat yang membutuhkan berdasarkan verifikasi lapangan oleh tim relawan.",
    visi: "Mengentaskan permasalahan sosial kaum muslimin secara cepat dan tepat.",
    misi: [
      "Menghimpun dan menyalurkan dana infaq, sedekah, dan zakat secara amanah.",
      "Membangun individu yang tanggap dan peduli terhadap sesama.",
      "Mengelola bantuan secara transparan dan akuntabel berdasarkan verifikasi lapangan.",
    ].join("\n"),
    legalitas: "",
  },
  jangkauanBantuan: {
    visible: "true",
    eyebrow: "Profil",
    title: "Jangkauan Bantuan *SIP*",
    description: "Tim verifikator SIP tersebar di berbagai wilayah Indonesia untuk memastikan bantuan tepat sasaran.",
    verifikatorCount: "",
    kotaCount: "",
    provinsiCount: "",
    kotaList: "",
  },
  laporan: {
    visible: "true",
    eyebrow: "Transparansi",
    title: "Laporan *Keuangan*",
    description: "Laporan bulanan dan tahunan Yayasan Solidaritas Insan Peduli, terbuka untuk publik.",
    seeAllLabel: "Lihat Semua Laporan",
  },
  kontak: {
    address: ORGANIZATION_CONTACT.address,
    mapsUrl: "",
    phone: ORGANIZATION_CONTACT.phone,
    email: ORGANIZATION_CONTACT.email,
    jamLayanan: "",
    instagram: "",
    facebook: "",
    youtube: "",
    tiktok: "",
  },
  footer: {
    tagline: "Bahagia dengan membahagiakan orang lain",
    description: "Mari salurkan kepedulian bersama Solidaritas Insan Peduli.",
    ctaPrimaryLabel: "Pengajuan Bantuan",
    ctaSecondaryLabel: "Lihat Program Bantuan",
    ctaSecondaryUrl: "/#program",
    showPrograms: "true",
    programsTitle: "Program Bantuan",
    copyright: "Solidaritas Insan Peduli. Seluruh hak cipta dilindungi.",
    bottomNote: "Yayasan sosial, kemanusiaan, dan keagamaan",
  },
};

