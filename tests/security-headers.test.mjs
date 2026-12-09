import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { createRequire } from "node:module";
import vm from "node:vm";
import test from "node:test";
import ts from "typescript";

const require = createRequire(import.meta.url);

function loadTs(file, context) {
  const exports = {};
  vm.runInNewContext(ts.transpileModule(readFileSync(file, "utf8"), {
    compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 },
  }).outputText, { exports, ...context });
  return exports;
}

async function configuration(environment) {
  const shared = loadTs("lib/security-headers.ts", {});
  const seo = loadTs("lib/seo/policy.ts", {});
  const publicSites = loadTs("lib/public-sites.ts", { process: { env: {} } });
  return loadTs("next.config.ts", {
    process: { env: { NODE_ENV: environment } },
    require: (id) => id === "./lib/security-headers" ? shared : id === "./lib/seo/policy" ? seo : id === "./lib/public-sites" ? publicSites : require(id),
  }).default;
}

async function responseHeaders(config, pathname) {
  // Use Next's route matcher, including header precedence for PWA routes.
  const { getPathMatch } = require("next/dist/shared/lib/router/utils/path-match");
  const headers = new Headers();
  for (const rule of await config.headers()) {
    if (getPathMatch(rule.source)(pathname)) {
      for (const header of rule.headers) headers.set(header.key, header.value);
    }
  }
  return headers;
}

test("public pages, every module, and PWA assets receive browser protections", async () => {
  const config = await configuration("production");
  assert.equal(config.poweredByHeader, false);
  for (const path of ["/", "/admin/login", "/admin", ...[
    "sip", "sarsip", "lazsip", "academy", "tanwir", "ojol", "teknisi", "bantuan", "keuangan", "rapat",
  ].map((slug) => `/admin/${slug}`), "/academy-app/login", "/bantuan-app/login", "/academy/sw.js"]) {
    const headers = await responseHeaders(config, path);
    assert.equal(headers.get("X-Frame-Options"), "SAMEORIGIN", path);
    assert.equal(headers.get("X-Content-Type-Options"), "nosniff", path);
    const csp = headers.get("Content-Security-Policy");
    assert.match(csp, /(?:^|; )frame-ancestors 'self'(?:;|$)/, path);
    assert.match(csp, /(?:^|; )base-uri 'self'(?:;|$)/, path);
    assert.match(csp, /(?:^|; )object-src 'none'(?:;|$)/, path);
    assert.match(csp, /(?:^|; )form-action 'self'(?:;|$)/, path);
    // Video lessons, map workers, audio blobs and PDF iframes keep existing sources.
    assert.doesNotMatch(csp, /(?:^|; )(?:default|frame|media|worker|connect)-src /, path);
  }
});

test("PWA cache, service-worker scope, and stricter referrer rules survive global headers", async () => {
  const config = await configuration("production");
  for (const path of ["/academy-app/login", "/bantuan-app/login"]) {
    const headers = await responseHeaders(config, path);
    assert.equal(headers.get("Cache-Control"), "no-store, private");
    assert.equal(headers.get("Referrer-Policy"), "same-origin");
    assert.equal(headers.get("X-Robots-Tag"), "noindex, nofollow");
  }
  const worker = await responseHeaders(config, "/academy/sw.js");
  assert.equal(worker.get("Service-Worker-Allowed"), "/academy/");
  assert.match(worker.get("Cache-Control"), /no-store/);
  assert.equal((await responseHeaders(config, "/admin/login")).get("Referrer-Policy"), "strict-origin-when-cross-origin");
});

test("HSTS is production-only and does not force unrelated subdomains or preload", async () => {
  const production = await responseHeaders(await configuration("production"), "/admin/login");
  assert.equal(production.get("Strict-Transport-Security"), "max-age=31536000");
  const development = await responseHeaders(await configuration("development"), "/admin/login");
  assert.equal(development.get("Strict-Transport-Security"), null);
  assert.equal(development.get("X-Content-Type-Options"), "nosniff");
});

test('private workspaces and learning pages are noindex while public content stays crawlable', async () => {
  const config=await configuration('production');
  for(const path of ['/admin/lazsip','/api/seo/sitemap','/payment/receipt','/lazsip/kontributor/masuk','/academy/program/zakat/pelajaran']){
    assert.match((await responseHeaders(config,path)).get('X-Robots-Tag'),/noindex/,path);
  }
  for(const path of ['/lazsip','/lazsip/artikel/example','/academy/program/zakat','/sarsip']){
    assert.equal((await responseHeaders(config,path)).get('X-Robots-Tag'),null,path);
  }
});
