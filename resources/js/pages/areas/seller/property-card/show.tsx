import { Link, router } from '@inertiajs/react';
import { ArrowRight, Camera, ChevronDown, Download, Lock, MoreHorizontal, Pencil, Plus, Users } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { HelpDialog, type HelpLink } from '@/components/soldly/property-card/help-dialog';
import { AgentBanner, type CardHolder, YourAgent } from '@/components/soldly/property-card/holder';
import { ListingDialog } from '@/components/soldly/property-card/listing-dialog';
import { ProgressRing, RoomTile } from '@/components/soldly/property-card/parts';
import { PhotoSorter, type WaitingPhoto } from '@/components/soldly/property-card/photo-sorter';
import { SreDialog, type SreState } from '@/components/soldly/property-card/sre-dialog';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import BackOfficeShell from '@/layouts/back-office-shell';

import { type CardTypes } from './index';

export interface CardRoom {
    id: number;
    kind: string;
    name: string | null;
    label: string;
    area: number | null;
    photo: string | null;
    missing: string[];
    from_helpers?: number;
}

interface ShowProps {
    card: {
        id: string;
        address: string;
        short: string;
        category: string;
        property_type: string;
        type_label: string;
        unit_number: string | null;
        street_number: string | null;
        street_name: string;
        suburb: string;
        state: string;
        postcode: string;
        beds: number | null;
        baths: number | null;
        cars: number | null;
        land_m2: number | null;
        house_m2: number | null;
        front: string | null;
        photos: number;
        from_listing: boolean;
        features?: string[];
        hot_water?: string | null;
        power?: string[];
        plan?: string | null;
        things?: number;
    };
    rooms: CardRoom[];
    progress: { percent: number; done: number; of: number; next: { title: string; hint: string; room_id: number | null } | null };
    roomKinds: string[];
    types: CardTypes;
    home?: HomeChoices;
    links?: HelpLink[];
    helperRoles?: Record<string, string>;
    helperDays?: number[];
    drafts?: { id: string; address: string }[];
    cardPhotos?: { id: string; thumb: string }[];
    /** Sprint 76.1: photos waiting to be put in rooms, and whether AI sorts them. */
    waiting?: WaitingPhoto[];
    sorter?: boolean;
    holder?: CardHolder | null;
    sre?: SreState | null;
    yourAgent?: { name: string | null; agency: string | null } | null;
}

export interface HomeChoices {
    features: Record<string, Record<string, string>>;
    featureGroups: Record<string, string>;
    hotWater: string[];
    power: string[];
    plans: Record<string, string>;
}

const opts = { preserveScroll: true, preserveState: true } as const;

