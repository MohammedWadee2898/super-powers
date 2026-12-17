import { useServerDocumentContext } from 'expo-router/html';
import type { ReactNode } from 'react';

/**
 * The web app's page (static export, served at /app by Laravel): Arabic,
 * right to left, its manifest and iOS home-screen details, the subset fonts,
 * and a frame that fills the visible screen. Phones never use it.
 */
const SHELL = `
@font-face { font-family: 'ReadexPro_400Regular'; src: url('/app/fonts/ReadexPro_400Regular.woff2') format('woff2'); font-display: swap; }
@font-face { font-family: 'ReadexPro_500Medium'; src: url('/app/fonts/ReadexPro_500Medium.woff2') format('woff2'); font-display: swap; }
@font-face { font-family: 'ReadexPro_700Bold'; src: url('/app/fonts/ReadexPro_700Bold.woff2') format('woff2'); font-display: swap; }
/* The app fills the visible screen: 100dvh follows Safari's toolbars and the keyboard, 100% where dvh is unknown. */
html, body { height: 100%; height: 100dvh; margin: 0; overscroll-behavior: none; -webkit-tap-highlight-color: transparent; }
body { overflow: hidden; background: #F5F6F8; }
@media (prefers-color-scheme: dark) { body { background: #0B1424; } }
#root { display: flex; height: 100%; flex: 1; }
/* On a desktop the app is a phone-width column, centred, instead of fields 1400px wide. */
@media (min-width: 640px) {
  body { display: flex; justify-content: center; background: #E7E9EE; }
  #root { flex: 0 1 560px; width: 100%; max-width: 560px; box-shadow: 0 0 0 1px rgba(20, 33, 61, 0.08), 0 24px 60px -32px rgba(20, 33, 61, 0.4); }
}
@media (min-width: 640px) and (prefers-color-scheme: dark) { body { background: #060C18; } #root { box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.08); } }
`;

export default function Root({ children }: { children: ReactNode }) {
  // What the export adds: the app's styles and scripts (head and body).
  const { headNodes, bodyNodes } = useServerDocumentContext();
  return (
    <html lang="ar" dir="rtl">
      <head>
        <meta charSet="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
        <title>Super Powers</title>
        <meta name="description" content="تطبيق Super Powers الميداني: القراءات والتحصيل والمشتركون." />
        <meta name="theme-color" content="#F5F6F8" media="(prefers-color-scheme: light)" />
        <meta name="theme-color" content="#0B1424" media="(prefers-color-scheme: dark)" />
        <meta name="color-scheme" content="light dark" />
        <link rel="manifest" href="/app/manifest.webmanifest" />
        <link rel="icon" href="/app/icons/icon.svg" type="image/svg+xml" />
        <link rel="apple-touch-icon" href="/app/icons/apple-touch-icon.png" />
        <meta name="apple-mobile-web-app-capable" content="yes" />
        <meta name="mobile-web-app-capable" content="yes" />
        <meta name="apple-mobile-web-app-status-bar-style" content="default" />
        <meta name="apple-mobile-web-app-title" content="Super Powers" />
        <meta name="format-detection" content="telephone=no" />
        <link rel="preload" href="/app/fonts/ReadexPro_400Regular.woff2" as="font" type="font/woff2" crossOrigin="" />
        <link rel="preload" href="/app/fonts/ReadexPro_700Bold.woff2" as="font" type="font/woff2" crossOrigin="" />
        <style id="sp-shell" dangerouslySetInnerHTML={{ __html: SHELL }} />
        {headNodes}
      </head>
      <body>
        <noscript>يحتاج التطبيق إلى تفعيل JavaScript في المتصفح.</noscript>
        {children}
        {bodyNodes}
      </body>
    </html>
  );
}
