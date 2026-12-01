/** Browser protections shared by public pages, module workspaces, and PWA routes. */
export function securityHeaders(production: boolean) {
  return [
    {
      key: "Content-Security-Policy",
      // Keep same-origin PDF previews and third-party lesson videos working.
      // A nonce-based script policy needs a separate dynamic-rendering rollout;
      // this policy protects framing, base URLs, forms, and plugin content.
      value: "frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'",
    },
    { key: "X-Frame-Options", value: "SAMEORIGIN" },
    { key: "X-Content-Type-Options", value: "nosniff" },
    { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
    // Do not impose HTTPS on development hosts or unrelated subdomains.
    ...(production
      ? [{ key: "Strict-Transport-Security", value: "max-age=31536000" }]
      : []),
  ];
}
