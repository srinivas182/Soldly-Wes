import PublicLayout from '@/layouts/public-layout';

/**
 * Temporary Soldly home page for Sprint 0.
 * The full marketing landing page (approved mockup 01) is built in Sprint 1.
 */
export default function Welcome() {
    return (
        <PublicLayout title="Sell your home yourself. Never sell it alone.">
            <section className="mx-auto max-w-6xl px-6 py-20">
                <p className="bg-brand-mint text-brand-green inline-block rounded-full px-4 py-1.5 text-sm font-semibold">
                    Private sale · $0 commission
                </p>
                <h1 className="mt-5 max-w-3xl text-5xl leading-tight font-bold md:text-6xl">Sell your home yourself. Never sell it alone.</h1>
                <p className="text-brand-muted mt-6 max-w-xl text-lg">
                    AI builds an agent-quality listing in minutes, buyers find you on the major portals, and a local agent is one tap away whenever
                    you want help.
                </p>
            </section>
        </PublicLayout>
    );
}
