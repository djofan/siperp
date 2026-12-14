import { notFound, redirect } from "next/navigation";
import type { FinanceAccountPage } from "@/contracts/modules/keuangan";
import { getSession } from "@/lib/auth";
import { ApiError } from "@/lib/api";
import { getFinanceAccounts } from "../api/accounts";
import { FinanceAccounts } from "../components/FinanceAccounts";

export default async function AccountsPage({ searchParams }: {
  searchParams: Promise<{ search?: string; page?: string }>;
}) {
  const session = await getSession();
  if (!session) redirect("/admin/login");
  if (!session.isSuperadmin) notFound();
  const query = await searchParams;
  const search = typeof query.search === "string" ? query.search : "";
  const page = typeof query.page === "string" ? query.page : "1";
  let data: FinanceAccountPage;
  try {
    data = await getFinanceAccounts(search, page);
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) redirect("/admin/login");
    if (error instanceof ApiError && [403, 404].includes(error.status)) notFound();
    throw error;
  }
  return <FinanceAccounts data={data} search={search}/>;
}
