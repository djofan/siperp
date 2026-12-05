import { NextResponse, type NextRequest } from "next/server";
import { academySurfaceHeader, isAcademyAppPath } from "@/modules/academy/pwa/navigation";
import { SESSION_COOKIE_NAME, verifySessionToken } from "@/lib/session";
import { publicSiteRoute } from '@/lib/public-sites';

export const config = {
  matcher: [
    "/admin/:path*", "/academy/:path*", "/academy-app/:path*",
    "/((?!_next/static|_next/image|uploads/|api/|.*\\.(?:png|jpg|jpeg|webp|svg|ico|woff2|css|js)$).*)",
  ],
};

export async function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl;
  const route = publicSiteRoute(request.headers.get('host'), pathname, request.method);
  if (route.type !== 'next') {
    if (route.type === 'rewrite') {
      // next.config applies host-scoped relative rewrites after Proxy. An absolute
      // rewrite here can target https://localhost:<plain-HTTP Next port> behind TLS.
      return NextResponse.next();
    }
    const location = new URL(route.path);
    location.search = request.nextUrl.search;
    return NextResponse.redirect(location, 308);
  }

  if (pathname === "/academy" || pathname.startsWith("/academy/") || isAcademyAppPath(pathname)) {
    const forwarded = new Headers(request.headers);
    const app = isAcademyAppPath(pathname);
    // Derive the surface from the actual URL, never from client-supplied headers.
    forwarded.set(academySurfaceHeader, app ? "app" : "web");
    // Path-only aliases in next.config.ts stay internal behind HTTPS termination.
    return NextResponse.next({ request: { headers: forwarded } });
  }

  if (pathname.startsWith("/admin/login")) {
    return NextResponse.next();
  }

  if (pathname !== '/admin' && !pathname.startsWith('/admin/')) return NextResponse.next();

  const token = request.cookies.get(SESSION_COOKIE_NAME)?.value;
  const session = token ? await verifySessionToken(token) : null;

  if (!session) {
    const loginUrl = new URL("/admin/login", request.url);
    loginUrl.searchParams.set("from", pathname);
    return NextResponse.redirect(loginUrl);
  }

  const segments = pathname.split("/").filter(Boolean); // ["admin", "<sisanya>"]
  const section = segments[1];

  if (section === "super" && !session.isSuperadmin) {
    return NextResponse.redirect(new URL("/admin?error=forbidden", request.url));
  }

  if (section === "akun-modul" && !session.isSuperadmin && !Object.values(session.moduleRoles ?? {}).includes("admin")) {
    return NextResponse.redirect(new URL("/admin?error=forbidden", request.url));
  }
  const isModuleSection = section && !["super", "modul", "akun-modul"].includes(section);
  if (isModuleSection && !session.isSuperadmin && !session.moduleSlugs.includes(section)) {
    return NextResponse.redirect(new URL("/admin?error=forbidden", request.url));
  }

  return NextResponse.next();
}
