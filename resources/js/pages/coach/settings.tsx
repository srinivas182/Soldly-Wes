/** Daily coach settings (Sprint 42.6): how the tip shows, phone notifications, times, weekends, and the team switch. */
import { router, useForm, usePage } from '@inertiajs/react';
import { Bell, BellOff, Lightbulb, PartyPopper, Smartphone } from 'lucide-react';
import { useState } from 'react';

import { SectionCard } from '@/components/soldly/section-card';
import { Button } from '@/components/ui/button';
import BackOfficeShell from '@/layouts/back-office-shell';
import { enablePush } from '@/lib/push';
import { type SharedData } from '@/types';

type Prefs = {
    show: 'modal' | 'card' | 'off';
    push_morning: boolean;
    push_evening: boolean;
    morning_at: string;
    evening_at: string;
    weekends: boolean;
    timezone: string;
};

interface Props {
    area: 'agent' | 'agency';
    prefs: Prefs;
    timezones: Record<string, string>;
    on: boolean;
    hqOn: boolean;
    teamOn: boolean;
    canManage: boolean;
    push: { configured: boolean; publicKey: string | null; devices: number };
    recent: { kind: 'tip' | 'cheer'; text: string; day: string }[];
}

const SHOW_OPTIONS: { value: Prefs['show']; label: string; hint: string }[] = [
    { value: 'modal', label: 'A pop-up', hint: 'On your first visit each day' },
    { value: 'card', label: 'A card', hint: 'At the top of the page, no pop-up' },
    { value: 'off', label: 'Off', hint: 'No tip in the back office' },
];

function isIphoneBrowser(): boolean {
    if (typeof navigator === 'undefined') return false;
    const standalone = typeof window !== 'undefined' && window.matchMedia?.('(display-mode: standalone)').matches;

    return /iPhone|iPad|iPod/.test(navigator.userAgent) && !standalone;
}

