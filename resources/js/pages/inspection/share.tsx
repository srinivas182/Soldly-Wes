import { SimplePage } from '@/components/soldly/simple-page';

interface ShareProps {
    address: string | null;
    when: string;
    cancelled: boolean;
    booked: number;
    checkedIn: number;
}

/** What a private seller shares with a friend or family member for safety. */
export default function Share({ address, when, cancelled, booked, checkedIn }: ShareProps) {
    return (
        <SimplePage title="Inspection details">
            <h1 className="text-2xl font-bold">A friend is showing their home</h1>
            <dl className="mt-6 grid gap-3 rounded-2xl bg-white p-5">
                <div>
                    <dt className="text-brand-muted text-sm">Where</dt>
                    <dd className="font-medium">{address}</dd>
                </div>
                <div>
                    <dt className="text-brand-muted text-sm">When</dt>
                    <dd className="font-medium">{cancelled ? `Cancelled (was ${when})` : when}</dd>
                </div>
                <div>
                    <dt className="text-brand-muted text-sm">People booked</dt>
                    <dd className="font-medium">{booked}</dd>
                </div>
                <div>
                    <dt className="text-brand-muted text-sm">Checked in so far</dt>
                    <dd className="font-medium">{checkedIn}</dd>
                </div>
            </dl>
            <p className="text-brand-muted mt-4 text-sm">
                If you can't reach your friend after the inspection and are worried, call them, and call 000 in an emergency.
            </p>
        </SimplePage>
    );
}
