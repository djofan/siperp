"use client";
import Link from 'next/link';
import {useRouter} from 'next/navigation';
import {useState,type ReactNode} from 'react';
import {LogOut,ArrowUpRight} from 'lucide-react';
import {LazsipMark} from '@/modules/lazsip/components/LazsipMark';
import styles from './ContributorDashboard.module.css';
export function ContributorShell({name,code,children}:{name:string;code:string;children:ReactNode}){
 const router=useRouter();const [busy,setBusy]=useState(false);const [error,setError]=useState('');
 async function logout(){if(busy)return;setBusy(true);setError('');try{const r=await fetch('/api/auth/logout',{method:'POST'});if(!r.ok)throw Error();router.replace('/lazsip/kontributor/masuk');router.refresh();}catch{setError('Belum dapat keluar. Coba lagi.');setBusy(false);}}
 return <div className={styles.shell}>
  <header className={styles.header}><div className={styles.headerInner}>
   <Link href="/lazsip/kontributor" className={styles.brand}><LazsipMark size={36}/><span>LAZSIP<small>RUANG KONTRIBUTOR</small></span></Link>
   <div className={styles.headerActions}><Link href="/lazsip" aria-label="Website LAZSIP" className={styles.website}><span>Website LAZSIP</span><ArrowUpRight size={15}/></Link><div className={styles.identity}><span className={styles.avatar} aria-hidden="true">{name.trim().split(/\s+/).slice(0,2).map(word=>word[0]).join('').toUpperCase()}</span><span><strong>{name}</strong><small>{code} · Kontributor</small></span></div><button type="button" disabled={busy} onClick={logout} aria-label={busy?"Keluar...":"Keluar"} title="Keluar dari akun" className={styles.logout}><LogOut size={15}/><span>{busy?'Keluar...':'Keluar'}</span></button></div>
  </div></header>
  {error&&<p role="alert" className={styles.logoutError}>{error}</p>}
  <main id="contributor-content" className={styles.main}>{children}</main>
  <footer className={styles.footer}><span>LAZSIP · Ruang Kontributor</span><Link href="/lazsip">Kembali ke website LAZSIP ↗</Link></footer>
 </div>;
}
