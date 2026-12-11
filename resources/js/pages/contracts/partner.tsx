import { useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Circle, ShieldCheck } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { SimplePage } from '@/components/soldly/simple-page';
import { type SharedData } from '@/types';

interface Item {
    item: number;
    rule: string;
    label: string;
    kind: string;
    done: boolean;
    file: string | null;
}

interface Props {
    token: string;
    verified: boolean;
    partner: string;
    email: string;
    job: { status: string; label: string; state: string; due_at: string | null; bundle: string };
    property: {
        address: string;
        type: string;
        land: string | null;
        sale_method: string | null;
        owners: string[];
        title_reference: string | null;
        notes: string | null;
        seller: { name: string; email: string; phone: string | null } | null;
    } | null;
    items: Item[];
}

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';

/** The partner conveyancer's job page for a contract bundle (Sprint 17.1), by private link. */
export default function PartnerContract({ token, verified, partner, email, job, property, items }: Props) {
    const { flash } = usePage<SharedData>().props;
    const base = `/contracts/${token}`;
    const send = useForm({});
    const start = useForm({});
    const verify = useForm({ code: '' });
    const upload = useForm<{ file: File | null; item: string; issued_on: string }>({ file: null, item: '', issued_on: '' });
    const [fileKey, setFileKey] = useState(0);

    const submitVerify: FormEventHandler = (e) => {
        e.preventDefault();
        verify.post(`${base}/verify`, { preserveScroll: true });
    };
    const submitUpload: FormEventHandler = (e) => {
        e.preventDefault();
        upload.post(`${base}/documents`, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                upload.reset();
                setFileKey((k) => k + 1);
            },
        });
    };
    const due = job.due_at
        ? new Date(job.due_at).toLocaleDateString('en-AU', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'Australia/Sydney' })
        : null;
    const left = items.filter((i) => !i.done);

    return (
        <SimplePage title="Contract job">
            <h1 className="text-2xl font-bold">Contract job ({job.state})</h1>
            <p className="text-brand-muted mt-1">
                For {partner}: {job.bundle}. {job.label}
                {due && job.status !== 'ready' ? `, due ${due}` : ''}.
            </p>
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-4 rounded-xl p-4">
                    {flash.status}
                </p>
            )}

            {!verified || !property ? (
                <section aria-labelledby="verify-title" className="mt-5 grid gap-3 rounded-2xl bg-white p-5">
                    <h2 id="verify-title" className="flex items-center gap-2 text-lg font-semibold">
                        <ShieldCheck className="size-5" aria-hidden /> Confirm it's you
                    </h2>
                    <p className="text-sm">We'll email a code to {email}.</p>
                    <div>
                        <button
                            type="button"
                            disabled={send.processing}
                            onClick={() => send.post(`${base}/code`, { preserveScroll: true })}
                            className="border-brand-line min-h-11 rounded-full border bg-white px-5 text-sm font-semibold"
                        >
                            Email me a code
                        </button>
                    </div>
                    <form onSubmit={submitVerify} className="grid gap-2 sm:max-w-xs" noValidate>
                        <label className="text-sm font-medium">
                            Code
                            <input
                                className={field}
                                inputMode="numeric"
                                autoComplete="one-time-code"
                                value={verify.data.code}
                                onChange={(e) => verify.setData('code', e.target.value)}
                            />
                        </label>
                        <InputError message={verify.errors.code} />
                        <button
                            type="submit"
                            disabled={verify.processing}
                            className="bg-brand-ink min-h-11 rounded-full px-5 text-sm font-semibold text-white"
                        >
                            Open the job
                        </button>
                    </form>
                </section>
            ) : (
                <>
                    <section aria-labelledby="property-title" className="mt-5 rounded-2xl bg-white p-5">
                        <h2 id="property-title" className="text-lg font-semibold">
                            The property and the sellers
                        </h2>
                        <dl className="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                            <div>
                                <dt className="text-brand-muted">Address</dt>
                                <dd className="font-medium">{property.address}</dd>
                            </div>
                            <div>
                                <dt className="text-brand-muted">Property</dt>
                                <dd>
                                    {property.type.replaceAll('_', ' ')}
                                    {property.land ? `, ${property.land}` : ''}
                                    {property.sale_method ? ` · ${property.sale_method}` : ''}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-brand-muted">Owners as on the title</dt>
                                <dd>{property.owners.join(', ')}</dd>
                            </div>
                            <div>
                                <dt className="text-brand-muted">Title reference</dt>
                                <dd>{property.title_reference || 'Not given'}</dd>
                            </div>
                            {property.seller && (
                                <div>
                                    <dt className="text-brand-muted">Seller to contact</dt>
                                    <dd>
                                        {property.seller.name} ·{' '}
                                        <a href={`mailto:${property.seller.email}`} className="underline">
                                            {property.seller.email}
                                        </a>
                                        {property.seller.phone ? ` · ${property.seller.phone}` : ''}
                                    </dd>
                                </div>
                            )}
                            {property.notes && (
                                <div className="sm:col-span-2">
                                    <dt className="text-brand-muted">From the seller</dt>
                                    <dd className="whitespace-pre-line">{property.notes}</dd>
                                </div>
                            )}
                        </dl>
                        <p className="text-brand-muted mt-3 text-sm">
                            Please verify the sellers' identity as you normally would. SoldSolo doesn't hold ID documents.
                        </p>
                        {job.status === 'ordered' && (
                            <button
                                type="button"
                                disabled={start.processing}
                                onClick={() => start.post(`${base}/start`, { preserveScroll: true })}
                                className="border-brand-line mt-4 min-h-11 rounded-full border bg-white px-5 text-sm font-semibold"
                            >
                                Mark as started
                            </button>
                        )}
                    </section>

                    <section aria-labelledby="docs-title" className="mt-5 rounded-2xl bg-white p-5">
                        <h2 id="docs-title" className="text-lg font-semibold">
                            Documents
                        </h2>
                        <ul className="mt-3 space-y-2">
                            {items.map((i) => (
                                <li key={i.item} className="flex items-start gap-2 text-sm">
                                    {i.done ? (
                                        <CheckCircle2 className="text-brand-green size-5" aria-hidden />
                                    ) : (
                                        <Circle className="size-5" aria-hidden />
                                    )}
                                    <span>
                                        <span className="font-medium">{i.label}</span>
                                        {i.done ? (
                                            <span className="text-brand-muted"> · {i.file ?? 'uploaded'}</span>
                                        ) : (
                                            <span className="sr-only"> (still needed)</span>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <form onSubmit={submitUpload} className="mt-4 grid gap-3 sm:max-w-md" noValidate>
                            <label className="text-sm font-medium">
                                Which document
                                <select className={field} value={upload.data.item} onChange={(e) => upload.setData('item', e.target.value)}>
                                    <option value="">Choose…</option>
                                    {items.map((i) => (
                                        <option key={i.item} value={i.item}>
                                            {i.label}
                                            {i.done ? ' (replace)' : ''}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <InputError message={upload.errors.item} />
                            <label className="text-sm font-medium">
                                File (PDF, Word, JPEG or PNG)
                                <input
                                    key={fileKey}
                                    type="file"
                                    className={field}
                                    onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)}
                                />
                            </label>
                            <InputError message={upload.errors.file} />
                            <label className="text-sm font-medium">
                                Date issued <span className="text-brand-muted font-normal">(optional)</span>
                                <input
                                    type="date"
                                    className={field}
                                    value={upload.data.issued_on}
                                    onChange={(e) => upload.setData('issued_on', e.target.value)}
                                />
                            </label>
                            <button
                                type="submit"
                                disabled={upload.processing}
                                className="bg-brand-ink min-h-11 rounded-full px-5 text-sm font-semibold text-white"
                            >
                                Upload to the seller's vault
                            </button>
                        </form>
                        <p className="text-brand-muted mt-3 text-sm" role="status">
                            {left.length === 0
                                ? 'Everything is in. Thank you.'
                                : `${left.length} still to come. The seller is told when everything is in.`}
                        </p>
                    </section>
                </>
            )}
        </SimplePage>
    );
}
