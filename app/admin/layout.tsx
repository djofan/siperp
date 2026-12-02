import type { ReactNode } from "react";
import { ModuleTransition } from "@/components/admin-shell/ModuleTransition";
import {getSession} from '@/lib/auth';
import {redirect} from 'next/navigation';

export default async function AdminLayout({ children }: { children: ReactNode }) {
  const session=await getSession();
  if(session?.panelRedirect==='/lazsip/kontributor')redirect('/lazsip/kontributor');
  return <ModuleTransition>{children}</ModuleTransition>;
}
