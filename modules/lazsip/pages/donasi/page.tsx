import { listCampaigns } from "@/modules/lazsip/api/campaigns";
import { CampaignCard } from "@/modules/lazsip/components/CampaignCard";
import { BackLink } from "@/modules/lazsip/components/ui/BackLink";
import { PageIntroRow } from "@/modules/lazsip/components/ui/PageIntroRow";

export default async function LazsipDonasiPage({ searchParams }: { searchParams: Promise<{ ref?: string; refToken?: string }> }) {
  // Campaign yang tombol donasinya dimatikan admin tetap ditampilkan (cuma tombolnya
  // yang jadi badge "Selesai") — lihat catatan yang sama di DonasiSection.tsx.
  const campaigns = await listCampaigns();
  const query = await searchParams;
  const referralQuery = query.ref && query.refToken ? `?ref=${encodeURIComponent(query.ref)}&refToken=${encodeURIComponent(query.refToken)}` : "";

  return (
    <div className="mx-auto max-w-6xl px-4 pb-20 pt-28 sm:px-6 sm:pt-32">
      <PageIntroRow>
      <BackLink href="/lazsip#donasi">Kembali ke Beranda</BackLink>

      <span className="mb-4 mt-6 inline-flex items-center rounded-full bg-lazsip-primary-50 px-4 py-1.5 text-xs font-bold uppercase tracking-wide text-lazsip-primary-800">
        Donasi
      </span>
      </PageIntroRow>
      <h1 className="text-balance text-[2rem] font-extrabold leading-[1.15] tracking-tight text-lazsip-primary-900 sm:text-5xl">
        Semua Campaign Donasi
      </h1>
      <p className="mt-3 max-w-xl text-base leading-relaxed text-lazsip-secondary-700 sm:text-lg">
        Salurkan donasi Anda untuk campaign pilihan dan pantau perkembangan dananya secara real-time.
      </p>

      <div className="mt-10 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
        {campaigns.map((item) => (
          <CampaignCard key={item.id} id={item.id} title={item.title} description={item.description} image={item.image} targetAmount={item.targetAmount} currentAmount={item.currentAmount} donorCount={item.donorCount} status={item.status} referralQuery={referralQuery} />
        ))}
      </div>

      {campaigns.length === 0 && <p className="mt-8 text-sm text-lazsip-primary-800/60">Belum ada campaign donasi.</p>}
    </div>
  );
}
