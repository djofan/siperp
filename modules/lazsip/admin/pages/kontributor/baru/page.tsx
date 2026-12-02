import Link from 'next/link';
import {requireContributorAdmin} from '@/modules/lazsip/api/contributors';
import {ContributorForm} from '@/modules/lazsip/components/admin/ContributorForm';
import {AdminPageHeader} from '@/modules/lazsip/components/admin/AdminPageHeader';
export default async function Page(){await requireContributorAdmin();return <div><Link href="/admin/lazsip/kontributor" className="mb-5 inline-block text-sm text-foreground/60">← Semua kontributor</Link><AdminPageHeader title="Tambah kontributor" description="Kode dan link referral dibuat otomatis setelah data disimpan."/><ContributorForm/></div>}
