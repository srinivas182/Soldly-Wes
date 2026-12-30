import { router, useForm } from '@inertiajs/react';
import { CheckCircle2, ChevronRight, Circle } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { TestMobileHint } from '@/components/soldly/test-mobile-hint';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Profile {
    name: string;
    email: string;
    mobile: string;
    mobile_verified: boolean;
    conveyancer_name: string;
    conveyancer_email: string;
    open_to_contact: boolean;
    emails_stopped: boolean;
}

interface Badges {
    id: { label: string; until: string | null } | null;
    finance: string | null;
}

type ProfileForm = { conveyancer_name: string; conveyancer_email: string; open_to_contact: boolean };

const input =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-4 py-3 outline-none focus-visible:ring-2';

function Check({
    done,
    title,
    action,
    onAction,
    href,
    children,
}: {
    done: boolean;
    title: string;
    action: string;
    onAction?: () => void;
    href?: string;
    children: string;
}) {
    const Icon = done ? CheckCircle2 : Circle;
    const body = (
        <>
            <Icon className={done ? 'text-brand-green mt-0.5 size-5 shrink-0' : 'text-brand-muted mt-0.5 size-5 shrink-0'} aria-hidden />
            <span className="min-w-0 flex-1">
                <span className="block font-medium">
                    {title}
                    <span className="sr-only">{done ? ': done' : ': not done yet'}</span>
                </span>
                <span className="text-brand-muted block text-sm">{children}</span>
                {done ? (
                    <span className="text-brand-green mt-1 block text-sm font-semibold">Done</span>
                ) : (
                    <span className="text-brand-green mt-1 block text-sm font-semibold underline">{action}</span>
                )}
            </span>
            {!done && <ChevronRight className="text-brand-muted mt-0.5 size-5 shrink-0" aria-hidden />}
        </>
    );
    const row = 'flex min-h-11 w-full gap-3 rounded-xl px-2 py-2 text-left';

    if (done) {
        return <li className={row}>{body}</li>;
    }

    return (
        <li>
            {href ? (
                <a href={href} className={`${row} hover:bg-brand-cream focus-visible:ring-brand-green outline-none focus-visible:ring-2`}>
                    {body}
                </a>
            ) : (
                <button
                    type="button"
                    onClick={onAction}
                    className={`${row} hover:bg-brand-cream focus-visible:ring-brand-green outline-none focus-visible:ring-2`}
                >
                    {body}
                </button>
            )}
        </li>
    );
}

/** Scrolls to a section and puts the cursor in its first box. */
function goTo(id: string) {
    const el = document.getElementById(id);
    el?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    el?.querySelector<HTMLInputElement>('input')?.focus({ preventScroll: true });
}

