# Soldly phone app (Sprint 15B)

One app for iPhone and Android: a Capacitor shell that opens the live site, plus native push,
camera and deep links. Agents, principals, agency admins, private sellers and buyers each land on
their own home after signing in. HQ (super admin) stays on the website.

## Builds

GitHub Actions → **Phone apps** builds them (`.github/workflows/mobile.yml`):

- **Android**: every run builds a test APK. With the signing secrets set it also builds the signed
  App Bundle for Google Play.
- **iPhone**: run the workflow with "Build iPhone" ticked. It builds on a Mac runner for the
  simulator (a check that it compiles). Building for the App Store is done in Xcode on a Mac with
  Wes's Apple Developer account, from the `ios` folder the workflow uploads.

Variables (Settings → Secrets and variables → Actions → Variables): `SOLDLY_APP_ID`,
`SOLDLY_APP_NAME`, `SOLDLY_APP_URL`.
Secrets for the signed Android bundle: `ANDROID_KEYSTORE_BASE64`, `ANDROID_KEYSTORE_PASSWORD`,
`ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`. Push (15B.2): the Firebase project's
`google-services.json` as the secret `FIREBASE_GOOGLE_SERVICES_JSON` (Android); for iPhone, add
`GoogleService-Info.plist` and the Push Notifications capability in Xcode, and upload the APNs key
in Firebase. The server needs the Firebase service account JSON (base64) as `FCM_SERVICE_ACCOUNT`
in its .env; until then the app works without push.

Never put keys in this folder or in chat.
