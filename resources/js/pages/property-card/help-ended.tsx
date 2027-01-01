import { SimplePage } from '@/components/soldly/simple-page';

/** A helper's link that has ended or never was (Sprint 72.5). */
export default function HelpEnded({ ended }: { ended: boolean }) {
    return (
        <SimplePage title="Link ended">
            <h1 className="text-2xl font-bold">{ended ? 'This link has ended' : 'This link does not work'}</h1>
            <p className="text-brand-muted mt-2">
                {ended
                    ? 'The owner ended it, or its time ran out. Ask them for a new link if you still need one.'
                    : 'Check that you have the whole link, or ask the owner to send it again.'}
            </p>
        </SimplePage>
    );
}