/** One home's Property Card: the front photo, how much is done, what comes next, and the rooms (Sprint 72.1). */
export default function PropertyCardShow({
    card,
    rooms,
    progress,
    roomKinds,
    types,
    home,
    links = [],
    helperRoles = {},
    helperDays = [1, 7, 30],
    drafts = [],
    cardPhotos = [],
    waiting = [],
    sorter = false,
    holder = null,
    yourAgent = null,
    sre = null,
}: ShowProps) {
    const [helping, setHelping] = useState(false);
    const [toListing, setToListing] = useState(false);
    const [toSre, setToSre] = useState(false);
    const [pdf, setPdf] = useState(false);
    const [prices, setPrices] = useState(true);
    const frontInput = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const [removing, setRemoving] = useState(false);
    const [renaming, setRenaming] = useState<CardRoom | null>(null);
    const [newKind, setNewKind] = useState(roomKinds[0] ?? 'Bedroom');
    const base = `/seller/property-card/${card.id}`;
    const facts = [
        card.type_label,
        card.beds !== null ? `${card.beds} bed` : null,
        card.baths !== null ? `${card.baths} bath` : null,
        card.cars !== null ? `${card.cars} car` : null,
        `${rooms.length} rooms`,
        `${card.photos} ${card.photos === 1 ? 'photo' : 'photos'}`,
        card.things ? `${card.things} ${card.things === 1 ? 'appliance' : 'appliances'}` : null,
    ].filter(Boolean);

    const uploadFront = (file: File | undefined) => {
        if (!file) return;
        setUploading(true);
        router.post(`${base}/front`, { photo: file }, { ...opts, forceFormData: true, onFinish: () => setUploading(false) });
    };

    return (
        <BackOfficeShell area={holder?.area ?? 'seller'} title={`Property Card · ${card.short}`}>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                {holder ? (
                    <span className="text-brand-muted">Property Card for the owner</span>
                ) : (
                    <Link href="/seller/property-card" className="text-brand-green font-semibold">
                        ‹ All homes
                    </Link>
                )}
                <span className="text-brand-muted flex items-center gap-1.5">
                    <Lock className="size-3.5" aria-hidden /> {holder ? 'Only you, until the owner takes it' : 'Only you can open this card'} · saves
                    by itself
                </span>
            </div>
            <FlashStatus />
            {holder && <AgentBanner base={base} holder={holder} />}

            <section className="relative h-64 overflow-hidden rounded-2xl sm:h-80" aria-label="Your home">
                {card.front ? (
                    <img src={card.front} alt={`The front of ${card.short}`} className="absolute inset-0 h-full w-full object-cover" />
                ) : (
                    <div className="bg-brand-mint absolute inset-0 grid place-items-center">
                        <button
                            type="button"
                            onClick={() => frontInput.current?.click()}
                            className="text-brand-green-dark flex flex-col items-center gap-2 font-semibold"
                        >
                            <span className="grid size-14 place-items-center rounded-full bg-white shadow-sm">
                                <Camera className="size-6" aria-hidden />
                            </span>
                            Add a photo of the front
                        </button>
                    </div>
                )}
                <span className="absolute inset-0 bg-[linear-gradient(180deg,rgba(0,0,0,0)_35%,rgba(10,25,20,.84))]" aria-hidden />
                <span className="absolute top-3 left-3 inline-flex items-center gap-1.5 rounded-full bg-[rgba(16,36,31,.72)] px-2.5 py-1 text-xs font-semibold text-white backdrop-blur">
                    <Lock className="size-3" aria-hidden /> Only you see this
                </span>
                <button
                    type="button"
                    onClick={() => frontInput.current?.click()}
                    disabled={uploading}
                    className="text-brand-ink absolute top-3 right-3 inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1.5 text-xs font-semibold shadow-sm"
                >
                    <Camera className="size-3.5" aria-hidden /> {uploading ? 'Saving…' : card.front ? 'New front photo' : 'Add front photo'}
                </button>
                <input
                    ref={frontInput}
                    type="file"
                    accept="image/*"
                    className="sr-only"
                    aria-label="Photo of the front"
                    onChange={(e) => uploadFront(e.target.files?.[0])}
                />
                <div className="absolute right-28 bottom-4 left-5 text-white">
                    <h1 className="font-display text-2xl leading-tight font-bold sm:text-3xl">{card.address}</h1>
                    <p className="mt-1 text-sm opacity-90">{facts.join(' · ')}</p>
                </div>
                <div className="absolute right-4 bottom-4">
                    <ProgressRing percent={progress.percent} size={84} />
                </div>
            </section>

            {progress.next ? (
                <div className="bg-brand-mint mt-3 flex items-center gap-3 rounded-2xl p-3.5">
                    <span className="bg-brand-green grid size-9 shrink-0 place-items-center rounded-xl text-white" aria-hidden>
                        <ArrowRight className="size-4" />
                    </span>
                    <div className="min-w-0 flex-1">
                        <b className="text-brand-green-dark block text-sm">{progress.next.title}</b>
                        <span className="text-brand-muted text-sm">{progress.next.hint}</span>
                    </div>
                    {progress.next.room_id === null && (
                        <Button
                            onClick={() => frontInput.current?.click()}
                            className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white"
                        >
                            Add the photo
                        </Button>
                    )}
                </div>
            ) : (
                <p className="bg-brand-mint text-brand-green-dark mt-3 rounded-2xl p-3.5 text-sm font-semibold">
                    Your card is complete. Check it once a year.
                </p>
            )}

            {!holder && (
                <PhotoSorter
                    base={base}
                    rooms={rooms.map((r) => ({ id: r.id, label: r.label }))}
                    roomKinds={roomKinds}
                    waiting={waiting}
                    ai={sorter}
                />
            )}

            <div className="mt-6 mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h2 className="text-lg font-bold">Rooms</h2>
                <span className="text-brand-muted text-sm">
                    {progress.done} of {progress.of} done
                </span>
            </div>
            <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4" aria-label="Rooms">
                {rooms.map((r) => (
                    <li key={r.id} className="relative">
                        <Link
                            href={`${base}/rooms/${r.id}`}
                            className="focus-visible:ring-brand-green block rounded-xl focus-visible:ring-2 focus-visible:outline-none"
                            aria-label={`${r.label}: ${r.missing.length === 0 ? 'done' : `${3 - r.missing.length} of 3 done`}`}
                        >
                            <RoomTile
                                label={r.label}
                                sub={r.area !== null ? `${r.area} m²` : r.missing.includes('photo') ? 'Add a photo' : 'Add the size'}
                                photo={r.photo}
                                done={r.missing.length === 0}
                                parts={r.missing.length < 3 && r.missing.length > 0 ? `${3 - r.missing.length} of 3` : undefined}
                            />
                            {(r.from_helpers ?? 0) > 0 && (
                                <span className="bg-brand-ink absolute top-2 left-2 rounded-full px-2 py-0.5 text-[11px] font-semibold text-white">
                                    New from a helper
                                </span>
                            )}
                        </Link>
                        <button
                            type="button"
                            onClick={() => setRenaming(r)}
                            aria-label={`Change or remove ${r.label}`}
                            className="text-brand-ink absolute right-2 bottom-2 grid size-7 place-items-center rounded-full bg-white/90 shadow-sm"
                        >
                            <MoreHorizontal className="size-4" />
                        </button>
                    </li>
                ))}
                <li>
                    <form
                        className="border-brand-line flex aspect-[4/3.2] flex-col justify-center gap-2 rounded-xl border-[1.5px] border-dashed bg-white p-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post(`${base}/rooms`, { kind: newKind }, opts);
                        }}
                    >
                        <label className="text-brand-muted text-xs font-semibold" htmlFor="new-room">
                            Add a room
                        </label>
                        <select
                            id="new-room"
                            value={newKind}
                            onChange={(e) => setNewKind(e.target.value)}
                            className="border-brand-line h-9 rounded-lg border bg-white px-2 text-sm"
                        >
                            {roomKinds.map((k) => (
                                <option key={k}>{k}</option>
                            ))}
                        </select>
                        <Button type="submit" variant="outline" className="rounded-full">
                            <Plus /> Add
                        </Button>
                    </form>
                </li>
            </ul>

            {!holder && <h2 className="mt-6 mb-3 text-lg font-bold">Use it</h2>}
            <div className={holder ? 'hidden' : 'grid gap-3 sm:grid-cols-3'}>
                <button
                    type="button"
                    onClick={() => setHelping(true)}
                    className="border-brand-line flex items-start gap-3 rounded-2xl border bg-white p-4 text-left"
                >
                    <span className="bg-brand-mint text-brand-green grid size-9 shrink-0 place-items-center rounded-xl" aria-hidden>
                        <Users className="size-4" />
                    </span>
                    <span>
                        <b className="block text-sm">Get help</b>
                        <span className="text-brand-muted text-sm">
                            A link for a photographer, a trade or family. Only the rooms you choose.
                            {links.filter((l) => l.live).length > 0 && ` ${links.filter((l) => l.live).length} open.`}
                        </span>
                    </span>
                </button>
                <button
                    type="button"
                    onClick={() => setPdf(true)}
                    className="border-brand-line flex items-start gap-3 rounded-2xl border bg-white p-4 text-left"
                >
                    <span className="bg-brand-mint text-brand-green grid size-9 shrink-0 place-items-center rounded-xl" aria-hidden>
                        <Download className="size-4" />
                    </span>
                    <span>
                        <b className="block text-sm">Take it as a PDF</b>
                        <span className="text-brand-muted text-sm">For your insurer, or a drawer at home. With or without prices.</span>
                    </span>
                </button>
                <button
                    type="button"
                    onClick={() => setToListing(true)}
                    className="border-brand-line flex items-start gap-3 rounded-2xl border bg-white p-4 text-left"
                >
                    <span className="bg-brand-mint text-brand-green grid size-9 shrink-0 place-items-center rounded-xl" aria-hidden>
                        <Pencil className="size-4" />
                    </span>
                    <span>
                        <b className="block text-sm">Use it in my listing</b>
                        <span className="text-brand-muted text-sm">Photos, sizes and what stays go into a draft. Nothing to type again.</span>
                    </span>
                </button>
                {sre && (
                    <button
                        type="button"
                        onClick={() => setToSre(true)}
                        className="border-brand-line flex items-start gap-3 rounded-2xl border bg-white p-4 text-left"
                    >
                        <span className="bg-brand-mint text-brand-green grid size-9 shrink-0 place-items-center rounded-xl" aria-hidden>
                            <ArrowRight className="size-4" />
                        </span>
                        <span>
                            <b className="block text-sm">Keep my card on SRE too</b>
                            <span className="text-brand-muted text-sm">
                                {sre.status === 'sent'
                                    ? 'On Social Real Estate. Open the link to take it there.'
                                    : 'A copy on Social Real Estate, with your own sign-in there.'}
                            </span>
                        </span>
                    </button>
                )}
            </div>

            <HomeDetails card={card} types={types} base={base} home={home} />
            {yourAgent && <YourAgent base={base} agent={yourAgent} />}
            <Dialog open={pdf} onOpenChange={setPdf}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Take it as a PDF</DialogTitle>
                        <DialogDescription>
                            Every room with photos, sizes and surfaces, and every appliance. It can help when you have to show what you had.
                        </DialogDescription>
                    </DialogHeader>
                    <label className="bg-brand-mint flex items-center justify-between gap-3 rounded-xl p-3 text-sm">
                        <span>
                            <b className="block">Prices and serial numbers</b>
                            <span className="text-brand-muted">An insurer asks for them. A trade does not need them.</span>
                        </span>
                        <input
                            type="checkbox"
                            role="switch"
                            checked={prices}
                            onChange={(e) => setPrices(e.target.checked)}
                            className="accent-brand-green size-5"
                            aria-label="Prices and serial numbers"
                        />
                    </label>
                    <Button asChild className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white">
                        <a href={`${base}/pdf?prices=${prices ? 1 : 0}`} download>
                            <Download /> Download the PDF
                        </a>
                    </Button>
                    <p className="text-brand-muted text-xs">It is your own record. It is not a valuation, and each insurer decides for itself.</p>
                </DialogContent>
            </Dialog>
            {sre && <SreDialog open={toSre || sre.status === 'sending'} onClose={() => setToSre(false)} base={base} sre={sre} />}
            <ListingDialog open={toListing} onClose={() => setToListing(false)} base={base} drafts={drafts} photos={cardPhotos} />
            <HelpDialog
                open={helping}
                onClose={() => setHelping(false)}
                base={base}
                rooms={rooms.map((r) => ({ id: r.id, label: r.label }))}
                links={links}
                roles={helperRoles}
                days={helperDays}
            />

            <div className="mt-8 text-center">
                <button
                    type="button"
                    onClick={() => setRemoving(true)}
                    className="text-brand-orange text-sm font-semibold underline-offset-4 hover:underline"
                >
                    {holder ? 'Delete this card' : 'Take this home away'}
                </button>
            </div>

            <Dialog open={removing} onOpenChange={setRemoving}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Take {card.short} away?</DialogTitle>
                        <DialogDescription>The card, its rooms and every photo on it are deleted for good. This can't be undone.</DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setRemoving(false)}>
                            Keep it
                        </Button>
                        <Button
                            className="bg-brand-orange text-white hover:bg-[#a63a0b]"
                            onClick={() => router.delete(base, { data: { confirm: true } })}
                        >
                            Delete the home
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <RoomDialog room={renaming} base={base} onClose={() => setRenaming(null)} />
        </BackOfficeShell>
    );
}

