import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

/**
 * Temporary Soldly home page for Sprint 0.
 * The full marketing landing page (approved mockup 01) is built in Sprint 1.
 */
export default function Welcome() {
    const { auth } = usePage<SharedData>().props;

    return (
        <>
            <Head title="Sell your home yourself. Never sell it alone." />
            <div className="min-h-screen bg-[#F6F4EF] text-[#10241F]">
                <header className="mx-auto flex max-w-6xl items-center justify-between px-6 py-5">
                    <span className="text-xl font-bold">Soldly</span>
                    <nav className="flex items-center gap-4 text-sm font-medium">
                        {auth.user ? (
                            <Link href={route('dashboard')} className="rounded-full bg-[#10241F] px-5 py-2.5 text-white">
                                Dashboard
                            </Link>
                        ) : (
                            <>
                                <Link href={route('login')} className="px-2 py-2.5">
                                    Sign in
                                </Link>
                                <Link href={route('register')} className="rounded-full bg-[#10241F] px-5 py-2.5 text-white">
                                    Start free
                                </Link>
                            </>
                        )}
                    </nav>
                </header>
                <main className="mx-auto max-w-6xl px-6 py-20">
                    <p className="inline-block rounded-full bg-[#E3EEE8] px-4 py-1.5 text-sm font-semibold text-[#1F5C4A]">
                        Private sale · $0 commission
                    </p>
                    <h1 className="mt-5 max-w-3xl text-5xl leading-tight font-bold tracking-tight md:text-6xl">
                        Sell your home yourself. Never sell it alone.
                    </h1>
                    <p className="mt-6 max-w-xl text-lg text-[#46534E]">
                        AI builds an agent-quality listing in minutes, buyers find you on the major portals, and a local agent is one tap away
                        whenever you want help.
                    </p>
                </main>
            </div>
        </>
    );
}
