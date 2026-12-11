import { Link } from '@inertiajs/react';

import DeveloperLayout from '@/layouts/developer-layout';

type Props = { signedIn: boolean; isDeveloper: boolean; scopes: { scope: string; label: string; personal: boolean }[] };

/** The developer portal's front page (Sprint 13.1). */
export default function DeveloperHome({ signedIn, isDeveloper, scopes }: Props) {
    return (
        <DeveloperLayout title="Build on SoldSolo">
            <h1 className="text-4xl font-bold tracking-tight">Build on SoldSolo</h1>
            <p className="mt-4 text-lg leading-relaxed">
                Show Australian agencies' listings on your website or app, take enquiries and inspection bookings, and get every change pushed to you
                within seconds.
            </p>
            <ol className="mt-8 grid gap-4 sm:grid-cols-3">
                <li className="border-brand-line rounded-2xl border p-4">
                    <p className="font-semibold">1. Sign up and make an app</p>
                    <p className="text-brand-muted mt-1 text-sm">Free. Sandbox keys straight away, with about 40 sample listings to build against.</p>
                </li>
                <li className="border-brand-line rounded-2xl border p-4">
                    <p className="font-semibold">2. Test with the sandbox</p>
                    <p className="text-brand-muted mt-1 text-sm">Make listings go live, change price or sell, and watch signed webhooks arrive.</p>
                </li>
                <li className="border-brand-line rounded-2xl border p-4">
                    <p className="font-semibold">3. Agencies connect you</p>
                    <p className="text-brand-muted mt-1 text-sm">
                        Send a "Connect to SoldSolo" link. A principal approves in one screen. No emails, no waiting.
                    </p>
                </li>
            </ol>
            <div className="mt-8 flex flex-wrap gap-3">
                {isDeveloper ? (
                    <Link href="/apps" className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 font-semibold text-white">
                        Go to my apps
                    </Link>
                ) : (
                    <Link href="/signup" className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 font-semibold text-white">
                        {signedIn ? 'Set up my developer account' : 'Sign up free'}
                    </Link>
                )}
                <Link href="/docs" className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-5 font-semibold">
                    Read the docs
                </Link>
            </div>
            <h2 className="mt-12 text-2xl font-semibold">What an agency can let you do</h2>
            <ul className="mt-3 space-y-1 text-sm">
                {scopes.map((s) => (
                    <li key={s.scope}>
                        <code className="text-xs">{s.scope}</code>: {s.label}
                        {s.personal && <span className="text-brand-muted"> (personal information: SoldSolo reviews your app first)</span>}
                    </li>
                ))}
            </ul>
        </DeveloperLayout>
    );
}
