import "server-only";
import { apiRequest } from "@/lib/api";
import type { FinanceAccountPage } from "@/contracts/modules/keuangan";

export function getFinanceAccounts(search: string, page: string) {
  return apiRequest<FinanceAccountPage>("keuangan/accounts?" + new URLSearchParams({ search, page }));
}
