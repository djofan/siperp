"use client";

import { describeApiProblem } from "@/lib/api-problem";
import { useRef } from "react";

import { useMemo, useState, type FormEvent } from "react";
import { useRouter } from "next/navigation";
import { GatewayHandoff } from "@/modules/payment/components/GatewayHandoff";
import { formatRupiah } from "@/modules/lazsip/components/format";
import { calculateFee } from "@/modules/lazsip/api/feeCalculation";
import { applyUniqueCode } from "@/modules/lazsip/api/uniqueCode";
import { normalizeDonorPhone, normalizeDonorEmail } from "@/modules/payment/api/donorIdentity";

const QUICK_NOMINAL = [50_000, 100_000, 250_000, 500_000, 1_000_000];

interface FeeRef {
  method: string;
  feeAmount: number | null;
  feePercentage: number | null;
}

export function DonationForm({ campaignId, uniqueCode, feeRefs, initialReferralCode, referralToken }: { campaignId: string; uniqueCode: string; feeRefs: FeeRef[]; initialReferralCode?: string; referralToken?: string }) {
  const router = useRouter();
  const [transactionId, setTransactionId] = useState<string | null>(null);
  const checkoutKey = useRef<string | null>(null);
  const [nominal, setNominal] = useState("");
  const [paymentMethod, setPaymentMethod] = useState(feeRefs[0]?.method ?? "");
  const [coversFee, setCoversFee] = useState(true);
  const [anonim, setAnonim] = useState(false);
  const [nama, setNama] = useState("");
  const [kontak, setKontak] = useState("");
  const [email, setEmail] = useState("");
  const [referralCode, setReferralCode] = useState(initialReferralCode ?? "");
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const nominalNumber = Number(nominal.replace(/[^0-9]/g, "")) || 0;
  const method = feeRefs.find((m) => m.method === paymentMethod) ?? null;
  const isIpaymu = paymentMethod === "iPaymu" || paymentMethod === "iPaymu Sandbox";

  // Nominal yang beneran ditagih ke donatur sudah termasuk kode unik campaign (dibulatkan ke
  // atas dulu kalau perlu) — lihat modules/lazsip/api/uniqueCode.ts. Ditampilkan di sini biar
  // donatur gak kaget total di halaman pembayaran beda dari yang diketik.
  const codedAmount = nominalNumber > 0 ? applyUniqueCode(nominalNumber, uniqueCode) : 0;

  const { fee, total } = useMemo(() => {
    const feeAmount = isIpaymu ? 0 : calculateFee(method, codedAmount);
    return { fee: feeAmount, total: codedAmount + (coversFee ? feeAmount : 0) };
  }, [codedAmount, method, coversFee, isIpaymu]);

  function handleNominalChange(e: React.ChangeEvent<HTMLInputElement>) {
    setNominal(e.target.value.replace(/[^0-9]/g, ""));
  }

  async function handleSubmit(e: FormEvent) {
    e.preventDefault();
    if (submitting) return;
    if (nominalNumber <= 0 || !method) {
      setError(!method ? "Metode pembayaran belum tersedia. Silakan hubungi pengelola." : "Masukkan nominal donasi terlebih dahulu.");
      return;
    }
    if (!nama.trim()) {
      setError("Nama wajib diisi.");
      return;
    }
    const phoneValid = kontak.trim() ? normalizeDonorPhone(kontak) : null;
    const emailValid = email.trim() ? normalizeDonorEmail(email) : null;
    if (kontak.trim() && !phoneValid) {
      setError("Nomor WhatsApp tidak valid.");
      return;
    }
    if (email.trim() && !emailValid) {
      setError("Alamat email tidak valid.");
      return;
    }
    if (!phoneValid && !emailValid) {
      setError("Isi minimal salah satu: nomor WhatsApp atau email.");
      return;
    }
    setError(null);
    setSubmitting(true);

    try {
      const response = await fetch("/api/payment/checkout", {
        method: "POST",
        headers: { "Content-Type": "application/json", "Idempotency-Key": checkoutKey.current ??= crypto.randomUUID() },
        body: JSON.stringify({
          moduleSource: "lazsip",
          sourceType: "campaign",
          sourceId: campaignId,
          fundType: "infak",
          donorName: nama.trim(),
          donorPhone: kontak,
          donorEmail: email.trim(),
          isAnonymous: anonim,
          amount: nominalNumber,
          coversFee: !isIpaymu && coversFee,
          paymentMethod,
          referralCode: referralCode.trim() || null,
          referralToken: referralToken || null,
        }),
      });

      if (!response.ok) {
        const data = await response.json().catch(() => null);
        setError(describeApiProblem(data, 0, "Gagal mengirim donasi."));
        return;
      }

      const data = await response.json();
      if (typeof data.transactionId !== "string" || !data.transactionId) {
        throw new Error("Respons checkout tidak valid.");
      }
      if (isIpaymu) setTransactionId(data.transactionId);
      else router.push(`/payment/checkout/${data.transactionId}`);
    } catch {
      setError("Gagal membuka pembayaran. Periksa koneksi lalu coba lagi.");
    } finally {
      setSubmitting(false);
    }
  }

  if (transactionId) return <GatewayHandoff key={transactionId} transactionId={transactionId} />;

  return (
    <form
      id="form"
      onSubmit={handleSubmit}
      className="scroll-mt-28 flex flex-col gap-6 rounded-3xl border border-lazsip-primary-100 bg-white p-6 sm:p-8"
    >
      <h2 className="text-xl font-extrabold tracking-tight text-lazsip-primary-900">Form Donasi</h2>

      <div className="flex flex-col gap-2.5">
        <label className="text-sm font-medium text-lazsip-primary-900">Nominal donasi</label>
        <div className="flex flex-wrap gap-2">
          {QUICK_NOMINAL.map((n) => (
            <button
              key={n}
              type="button"
              onClick={() => setNominal(String(n))}
              className={`rounded-full border px-4 py-2 text-sm font-medium transition-colors ${
                nominalNumber === n
                  ? "border-lazsip-primary-900 bg-lazsip-primary-900 text-white"
                  : "border-lazsip-primary-200 bg-white text-lazsip-primary-800 hover:border-lazsip-primary-400"
              }`}
            >
              {formatRupiah(n)}
            </button>
          ))}
        </div>
        <div className="flex items-center rounded-full border border-lazsip-primary-200 bg-white px-5 py-3 focus-within:ring-2 focus-within:ring-lazsip-primary-400">
          <span className="mr-2 text-lazsip-primary-500">Rp</span>
          <input
            inputMode="numeric"
            placeholder="Nominal lainnya"
            value={nominal ? Number(nominal).toLocaleString("id-ID") : ""}
            onChange={handleNominalChange}
            className="w-full bg-transparent text-base font-medium text-lazsip-primary-900 outline-none"
          />
        </div>
      </div>

      {!(isIpaymu && feeRefs.length === 1) && <div className="flex flex-col gap-2.5">
        <label className="text-sm font-medium text-lazsip-primary-900">Metode pembayaran</label>
        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
          {feeRefs.length === 0 && <p role="status" className="sm:col-span-2 text-sm text-lazsip-primary-800/70">Metode pembayaran belum tersedia. Silakan hubungi pengelola untuk mengaktifkannya.</p>}
          {feeRefs.map((m) => (
            <button
              key={m.method}
              type="button"
              onClick={() => setPaymentMethod(m.method)}
              className={`flex items-center justify-between rounded-2xl border px-4 py-3 text-left text-sm transition-colors ${
                paymentMethod === m.method ? "border-lazsip-primary-900 bg-lazsip-primary-50" : "border-lazsip-primary-200 bg-white hover:border-lazsip-primary-400"
              }`}
            >
              <span className="block font-semibold text-lazsip-primary-900">{m.method}</span>
              {paymentMethod === m.method && (
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} className="h-4 w-4 text-lazsip-primary-700">
                  <path strokeLinecap="round" strokeLinejoin="round" d="M5 13l4 4L19 7" />
                </svg>
              )}
            </button>
          ))}
        </div>
      </div>}

      {isIpaymu ? <p className="rounded-2xl bg-lazsip-primary-50 p-4 text-sm leading-relaxed text-lazsip-primary-800">Setelah klik bayar, Anda langsung memilih metode di iPaymu tanpa konfirmasi tambahan. Biaya mengikuti ketentuan iPaymu dan ditampilkan sebelum pembayaran.</p> : (
      <label className="flex items-start gap-3 rounded-2xl border border-lazsip-primary-100 bg-lazsip-primary-50/60 p-4">
        <input
          type="checkbox"
          checked={coversFee}
          onChange={(e) => setCoversFee(e.target.checked)}
          className="mt-0.5 h-4 w-4 rounded border-lazsip-primary-300 text-lazsip-primary-700 focus:ring-lazsip-primary-400"
        />
        <span className="text-sm text-lazsip-primary-800/80">
          Tambahkan {formatRupiah(fee)} untuk biaya transaksi agar donasi tersalurkan 100%.
        </span>
      </label>
      )}

      <div className="flex flex-col gap-4 sm:flex-row">
        <div className="flex flex-1 flex-col gap-1.5">
          <label htmlFor="donasi-nama" className="text-sm font-medium text-lazsip-primary-900">Nama<span aria-hidden="true" className="ml-1 text-red-600 dark:text-red-400">*</span></label>
          <input
            id="donasi-nama"
            required
            maxLength={191}
            autoComplete="name"
            value={nama}
            onChange={(e) => setNama(e.target.value)}
            placeholder="Nama Anda"
            className="rounded-full border border-lazsip-primary-200 bg-white px-4 py-2.5 text-sm text-lazsip-primary-900 outline-none focus:ring-2 focus:ring-lazsip-primary-400 disabled:bg-lazsip-primary-50 disabled:text-lazsip-primary-800/50"
          />
        </div>
        <div className="flex flex-1 flex-col gap-1.5">
          <label htmlFor="donasi-kontak" className="text-sm font-medium text-lazsip-primary-900">Nomor WhatsApp</label>
          <input
            id="donasi-kontak"
            type="tel"
            autoComplete="tel"
            maxLength={25}
            value={kontak}
            onChange={(e) => setKontak(e.target.value)}
            placeholder="08xxxxxxxxxx"
            className="rounded-full border border-lazsip-primary-200 bg-white px-4 py-2.5 text-sm text-lazsip-primary-900 outline-none focus:ring-2 focus:ring-lazsip-primary-400"
          />
        </div>
      </div>

      <div className="flex flex-col gap-1.5">
        <label htmlFor="donasi-email" className="text-sm font-medium text-lazsip-primary-900">Email</label>
        <input
          id="donasi-email"
          type="email"
          autoComplete="email"
          maxLength={191}
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          placeholder="nama@email.com"
          className="rounded-full border border-lazsip-primary-200 bg-white px-4 py-2.5 text-sm text-lazsip-primary-900 outline-none focus:ring-2 focus:ring-lazsip-primary-400"
        />
        <p className="text-xs text-lazsip-primary-800/50">Isi minimal salah satu: WhatsApp atau email. Email dipakai kirim kode pelacakan &amp; bisa dipakai cek riwayat donasi kapan saja.</p>
      </div>

      <div className="flex flex-col gap-1.5">
        <label htmlFor="donasi-referral" className="text-sm font-medium text-lazsip-primary-900">Kode referral kontributor <span className="font-normal text-lazsip-primary-800/50">(opsional)</span></label>
        <input id="donasi-referral" value={referralCode} readOnly={Boolean(referralToken)} maxLength={40} onChange={(e) => setReferralCode(e.target.value.toUpperCase())} placeholder="Masukkan kode jika ada" className="rounded-full border border-lazsip-primary-200 bg-white px-4 py-2.5 text-sm text-lazsip-primary-900 outline-none focus:ring-2 focus:ring-lazsip-primary-400 read-only:bg-lazsip-primary-50" />
        <p className="text-xs text-lazsip-primary-800/50">{referralToken ? "Kode referral dari link kontributor terkunci dan tidak dapat diubah." : "Kosongkan jika donasi dilakukan langsung dari website."}</p>
      </div>

      <label className="flex items-center gap-3">
        <input
          type="checkbox"
          checked={anonim}
          onChange={(e) => setAnonim(e.target.checked)}
          className="h-4 w-4 rounded border-lazsip-primary-300 text-lazsip-primary-700 focus:ring-lazsip-primary-400"
        />
        <span className="text-sm text-lazsip-primary-800/80">Sembunyikan nama saya di daftar donatur publik (Hamba Allah). Nama asli, nomor WhatsApp, dan email tetap dicatat dan hanya dapat dilihat admin.</span>
      </label>

      <div className="flex flex-col gap-2 border-t border-lazsip-primary-100 pt-4 text-sm">
        <div className="flex items-center justify-between text-lazsip-primary-800/70">
          <span>{uniqueCode ? "Nominal donasi + kode unik" : "Nominal donasi"}</span>
          <span className="font-medium text-lazsip-primary-900">{formatRupiah(codedAmount)}</span>
        </div>
        <div className="flex items-center justify-between text-lazsip-primary-800/70">
          <span>Biaya transaksi</span>
          <span className="font-medium text-lazsip-primary-900">{isIpaymu ? "Mengikuti iPaymu" : coversFee ? formatRupiah(fee) : "Ditanggung LAZSIP"}</span>
        </div>
        <div className="flex items-center justify-between border-t border-lazsip-primary-100 pt-2 text-base font-bold text-lazsip-primary-900">
          <span>{isIpaymu ? "Nominal diteruskan ke iPaymu" : "Total pembayaran"}</span>
          <span>{formatRupiah(total)}</span>
        </div>
        {nominalNumber > 0 && uniqueCode && (
          <p className="text-xs leading-relaxed text-lazsip-primary-800/50">
            Nominal otomatis ditambah kode unik campaign (belakangnya jadi {uniqueCode}) supaya donasi Anda mudah dikenali saat verifikasi.
          </p>
        )}
      </div>

      {error && <p role="alert" className="text-sm text-red-600">{error}</p>}

      <button
        type="submit"
        disabled={submitting || nominalNumber <= 0 || !method}
        className="inline-flex items-center justify-center rounded-full bg-lazsip-primary-900 px-6 py-3.5 text-sm font-semibold text-white transition-colors hover:bg-lazsip-primary-800 disabled:cursor-not-allowed disabled:opacity-50"
      >
        {submitting ? "Memproses..." : `Donasi ${nominalNumber > 0 ? formatRupiah(total) : "Sekarang"}`}
      </button>
    </form>
  );
}
