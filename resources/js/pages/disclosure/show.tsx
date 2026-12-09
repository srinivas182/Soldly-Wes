import { useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Download, FileText, ShieldCheck } from 'lucide-react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { SimplePage } from '@/components/soldly/simple-page';
import { type SharedData } from '@/types';

export interface SharedDocument {
    id: number;
    title: string;
    kind: string;
    version: number;
    given_at: string;
    downloaded_at: string | null;
    acknowledged_at: string | null;
    superseded: boolean;
    sha256: string;
}

export interface DisclosureShowProps {
    token: string;
    address: string;
    name: string;
    mobile: string;
    verified: boolean;
    documents: SharedDocument[];
    to_acknowledge: number;
    state: string;
}

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-4 py-2.5';
const dateText = (iso: string) =>
    new Date(iso).toLocaleString('en-AU', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' });

/** A buyer's private page of the documents a seller shared with them. */
export default function DisclosureShow({ token, address, name, mobile, verified, documents, to_acknowledge }: DisclosureShowProps) {
    const { flash } = usePage<SharedData>().props;
    const send = useForm({});
    const verify = useForm({ code: '' });
    const ack = useForm<{ confirm: boolean }>({ confirm: false });

    const submitVerify: FormEventHandler = (e) => {
        e.preventDefault();
        verify.post(`/disclosure/${token}/verify`, { preserveScroll: true });
    };
    const submitAck: FormEventHandler = (e) => {
        e.preventDefault();
        ack.post(`/disclosure/${token}/acknowledge`, { preserveScroll: true });
    };
    const current = documents.filter((d) => !d.superseded);
    const older = documents.filter((d) => d.superseded);

    return (
        <SimplePage title="Documents">
            <h1 className="text-2xl font-bold">Documents for {address}</h1>
            <p className="text-brand-muted mt-1">Shared privately with {name}.</p>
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
                    <p className="text-sm">We'll send a code to your mobile ending {mobile.slice(-3)} before showing the documents.</p>
                    <div>
                        <button
                            type="button"
                            disabled={send.processing}
                            onClick={() => send.post(`/disclosure/${token}/code`, { preserveScroll: true })}
                            className="border-brand-line min-h-11 rounded-full border bg-white px-5 text-sm font-semibold"
                        >
                            Send me a code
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
                            Open the documents
                        </button>
                    </form>
                </section>
            ) : (
                <>
                    <section aria-labelledby="docs-title" className="mt-5 rounded-2xl bg-white p-5">
                        <h2 id="docs-title" className="text-lg font-semibold">
                            Your documents
                        </h2>
                        {current.length === 0 ? (
                            <p className="mt-2 text-sm">Nothing has been shared yet.</p>
                        ) : (
                            <ul className="divide-brand-line mt-2 divide-y">
                                {current.map((d) => (
                                    <li key={d.id} className="flex flex-wrap items-center gap-3 py-3">
                                        <FileText className="size-5 shrink-0" aria-hidden />
                                        <div className="min-w-0 flex-1">
                                            <p className="font-medium">
                                                {d.title} <span className="text-brand-muted text-sm">version {d.version}</span>
                                            </p>
                                            <p className="text-brand-muted text-sm">
                                                Given {dateText(d.given_at)}
                                                {d.acknowledged_at ? ` · you confirmed receipt ${dateText(d.acknowledged_at)}` : ''}
                                            </p>
                                        </div>
                                        {d.acknowledged_at && <CheckCircle2 className="text-brand-green size-5" aria-label="Received" />}
                                        <a
                                            href={`/disclosure/${token}/documents/${d.id}`}
                                            className="border-brand-line inline-flex min-h-10 items-center gap-1 rounded-full border px-4 text-sm font-semibold"
                                        >
                                            <Download className="size-4" aria-hidden /> Download <span className="sr-only">{d.title}</span>
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {older.length > 0 && (
                            <p className="text-brand-muted mt-3 text-sm">
                                Replaced by newer versions: {older.map((d) => `${d.title} version ${d.version}`).join(', ')}.
                            </p>
                        )}
                    </section>

                    {to_acknowledge > 0 && (
                        <form onSubmit={submitAck} className="mt-5 grid gap-3 rounded-2xl bg-white p-5" noValidate>
                            <h2 className="text-lg font-semibold">Confirm you have received them</h2>
                            <label className="flex items-start gap-3 text-sm">
                                <input
                                    type="checkbox"
                                    className="mt-0.5 size-5"
                                    checked={ack.data.confirm}
                                    onChange={(e) => ack.setData('confirm', e.target.checked)}
                                />
                                <span>
                                    I have received {to_acknowledge === 1 ? 'this document' : `these ${to_acknowledge} documents`} for {address}.
                                    Confirming receipt doesn't mean you agree to buy.
                                </span>
                            </label>
                            <InputError message={ack.errors.confirm} />
                            <div>
                                <button
                                    type="submit"
                                    disabled={ack.processing}
                                    className="bg-brand-ink min-h-11 rounded-full px-5 text-sm font-semibold text-white"
                                >
                                    Confirm receipt
                                </button>
                            </div>
                        </form>
                    )}
                    <p className="text-brand-muted mt-5 text-sm">
                        Each copy shows your name and the date along the bottom. Have your conveyancer or solicitor check the documents before you
                        sign anything.
                    </p>
                </>
            )}
        </SimplePage>
    );
}
