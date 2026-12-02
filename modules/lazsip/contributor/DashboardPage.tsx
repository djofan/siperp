import {contributorPortalData} from '@/modules/lazsip/api/contributorPortal';
import {ContributorShell} from '@/modules/lazsip/components/contributor/ContributorShell';
import {ContributorDashboard} from '@/modules/lazsip/components/contributor/ContributorDashboard';
export default async function Page(){const data=await contributorPortalData();return <ContributorShell name={data.overview.name} code={data.overview.loginCode}><ContributorDashboard {...data}/></ContributorShell>;}