/** The ready-to-buy profile: filled once, it fills every offer form. Plus the buyer's privacy controls. */
export default function BuyerReady({ profile, badges, can_delete }: { profile: Profile; badges: Badges; can_delete: boolean }) {
    const form = useForm<ProfileForm>({
        conveyancer_name: profile.conveyancer_name,
        conveyancer_email: profile.conveyancer_email,
        open_to_contact: profile.open_to_contact,
    });
    const mobile = useForm({ phone: profile.mobile, code: '' });
    const [codeSent, setCodeSent] = useState(false);
    const remove = useForm({ confirm_email: '' });
    const doneCount = [profile.mobile_verified, badges.id !== null, badges.finance !== null, profile.conveyancer_name !== ''].filter(Boolean).length;

    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.put('/buyer/ready', { preserveScroll: true });
    };
    const sendCode = () => {
        mobile.transform((d) => ({ phone: d.phone }));
        mobile.post('/buyer/ready/mobile-code', { preserveScroll: true, onSuccess: () => setCodeSent(true) });
    };
    const verify: FormEventHandler = (e) => {
        e.preventDefault();
        mobile.transform((d) => d);
        mobile.post('/buyer/ready/mobile', { preserveScroll: true, onSuccess: () => setCodeSent(false) });
    };
    const destroy: FormEventHandler = (e) => {
        e.preventDefault();
        remove.delete('/buyer/account');
    };

    return (
        <BackOfficeShell area="buyer" title="Ready to buy">
            <PageHeader title="Ready to buy" description="Fill this in once and every offer form is filled for you." />
            <FlashStatus />

            <div className="grid gap-5 xl:grid-cols-[1.2fr_1fr]">
                <div className="grid gap-5">
                    <SectionCard title="Your checklist">
                        <p className="text-brand-muted mb-2 text-sm">
                            {doneCount === 4 ? 'All 4 done. Your offers are filled in for you.' : `${doneCount} of 4 done. Tap an item to finish it.`}
                        </p>
                        <ul>
                            <Check
                                done={profile.mobile_verified}
                                title="Mobile confirmed"
                                action="Confirm my mobile"
                                onAction={() => goTo('your-mobile')}
                            >
                                No code to enter when you make an offer.
                            </Check>
                            <Check
                                done={badges.id !== null}
                                title={badges.id ? `ID verified (${badges.id.label})` : 'ID verified'}
                                action="Find a home to offer on"
                                href="/buyer/search"
                            >
                                {badges.id
                                    ? `Sellers see "ID verified" on your offers${badges.id.until ? ` until ${badges.id.until}` : ''}.`
                                    : 'Verify once when you make your first offer. Sellers see "ID verified" on every offer for a year.'}
                            </Check>
                            <Check
                                done={badges.finance !== null}
                                title={badges.finance ?? 'Finance ready'}
                                action="Find a home to offer on"
                                href="/buyer/search"
                            >
                                {badges.finance
                                    ? 'Sellers see this badge on your offers while your pre-approval is current.'
                                    : 'Add a pre-approval or proof of funds with an offer. Sellers see a badge, never the letter.'}
                            </Check>
                            <Check
                                done={profile.conveyancer_name !== ''}
                                title="Conveyancer chosen"
                                action="Add my conveyancer"
                                onAction={() => goTo('your-conveyancer')}
                            >
                                Filled into your offers, so the seller's conveyancer knows who to contact.
                            </Check>
                        </ul>
                    </SectionCard>

                    <div id="your-mobile" className="scroll-mt-24">
                        <SectionCard title="Your mobile">
                            {profile.mobile_verified && !codeSent && (
                                <p className="mb-3 text-sm">
                                    <strong>{profile.mobile}</strong> is confirmed.
                                </p>
                            )}
                            <form onSubmit={verify} className="grid gap-3" noValidate>
                                <label className="text-sm font-medium">
                                    {profile.mobile_verified ? 'Change your mobile' : 'Australian mobile'}
                                    <input
                                        type="tel"
                                        autoComplete="tel"
                                        className={input}
                                        value={mobile.data.phone}
                                        onChange={(e) => mobile.setData('phone', e.target.value)}
                                    />
                                </label>
                                <InputError message={mobile.errors.phone} />
                                <TestMobileHint onUse={(m) => mobile.setData('phone', m)} />
                                <button
                                    type="button"
                                    onClick={sendCode}
                                    disabled={mobile.processing || mobile.data.phone.trim() === ''}
                                    className="border-brand-ink min-h-11 rounded-full border px-5 font-semibold disabled:opacity-60"
                                >
                                    {codeSent ? 'Send the code again' : 'Send me a code'}
                                </button>
                                {codeSent && (
                                    <>
                                        <label className="text-sm font-medium">
                                            6-digit code
                                            <input
                                                inputMode="numeric"
                                                autoComplete="one-time-code"
                                                maxLength={6}
                                                className={input}
                                                value={mobile.data.code}
                                                onChange={(e) => mobile.setData('code', e.target.value.replace(/[^0-9]/g, ''))}
                                            />
                                        </label>
                                        <InputError message={mobile.errors.code} />
                                        <button
                                            type="submit"
                                            disabled={mobile.processing || mobile.data.code.length !== 6}
                                            className="bg-brand-ink min-h-11 rounded-full px-5 font-semibold text-white disabled:opacity-60"
                                        >
                                            Confirm my mobile
                                        </button>
                                    </>
                                )}
                            </form>
                        </SectionCard>
                    </div>

                    <div id="your-conveyancer" className="scroll-mt-24">
                        <SectionCard title="Your conveyancer and contact">
                            <form onSubmit={save} className="grid gap-3" noValidate>
                                <label className="text-sm font-medium">
                                    Conveyancer or solicitor
                                    <input
                                        className={input}
                                        value={form.data.conveyancer_name}
                                        onChange={(e) => form.setData('conveyancer_name', e.target.value)}
                                    />
                                </label>
                                <InputError message={form.errors.conveyancer_name} />
                                <label className="text-sm font-medium">
                                    Their email
                                    <input
                                        type="email"
                                        className={input}
                                        value={form.data.conveyancer_email}
                                        onChange={(e) => form.setData('conveyancer_email', e.target.value)}
                                    />
                                </label>
                                <InputError message={form.errors.conveyancer_email} />
                                <label className="flex min-h-11 items-start gap-3 text-sm">
                                    <input
                                        type="checkbox"
                                        className="mt-1 size-5"
                                        checked={form.data.open_to_contact}
                                        onChange={(e) => form.setData('open_to_contact', e.target.checked)}
                                    />
                                    <span>
                                        <span className="font-medium">Let sellers and agents send me matching homes</span>
                                        <span className="text-brand-muted block">
                                            SoldSolo sends them for you. They never see your name or details unless you reply.
                                        </span>
                                    </span>
                                </label>
                                <button
                                    type="submit"
                                    disabled={form.processing}
                                    className="bg-brand-ink min-h-11 rounded-full px-5 font-semibold text-white disabled:opacity-60"
                                >
                                    Save
                                </button>
                            </form>
                        </SectionCard>
                    </div>
                </div>

                <SectionCard title="Your privacy">
                    <div className="grid gap-5 text-sm">
                        <div>
                            <h3 className="font-semibold">Download my data</h3>
                            <p className="text-brand-muted">Everything you gave SoldSolo as a buyer, in one file.</p>
                            <a
                                href="/buyer/ready/my-data.json"
                                className="text-brand-green mt-1 inline-block min-h-11 content-center font-medium underline"
                            >
                                Download my data
                            </a>
                        </div>
                        <div>
                            <h3 className="font-semibold">Emails</h3>
                            {profile.emails_stopped ? (
                                <>
                                    <p className="text-brand-muted">All alert emails are stopped.</p>
                                    <button
                                        type="button"
                                        onClick={() => router.post('/buyer/ready/resume-emails', {}, { preserveScroll: true })}
                                        className="border-brand-ink mt-2 min-h-11 rounded-full border px-5 font-semibold"
                                    >
                                        Turn emails back on
                                    </button>
                                </>
                            ) : (
                                <>
                                    <p className="text-brand-muted">
                                        Stops every alert and every home sent by sellers. Emails about your own offers still come.
                                    </p>
                                    <button
                                        type="button"
                                        onClick={() => router.post('/buyer/ready/stop-emails', {}, { preserveScroll: true })}
                                        className="border-brand-ink mt-2 min-h-11 rounded-full border px-5 font-semibold"
                                    >
                                        Stop all emails
                                    </button>
                                </>
                            )}
                        </div>
                        {can_delete && (
                            <form onSubmit={destroy} noValidate>
                                <h3 className="font-semibold">Delete my account</h3>
                                <p className="text-brand-muted">
                                    Your searches and profile are deleted straight away. Offers you made stay with the seller's records.
                                </p>
                                <label className="mt-2 block font-medium">
                                    Type {profile.email} to confirm
                                    <input
                                        type="email"
                                        className={input}
                                        value={remove.data.confirm_email}
                                        onChange={(e) => remove.setData('confirm_email', e.target.value)}
                                    />
                                </label>
                                <InputError message={remove.errors.confirm_email} />
                                <button
                                    type="submit"
                                    disabled={remove.processing || remove.data.confirm_email === ''}
                                    className="bg-tone-red-fg mt-2 min-h-11 rounded-full px-5 font-semibold text-white disabled:opacity-60"
                                >
                                    Delete my account
                                </button>
                            </form>
                        )}
                    </div>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
