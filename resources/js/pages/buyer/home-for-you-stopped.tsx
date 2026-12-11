import { SimplePage } from '@/components/soldly/simple-page';

/** "Stop homes from sellers" from an invitation email. */
export default function HomeForYouStopped() {
    return (
        <SimplePage title="Homes from sellers stopped">
            <h1 className="text-2xl font-bold">Homes from sellers stopped</h1>
            <p className="mt-3">
                Sellers and agents can no longer send you homes through SoldSolo. Your own search alerts still come. You can turn this back on under
                Ready to buy in your account.
            </p>
        </SimplePage>
    );
}
