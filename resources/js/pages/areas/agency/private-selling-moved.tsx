import { Link } from '@inertiajs/react';
import { HandCoins, Send } from 'lucide-react';

import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';

/**
 * Where the package builder used to be (Sprint 69.4, owner 29 Dec 2026): private selling is run by the platform
 * itself, so agencies never compete with it. Home owners who want help become the agency's leads instead.
 */
export default function PrivateSellingMoved({ note }: { note: string }) {
    return (
        <BackOfficeShell area="agency" title="Private selling">
            <PageHeader title="Private selling" description={note} />
            <div className="grid gap-4 md:grid-cols-2">
                <Link href="/agency/new-leads" className="border-brand-line flex min-h-24 items-start gap-4 rounded-2xl border bg-white p-5">
                    <span className="bg-brand-mint text-brand-green grid size-11 shrink-0 place-items-center rounded-xl">
                        <HandCoins className="size-5" aria-hidden="true" />
                    </span>
                    <span>
                        <span className="block font-semibold">See your new leads</span>
                        <span className="text-brand-muted block text-sm">Home owners near you who asked for an agent’s help.</span>
                    </span>
                </Link>
                <Link href="/agency/portals" className="border-brand-line flex min-h-24 items-start gap-4 rounded-2xl border bg-white p-5">
                    <span className="bg-brand-mint text-brand-green grid size-11 shrink-0 place-items-center rounded-xl">
                        <Send className="size-5" aria-hidden="true" />
                    </span>
                    <span>
                        <span className="block font-semibold">Your portals</span>
                        <span className="text-brand-muted block text-sm">Publish your own listings to realestate.com.au and Domain.</span>
                    </span>
                </Link>
            </div>
        </BackOfficeShell>
    );
}
