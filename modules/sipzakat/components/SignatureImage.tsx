'use client';

import { useState } from 'react';
import Image from 'next/image';
import s from '../receipt.module.css';

export default function SignatureImage({incomeId}: {incomeId: string}) {
  const [unavailable, setUnavailable] = useState(false);
  if (unavailable) return <small>Tanda tangan belum tersedia</small>;

  return <Image src={`/api/sipzakat/incomes/${encodeURIComponent(incomeId)}/signature`}
    alt="Stempel LAZSIP dan tanda tangan Muhamad Irfandi" width={144} height={144}
    unoptimized loading="eager" className={s.signatureStamp} onError={() => setUnavailable(true)}/>;
}
