import "server-only";
import { apiCollection, apiRequest } from "@/lib/api";
import { getSession } from "@/lib/auth";
import { redirect } from "next/navigation";
import type { LazsipContributor, ContributorTransaction } from "@/contracts/modules/lazsipContributors";
export async function requireContributorAdmin(){const session=await getSession();if(!session)redirect('/admin/login');if(!session.isSuperadmin&&session.moduleRoles?.lazsip!=="admin")redirect('/admin?error=forbidden');}
export async function listContributors(){await requireContributorAdmin();return apiCollection<LazsipContributor>('lazsip/contributors');}
export async function getContributor(id:string){await requireContributorAdmin();return apiRequest<LazsipContributor>(`lazsip/contributors/${encodeURIComponent(id)}`);}
export async function getContributorTransactions(id:string){await requireContributorAdmin();return apiCollection<ContributorTransaction>(`lazsip/contributors/${encodeURIComponent(id)}/transactions`);}
