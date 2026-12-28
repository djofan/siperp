import { splitLines } from "@/modules/sip/api/siteContent";
import { SectionHeading, AccentTitle } from "@/modules/sip/components/ui/SectionHeading";
import { formatNumber } from "@/modules/sip/components/format";

// Tampil/sembunyi (termasuk saat data masih kosong) diputuskan di halaman lewat jangkauanHasData().
export function JangkauanBantuanSection({ content }: { content: Record<string, string> }) {
  const formatCount = (value: string | undefined) => {
    const normalized = value?.trim() ?? "";
    const match = normalized.match(/^(\d{1,3}(?:\.\d{3})*|\d+)\s*(\+)?$/);
    if (!match) return "0";
    const count = Number(match[1].replaceAll(".", ""));
    return Number.isSafeInteger(count) ? `${formatNumber(count)}${match[2] ?? ""}` : "0";
  };
  const verifikatorCount = formatCount(content.verifikatorCount);
  const kotaCount = formatCount(content.kotaCount);
  const provinsiCount = formatCount(content.provinsiCount);
  const kotaList = splitLines(content.kotaList);
  const stats = [
    { value: verifikatorCount, label: "Verifikator SIP", icon: "M16 20v-1.5a4.5 4.5 0 0 0-4.5-4.5h-3A4.5 4.5 0 0 0 4 18.5V20m6-9a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm5.5-5.5a3 3 0 0 1 0 5.8M16 14.2a4.5 4.5 0 0 1 4 4.3V20" },
    { value: kotaCount, label: "Kota/Kabupaten", icon: "M12 21s6-5.2 6-11a6 6 0 1 0-12 0c0 5.8 6 11 6 11Z M12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z" },
    { value: provinsiCount, label: "Provinsi", icon: "M4 5.5 9 3l6 2.5L20 3v15.5L15 21l-6-2.5-5 2.5V5.5Z M9 3v15.5M15 5.5V21" },
  ];

  return (
    <section id="jangkauan-bantuan" className="sip-band-tint py-14 sm:py-20">
      <div data-reveal className="mx-auto max-w-6xl px-4 sm:px-6">
        <SectionHeading
          eyebrow={content.eyebrow}
          title={<AccentTitle text={content.title} />}
          description={content.description}
        />

        <div className="mt-8 grid grid-cols-1 gap-4 sm:mt-10 sm:grid-cols-3">
          {stats.map((stat) => (
            <div key={stat.label} className="rounded-3xl bg-white p-7 shadow-[0_1px_2px_rgba(33,53,4,0.04),0_8px_24px_-12px_rgba(33,53,4,0.12)]">
              <span className="mb-6 flex h-11 w-11 items-center justify-center rounded-2xl bg-sip-primary-50 text-sip-primary-700">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round" className="h-5 w-5" aria-hidden="true">
                  <path d={stat.icon} />
                </svg>
              </span>
              <p className="text-4xl font-bold tracking-tight text-sip-primary-900 sm:text-5xl">{stat.value}</p>
              <p className="mt-2 text-sm text-sip-primary-900/55">{stat.label}</p>
            </div>
          ))}
        </div>

        {kotaList.length > 0 && (
          <div className="mt-5 rounded-3xl bg-white p-7 shadow-[0_1px_2px_rgba(33,53,4,0.04),0_8px_24px_-12px_rgba(33,53,4,0.12)]">
            <h3 className="mb-4 text-xs font-semibold uppercase tracking-[0.18em] text-sip-primary-600">Wilayah Terjangkau</h3>
            <div className="flex flex-wrap gap-2">
              {kotaList.map((kota) => (
                <span
                  key={kota}
                  className="rounded-full bg-sip-primary-50 px-3.5 py-1.5 text-xs font-medium text-sip-primary-800"
                >
                  {kota}
                </span>
              ))}
            </div>
          </div>
        )}
      </div>
    </section>
  );
}
