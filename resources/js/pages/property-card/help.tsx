import { router, usePage } from '@inertiajs/react';
import { Camera, Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { Swatches } from '@/components/soldly/property-card/parts';
import { SendAllPhotos } from '@/components/soldly/property-card/send-all-photos';
import { SimplePage } from '@/components/soldly/simple-page';
import { Button } from '@/components/ui/button';
import { type SharedData } from '@/types';

interface HelpRoom {
    id: number;
    label: string;
    long_m: number | null;
    wide_m: number | null;
    ceiling_m: number | null;
    area_m2: number | null;
    area: number | null;
    floor: string | null;
    walls: string | null;
    bench: string | null;
    has_bench: boolean;
    mine: string[];
    photos: string[];
    things: { name: string; brand: string | null; model: string | null }[];
}

interface HelpProps {
    link: { name: string; until: string; token: string };
    address: string;
    rooms: HelpRoom[];
    choices: { floors: string[]; walls: string[]; benches: string[]; things: string[]; powerSources: string[] };
}

/**
 * The helper's page (Sprint 72.5): no account, only the rooms the owner chose, and nothing private of the owner's.
 * The helper can add photos, fill in sizes and surfaces that are still empty, and add appliances.
 */
export default function Help({ link, address, rooms, choices }: HelpProps) {
    const { flash } = usePage<SharedData & { flash: { status?: unknown } }>().props;
    const base = `/card-help/${link.token}`;
    return (
        <SimplePage title={`Help with ${address}`}>
            <p className="text-brand-muted text-sm">
                For {link.name}, until {link.until}
            </p>
            <h1 className="font-display mt-1 text-2xl font-bold">{address}</h1>
            <p className="text-brand-muted mt-2 text-sm">
                Add photos, sizes and surfaces for these rooms. The owner sees what you add, marked with your name. You don't need an account.
            </p>
            {typeof flash.status === 'string' && flash.status !== '' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <SendAllPhotos token={link.token} name={link.name} />
            <h2 className="mt-6 text-lg font-bold">Or room by room</h2>
            <div className="mt-3 space-y-4">
                {rooms.map((r) => (
                    <HelpRoomCard key={r.id} room={r} base={base} choices={choices} />
                ))}
            </div>
        </SimplePage>
    );
}

function HelpRoomCard({ room, base, choices }: { room: HelpRoom; base: string; choices: HelpProps['choices'] }) {
    const can = (field: string, value: unknown) => value === null || value === '' || room.mine.includes(field);
    const [form, setForm] = useState({
        long_m: room.long_m,
        wide_m: room.wide_m,
        ceiling_m: room.ceiling_m,
        floor: room.floor,
        walls: room.walls,
        bench: room.bench,
    });
    const [saved, setSaved] = useState(false);
    const [thing, setThing] = useState({ name: '', brand: '', model: '' });
    const file = useRef<HTMLInputElement>(null);
    const first = useRef(true);
    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        const t = setTimeout(
            () =>
                router.put(`${base}/rooms/${room.id}`, form as unknown as Record<string, string>, {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: () => setSaved(true),
                }),
            700,
        );
        return () => clearTimeout(t);
    }, [form, base, room.id]);
    const num = (key: 'long_m' | 'wide_m' | 'ceiling_m', label: string) => (
        <label className="text-sm">
            <span className="text-brand-muted mb-1 block text-xs font-semibold">{label}</span>
            <input
                inputMode="decimal"
                disabled={!can(key, room[key])}
                defaultValue={form[key] ?? ''}
                onChange={(e) => {
                    const v = e.target.value.replace(',', '.').replace(/[^0-9.]/g, '');
                    setSaved(false);
                    setForm((f) => ({ ...f, [key]: v === '' ? null : Number(v) }));
                }}
                className="border-brand-line h-10 w-full rounded-lg border bg-white px-3 disabled:bg-[#f2f2ef]"
            />
        </label>
    );
    const surface = (key: 'floor' | 'walls' | 'bench', label: string, options: string[]) =>
        can(key, room[key]) ? (
            <Swatches
                label={label}
                options={options}
                value={form[key]}
                onChange={(v) => {
                    setSaved(false);
                    setForm((f) => ({ ...f, [key]: v }));
                }}
            />
        ) : (
            <p className="text-sm">
                <b>{label}:</b> {room[key]}
            </p>
        );
    return (
        <section className="border-brand-line rounded-2xl border bg-white p-4" aria-label={room.label}>
            <div className="flex items-center justify-between">
                <h2 className="text-lg font-bold">{room.label}</h2>
                <span className="text-brand-muted text-xs">{saved ? 'Saved' : room.area !== null ? `${room.area} m²` : ''}</span>
            </div>
            <div className="mt-3 flex flex-wrap gap-2">
                {room.photos.map((p) => (
                    <img key={p} src={p} alt="" className="size-16 rounded-lg object-cover" />
                ))}
                <button
                    type="button"
                    onClick={() => file.current?.click()}
                    className="text-brand-green border-brand-line flex h-16 items-center gap-1.5 rounded-lg border-[1.5px] border-dashed px-3 text-sm font-semibold"
                >
                    <Camera className="size-4" aria-hidden /> Add photos
                </button>
                <input
                    ref={file}
                    type="file"
                    accept="image/*"
                    multiple
                    className="sr-only"
                    aria-label={`Photos of the ${room.label}`}
                    onChange={(e) =>
                        e.target.files &&
                        router.post(
                            `${base}/rooms/${room.id}/photos`,
                            { photos: Array.from(e.target.files) },
                            { forceFormData: true, preserveScroll: true },
                        )
                    }
                />
            </div>
            <div className="mt-4 grid grid-cols-3 gap-2">
                {num('long_m', 'Long, m')}
                {num('wide_m', 'Wide, m')}
                {num('ceiling_m', 'Ceiling, m')}
            </div>
            <div className="mt-4 space-y-4">
                {surface('floor', 'Floor', choices.floors)}
                {surface('walls', 'Walls', choices.walls)}
                {room.has_bench && surface('bench', 'Benchtop', choices.benches)}
            </div>
            <div className="border-brand-line mt-4 border-t pt-3">
                <p className="text-sm font-bold">Appliances</p>
                {room.things.length > 0 && (
                    <ul className="text-brand-muted mt-1 text-sm">
                        {room.things.map((t, i) => (
                            <li key={i}>{[t.name, t.brand, t.model].filter(Boolean).join(' · ')}</li>
                        ))}
                    </ul>
                )}
                <div className="mt-2 flex flex-wrap gap-2">
                    <input
                        list={`things-${room.id}`}
                        value={thing.name}
                        onChange={(e) => setThing({ ...thing, name: e.target.value })}
                        placeholder="What is it?"
                        aria-label="Appliance"
                        maxLength={80}
                        className="border-brand-line h-10 min-w-0 flex-1 rounded-lg border px-3 text-sm"
                    />
                    <datalist id={`things-${room.id}`}>
                        {choices.things.map((n) => (
                            <option key={n} value={n} />
                        ))}
                    </datalist>
                    <input
                        value={thing.brand}
                        onChange={(e) => setThing({ ...thing, brand: e.target.value })}
                        placeholder="Brand"
                        aria-label="Brand"
                        maxLength={80}
                        className="border-brand-line h-10 w-28 rounded-lg border px-3 text-sm"
                    />
                    <input
                        value={thing.model}
                        onChange={(e) => setThing({ ...thing, model: e.target.value })}
                        placeholder="Model"
                        aria-label="Model"
                        maxLength={80}
                        className="border-brand-line h-10 w-28 rounded-lg border px-3 text-sm"
                    />
                    <Button
                        type="button"
                        variant="outline"
                        disabled={thing.name.trim() === ''}
                        className="rounded-full"
                        onClick={() =>
                            router.post(`${base}/rooms/${room.id}/things`, thing, {
                                preserveScroll: true,
                                onSuccess: () => setThing({ name: '', brand: '', model: '' }),
                            })
                        }
                    >
                        <Plus /> Add
                    </Button>
                </div>
            </div>
        </section>
    );
}
