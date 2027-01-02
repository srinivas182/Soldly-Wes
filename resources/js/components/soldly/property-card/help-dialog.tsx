import { router } from '@inertiajs/react';
import { Check, Copy, Link2 } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

export interface HelpLink {
    id: number;
    name: string;
    role: string;
    rooms: string[];
    until: string;
    opened: boolean;
    live: boolean;
    url: string | null;
}

/**
 * Get help (Sprint 72.5): a link for a photographer, a trade or family, for chosen rooms, for 1, 7 or 30 days, with no
 * account. They never see your photos, prices, serial numbers, notes or other rooms.
 */
export function HelpDialog({
    open,
    onClose,
    base,
    rooms,
    links,
    roles,
    days,
}: {
    open: boolean;
    onClose: () => void;
    base: string;
    rooms: { id: number; label: string }[];
    links: HelpLink[];
    roles: Record<string, string>;
    days: number[];
}) {
    const [name, setName] = useState('');
    const [role, setRole] = useState(Object.keys(roles)[0] ?? 'photographer');
    const [chosen, setChosen] = useState<number[]>([]);
    const [length, setLength] = useState(7);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [copied, setCopied] = useState<number | null>(null);
    const make = () =>
        router.post(
            `${base}/links`,
            { name, role, rooms: chosen, days: length },
            {
                preserveScroll: true,
                preserveState: true,
                onError: setErrors,
                onSuccess: () => {
                    setErrors({});
                    setName('');
                    setChosen([]);
                },
            },
        );
    const copy = async (l: HelpLink) => {
        if (!l.url) return;
        try {
            await navigator.clipboard.writeText(l.url);
        } catch {
            /* the link is also shown to select by hand */
        }
        setCopied(l.id);
        setTimeout(() => setCopied(null), 2500);
    };
    const live = links.filter((l) => l.live);
    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Get help</DialogTitle>
                    <DialogDescription>
                        They add photos, sizes, surfaces and appliances on their phone. No account needed. They see the address and the rooms you
                        choose, never your photos, prices, serial numbers, notes or other rooms.
                    </DialogDescription>
                </DialogHeader>
                {live.length > 0 && (
                    <ul className="space-y-2" aria-label="Open links">
                        {live.map((l) => (
                            <li key={l.id} className="bg-brand-mint rounded-xl p-3 text-sm">
                                <b>{l.name}</b>, {l.role.toLowerCase()}
                                <p className="text-brand-muted text-xs">
                                    {l.rooms.length} {l.rooms.length === 1 ? 'room' : 'rooms'}, until {l.until}.{' '}
                                    {l.opened ? 'Opened.' : 'Not opened yet.'}
                                </p>
                                {l.url && (
                                    <input
                                        readOnly
                                        value={l.url}
                                        onFocus={(e) => e.currentTarget.select()}
                                        aria-label={`Link for ${l.name}`}
                                        className="border-brand-line mt-2 h-9 w-full rounded-lg border bg-white px-2 text-xs"
                                    />
                                )}
                                <div className="mt-2 flex gap-3">
                                    <button type="button" onClick={() => copy(l)} className="text-brand-green flex items-center gap-1 font-semibold">
                                        {copied === l.id ? <Check className="size-4" aria-hidden /> : <Copy className="size-4" aria-hidden />}{' '}
                                        {copied === l.id ? 'Copied' : 'Copy the link'}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => router.delete(`${base}/links/${l.id}`, { preserveScroll: true, preserveState: true })}
                                        className="text-brand-orange font-semibold"
                                    >
                                        End it
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => router.post(`${base}/links/${l.id}/renew`, {}, { preserveScroll: true, preserveState: true })}
                                        className="text-brand-ink font-semibold"
                                        aria-label={`Send ${l.name} a new link (the old one stops working)`}
                                    >
                                        Send a new link
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className="text-sm sm:col-span-2">
                        <span className="text-brand-muted mb-1 block text-xs font-semibold">Who helps you?</span>
                        <input
                            value={name}
                            onChange={(e) => setName(e.target.value)}
                            placeholder="Such as Tom"
                            maxLength={60}
                            className="border-brand-line h-10 w-full rounded-lg border px-3"
                        />
                        {errors.name && <span className="text-brand-orange text-xs">{errors.name}</span>}
                    </label>
                    <label className="text-sm">
                        <span className="text-brand-muted mb-1 block text-xs font-semibold">Who is it?</span>
                        <select
                            value={role}
                            onChange={(e) => setRole(e.target.value)}
                            className="border-brand-line h-10 w-full rounded-lg border bg-white px-2"
                        >
                            {Object.entries(roles).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-sm">
                        <span className="text-brand-muted mb-1 block text-xs font-semibold">The link works for</span>
                        <select
                            value={length}
                            onChange={(e) => setLength(Number(e.target.value))}
                            className="border-brand-line h-10 w-full rounded-lg border bg-white px-2"
                        >
                            {days.map((d) => (
                                <option key={d} value={d}>
                                    {d === 1 ? '1 day' : `${d} days`}
                                </option>
                            ))}
                        </select>
                    </label>
                    <fieldset className="sm:col-span-2">
                        <legend className="text-brand-muted mb-1 text-xs font-semibold">Rooms</legend>
                        <button
                            type="button"
                            onClick={() => setChosen(chosen.length === rooms.length ? [] : rooms.map((r) => r.id))}
                            className="text-brand-green mb-2 text-sm font-semibold"
                        >
                            {chosen.length === rooms.length ? 'Choose none' : 'Choose all'}
                        </button>
                        <div className="flex flex-wrap gap-2">
                            {rooms.map((r) => {
                                const on = chosen.includes(r.id);
                                return (
                                    <button
                                        key={r.id}
                                        type="button"
                                        aria-pressed={on}
                                        onClick={() => setChosen(on ? chosen.filter((x) => x !== r.id) : [...chosen, r.id])}
                                        className={`rounded-full border px-3 py-1.5 text-sm ${on ? 'border-brand-green bg-brand-green text-white' : 'border-brand-line'}`}
                                    >
                                        {r.label}
                                    </button>
                                );
                            })}
                        </div>
                        {errors.rooms && <span className="text-brand-orange text-xs">{errors.rooms}</span>}
                    </fieldset>
                </div>
                <Button
                    onClick={make}
                    disabled={name.trim() === '' || chosen.length === 0}
                    className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white"
                >
                    <Link2 /> Make the link
                </Button>
            </DialogContent>
        </Dialog>
    );
}
