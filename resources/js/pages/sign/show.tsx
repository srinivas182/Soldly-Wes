import { useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, ExternalLink, ShieldCheck } from 'lucide-react';
import { type FormEventHandler, type PointerEvent, useRef, useState } from 'react';

import InputError from '@/components/input-error';
import { FraudWarning } from '@/components/soldly/sale-tracker';
import { SimplePage } from '@/components/soldly/simple-page';
import { type SharedData } from '@/types';

export interface SignShowProps {
    token: string;
    title: string;
    address: string;
    name: string;
    role: string;
    mobile: string;
    verified: boolean;
    status: 'sent' | 'completed' | 'declined' | 'voided';
    signed_at: string | null;
    declined: boolean;
    turn: boolean;
    viewed: boolean;
    consent: string;
    kind: string;
    initial_pages: boolean;
    signers: { name: string; role: string; signed: boolean; me: boolean }[];
    signed_copy: boolean;
}

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-4 py-2.5';

/** A box to draw a signature with a finger, pen or mouse. Gives a PNG data URL. */
export function SignaturePad({ onChange }: { onChange: (dataUrl: string | null) => void }) {
    const canvas = useRef<HTMLCanvasElement>(null);
    const drawing = useRef(false);
    const point = (e: PointerEvent<HTMLCanvasElement>) => {
        const rect = e.currentTarget.getBoundingClientRect();
        return [
            ((e.clientX - rect.left) * e.currentTarget.width) / rect.width,
            ((e.clientY - rect.top) * e.currentTarget.height) / rect.height,
        ] as const;
    };

    return (
        <div>
            <canvas
                ref={canvas}
                width={600}
                height={180}
                className="border-brand-line w-full touch-none rounded-xl border bg-white"
                aria-label="Draw your signature here"
                onPointerDown={(e) => {
                    const ctx = e.currentTarget.getContext('2d');
                    if (!ctx) return;
                    drawing.current = true;
                    const [x, y] = point(e);
                    ctx.lineWidth = 3;
                    ctx.lineCap = 'round';
                    ctx.strokeStyle = '#10241F';
                    ctx.beginPath();
                    ctx.moveTo(x, y);
                }}
                onPointerMove={(e) => {
                    if (!drawing.current) return;
                    const ctx = e.currentTarget.getContext('2d');
                    if (!ctx) return;
                    const [x, y] = point(e);
                    ctx.lineTo(x, y);
                    ctx.stroke();
                }}
                onPointerUp={(e) => {
                    drawing.current = false;
                    onChange(e.currentTarget.toDataURL('image/png'));
                }}
            />
            <button
                type="button"
                className="mt-1 text-sm underline"
                onClick={() => {
                    const c = canvas.current;
                    c?.getContext('2d')?.clearRect(0, 0, c.width, c.height);
                    onChange(null);
                }}
            >
                Clear
            </button>
        </div>
    );
}

