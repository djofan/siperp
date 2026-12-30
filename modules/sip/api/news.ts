import { apiRequest, apiCollection, ApiError } from "@/lib/api";
import type { SipNews } from "@/contracts/modules/sip";

export async function listNewsForAdmin(division?: string) { return apiCollection<SipNews>(`sip/admin/news${division ? `?division=${encodeURIComponent(division)}` : ""}`); }
export async function listPublishedNews(division?: string) { return apiCollection<SipNews>(`sip/news${division ? `?division=${encodeURIComponent(division)}` : ""}`); }
export async function getNewsById(id: string) {
  try { return await apiRequest<SipNews>(`sip/admin/news/${encodeURIComponent(id)}`); }
  catch (error) { if (error instanceof ApiError && error.status === 404) return null; throw error; }
}
export async function getPublishedNewsById(id: string, division?: string) {
  try { return await apiRequest<SipNews>(`sip/news/${encodeURIComponent(id)}${division ? `?division=${encodeURIComponent(division)}` : ""}`); }
  catch (error) { if (error instanceof ApiError && error.status === 404) return null; throw error; }
}
