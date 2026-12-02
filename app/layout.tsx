import type { Metadata } from "next";
import localFont from "next/font/local";
import "./globals.css";
import {siteOrigin,PRIVATE_ROBOTS} from '@/lib/seo/config';

const geistSans = localFont({
  src: "./fonts/geist-latin.woff2",
  variable: "--font-geist-sans",
  weight: "100 900",
  display: "swap",
});

const geistMono = localFont({
  src: "./fonts/geist-mono-latin.woff2",
  variable: "--font-geist-mono",
  weight: "100 900",
  display: "swap",
});

export const metadata: Metadata = {
  metadataBase:new URL(siteOrigin()),
  robots:PRIVATE_ROBOTS,
  verification:{...(process.env.GOOGLE_SITE_VERIFICATION?{google:process.env.GOOGLE_SITE_VERIFICATION}:{}),...(process.env.BING_SITE_VERIFICATION?{other:{'msvalidate.01':process.env.BING_SITE_VERIFICATION}}:{})},
  title: "Platform SIP",
  description: "Platform digital terpadu Solidaritas Insan Peduli",
  icons: { icon: "/sip-logo.png", shortcut: "/sip-logo.png", apple: "/sip-logo.png" },
};

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    <html
      lang="id"
      className={`${geistSans.variable} ${geistMono.variable} h-full antialiased`}
    >
      <body className="min-h-full flex flex-col">{children}</body>
    </html>
  );
}
