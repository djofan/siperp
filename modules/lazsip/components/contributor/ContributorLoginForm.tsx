"use client";
import {useState,type FormEvent} from 'react';
import {useRouter} from 'next/navigation';
import Link from 'next/link';
import {ArrowLeft,ArrowRight,ArrowUpRight,ChartNoAxesCombined,Check,Eye,EyeOff,Headphones,KeyRound,Link2,LoaderCircle,LockKeyhole,ShieldCheck,Wallet} from 'lucide-react';
import {ORGANIZATION_CONTACT} from '@/lib/organization-contact';
import styles from './ContributorLogin.module.css';
import {LazsipMark} from '@/modules/lazsip/components/LazsipMark';
import {describeApiProblem} from '@/lib/api-problem';

export function ContributorLoginForm(){
 const router=useRouter();const [show,setShow]=useState(false);const [busy,setBusy]=useState(false);const [error,setError]=useState('');
 async function submit(e:FormEvent<HTMLFormElement>){e.preventDefault();if(busy)return;const form=new FormData(e.currentTarget);setBusy(true);setError('');
  try{const r=await fetch('/api/lazsip/contributor/sessions',{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json'},body:JSON.stringify({code:String(form.get('code')).trim().toUpperCase(),password:form.get('password'),remember:form.get('remember')==='on'})});const b=await r.json().catch(()=>null);if(!r.ok)throw Error(describeApiProblem(b,r.status));router.replace('/lazsip/kontributor');router.refresh();}
  catch(e){setError(e instanceof Error?e.message:'Belum dapat masuk. Periksa koneksi dan coba lagi.');}finally{setBusy(false);}}
 return <main className={styles.page}>
  <div className={styles.background} aria-hidden="true"/>
  <div className={styles.container}>
   <header className={styles.topbar}><Link href="/lazsip" className={styles.brand}><LazsipMark size={38}/><span>LAZSIP<small>RUANG KONTRIBUTOR</small></span></Link><Link href="/lazsip" className={styles.back}><ArrowLeft size={15}/>Website LAZSIP</Link></header>
   <div className={styles.card}>
    <aside className={styles.story}>
     <div className={styles.contours} aria-hidden="true"><span/><span/><span/></div>
     <div className={styles.storyContent}>
      <span className={styles.eyebrow}><span/>BERSAMA MENEBAR KEBAIKAN</span>
      <h2>Setiap ajakan,<br/> ada <em>kebaikan</em><br/> yang bergerak.</h2>
      <p className={styles.intro}>Satu ruang untuk melihat perjalanan kontribusi Anda bersama LAZSIP, dari ajakan pertama hingga zakat yang ditunaikan.</p>
      <div className={styles.features}>
       <div><span className={styles.featureIcon}><Link2 size={19}/></span><span><strong>Bagikan ajakan Anda</strong><small>Temukan kode dan link referral pribadi.</small></span></div>
       <div><span className={styles.featureIcon}><ChartNoAxesCombined size={19}/></span><span><strong>Pantau pencapaian</strong><small>Lihat transaksi zakat dan performa bulanan.</small></span></div>
       <div><span className={styles.featureIcon}><Wallet size={19}/></span><span><strong>Cek bagian Anda</strong><small>Pantau perhitungan bagian dan status pembayarannya.</small></span></div>
      </div>
     </div>
     <div className={styles.trust}><ShieldCheck size={19}/><p>Ruang pribadi Anda.<br/><span>Data hanya untuk Anda dan pengelola berwenang.</span></p></div>
    </aside>
    <section className={styles.login} aria-labelledby="contributor-login-title">
     <div className={styles.loginHeading}><span className={styles.keyIcon}><KeyRound size={22}/></span><span className={styles.access}><LockKeyhole size={12}/>AKSES KONTRIBUTOR</span></div>
     <p className={styles.welcome}>Selamat datang kembali</p><h1 id="contributor-login-title">Masuk Kontributor</h1><p className={styles.subtitle}>Lanjutkan langkah baik Anda. Masuk dengan akun yang telah dibuat oleh admin LAZSIP.</p>
     <form onSubmit={submit} className={styles.form}>
      <fieldset disabled={busy}>
       <div className={styles.field}><label htmlFor="contributor-login-code">Kode akun <span>*</span></label><input id="contributor-login-code" name="code" required maxLength={32} autoComplete="username" autoCapitalize="characters" spellCheck={false} placeholder="Contoh: KZ001" aria-describedby="contributor-code-help" className={styles.code}/><p id="contributor-code-help">Gunakan <strong>kode login</strong> dari admin, bukan kode referral.</p></div>
       <div className={styles.field}><label htmlFor="contributor-login-password">Password <span>*</span></label><div className={styles.password}><input id="contributor-login-password" name="password" required maxLength={72} type={show?'text':'password'} autoComplete="current-password" placeholder="Masukkan password Anda"/><button type="button" aria-label={show?'Sembunyikan password':'Tampilkan password'} aria-pressed={show} onClick={()=>setShow(v=>!v)}>{show?<EyeOff size={18}/>:<Eye size={18}/>}</button></div></div>
       <label className={styles.remember}><input name="remember" type="checkbox"/><span>Ingat saya di perangkat ini</span></label>
       {error&&<p role="alert" className={styles.error}>{error}</p>}
       <button disabled={busy} className={styles.submit}>{busy?<><LoaderCircle size={18} className={styles.spinner}/>Memeriksa akun...</>:<>Masuk dashboard<ArrowRight size={18}/></>}</button>
      </fieldset>
     </form>
     <div className={styles.help}><span className={styles.helpIcon}><Headphones size={20}/></span><div><h2>Belum punya akun atau lupa password?</h2><p>Admin LAZSIP membantu pembuatan akun dan pengaturan ulang password.</p><a href={`${ORGANIZATION_CONTACT.whatsappUrl}?text=${encodeURIComponent('Assalamu’alaikum, saya membutuhkan bantuan akses akun kontributor LAZSIP.')}`} target="_blank" rel="noopener noreferrer">Hubungi pengelola<ArrowUpRight size={14}/></a></div></div>
     <p className={styles.secure}><Check size={13}/>Kode akun dan password dikelola oleh admin LAZSIP.</p>
    </section>
   </div>
   <footer className={styles.footer}><span>Solidaritas Insan Peduli · LAZSIP</span><span>Setiap ajakan berarti.</span></footer>
  </div>
 </main>;
}
