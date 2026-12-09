import type { NextConfig } from "next";
import {PRIVATE_SEO_EXACT,PRIVATE_SEO_PREFIXES,PRIVATE_SEO_PATTERNS} from './lib/seo/policy';
import { securityHeaders } from "./lib/security-headers";
import { publicSiteRewrites } from './lib/public-sites';

const nextConfig: NextConfig = {
  poweredByHeader: false,
  // Keep Node-only Excel readers and optional storage adapters out of server bundles.
  serverExternalPackages: ["exceljs"],
  experimental: {
    serverActions: { bodySizeLimit: "51mb" },
    // Allow Laravel's bounded iPaymu reconciliation (up to 240s) to complete.
    proxyTimeout: 300_000,
  },
  async headers() {
    return [
      { source: "/:path*", headers: securityHeaders(process.env.NODE_ENV === "production") },
      ...[...PRIVATE_SEO_PREFIXES.map(path=>path+'/:path*'),...PRIVATE_SEO_EXACT,...PRIVATE_SEO_PATTERNS].map(source=>({source,headers:[{key:'X-Robots-Tag',value:'noindex, nofollow, noarchive'}]})),
      {source:"/academy-app/:path*",headers:[{key:"Cache-Control",value:"no-store, private"},{key:"X-Robots-Tag",value:"noindex, nofollow"},{key:"Referrer-Policy",value:"same-origin"}]},
      {source:"/academy/sw.js",headers:[{key:"Cache-Control",value:"no-cache, no-store, must-revalidate"},{key:"Service-Worker-Allowed",value:"/academy/"}]},
      {source:"/academy/:path*",headers:[{key:"Cache-Control",value:"no-store, private"}]},
      {source:"/bantuan-app/:path*",headers:[
      {key:"Cache-Control",value:"no-store, private"},
      {key:"X-Robots-Tag",value:"noindex, nofollow"},
      {key:"Referrer-Policy",value:"same-origin"},
    ]}];
  },
  async rewrites() {
    const backend = (process.env.LARAVEL_API_URL ?? "http://127.0.0.1:8000/api/v1").replace(/\/$/, "");
    return {
      beforeFiles: [
        ...publicSiteRewrites(),
        { source: "/uploads/sip/:filename", destination: `${backend}/sip/files/:filename` },
        { source: "/uploads/sarsip/:filename", destination: `${backend}/sarsip/files/:filename` },
        { source: "/uploads/lazsip/:filename", destination: `${backend}/lazsip/files/:filename` },
        { source: "/api/:path*", destination: `${backend}/:path*` },
      ],
      // Relative destinations avoid proxying HTTPS to the plain-HTTP Next port.
      // Existing manifest/public files resolve before these aliases.
      afterFiles: [
        { source: "/academy-app", destination: "/academy/lanjut" },
        { source: "/academy-app/login", destination: "/academy/masuk" },
        { source: "/academy-app/beranda", destination: "/academy/belajar" },
        { source: "/academy-app/:path*", destination: "/academy/:path*" },
      ],
      fallback: [],
    };
  },
  allowedDevOrigins: ["127.0.0.1"],
  redirects() {
    return [
      { source: "/sip", destination: "/", permanent: true },
      { source: "/sip/:path*", destination: "/:path*", permanent: true },
    ];
  },
  outputFileTracingExcludes: {
    "/*": ["./api/**/*"],
  },
};

export default nextConfig;
