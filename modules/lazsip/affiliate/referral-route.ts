import { apiRequest, ApiError } from "@/lib/api";

export async function GET(request: Request, { params }: { params: Promise<{ code: string; type?: string }> }) {
  const { code, type } = await params;
  const failure = (status: number) => new Response(status === 404 ? "Link referral tidak tersedia atau sudah dinonaktifkan." : "Link belum dapat diperiksa. Silakan coba lagi.", {
    status, headers: { "Content-Type": "text/plain; charset=utf-8", "Cache-Control": "no-store" },
  });
  if (!/^[A-Za-z0-9-]{4,40}$/.test(code)) return failure(404);
  try {
    const referral = await apiRequest<{ referralCode: string; referralToken: string }>(`lazsip/contributors/referrals/${encodeURIComponent(code)}`);
    const destination = new URL(type === "zakat" ? "/lazsip/zakat" : "/lazsip/donasi", request.url);
    destination.searchParams.set("ref", referral.referralCode);
    destination.searchParams.set("refToken", referral.referralToken);
    // Relative Location keeps the browser's real origin/port, including behind a
    // reverse proxy. request.url can contain Next's internal listening address.
    const response = new Response(null, { status: 307, headers: {
      Location: destination.pathname + destination.search + destination.hash,
    } });
    response.headers.set("Cache-Control", "no-store");
    response.headers.set("Referrer-Policy", "same-origin");
    return response;
  } catch (error) { return failure(error instanceof ApiError && error.status === 404 ? 404 : 503); }
}
