import Link from "next/link";
import { getContributor } from "@/modules/lazsip/api/contributors";
import { ContributorForm } from "@/modules/lazsip/components/admin/ContributorForm";
import { AdminPageHeader } from "@/modules/lazsip/components/admin/AdminPageHeader";
export default async function Page({ params }: { params: Promise<{ id: string }> }) { const { id } = await params; const contributor = await getContributor(id); return <div><Link href={`/admin/lazsip/kontributor/${id}`} className="mb-5 inline-block text-sm text-foreground/60">← Kembali ke detail kontributor</Link><AdminPageHeader title="Edit kontributor" description="Ubah data, persentase bagian, akses login, dan dokumen perjanjian."/><ContributorForm contributor={contributor}/></div>; }
