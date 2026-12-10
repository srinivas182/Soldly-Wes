import { useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { lotSummary, type LotRow } from '@/components/soldly/project-stock';
import StorefrontLayout from '@/layouts/storefront-layout';
import { formatCentsExact } from '@/lib/money';
import { type SharedData } from '@/types';

const field = 'border-brand-line mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 font-normal';

/** A project's public page (Sprint 18.4): what's available and an enquiry form. */
export default function ProjectPublic({
    project,
    lots,
}: {
    project: {
        slug: string;
        name: string;
        developer: string | null;
        kind: string;
        suburb: string;
        state: string;
        description: string | null;
        completion_date: string | null;
        hero_url: string | null;
    };
    lots: LotRow[];
}) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ name: '', email: '', phone: '', message: '', website: '' });
    const sent = typeof flash.status === 'string' && flash.status.startsWith('Thanks');

    return (
        <StorefrontLayout title={project.name}>
            <section className="mx-auto max-w-4xl px-4 py-10 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">{project.name}</h1>
                <p className="text-brand-muted mt-2 text-lg">
                    {project.kind} in {project.suburb} {project.state}
                    {project.developer ? ` by ${project.developer}` : ''}
                    {project.completion_date
                        ? `. Expected completion ${new Date(project.completion_date).toLocaleDateString('en-AU', { month: 'long', year: 'numeric' })}`
                        : ''}
                    .
                </p>
                {project.description && <p className="mt-4 whitespace-pre-line">{project.description}</p>}
                <h2 className="mt-8 text-2xl font-semibold">Available now ({lots.length})</h2>
                <ul className="divide-brand-line mt-3 divide-y">
                    {lots.map((l) => (
                        <li key={l.id} className="flex flex-wrap justify-between gap-2 py-3">
                            <span>
                                <span className="font-semibold">Lot {l.lot_number}</span>
                                <span className="text-brand-muted block text-sm">{lotSummary(l)}</span>
                            </span>
                            <span className="font-semibold">{formatCentsExact(l.price_cents)}</span>
                        </li>
                    ))}
                </ul>
                <section className="border-brand-line mt-8 rounded-2xl border bg-white p-6" aria-labelledby="enquire">
                    <h2 id="enquire" className="text-2xl font-semibold">
                        Ask about {project.name}
                    </h2>
                    {sent ? (
                        <p role="status" className="bg-brand-cream mt-4 rounded-xl p-4 font-semibold">
                            {String(flash.status)}
                        </p>
                    ) : (
                        <form
                            className="mt-4 grid gap-4 sm:grid-cols-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post(`/projects/${project.slug}/enquire`, { preserveScroll: true, onSuccess: () => form.reset() });
                            }}
                        >
                            <label className="font-medium">
                                Name
                                <input
                                    className={field}
                                    autoComplete="name"
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                />
                                <InputError message={form.errors.name} />
                            </label>
                            <label className="font-medium">
                                Email
                                <input
                                    type="email"
                                    className={field}
                                    autoComplete="email"
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                />
                                <InputError message={form.errors.email} />
                            </label>
                            <label className="font-medium">
                                Phone (optional)
                                <input
                                    type="tel"
                                    className={field}
                                    autoComplete="tel"
                                    value={form.data.phone}
                                    onChange={(e) => form.setData('phone', e.target.value)}
                                />
                            </label>
                            <label className="font-medium sm:col-span-3">
                                Message
                                <textarea
                                    rows={3}
                                    className={field}
                                    value={form.data.message}
                                    onChange={(e) => form.setData('message', e.target.value)}
                                />
                                <InputError message={form.errors.message} />
                            </label>
                            <input
                                type="text"
                                className="hidden"
                                tabIndex={-1}
                                aria-hidden="true"
                                autoComplete="off"
                                value={form.data.website}
                                onChange={(e) => form.setData('website', e.target.value)}
                            />
                            <button
                                type="submit"
                                className="bg-brand-ink min-h-11 w-fit rounded-full px-6 font-semibold text-white"
                                disabled={form.processing}
                            >
                                Send
                            </button>
                        </form>
                    )}
                </section>
            </section>
        </StorefrontLayout>
    );
}
