import 'server-only';
import {cache} from 'react';
import {cookies} from 'next/headers';
import {redirect} from 'next/navigation';
import {apiRequest,ApiError} from '@/lib/api';
import {SESSION_COOKIE_NAME} from '@/lib/session';
import type {ContributorOverview,OwnContributorTransaction,ContributorPayout,ContributorProof} from '@/contracts/modules/lazsipContributors';
export interface PortalPage<T>{data:T[];current_page:number;last_page:number;total:number}
export const getContributorAccess=cache(async():Promise<{name:string;loginCode:string}|null>=>{
 if(!(await cookies()).has(SESSION_COOKIE_NAME))return null;
 try{return await apiRequest('lazsip/contributor/me/access');}catch(error){if(error instanceof ApiError&&[401,403,404].includes(error.status))return null;throw error;}
});
export const requireContributorPortal=cache(async()=>{
 if(!await getContributorAccess())redirect('/lazsip/kontributor/masuk');
 return apiRequest<ContributorOverview>('lazsip/contributor/me');
});
export async function contributorPortalData(){
 const overview=await requireContributorPortal();
 const [transactions,payouts,proofs]=await Promise.all([
  apiRequest<PortalPage<OwnContributorTransaction>>('lazsip/contributor/me/transactions',{},false),
  apiRequest<PortalPage<ContributorPayout>>('lazsip/contributor/me/payouts',{},false),
  apiRequest<PortalPage<ContributorProof>>('lazsip/contributor/me/proofs',{},false),
 ]);return {overview,transactions,payouts,proofs};
}