function RoomDialog({ room, base, onClose }: { room: CardRoom | null; base: string; onClose: () => void }) {
    const [name, setName] = useState('');
    useEffect(() => setName(room?.name ?? ''), [room]);
    if (!room) return null;
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{room.label}</DialogTitle>
                    <DialogDescription>Give it your own name, such as "Kids' room", or remove it.</DialogDescription>
                </DialogHeader>
                <label className="text-sm">
                    <span className="text-brand-muted mb-1 block text-xs font-semibold">Name (optional)</span>
                    <input
                        value={name}
                        onChange={(e) => setName(e.target.value)}
                        placeholder={room.kind}
                        maxLength={60}
                        className="border-brand-line h-10 w-full rounded-lg border px-3"
                    />
                </label>
                <DialogFooter className="gap-2 sm:justify-between">
                    <Button
                        variant="outline"
                        className="text-brand-orange"
                        onClick={() => router.delete(`${base}/rooms/${room.id}`, { ...opts, onSuccess: onClose })}
                    >
                        Remove the room
                    </Button>
                    <Button
                        className="bg-brand-green hover:bg-brand-green-dark text-white"
                        onClick={() => router.patch(`${base}/rooms/${room.id}`, { name: name || null }, { ...opts, onSuccess: onClose })}
                    >
                        Save
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** The home's facts, saved by themselves a moment after each change. */
function HomeDetails({ card, types, base, home }: { card: ShowProps['card']; types: CardTypes; base: string; home?: HomeChoices }) {
    const [open, setOpen] = useState(false);
    const [data, setData] = useState<Record<string, string | number | string[] | null>>({
        features: card.features ?? [],
        hot_water: card.hot_water ?? null,
        power: card.power ?? [],
        plan: card.plan ?? null,
        property_type: card.property_type,
        beds: card.beds ?? '',
        baths: card.baths ?? '',
        cars: card.cars ?? '',
        land_m2: card.land_m2 ?? '',
        house_m2: card.house_m2 ?? '',
    });
    const [saved, setSaved] = useState(false);
    const first = useRef(true);
    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        const t = setTimeout(() => {
            const clean = Object.fromEntries(Object.entries(data).map(([k, v]) => [k, v === '' ? null : v])) as Record<string, string>;
            router.patch(base, clean, { ...opts, onSuccess: () => setSaved(true) });
        }, 700);
        return () => clearTimeout(t);
    }, [data, base]);
    const typeList = card.category === 'commercial' ? types.commercial : types.residential;
    const list = (key: 'features' | 'power') => (Array.isArray(data[key]) ? (data[key] as string[]) : []);
    const toggle = (key: 'features' | 'power', v: string) => {
        setSaved(false);
        setData((d) => ({ ...d, [key]: list(key).includes(v) ? list(key).filter((x) => x !== v) : [...list(key), v] }));
    };
    const chip = (key: 'features' | 'power', v: string, label: string) => (
        <button
            key={v}
            type="button"
            aria-pressed={list(key).includes(v)}
            onClick={() => toggle(key, v)}
            className={`rounded-full border px-3 py-1.5 text-sm ${list(key).includes(v) ? 'border-brand-green bg-brand-mint text-brand-green-dark font-semibold' : 'border-brand-line'}`}
        >
            {label}
        </button>
    );
    const num = (key: 'beds' | 'baths' | 'cars' | 'land_m2' | 'house_m2', label: string) => (
        <label className="text-sm">
            <span className="text-brand-muted mb-1 block text-xs font-semibold">{label}</span>
            <input
                inputMode="decimal"
                value={(data[key] as string | number | null) ?? ''}
                onChange={(e) => {
                    setSaved(false);
                    setData((d) => ({ ...d, [key]: e.target.value.replace(/[^0-9.]/g, '') }));
                }}
                className="border-brand-line h-10 w-full rounded-lg border bg-white px-3"
            />
        </label>
    );
    return (
        <section className="border-brand-line mt-6 rounded-2xl border bg-white">
            <button
                type="button"
                aria-expanded={open}
                onClick={() => setOpen(!open)}
                className="flex w-full items-center justify-between p-4 text-left font-semibold"
            >
                The home{' '}
                <span className="text-brand-muted flex items-center gap-2 text-xs font-normal">
                    {saved ? 'Saved' : 'Type, sizes, features, hot water and power'}{' '}
                    <ChevronDown className={`size-4 transition ${open ? 'rotate-180' : ''}`} />
                </span>
            </button>
            {open && (
                <div className="grid gap-3 px-4 pb-4 sm:grid-cols-3 lg:grid-cols-6">
                    <label className="text-sm sm:col-span-3 lg:col-span-1">
                        <span className="text-brand-muted mb-1 block text-xs font-semibold">Type</span>
                        <select
                            value={String(data.property_type ?? '')}
                            onChange={(e) => {
                                setSaved(false);
                                setData((d) => ({ ...d, property_type: e.target.value }));
                            }}
                            className="border-brand-line h-10 w-full rounded-lg border bg-white px-2"
                        >
                            {Object.entries(typeList).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </label>
                    {num('beds', 'Bedrooms')}
                    {num('baths', 'Bathrooms')}
                    {num('cars', 'Car spaces')}
                    {num('land_m2', 'Land, m²')}
                    {num('house_m2', 'House, m²')}
                    {home && (
                        <>
                            <label className="text-sm sm:col-span-3">
                                <span className="text-brand-muted mb-1 block text-xs font-semibold">Hot water</span>
                                <select
                                    value={String(data.hot_water ?? '')}
                                    onChange={(e) => {
                                        setSaved(false);
                                        setData((d) => ({ ...d, hot_water: e.target.value || null }));
                                    }}
                                    className="border-brand-line h-10 w-full rounded-lg border bg-white px-2"
                                >
                                    <option value="">Choose</option>
                                    {home.hotWater.map((h) => (
                                        <option key={h}>{h}</option>
                                    ))}
                                </select>
                            </label>
                            <fieldset className="sm:col-span-3">
                                <legend className="text-brand-muted mb-1 text-xs font-semibold">Power</legend>
                                <div className="flex flex-wrap gap-2">{home.power.map((p) => chip('power', p, p))}</div>
                            </fieldset>
                            <fieldset className="sm:col-span-3 lg:col-span-6">
                                <legend className="text-brand-muted mb-1 text-xs font-semibold">My plan</legend>
                                <div className="flex flex-wrap gap-2">
                                    {Object.entries(home.plans).map(([k, v]) => (
                                        <button
                                            key={k}
                                            type="button"
                                            aria-pressed={data.plan === k}
                                            onClick={() => {
                                                setSaved(false);
                                                setData((d) => ({ ...d, plan: d.plan === k ? null : k }));
                                            }}
                                            className={`rounded-full border px-3 py-1.5 text-sm ${data.plan === k ? 'border-brand-green bg-brand-mint text-brand-green-dark font-semibold' : 'border-brand-line'}`}
                                        >
                                            {v}
                                        </button>
                                    ))}
                                </div>
                            </fieldset>
                            <div className="space-y-3 sm:col-span-3 lg:col-span-6">
                                <p className="text-brand-muted text-xs font-semibold">Features</p>
                                {Object.entries(home.features).map(([group, items]) => (
                                    <details key={group} className="border-brand-line rounded-xl border p-3" open={group === 'commercial'}>
                                        <summary className="cursor-pointer text-sm font-semibold">
                                            {home.featureGroups[group] ?? group}{' '}
                                            <span className="text-brand-muted font-normal">
                                                ({Object.keys(items).filter((k) => list('features').includes(k)).length})
                                            </span>
                                        </summary>
                                        <div className="mt-2 flex flex-wrap gap-2">
                                            {Object.entries(items).map(([k, v]) => chip('features', k, v))}
                                        </div>
                                    </details>
                                ))}
                            </div>
                        </>
                    )}
                </div>
            )}
        </section>
    );
}
