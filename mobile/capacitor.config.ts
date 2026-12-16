import type { CapacitorConfig } from '@capacitor/cli';

/**
 * The Soldly phone app (Sprint 15B.1). The app opens the live site, so every feature built on the
 * site works in the app the day it ships. Everything brand- or account-specific comes from the
 * build environment (set in GitHub: Settings → Secrets and variables → Actions → Variables):
 *
 *   SOLDLY_APP_ID    e.g. au.com.soldly.app (the id in the App Store and Google Play; never change it after release)
 *   SOLDLY_APP_NAME  e.g. Soldly
 *   SOLDLY_APP_URL   e.g. https://soldly.com.au (the site the app opens)
 */
const url = process.env.SOLDLY_APP_URL ?? 'https://soldsolo.com.au';
const host = new URL(url).host;

const config: CapacitorConfig = {
    appId: process.env.SOLDLY_APP_ID ?? 'au.com.soldsolo.app',
    appName: process.env.SOLDLY_APP_NAME ?? 'SoldSolo',
    // Shown only when the site can't be reached (no signal): a plain "You're offline" page with Try again.
    webDir: 'www',
    server: {
        // After sign-in, /dashboard sends each person to their own home (agent, agency, seller, buyer).
        url: `${url}/dashboard`,
        // Only the site (and its sub-domains, e.g. agency sites) opens inside the app; other links open in the browser.
        allowNavigation: [host, `*.${host}`],
        errorPath: 'index.html',
    },
    // The site reads this to know it is inside the app (no purchases in the app, native push; Sprint 15B.2–15B.3).
    appendUserAgent: 'SoldlyApp/1',
    plugins: {
        SplashScreen: { launchShowDuration: 800, backgroundColor: '#1f5c4a', showSpinner: false },
        PushNotifications: { presentationOptions: ['badge', 'sound', 'alert'] },
    },
    android: { allowMixedContent: false },
    ios: { contentInset: 'automatic', limitsNavigationsToAppBoundDomains: false },
};

export default config;
