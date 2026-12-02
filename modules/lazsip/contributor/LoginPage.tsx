import {redirect} from 'next/navigation';
import {getContributorAccess} from '@/modules/lazsip/api/contributorPortal';
import {ContributorLoginForm} from '@/modules/lazsip/components/contributor/ContributorLoginForm';
export default async function Page(){if(await getContributorAccess())redirect('/lazsip/kontributor');return <ContributorLoginForm/>;}
