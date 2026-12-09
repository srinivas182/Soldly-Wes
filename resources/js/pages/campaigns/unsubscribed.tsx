import { SimplePage } from '@/components/soldly/simple-page';

/** One-click unsubscribe from campaign emails (Sprint 12.5). */
export default function Unsubscribed({ agency }: { agency: string | null }) {
    return (
        <SimplePage title="Unsubscribed">
            <h1 className="text-2xl font-bold">You're unsubscribed</h1>
            <p className="mt-2">
                {agency
                    ? `${agency} won't send you any more marketing emails or texts.`
                    : "You won't get any more marketing emails or texts from this agency."}{' '}
                It takes effect now.
            </p>
            <p className="text-brand-muted mt-2 text-sm">Messages about an offer, an inspection or a sale you're part of still come.</p>
        </SimplePage>
    );
}
