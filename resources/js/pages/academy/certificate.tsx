import { Link, usePage } from '@inertiajs/react';

import { type AreaKey } from '@/lib/navigation';

interface Props {
    area: AreaKey;
    name: string;
    course: string;
    agency: string | null;
    date: string;
    reference: string;
}

/** A printable certificate for a finished course (Sprint 41.4). */
export default function AcademyCertificate({ area, name, course, agency, date, reference }: Props) {
    const brand = (usePage().props as { brand?: { name?: string } }).brand?.name ?? '';

    return (
        <main className="mx-auto max-w-3xl p-4 print:p-0">
            <p className="mb-4 flex gap-3 text-sm print:hidden">
                <Link href={`/${area}/academy`} className="underline">
                    Back to the Academy
                </Link>
                <button type="button" className="underline" onClick={() => window.print()}>
                    Print or save as PDF
                </button>
            </p>
            <section className="border-brand-ink rounded-2xl border-4 bg-white px-6 py-12 text-center sm:px-12">
                <p className="text-brand-muted text-sm tracking-widest uppercase">{brand} Academy</p>
                <h1 className="mt-4 text-3xl font-bold">Certificate of completion</h1>
                <p className="mt-8">This is to certify that</p>
                <p className="mt-2 text-2xl font-semibold">{name}</p>
                <p className="mt-6">has finished every lesson and quiz in</p>
                <p className="mt-2 text-xl font-semibold">{course}</p>
                {agency && <p className="text-brand-muted mt-6">{agency}</p>}
                <p className="mt-2">{date}</p>
                <p className="text-brand-muted mt-10 text-xs">Reference {reference}</p>
            </section>
        </main>
    );
}