/** A signer's page: confirm their mobile, read the document, agree, and sign or decline. */
export default function SignShow(props: SignShowProps) {
    const {
        token,
        title,
        address,
        name,
        role,
        mobile,
        verified,
        status,
        signed_at,
        declined,
        turn,
        viewed,
        consent,
        kind,
        initial_pages,
        signers,
        signed_copy,
    } = props;
    const { flash } = usePage<SharedData>().props;
    const base = `/sign/${token}`;
    const send = useForm({});
    const verify = useForm({ code: '' });
    const sign = useForm<{ consent: boolean; type: 'typed' | 'drawn'; text: string; image: string | null }>({
        consent: false,
        type: 'typed',
        text: '',
        image: null,
    });
    const decline = useForm({ reason: '' });
    const [opened, setOpened] = useState(viewed);
    const [declining, setDeclining] = useState(false);

    const submitVerify: FormEventHandler = (e) => {
        e.preventDefault();
        verify.post(`${base}/verify`, { preserveScroll: true });
    };
    const submitSign: FormEventHandler = (e) => {
        e.preventDefault();
        sign.post(base, { preserveScroll: true });
    };
    const submitDecline: FormEventHandler = (e) => {
        e.preventDefault();
        decline.post(`${base}/decline`, { preserveScroll: true });
    };

    return (
        <SimplePage title={`Sign: ${title}`}>
            <h1 className="text-2xl font-bold">{title}</h1>
            <p className="text-brand-muted mt-1">
                {address} · for {name}, as the {role.toLowerCase()}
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
                    <p className="text-sm">We'll send a code to your mobile ending {mobile.slice(-3)}.</p>
                    <div>
                        <button
                            type="button"
                            disabled={send.processing}
                            onClick={() => send.post(`${base}/code`, { preserveScroll: true })}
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
                            Continue
                        </button>
                    </form>
                </section>
            ) : (
                <>
                    <section aria-labelledby="who-title" className="mt-5 rounded-2xl bg-white p-5">
                        <h2 id="who-title" className="text-lg font-semibold">
                            Who signs, in order
                        </h2>
                        <ol className="mt-2 space-y-1 text-sm">
                            {signers.map((s, i) => (
                                <li key={i} className="flex items-center gap-2">
                                    {s.signed ? (
                                        <CheckCircle2 className="text-brand-green size-4" aria-label="Signed" />
                                    ) : (
                                        <span className="text-brand-muted">{i + 1}.</span>
                                    )}
                                    {s.name} ({s.role.toLowerCase()}){s.me ? ', you' : ''}
                                </li>
                            ))}
                        </ol>
                    </section>

                    {status === 'completed' && signed_copy ? (
                        <p className="bg-tone-green-bg text-tone-green-fg mt-5 rounded-xl p-4">
                            Everyone has signed.{' '}
                            <a href={`${base}/signed.pdf`} className="font-semibold underline">
                                Download the signed copy
                            </a>
                            .
                        </p>
                    ) : status === 'voided' ? (
                        <p className="bg-tone-gray-bg mt-5 rounded-xl p-4">This document was cancelled. You don't need to do anything.</p>
                    ) : status === 'declined' ? (
                        <p className="bg-tone-gray-bg mt-5 rounded-xl p-4">
                            {declined ? 'You declined to sign.' : 'Someone declined to sign, so this document was not signed.'}
                        </p>
                    ) : signed_at ? (
                        <p className="bg-tone-green-bg text-tone-green-fg mt-5 rounded-xl p-4">
                            You have signed. We'll email you the signed copy once everyone has signed.
                        </p>
                    ) : !turn ? (
                        <p className="bg-tone-blue-bg text-tone-blue-fg mt-5 rounded-xl p-4">It isn't your turn yet. We'll email you when it is.</p>
                    ) : (
                        <>
                            <section aria-labelledby="read-title" className="mt-5 rounded-2xl bg-white p-5">
                                <h2 id="read-title" className="text-lg font-semibold">
                                    1. Read the document
                                </h2>
                                <p className="mt-1 text-sm">
                                    Open it and read every page. Have your conveyancer or solicitor check it before you sign.
                                    {initial_pages ? ' Your initials will be added to every page.' : ''}
                                </p>
                                <a
                                    href={`${base}/document.pdf`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    onClick={() => setOpened(true)}
                                    className="border-brand-line mt-3 inline-flex min-h-11 items-center gap-2 rounded-full border px-5 text-sm font-semibold"
                                >
                                    Open {title} <ExternalLink className="size-4" aria-hidden />
                                    <span className="sr-only">(opens in a new tab)</span>
                                </a>
                            </section>

                            <form onSubmit={submitSign} className="mt-5 grid gap-4 rounded-2xl bg-white p-5" noValidate>
                                <h2 className="text-lg font-semibold">2. Sign</h2>
                                {!opened && <p className="text-tone-orange-fg text-sm">Open the document first.</p>}
                                <fieldset className="flex gap-4 text-sm">
                                    <legend className="sr-only">How to sign</legend>
                                    <label className="flex items-center gap-2">
                                        <input type="radio" checked={sign.data.type === 'typed'} onChange={() => sign.setData('type', 'typed')} />{' '}
                                        Type my name
                                    </label>
                                    <label className="flex items-center gap-2">
                                        <input type="radio" checked={sign.data.type === 'drawn'} onChange={() => sign.setData('type', 'drawn')} />{' '}
                                        Draw my signature
                                    </label>
                                </fieldset>
                                {sign.data.type === 'typed' ? (
                                    <label className="text-sm font-medium">
                                        Your full name
                                        <input
                                            className={`${field} text-xl italic`}
                                            value={sign.data.text}
                                            onChange={(e) => sign.setData('text', e.target.value)}
                                            placeholder={name}
                                        />
                                        <InputError message={sign.errors.text} />
                                    </label>
                                ) : (
                                    <div>
                                        <SignaturePad onChange={(img) => sign.setData('image', img)} />
                                        <InputError message={sign.errors.image} />
                                    </div>
                                )}
                                <label className="flex items-start gap-3 text-sm">
                                    <input
                                        type="checkbox"
                                        className="mt-0.5 size-5"
                                        checked={sign.data.consent}
                                        onChange={(e) => sign.setData('consent', e.target.checked)}
                                    />
                                    <span>{consent}</span>
                                </label>
                                <InputError message={sign.errors.consent ?? (sign.errors as Record<string, string>).signature} />
                                {kind === 'offer_acceptance' && (
                                    <p className="text-sm">
                                        In Western Australia, the Offer and Acceptance binds both sides once the seller signs and the buyer is told.
                                    </p>
                                )}
                                <div className="flex flex-wrap gap-3">
                                    <button
                                        type="submit"
                                        disabled={sign.processing || !opened}
                                        className="bg-brand-ink min-h-11 rounded-full px-6 text-sm font-semibold text-white disabled:opacity-50"
                                    >
                                        Sign {title}
                                    </button>
                                    <button
                                        type="button"
                                        className="min-h-11 px-3 text-sm underline"
                                        onClick={() => setDeclining(!declining)}
                                        aria-expanded={declining}
                                    >
                                        I don't want to sign
                                    </button>
                                </div>
                            </form>

                            {declining && (
                                <form onSubmit={submitDecline} className="mt-3 grid gap-2 rounded-2xl bg-white p-5" noValidate>
                                    <label className="text-sm font-medium">
                                        Why? They will see this.
                                        <textarea
                                            className={field}
                                            rows={2}
                                            value={decline.data.reason}
                                            onChange={(e) => decline.setData('reason', e.target.value)}
                                        />
                                    </label>
                                    <InputError message={decline.errors.reason} />
                                    <div>
                                        <button
                                            type="submit"
                                            disabled={decline.processing}
                                            className="border-brand-line min-h-11 rounded-full border px-5 text-sm font-semibold"
                                        >
                                            Decline to sign
                                        </button>
                                    </div>
                                </form>
                            )}
                        </>
                    )}
                    <FraudWarning />
                </>
            )}
        </SimplePage>
    );
}
