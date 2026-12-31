import {StructuredData} from '@/components/seo/StructuredData';
import {publicContentGraph} from '@/lib/seo/structured-data';
import columnStyles from "@/modules/lazsip/components/sections/CampaignDetailColumns.module.css";
import { notFound } from "next/navigation";
import { getCampaignById, listCampaigns } from "@/modules/lazsip/api/campaigns";
import { listCheckoutMethods as listPaymentFeeRefs } from "@/modules/lazsip/api/paymentFees";
import { formatRupiah } from "@/modules/lazsip/components/format";
import { ImagePlaceholder } from "@/modules/lazsip/components/ui/ImagePlaceholder";
import { ProgressBar } from "@/modules/lazsip/components/ui/ProgressBar";
import { BackLinkGroup } from "@/modules/lazsip/components/ui/BackLinkGroup";
import { CampaignCard } from "@/modules/lazsip/components/CampaignCard";
import { RelatedCardsRow } from "@/modules/lazsip/components/ui/RelatedCardsRow";
import { CampaignDetailColumns } from "@/modules/lazsip/components/sections/CampaignDetailColumns";
import { CampaignGallery } from "@/modules/lazsip/components/CampaignGallery";

export default async function LazsipDonasiDetailPage({
  params,
  searchParams,
}: {
  params: Promise<{ id: string }>;
  searchParams: Promise<{ ref?: string; refToken?: string }>;
}) {
  const { id } = await params;
  const { ref, refToken } = await searchParams;
  const referralQuery = ref && refToken
    ? `?ref=${encodeURIComponent(ref)}&refToken=${encodeURIComponent(refToken)}`
    : "";
  const [campaign, feeRefs] = await Promise.all([getCampaignById(id), listPaymentFeeRefs()]);

  if (!campaign) {
    notFound();
  }

  const percent = campaign.targetAmount ? (campaign.currentAmount / campaign.targetAmount) * 100 : 0;
  const allCampaigns = await listCampaigns();
  const otherCampaigns = allCampaigns.filter((c) => c.id !== id && c.status === "active").slice(0, 3);

  return (
    <div className="mx-auto max-w-6xl px-4 pb-20 pt-28 sm:px-6 sm:pt-32">
      <StructuredData data={publicContentGraph({brand:'lazsip',path:`/lazsip/donasi/${id}`,title:campaign.title,description:campaign.description,image:campaign.image,listPath:'/lazsip/donasi',listTitle:'Donasi & Infak'})}/>
      <BackLinkGroup homeHref="/lazsip#donasi" listHref="/lazsip/donasi" listLabel="Semua Donasi" />

      <h1 className="mb-8 mt-6 text-balance text-[2rem] font-extrabold leading-[1.15] tracking-tight text-lazsip-primary-900 sm:text-4xl">
        {campaign.title}
      </h1>

      <CampaignDetailColumns
        campaignId={campaign.id}
        uniqueCode={campaign.uniqueCode}
        feeRefs={feeRefs}
        isActive={campaign.status === "active"}
        initialReferralCode={typeof ref === "string" ? ref.slice(0, 40) : undefined}
        referralToken={typeof refToken === "string" ? refToken : undefined}
        articleTop={
          <>
            <div className={columnStyles.media}>
            <ImagePlaceholder variant="campaign" src={campaign.image} alt={campaign.title} naturalSize className={`w-full rounded-3xl ${campaign.image ? "" : "aspect-[21/9]"}`} />

            <div className="mt-8 rounded-2xl border border-lazsip-primary-100 bg-lazsip-primary-50/60 p-6">
              {campaign.targetAmount > 0 && <ProgressBar percent={percent} />}
              <div className="mt-3 flex items-center justify-between text-sm text-lazsip-primary-800/70">
                <span className="text-base font-bold text-lazsip-primary-800">{formatRupiah(campaign.currentAmount)}</span>
                <span>{campaign.targetAmount > 0 ? `dari ${formatRupiah(campaign.targetAmount)}` : "Terkumpul · Tanpa target nominal"}</span>
              </div>
            </div>

            </div>
            <div className={columnStyles.description}>
              <p className="whitespace-pre-line text-sm leading-relaxed text-lazsip-primary-900/80">{campaign.description}</p>
            </div>
          </>
        }
      />

      <CampaignGallery photos={campaign.documentationPhotos??[]} title={campaign.title}/>

      {otherCampaigns.length > 0 && (
        <div className="mt-16 border-t border-lazsip-primary-100 pt-12">
          <h2 className="text-xl font-extrabold tracking-tight text-lazsip-primary-900 sm:text-2xl">Campaign Lainnya</h2>
          <RelatedCardsRow
            items={otherCampaigns}
            renderItem={(c) => (
              <CampaignCard id={c.id} title={c.title} description={c.description} image={c.image} targetAmount={c.targetAmount} currentAmount={c.currentAmount} donorCount={c.donorCount} status={c.status} referralQuery={referralQuery} />
            )}
          />
        </div>
      )}
    </div>
  );
}
