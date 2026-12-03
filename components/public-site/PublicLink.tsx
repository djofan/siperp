"use client";

import Link from 'next/link';
import type { ComponentProps } from 'react';
import { publicHref } from '@/lib/public-sites';

/** Shared public navigation; authentication and API requests keep their own paths. */
export default function PublicLink({ href, ...props }: ComponentProps<typeof Link>) {
  return <Link {...props} href={typeof href === 'string' ? publicHref(href) : href} />;
}
