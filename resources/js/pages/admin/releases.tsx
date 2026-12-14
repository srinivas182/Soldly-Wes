import { Link, router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

export interface ReleasesProps {
    releases: {
        id: number;
        title: string;
        body: string;
        audience: string;
        published_at: string | null;
        show_on_site?: boolean;
        ideas: { id: number; title: string }[];
    }[];
    audiences: Record<string, string>;
    linkable: { id: number; title: string; status: string; votes: number }[];
}

const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-3 text-sm font-medium';
const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm';

/** HQ: What's new. Publishing ships the linked ideas and tells everyone who asked (Sprint 35.1). */
export default function Releases({ releases, audiences, linkable }: ReleasesProps) {
    const { flash } = usePage<SharedData & { flash: { status?: string | null } }>().props;
    const form = useForm<{ title: string; body: string; audience: string; ideas: number[]; show_on_site: boolean }>({
        show_on_site: true,
        title: '',
        body: '',
        audience: 'everyone',
        ideas: [],
    });

    return (
        <BackOfficeShell area="admin" title="What’s new">
            <PageHeader
                title="What’s new"
                description="Write what changed and who it helps. Link the ideas it came from: publishing marks them shipped and tells everyone who sent, voted for or followed them."
                actions={
                    <Link href="/admin/ideas" className={ghost}>
                        Ideas and problems
                    </Link>
                }
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <SectionCard title="New update" className="mb-5">
                <form
                    className="space-y-3 text-sm"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/admin/releases', { preserveScroll: true, onSuccess: () => form.reset() });
                    }}
                >
                    <label className="block">
                        <span className="font-medium">Title</span>
                        <input className={field} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                        <InputError message={form.errors.title} />
                    </label>
                    <label className="block">
                        <span className="font-medium">What changed, in plain words</span>
                        <textarea className={field} rows={4} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                        <InputError message={form.errors.body} />
                    </label>
                    <label className="block max-w-xs">
                        <span className="font-medium">Who it’s for</span>
                        <select className={field} value={form.data.audience} onChange={(e) => form.setData('audience', e.target.value)}>
                            {Object.entries(audiences).map(([k, label]) => (
                                <option key={k} value={k}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.show_on_site}
                            onChange={(e) => form.setData('show_on_site', e.target.checked)}
                        />
                        Show under “Recently added” on soldsolo.com.au once published
                    </label>
                    {linkable.length > 0 && (
                        <fieldset>
                            <legend className="font-medium">The ideas it came from</legend>
                            <div className="mt-1 max-h-48 space-y-1 overflow-y-auto">
                                {linkable.map((i) => (
                                    <label key={i.id} className="flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            checked={form.data.ideas.includes(i.id)}
                                            onChange={(e) =>
                                                form.setData(
                                                    'ideas',
                                                    e.target.checked ? [...form.data.ideas, i.id] : form.data.ideas.filter((x) => x !== i.id),
                                                )
                                            }
                                        />
                                        #{i.id} {i.title}{' '}
                                        <span className="text-brand-muted">
                                            ({i.votes} votes, {i.status})
                                        </span>
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    )}
                    <button
                        type="submit"
                        className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 font-semibold text-white"
                        disabled={form.processing}
                    >
                        Save as a draft
                    </button>
                </form>
            </SectionCard>
            <SectionCard title="Updates">
                {releases.length === 0 ? (
                    <p className="text-brand-muted text-sm">None yet.</p>
                ) : (
                    <ul className="space-y-3 text-sm">
                        {releases.map((r) => (
                            <li key={r.id} className="border-brand-line rounded-xl border p-3">
                                <p className="font-semibold">
                                    {r.title}{' '}
                                    <span className="text-brand-muted font-normal">
                                        · {audiences[r.audience]} ·{' '}
                                        {r.published_at ? `published ${new Date(r.published_at).toLocaleDateString('en-AU')}` : 'draft'}
                                    </span>
                                </p>
                                <p className="mt-1 whitespace-pre-line">{r.body}</p>
                                {r.ideas.length > 0 && (
                                    <p className="text-brand-muted mt-1">Ideas: {r.ideas.map((i) => `#${i.id} ${i.title}`).join(', ')}</p>
                                )}
                                <label className="mt-2 flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        className="size-4"
                                        checked={r.show_on_site ?? true}
                                        onChange={(e) =>
                                            router.put(`/admin/releases/${r.id}/site`, { show_on_site: e.target.checked }, { preserveScroll: true })
                                        }
                                    />
                                    On soldsolo.com.au<span className="sr-only">: {r.title}</span>
                                </label>
                                {!r.published_at && (
                                    <div className="mt-2 flex gap-2">
                                        <button
                                            type="button"
                                            className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 font-semibold text-white"
                                            onClick={() => {
                                                if (window.confirm('Publish to everyone it is for, and tell the people who asked?'))
                                                    router.post(`/admin/releases/${r.id}/publish`, {}, { preserveScroll: true });
                                            }}
                                        >
                                            Publish
                                        </button>
                                        <button
                                            type="button"
                                            className={ghost}
                                            onClick={() => router.delete(`/admin/releases/${r.id}`, { preserveScroll: true })}
                                        >
                                            Delete draft
                                        </button>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
