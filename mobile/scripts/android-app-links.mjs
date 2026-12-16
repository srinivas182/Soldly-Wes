// Sprint 15B.3: after `npx cap add android`, lets site links open the app (Android App Links).
// Adds a verified intent filter for SOLDLY_APP_URL's host to the main activity. Our own script.
import { readFileSync, writeFileSync } from 'node:fs';
import process from 'node:process';

const file = 'android/app/src/main/AndroidManifest.xml';
const host = new URL(process.env.SOLDLY_APP_URL ?? 'https://soldsolo.com.au').host;
const xml = readFileSync(file, 'utf8');
if (xml.includes(`android:host="${host}"`)) {
    console.log('App Links already added.');
    process.exit(0);
}
const filter = `
            <intent-filter android:autoVerify="true">
                <action android:name="android.intent.action.VIEW" />
                <category android:name="android.intent.category.DEFAULT" />
                <category android:name="android.intent.category.BROWSABLE" />
                <data android:scheme="https" android:host="${host}" />
            </intent-filter>
`;
const marker = '</activity>';
if (!xml.includes(marker)) {
    throw new Error('No main activity found in AndroidManifest.xml');
}
writeFileSync(file, xml.replace(marker, `${filter}        ${marker}`));
console.log(`App Links added for ${host}.`);
