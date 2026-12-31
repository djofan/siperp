import Link from "next/link";
import { WalletCards, ArrowUpRight } from "lucide-react";
import { AdminPageHeader } from "@/modules/lazsip/components/admin/AdminPageHeader";
import { listContributors } from "@/modules/lazsip/api/contributors";
import { formatRupiah } from "@/modules/lazsip/components/format";
import { panelClasses } from "@/components/ui/panel";

export default async function KomisiPage() {
  const contributors = await listContributors();
  const due = contributors.reduce((sum, item) => sum + Number(item.commissionDue || 0), 0);
  const paid = contributors.reduce((sum, item) => sum + Number(item.commissionPaid || 0), 0);
  return <div className="space-y-6">
    <AdminPageHeader title="Komisi Kontributor" description="Pantau kewajiban bagian kontributor dan buka detail pembayaran manual per orang." />
    <div className="grid gap-4 sm:grid-cols-3"><div className={panelClasses("p-5")}><p className="text-xs text-foreground/60">Belum ditransfer</p><p className="mt-2 text-2xl font-bold text-amber-600">{formatRupiah(due)}</p><p className="mt-1 text-xs text-foreground/50">Kewajiban komisi aktif</p></div><div className={panelClasses("p-5")}><p className="text-xs text-foreground/60">Sudah ditransfer</p><p className="mt-2 text-2xl font-bold text-emerald-600">{formatRupiah(paid)}</p><p className="mt-1 text-xs text-foreground/50">Riwayat transfer manual</p></div><div className={panelClasses("p-5")}><p className="text-xs text-foreground/60">Kontributor aktif</p><p className="mt-2 text-2xl font-bold text-foreground">{contributors.filter(item => item.isActive).length}</p><p className="mt-1 text-xs text-foreground/50">Memiliki referral aktif</p></div></div>
    <section className={panelClasses("overflow-hidden")}><div className="border-b border-border p-5"><h2 className="font-bold text-foreground">Daftar kewajiban per kontributor</h2><p className="mt-1 text-xs text-foreground/55">Klik nama untuk melihat transaksi, menghitung total, dan mencatat transfer manual.</p></div><div className="divide-y divide-border">{contributors.map(item => <Link key={item.id} href={`/admin/lazsip/kontributor/${item.id}`} className="flex flex-wrap items-center gap-4 p-5 transition-colors hover:bg-foreground/5"><span className="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-lazsip-primary-50 text-lazsip-primary-700"><WalletCards size={19}/></span><span className="min-w-0 flex-1"><strong className="block truncate text-sm text-foreground">{item.name}</strong><small className="mt-1 block text-xs text-foreground/55">{item.referralCode} · {item.isActive ? "Aktif" : "Nonaktif"}</small></span><span className="text-right"><strong className="block text-sm text-foreground">{formatRupiah(Number(item.commissionDue || 0))}</strong><small className="text-xs text-foreground/55">belum ditransfer</small></span><ArrowUpRight size={17} className="text-foreground/45"/></Link>)}{contributors.length === 0 && <p className="p-8 text-center text-sm text-foreground/55">Belum ada kontributor.</p>}</div></section>
  </div>;
}
