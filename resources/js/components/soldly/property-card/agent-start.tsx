import { Link, useForm } from '@inertiajs/react';
import { House } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

export interface AgentCardInfo {
    card: { id: string | null; state: 'started' | 'sent' | 'taken'; sent: string | null } | null;
    start: {
        name: string;
        email: string | null;
        address: string;
        suburb: string | null;
        state: string | null;
        postcode: string | null;
        commercial: boolean;
    };
    types: { residential: Record<string, string>; commercial: Record<string, string> };
}

const STATES = ['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];
const field = 'border-brand-line mt-1 block h-10 w-full rounded-lg border bg-white px-3 text-sm';

/** "12 Gull Street, Seaview QLD 4561" or "3/12 Gull Street" → unit, number and street. */
export function splitStreet(address: string): { unit_number: string; street_number: string; street_name: string } {
    const first = address.split(',')[0].trim();
    const m = first.match(/^(?:(\w+)\s*\/\s*)?(\d+[A-Za-z]?(?:-\d+[A-Za-z]?)?)\s+(.+)$/);
    return m ? { unit_number: m[1] ?? '', street_number: m[2], street_name: m[3] } : { unit_number: '', street_number: '', street_name: first };
}

/**
 * Sprint 72.8: on a seller prospect, the agent starts a Property Card at the appraisal, with the owner's yes,
 * walks through the home with them and sends it. After the owner takes it, the agent sees only that they did.
 */
export function AgentPropertyCard({ area, dealId, info }: { area: string; dealId: number; info: AgentCardInfo }) {
    const [open, setOpen] = useState(false);
    const street = splitStreet(info.start.address);
    const form = useForm({
        name: info.start.name,
        email: info.start.email ?? '',
        category: info.start.commercial ? 'commercial' : 'residential',
        property_type: info.start.commercial ? 'office' : 'house',
        ...street,
        suburb: info.start.suburb ?? (info.start.address.split(',')[1] ?? '').replace(/\s+(NSW|VIC|QLD|WA|SA|TAS|ACT|NT)\b.*$/i, '').trim(),
        state: info.start.state ?? 'NSW',
        postcode: info.start.postcode ?? '',
        owner_said_yes: false as boolean,
    });
    const types = form.data.category === 'commercial' ? info.types.commercial : info.types.residential;
    const card = info.card;

    return (
        <div className="flex items-start gap-3">
            <span className="bg-brand-mint text-brand-green grid size-9 shrink-0 place-items-center rounded-xl" aria-hidden>
                <House className="size-4" />
            </span>
            <div className="min-w-0 flex-1 text-sm">
                {card === null && (
                    <>
                        <p>
                            Walk through the home with the owner and fill in their Property Card: rooms, sizes, photos and appliances. It becomes
                            theirs when they say yes, and then only they can open it.
                        </p>
                        <Button onClick={() => setOpen(true)} className="bg-brand-green hover:bg-brand-green-dark mt-3 rounded-full text-white">
                            Start a Property Card
                        </Button>
                    </>
                )}
                {card?.state === 'started' && card.id && (
                    <>
                        <p>You started the owner's Property Card. Send it to them when you're done.</p>
                        <Link href={`/seller/property-card/${card.id}`} className="text-brand-green mt-2 inline-block font-semibold underline">
                            Open the card
                        </Link>
                    </>
                )}
                {card?.state === 'sent' && card.id && (
                    <>
                        <p>Sent to the owner on {card.sent}. Waiting for them to say yes.</p>
                        <Link href={`/seller/property-card/${card.id}`} className="text-brand-green mt-2 inline-block font-semibold underline">
                            Open the card
                        </Link>
                    </>
                )}
                {card?.state === 'taken' && <p>The owner took their Property Card. Only they can open it now.</p>}
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Start a Property Card</DialogTitle>
                        <DialogDescription>
                            For the owner, at the appraisal. It becomes theirs when they say yes, and then you can no longer open it.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        className="grid gap-3 text-sm"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(`/${area}/pipeline/${dealId}/property-card`);
                        }}
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label>
                                Owner's name
                                <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                                <InputError message={form.errors.name} />
                            </label>
                            <label>
                                Owner's email
                                <input
                                    type="email"
                                    className={field}
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                />
                                <InputError message={form.errors.email} />
                            </label>
                        </div>
                        <fieldset className="flex gap-2">
                            <legend className="mb-1">It is</legend>
                            {(['residential', 'commercial'] as const).map((c) => (
                                <button
                                    key={c}
                                    type="button"
                                    aria-pressed={form.data.category === c}
                                    onClick={() =>
                                        form.setData((d) => ({ ...d, category: c, property_type: c === 'commercial' ? 'office' : 'house' }))
                                    }
                                    className={`rounded-full border px-4 py-1.5 ${form.data.category === c ? 'bg-brand-green border-brand-green text-white' : 'border-brand-line bg-white'}`}
                                >
                                    {c === 'commercial' ? 'A commercial place' : 'A home'}
                                </button>
                            ))}
                        </fieldset>
                        <label>
                            Type
                            <select className={field} value={form.data.property_type} onChange={(e) => form.setData('property_type', e.target.value)}>
                                {Object.entries(types).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <div className="grid grid-cols-[5rem_5rem_1fr] gap-2">
                            <label>
                                Unit
                                <input
                                    className={field}
                                    value={form.data.unit_number}
                                    onChange={(e) => form.setData('unit_number', e.target.value)}
                                />
                            </label>
                            <label>
                                Number
                                <input
                                    className={field}
                                    value={form.data.street_number}
                                    onChange={(e) => form.setData('street_number', e.target.value)}
                                />
                            </label>
                            <label>
                                Street
                                <input
                                    className={field}
                                    value={form.data.street_name}
                                    onChange={(e) => form.setData('street_name', e.target.value)}
                                />
                                <InputError message={form.errors.street_name} />
                            </label>
                        </div>
                        <div className="grid grid-cols-[1fr_5.5rem_5.5rem] gap-2">
                            <label>
                                Suburb
                                <input className={field} value={form.data.suburb} onChange={(e) => form.setData('suburb', e.target.value)} />
                                <InputError message={form.errors.suburb} />
                            </label>
                            <label>
                                State
                                <select className={field} value={form.data.state} onChange={(e) => form.setData('state', e.target.value)}>
                                    {STATES.map((s) => (
                                        <option key={s}>{s}</option>
                                    ))}
                                </select>
                            </label>
                            <label>
                                Postcode
                                <input
                                    className={field}
                                    inputMode="numeric"
                                    value={form.data.postcode}
                                    onChange={(e) => form.setData('postcode', e.target.value)}
                                />
                                <InputError message={form.errors.postcode} />
                            </label>
                        </div>
                        <label className="bg-brand-mint flex items-start gap-3 rounded-xl p-3">
                            <input
                                type="checkbox"
                                className="accent-brand-green mt-0.5 size-4"
                                checked={form.data.owner_said_yes}
                                onChange={(e) => form.setData('owner_said_yes', e.target.checked)}
                            />
                            <span>
                                <b className="block">The owner said yes</b>
                                They're happy for you to start their card and fill it in with them today.
                            </span>
                        </label>
                        <InputError message={form.errors.owner_said_yes} />
                        <Button type="submit" disabled={form.processing} className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white">
                            Start the card
                        </Button>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
