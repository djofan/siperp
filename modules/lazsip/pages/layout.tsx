import { Plus_Jakarta_Sans } from "next/font/google";
import { PublicFrame } from "@/modules/lazsip/components/PublicFrame";
import { Navbar } from "@/modules/lazsip/components/Navbar";
import { Footer } from "@/modules/lazsip/components/Footer";
import { FloatingWhatsApp } from "@/modules/lazsip/components/FloatingWhatsApp";
import { getSiteContent } from "@/modules/lazsip/api/siteContent";
import { getWhatsAppNumber } from "@/modules/lazsip/api/contact";
import { getContributorAccess } from "@/modules/lazsip/api/contributorPortal";
import {StructuredData} from '@/components/seo/StructuredData';
import {organizationGraph} from '@/lib/seo/structured-data';

const plusJakartaSans = Plus_Jakarta_Sans({
  variable: "--font-lazsip-sans",
  subsets: ["latin"],
});

// Semua halaman publik LAZSIP baca konten dari DB (Konten Umum, berita, program, dll) —
// harus selalu render dinamis, bukan di-prerender statis saat build, supaya perubahan lewat
// admin panel langsung tampil tanpa redeploy.
export const dynamic = "force-dynamic";

export default async function LazsipPublicLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  const [kontak, legalitas, contributor] = await Promise.all([
    getSiteContent("kontak"),
    getSiteContent("legalitas"),
    getContributorAccess(),
  ]);

  const legalitasItems = legalitas?.body
    ? Object.fromEntries(
        legalitas.body
          .split("\n")
          .map((line) => line.trim())
          .filter(Boolean)
          .map((line, i) => [`item-${i}`, line])
      )
    : null;
  const whatsapp = getWhatsAppNumber(kontak?.phone);

  return (
    <div
      className={`${plusJakartaSans.variable} lazsip-public flex min-h-screen flex-1 flex-col bg-lazsip-cream font-[family-name:var(--font-lazsip-sans)] text-lazsip-ink`}
    >
      <StructuredData data={organizationGraph('lazsip',kontak??undefined)}/>
      <PublicFrame navbar={<Navbar contributorLoggedIn={Boolean(contributor)} />} footer={<Footer
        contributorLoggedIn={Boolean(contributor)}
        kontak={kontak ?? {}}
        legalitas={legalitasItems}
        whatsapp={whatsapp}
      />} floating={<FloatingWhatsApp number={whatsapp} />}>{children}</PublicFrame>
    </div>
  );
}