export default function CoachSettings({ area, prefs, timezones, on, hqOn, teamOn, canManage, push, recent }: Props) {
    const brand = usePage<SharedData>().props.name ?? 'Soldly';
    const form = useForm<Prefs>(prefs);
    const [pushError, setPushError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        form.put(`/${area}/coach`, { preserveScroll: true });
    };

    const turnOnPush = async () => {
        setPushError(null);
        setBusy(true);
        try {
            const sub = await enablePush(push.publicKey ?? '');
            router.post(`/${area}/coach/push`, { endpoint: sub.endpoint, keys: sub.keys }, { preserveScroll: true });
        } catch (error) {
            setPushError(error instanceof Error ? error.message : 'Notifications could not be turned on.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <BackOfficeShell area={area} title="Daily coach">
            <div className="max-w-3xl space-y-6">
                <header>
                    <h1 className="text-2xl font-semibold">Daily coach</h1>
                    <p className="text-muted-foreground mt-1">
                        A short, practical tip each morning, built from your own day, and a quick well done in the evening when you've had a real win.
                    </p>
                </header>

                {!on && (
                    <p role="status" className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950">
                        {!hqOn
                            ? `The daily coach is switched off for everyone on ${brand} at the moment.`
                            : 'Your agency has switched the daily coach off for the team.'}
                    </p>
                )}

                <form onSubmit={save} className="space-y-6">
                    <SectionCard title="In the back office">
                        <fieldset>
                            <legend className="mb-3 text-sm font-medium">Show my tip as</legend>
                            <div className="grid gap-3 sm:grid-cols-3">
                                {SHOW_OPTIONS.map((o) => (
                                    <label
                                        key={o.value}
                                        className={`has-[:focus-visible]:ring-ring cursor-pointer rounded-xl border p-3 text-sm has-[:focus-visible]:ring-2 ${form.data.show === o.value ? 'border-primary bg-primary/5' : ''}`}
                                    >
                                        <input
                                            type="radio"
                                            name="show"
                                            value={o.value}
                                            checked={form.data.show === o.value}
                                            onChange={() => form.setData('show', o.value)}
                                            className="sr-only"
                                        />
                                        <span className="block font-medium">{o.label}</span>
                                        <span className="text-muted-foreground block">{o.hint}</span>
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    </SectionCard>

                    <SectionCard title="On your phone">
                        <div className="space-y-4 text-sm">
                            <label className="flex items-center gap-3">
                                <input
                                    type="checkbox"
                                    checked={form.data.push_morning}
                                    onChange={(e) => form.setData('push_morning', e.target.checked)}
                                />
                                <span>Morning tip at</span>
                                <input
                                    type="time"
                                    aria-label="Morning tip time"
                                    value={form.data.morning_at}
                                    onChange={(e) => form.setData('morning_at', e.target.value)}
                                    className="rounded-md border px-2 py-1"
                                />
                            </label>
                            <label className="flex items-center gap-3">
                                <input
                                    type="checkbox"
                                    checked={form.data.push_evening}
                                    onChange={(e) => form.setData('push_evening', e.target.checked)}
                                />
                                <span>Evening well done at</span>
                                <input
                                    type="time"
                                    aria-label="Evening message time"
                                    value={form.data.evening_at}
                                    onChange={(e) => form.setData('evening_at', e.target.value)}
                                    className="rounded-md border px-2 py-1"
                                />
                                <span className="text-muted-foreground">(only on days with a real win)</span>
                            </label>
                            {form.errors.evening_at && <p className="text-red-700">{form.errors.evening_at}</p>}
                            <label className="flex items-center gap-3">
                                <input type="checkbox" checked={form.data.weekends} onChange={(e) => form.setData('weekends', e.target.checked)} />
                                <span>Send on weekends too</span>
                            </label>
                            <label className="block">
                                <span className="mb-1 block font-medium">Your time zone</span>
                                <select
                                    value={form.data.timezone}
                                    onChange={(e) => form.setData('timezone', e.target.value)}
                                    className="w-full rounded-md border px-3 py-2 sm:w-auto"
                                >
                                    {Object.entries(timezones).map(([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <div className="bg-muted/50 rounded-xl p-4">
                                {!push.configured ? (
                                    <p className="text-muted-foreground flex items-center gap-2">
                                        <BellOff aria-hidden className="size-4" /> Phone notifications aren't set up on {brand} yet.
                                    </p>
                                ) : push.devices > 0 ? (
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <p className="flex items-center gap-2">
                                            <Bell aria-hidden className="size-4 text-green-700" /> Notifications are on for {push.devices} device
                                            {push.devices === 1 ? '' : 's'}.
                                        </p>
                                        <div className="flex gap-2">
                                            <Button type="button" variant="outline" size="sm" onClick={turnOnPush} disabled={busy}>
                                                Add this device
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => router.delete(`/${area}/coach/push`, { preserveScroll: true })}
                                            >
                                                Turn off
                                            </Button>
                                        </div>
                                    </div>
                                ) : (
                                    <div className="space-y-3">
                                        <Button type="button" onClick={turnOnPush} disabled={busy}>
                                            <Smartphone aria-hidden className="size-4" /> Turn on notifications on this device
                                        </Button>
                                        {isIphoneBrowser() && (
                                            <p className="text-muted-foreground">
                                                On an iPhone: tap the Share button in Safari, choose <strong>Add to Home Screen</strong>, open {brand}{' '}
                                                from your Home Screen, then come back here and turn notifications on.
                                            </p>
                                        )}
                                    </div>
                                )}
                                {pushError && (
                                    <p role="alert" className="mt-2 text-red-700">
                                        {pushError}
                                    </p>
                                )}
                            </div>
                        </div>
                    </SectionCard>

                    <Button type="submit" disabled={form.processing}>
                        Save settings
                    </Button>
                </form>

                {canManage && (
                    <SectionCard title="For your team">
                        <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                            <p>{teamOn ? 'The daily coach is on for everyone in your agency.' : 'The daily coach is off for your agency.'}</p>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => router.put(`/${area}/coach/team`, { on: !teamOn }, { preserveScroll: true })}
                            >
                                {teamOn ? 'Turn off for the team' : 'Turn on for the team'}
                            </Button>
                        </div>
                    </SectionCard>
                )}

                {recent.length > 0 && (
                    <SectionCard title="Recent tips and wins">
                        <ul className="space-y-3 text-sm">
                            {recent.map((m, i) => (
                                <li key={i} className="flex gap-3">
                                    {m.kind === 'tip' ? (
                                        <Lightbulb aria-label="Tip" className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                    ) : (
                                        <PartyPopper aria-label="Well done" className="mt-0.5 size-4 shrink-0 text-green-700" />
                                    )}
                                    <span>
                                        <span className="text-muted-foreground">{m.day}: </span>
                                        {m.text}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}
            </div>
        </BackOfficeShell>
    );
}
