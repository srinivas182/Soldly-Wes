import { useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Circle, Download, ShieldCheck } from 'lucide-react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { type SaleMessageRow, SaleMessages } from '@/components/soldly/sale-messages';
import { type SaleStep, SaleSteps } from '@/components/soldly/sale-steps';
import { SimplePage } from '@/components/soldly/simple-page';
import { type SharedData } from '@/types';

export interface WorkspaceProps {
    token: string;
    verified: boolean;
    party: { name: string; firm: string | null; side: 'seller' | 'buyer'; email: string };
    address: string;
    state: string;
    sale: { status: string; status_label: string; advice: Record<string, string | null>; milestones: SaleStep[] } | null;
    outstanding: { id: number; rule: string; label: string; kind: string; problem: string | null; when: string }[];
    documents: { id: number; title: string; kind: string; version: number; name: string; at: string | null }[];
    messages: SaleMessageRow[];
    kinds: Record<string, string>;
}

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';

/** A conveyancer's view of one sale, by private link. */
export default function ConveyancerWorkspace({
    token,
    verified,
    party,
    address,
    state,
    sale,
    outstanding,
    documents,
    messages,
    kinds,
}: WorkspaceProps) {
    const { flash } = usePage<SharedData>().props;
    const base = `/conveyancer/${token}`;
    const send = useForm({});
    const verify = useForm({ code: '' });
    const upload = useForm<{ file: File | null; kind: string; item: string }>({ file: null, kind: 'contract', item: '' });

    const submitVerify: FormEventHandler = (e) => {
        e.preventDefault();
        verify.post(`${base}/verify`, { preserveScroll: true });
    };
    const submitUpload: FormEventHandler = (e) => {
        e.preventDefault();
        upload.post(`${base}/documents`, { preserveScroll: true, forceFormData: true, onSuccess: () => upload.reset() });
    };
    const side = party.side === 'seller' ? "seller's" : "buyer's";

    return (
        <SimplePage title={`Sale of ${address}`}>
            <h1 className="text-2xl font-bold">{address}</h1>
            <p className="text-brand-muted mt-1">
                For {party.name}
                {party.firm ? `, ${party.firm}` : ''}, as the {side} conveyancer ({state}).
            </p>
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-4 rounded-xl p-4">
                    {flash.status}
                </p>
            )}

            {!verified ? (
                <section aria-labelledby="verify-title" className="mt-5 grid gap-3 rounded-2xl bg-white p-5">
                    <h2 id="verify-title" className="flex items-center gap-2 text-lg font-semibold">
                        <ShieldCheck className="size-5" aria-hidden /> Confirm it's you
                    </h2>
                    <p className="text-sm">We'll email a code to {party.email}.</p>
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
                            Open the sale
                        </button>
                    </form>
                </section>
            ) : (
                <>
                    {sale ? (
                        <section aria-labelledby="advice-title" className="mt-5 rounded-2xl bg-white p-5">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 id="advice-title" className="text-lg font-semibold">
                                    Sale advice <span className="text-brand-muted text-sm font-normal">· {sale.status_label}</span>
                                </h2>
                                <a
                                    href={`${base}/advice.pdf`}
                                    className="border-brand-line inline-flex min-h-10 items-center gap-1 rounded-full border px-4 text-sm font-semibold"
                                >
                                    <Download className="size-4" aria-hidden /> PDF
                                </a>
                            </div>
                            <dl className="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                                {Object.entries(sale.advice)
                                    .filter(([, v]) => v)
                                    .map(([k, v]) => (
                                        <div key={k}>
                                            <dt className="text-brand-muted">{k}</dt>
                                            <dd className="font-medium">{v}</dd>
                                        </div>
                                    ))}
                            </dl>
                        </section>
                    ) : (
                        party.side === 'seller' && (
                            <section aria-labelledby="todo-title" className="mt-5 rounded-2xl bg-white p-5">
                                <h2 id="todo-title" className="text-lg font-semibold">
                                    What the seller's checklist needs
                                </h2>
                                <p className="text-brand-muted text-sm">
                                    Upload each document against its line, and it is ticked off for the seller.
                                </p>
                                <ul className="mt-3 space-y-2 text-sm">
                                    {outstanding.map((o) => (
                                        <li key={o.id} className="flex items-center gap-2">
                                            {o.problem === null ? (
                                                <CheckCircle2 className="text-brand-green size-4" aria-hidden />
                                            ) : (
                                                <Circle className="text-brand-muted size-4" aria-hidden />
                                            )}
                                            {o.label}
                                            {o.problem && <span className="text-brand-muted">({o.problem})</span>}
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )
                    )}

                    {sale && (
                        <section aria-labelledby="steps-title" className="mt-5 rounded-2xl bg-white p-5">
                            <h2 id="steps-title" className="mb-3 text-lg font-semibold">
                                Steps to settlement
                            </h2>
                            <SaleSteps steps={sale.milestones} base={`${base}/milestones`} />
                        </section>
                    )}

                    <section aria-labelledby="docs-title" className="mt-5 rounded-2xl bg-white p-5">
                        <h2 id="docs-title" className="text-lg font-semibold">
                            Documents
                        </h2>
                        {documents.length === 0 ? (
                            <p className="mt-2 text-sm">None yet.</p>
                        ) : (
                            <ul className="mt-2 space-y-1 text-sm">
                                {documents.map((d) => (
                                    <li key={d.id}>
                                        <a href={`${base}/versions/${d.id}`} className="text-brand-green-dark font-medium underline">
                                            {d.title} (version {d.version})
                                        </a>{' '}
                                        <span className="text-brand-muted">{d.kind}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <form onSubmit={submitUpload} className="bg-brand-cream mt-4 grid gap-3 rounded-xl p-4 sm:grid-cols-2" noValidate>
                            <p className="font-medium sm:col-span-2">Upload to the seller's vault</p>
                            <label className="text-sm font-medium sm:col-span-2">
                                File (PDF, Word, JPEG or PNG)
                                <input
                                    type="file"
                                    accept=".pdf,.docx,.jpg,.jpeg,.png"
                                    className={field}
                                    onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)}
                                />
                            </label>
                            {party.side === 'seller' && outstanding.length > 0 && (
                                <label className="text-sm font-medium">
                                    For this checklist line
                                    <select
                                        className={field}
                                        value={upload.data.item}
                                        onChange={(e) => {
                                            const line = outstanding.find((o) => String(o.id) === e.target.value);
                                            upload.setData({ ...upload.data, item: e.target.value, kind: line?.kind ?? upload.data.kind });
                                        }}
                                    >
                                        <option value="">None</option>
                                        {outstanding.map((o) => (
                                            <option key={o.id} value={o.id}>
                                                {o.label}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}
                            <label className="text-sm font-medium">
                                Kind
                                <select className={field} value={upload.data.kind} onChange={(e) => upload.setData('kind', e.target.value)}>
                                    {Object.entries(kinds).map(([k, l]) => (
                                        <option key={k} value={k}>
                                            {l}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <InputError message={upload.errors.file} className="sm:col-span-2" />
                            <div className="sm:col-span-2">
                                <button
                                    type="submit"
                                    disabled={upload.processing || !upload.data.file}
                                    className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white disabled:opacity-50"
                                >
                                    Upload
                                </button>
                            </div>
                        </form>
                    </section>

                    <section aria-labelledby="messages-title" className="mt-5 rounded-2xl bg-white p-5">
                        <h2 id="messages-title" className="mb-3 text-lg font-semibold">
                            Messages
                        </h2>
                        <SaleMessages
                            messages={messages}
                            action={`${base}/messages`}
                            label={party.side === 'seller' ? 'Message the seller or agent' : 'Message the selling side'}
                        />
                    </section>
                    <p className="text-brand-muted mt-5 text-sm">
                        SoldSolo never asks for bank details or holds money. Confirm payment instructions by phone.
                    </p>
                </>
            )}
        </SimplePage>
    );
}
