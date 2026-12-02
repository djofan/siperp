import { requireModulePublic } from "@/modules/core/module-access";
import {StructuredData} from '@/components/seo/StructuredData';
import {organizationGraph} from '@/lib/seo/structured-data';
import "@/modules/tanwir/components/experience.css";
import { tanwirSerif } from "@/modules/tanwir/components/fonts";

export const metadata = {
  title: { default: "Tanwir Qurani", template: "%s · Tanwir Qurani" },
  description: "Program pembinaan hafalan Qur'an untuk guru ngaji TPQ — LAZ Solidaritas Insan Peduli.",
};

// Akar semua halaman /tanwir/**. Selama modul nonaktif: 404 untuk umum, superadmin tetap bisa menguji.
export default async function TanwirRootLayout({ children }: { children: React.ReactNode }) {
  await requireModulePublic("tanwir");
  return <div className={`${tanwirSerif.variable} tanwir-experience flex min-h-dvh flex-col bg-tanwir-paper text-tanwir-ink`}><StructuredData data={organizationGraph('tanwir')}/>{children}</div>;
}
