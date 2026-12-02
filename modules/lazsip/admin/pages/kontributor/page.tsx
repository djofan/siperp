import Link from 'next/link';
import {listContributors} from '@/modules/lazsip/api/contributors';
import {ContributorList} from '@/modules/lazsip/components/admin/ContributorList';
import {AdminPageHeader} from '@/modules/lazsip/components/admin/AdminPageHeader';
export default async function Page(){const contributors=await listContributors();return <div><AdminPageHeader title="Kontributor" description="Kelola identitas, dokumen, kode referral, dan pembayaran bagian kontributor LAZSIP." action={<Link href="/admin/lazsip/kontributor/baru" className="rounded-full bg-lazsip-primary-900 px-5 py-3 text-sm font-semibold text-white">+ Tambah kontributor</Link>}/><ContributorList contributors={contributors}/></div>}
