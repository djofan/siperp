import {StructuredData} from '@/components/seo/StructuredData';
import {organizationGraph} from '@/lib/seo/structured-data';
export const metadata = { title: { default: "Teknisi HP — Servis & Monitoring", template: "%s | Teknisi HP" }, description: "Layanan servis HP dan pemantauan progres perbaikan perangkat." };
export default function Layout({ children }: { children: React.ReactNode }) { return <><StructuredData data={organizationGraph('teknisi')}/>{children}</>; }
