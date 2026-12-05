/** Public domain routing is opt-in; never infer a canonical origin from forwarded headers. */
export const PUBLIC_SITE_ORIGINS = {
  sip: 'https://insanpeduli.org',
  lazsip: 'https://lazsip.or.id',
} as const;

export function publicSitesEnabled() {
  return process.env.NEXT_PUBLIC_PUBLIC_DOMAINS_ENABLED === 'true';
}

export function erpOrigin(): string {
  const url = new URL(process.env.NEXT_PUBLIC_SITE_URL || process.env.SITE_URL || 'https://erp.lazsip.or.id');
  if (!['https:', 'http:'].includes(url.protocol) || url.username || url.password) {
    throw Error('SITE_URL harus berupa origin HTTP(S) publik tanpa kredensial.');
  }
  // The operational origin must stay separate from both public roots.
  if (publicSitesEnabled() && Object.values(PUBLIC_SITE_ORIGINS).some(origin => new URL(origin).hostname === url.hostname)) {
    throw Error('SITE_URL tetap memakai domain ERP saat domain publik dipisahkan.');
  }
  return url.origin;
}

export function hostnameOf(host: string | null): string | null {
  if (!host || !/^[a-z0-9.-]+(?::[0-9]{1,5})?$/i.test(host)) return null;
  return host.toLowerCase().replace(/:[0-9]+$/, '').replace(/\.$/, '');
}

export function publicOriginForHost(host: string | null): string | null {
  if (!publicSitesEnabled()) return erpOrigin();
  const hostname = hostnameOf(host);
  for (const origin of Object.values(PUBLIC_SITE_ORIGINS)) {
    const expected = new URL(origin).hostname;
    if (hostname === expected || hostname === `www.${expected}`) return origin;
  }
  return hostname === new URL(erpOrigin()).hostname ? erpOrigin() : null;
}

const LAZSIP_SECTIONS = new Set([
  'zakat', 'zakat-bogor', 'donasi', 'berita', 'artikel', 'program',
  'penyaluran-bantuan', 'kontak', 'faq', 'terms-and-conditions', 'refund-policy',
  'kegiatan', 'transparansi',
]);
const SIP_SECTIONS = new Set([
  'tentang-kami', 'layanan', 'program-bantuan', 'berita', 'penyaluran-bantuan',
  'laporan', 'kontak', 'pertanyaan-umum',
]);

/** Relative beforeFiles rules avoid proxying TLS back to the plain-HTTP Next port. */
export function publicSiteRewrites() {
  if (!publicSitesEnabled()) return [];
  const has = [{ type: 'host' as const, value: '(?:www\\.)?lazsip\\.or\\.id\\.?' }];
  return [
    { source: '/', destination: '/lazsip', has },
    ...[...LAZSIP_SECTIONS].map(section => ({
      source: `/${section}/:path*`, destination: `/lazsip/${section}/:path*`, has,
    })),
  ];
}

/** Receives the repository's internal path, not the unprefixed LAZSIP browser path. */
export function publicPathOwner(pathname: string): 'sip' | 'lazsip' | null {
  if (pathname === '/') return 'sip';
  if (pathname === '/lazsip' || pathname === '/lazsip/') return 'lazsip';
  const segments = pathname.split('/');
  if (segments[1] === 'lazsip') return LAZSIP_SECTIONS.has(segments[2]) ? 'lazsip' : null;
  return SIP_SECTIONS.has(segments[1]) ? 'sip' : null;
}

export function lazsipBrowserPath(pathname: string) {
  return pathname === '/lazsip' || pathname === '/lazsip/' ? '/' : pathname.slice('/lazsip'.length);
}

export function lazsipInternalPath(pathname: string): string | null {
  const internal = pathname === '/' ? '/lazsip' : `/lazsip${pathname}`;
  return publicPathOwner(internal) === 'lazsip' ? internal : null;
}

function internalUrl(value: string): URL {
  const url = new URL(value, erpOrigin());
  if (url.origin !== erpOrigin() || url.username || url.password) throw Error('Canonical harus berada di domain situs sendiri.');
  return url;
}

export function canonicalPublicUrl(path: string): string {
  const url = internalUrl(path);
  url.search = ''; url.hash = '';
  const owner = publicPathOwner(url.pathname);
  if (publicSitesEnabled() && owner) {
    const destination = new URL(PUBLIC_SITE_ORIGINS[owner]);
    destination.pathname = owner === 'lazsip' ? lazsipBrowserPath(url.pathname) : url.pathname;
    return destination.href;
  }
  return url.href;
}

/** Map links as well as CMS URLs, keeping tracking/anchors for visitors (not canonical). */
export function publicHref(value: string): string {
  if (!publicSitesEnabled() || value.startsWith('#') || !value.startsWith('/') && !value.startsWith(erpOrigin() + '/')) return value;
  if (value.startsWith('//')) return value;
  let url: URL;
  try { url = internalUrl(value); } catch { return value; }
  const owner = publicPathOwner(url.pathname);
  if (owner) {
    const destination = new URL(PUBLIC_SITE_ORIGINS[owner]);
    destination.pathname = owner === 'lazsip' ? lazsipBrowserPath(url.pathname) : url.pathname;
    destination.search = url.search; destination.hash = url.hash;
    return destination.href;
  }
  // API, uploaded assets and checkout/callback URLs stay on their current origin.
  if (/^\/(?:admin|akun|academy(?:-app)?|bantuan-app|sarsip|tanwir|ojol|teknisi)(?:\/|$)/.test(url.pathname)
    || /^\/lazsip\/(?:kontributor|affiliator)(?:\/|$)/.test(url.pathname)) return url.href;
  return value;
}

export type PublicSiteRoute = { type: 'next' } | { type: 'rewrite' | 'redirect'; path: string };

export function publicSiteRoute(host: string | null, pathname: string, method: string): PublicSiteRoute {
  if (!publicSitesEnabled()) return { type: 'next' };
  const origin = publicOriginForHost(host);
  // Never move a POST, API call, session, payment return, PWA or upload between hosts.
  if (!origin) return { type: 'next' };
  if (!['GET', 'HEAD'].includes(method)) {
    const internal = origin === PUBLIC_SITE_ORIGINS.lazsip ? lazsipInternalPath(pathname) : null;
    return internal ? { type: 'rewrite', path: internal } : { type: 'next' };
  }
  if (hostnameOf(host)?.startsWith('www.')) return { type: 'redirect', path: origin + pathname };
  const owner = publicPathOwner(pathname);
  if (origin === PUBLIC_SITE_ORIGINS.lazsip) {
    if (owner === 'lazsip') return { type: 'redirect', path: PUBLIC_SITE_ORIGINS.lazsip + lazsipBrowserPath(pathname) };
    const internal = lazsipInternalPath(pathname);
    if (internal) return { type: 'rewrite', path: internal };
  }
  // SIP pages on ERP and LAZSIP pages on SIP move only after explicit activation.
  if (owner && origin !== PUBLIC_SITE_ORIGINS[owner]) return { type: 'redirect', path: canonicalPublicUrl(pathname) };
  // Other modules on a public domain remain reachable at their established ERP paths.
  if (origin !== erpOrigin() && /^\/(?:admin|akun|academy(?:-app)?|bantuan-app|sarsip|tanwir|ojol|teknisi)(?:\/|$)/.test(pathname)) {
    return { type: 'redirect', path: new URL(pathname, erpOrigin()).href };
  }
  return { type: 'next' };
}
