import { router } from '@inertiajs/react';
import { FileText, Lock } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { type ThingValue, ValueEstimate } from '@/components/soldly/property-card/value-estimate';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

export interface Thing {
    id: number;
    room_id: number | null;
    name: string;
    brand: string | null;
    model: string | null;
    power: string | null;
    price: number | null;
    bought_on: string | null;
    warranty_until: string | null;
    serial: string | null;
    stays: boolean;
    pin_file_id: string | null;
    pin_x: number | null;
    pin_y: number | null;
    receipt: string | null;
    /** Sprint 76.2: its condition, today's estimated value and the photo it used. */
    condition?: string | null;
    value?: ThingValue | null;
    photo?: string | null;
}

export type ThingDraft = Partial<Thing> & { name: string };

const blank = (roomId: number | null): ThingDraft => ({
    name: '',
    room_id: roomId,
    brand: null,
    model: null,
    power: null,
    price: null,
    bought_on: null,
    warranty_until: null,
    serial: null,
    stays: true,
});

/** Add or change an appliance (Sprint 72.3). Price and serial number are kept encrypted and shown only to the owner. */
export function ThingDialog({
    open,
    thing,
    roomId,
    base,
    names,
    powers,
    onClose,
    onPin,
    prefill,
    note,
}: {
    open: boolean;
    thing: Thing | null;
    roomId: number | null;
    base: string;
    names: string[];
    powers: string[];
    onClose: () => void;
    onPin?: (thing: Thing) => void;
    prefill?: Partial<ThingDraft> | null;
    note?: string | null;
}) {
    const [d, setD] = useState<ThingDraft>(blank(roomId));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const receipt = useRef<HTMLInputElement>(null);
    useEffect(() => {
        if (open) {
            setD(thing ? { ...thing } : { ...blank(roomId), ...(prefill ?? {}) });
            setErrors({});
        }
    }, [open, thing, roomId, prefill]);
    const set = <K extends keyof ThingDraft>(k: K, v: ThingDraft[K]) => setD((x) => ({ ...x, [k]: v }));
    const save = () => {
        setBusy(true);
        const body = {
            room_id: d.room_id ?? roomId,
            name: d.name,
            brand: d.brand || null,
            model: d.model || null,
            power: d.power || null,
            price: d.price ?? null,
            bought_on: d.bought_on || null,
            warranty_until: d.warranty_until || null,
            serial: d.serial || null,
            stays: d.stays ?? true,
        };
        const opts = { preserveScroll: true, preserveState: true, onError: setErrors, onSuccess: onClose, onFinish: () => setBusy(false) };
        if (thing) router.put(`${base}/things/${thing.id}`, body, opts);
        else router.post(`${base}/things`, body, opts);
    };
    const field = (k: 'brand' | 'model', label: string) => (
        <label className="text-sm">
            <span className="text-brand-muted mb-1 block text-xs font-semibold">{label}</span>
            <input
                value={d[k] ?? ''}
                onChange={(e) => set(k, e.target.value)}
                maxLength={80}
                className="border-brand-line h-10 w-full rounded-lg border px-3"
            />
            {errors[k] && <span className="text-brand-orange text-xs">{errors[k]}</span>}
        </label>
    );
    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{thing ? thing.name : 'Add an appliance'}</DialogTitle>
                    <DialogDescription>{note ?? 'Only the name is needed. Add the rest when you have it.'}</DialogDescription>
                </DialogHeader>
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className="text-sm sm:col-span-2">
                        <span className="text-brand-muted mb-1 block text-xs font-semibold">What is it?</span>
                        <input
                            list="thing-names"
                            value={d.name}
                            onChange={(e) => set('name', e.target.value)}
                            maxLength={80}
                            required
                            placeholder="Such as Oven"
                            className="border-brand-line h-10 w-full rounded-lg border px-3"
                        />
                        <datalist id="thing-names">
                            {names.map((n) => (
                                <option key={n} value={n} />
                            ))}
                        </datalist>
                        {errors.name && <span className="text-brand-orange text-xs">{errors.name}</span>}
                    </label>
                    {field('brand', 'Brand')}
                    {field('model', 'Model')}
                    <fieldset className="sm:col-span-2">
                        <legend className="text-brand-muted mb-1 text-xs font-semibold">Runs on</legend>
                        <div className="flex flex-wrap gap-2">
                            {powers.map((p) => (
                                <button
                                    key={p}
                                    type="button"
                                    aria-pressed={d.power === p}
                                    onClick={() => set('power', d.power === p ? null : p)}
                                    className={`rounded-full border px-3 py-1.5 text-sm ${d.power === p ? 'border-brand-green bg-brand-mint text-brand-green-dark font-semibold' : 'border-brand-line'}`}
                                >
                                    {p}
                                </button>
                            ))}
                        </div>
                    </fieldset>
                    <label className="text-sm">
                        <span className="text-brand-muted mb-1 block text-xs font-semibold">Price paid, $</span>
                        <input
                            inputMode="decimal"
                            value={d.price ?? ''}
                            onChange={(e) => set('price', e.target.value === '' ? null : Number(e.target.value.replace(/[^0-9.]/g, '')))}
                            className="border-brand-line h-10 w-full rounded-lg border px-3"
                        />
                        {errors.price && <span className="text-brand-orange text-xs">{errors.price}</span>}
                    </label>
                    <label className="text-sm">
                        <span className="text-brand-muted mb-1 block text-xs font-semibold">Month bought</span>
                        <input
                            type="month"
                            value={d.bought_on ?? ''}
                            onChange={(e) => set('bought_on', e.target.value || null)}
                            className="border-brand-line h-10 w-full rounded-lg border px-3"
                        />
                        {errors.bought_on && <span className="text-brand-orange text-xs">{errors.bought_on}</span>}
                    </label>
                    <label className="text-sm">
                        <span className="text-brand-muted mb-1 block text-xs font-semibold">Warranty until</span>
                        <input
                            type="date"
                            value={d.warranty_until ?? ''}
                            onChange={(e) => set('warranty_until', e.target.value || null)}
                            className="border-brand-line h-10 w-full rounded-lg border px-3"
                        />
                    </label>
                    <label className="text-sm">
                        <span className="text-brand-muted mb-1 flex items-center gap-1 text-xs font-semibold">
                            Serial number <Lock className="size-3" aria-hidden />
                        </span>
                        <input
                            value={d.serial ?? ''}
                            onChange={(e) => set('serial', e.target.value)}
                            maxLength={60}
                            autoComplete="off"
                            className="border-brand-line h-10 w-full rounded-lg border px-3"
                        />
                    </label>
                    <p className="text-brand-muted -mt-1 text-xs sm:col-span-2">Price and serial number are encrypted and only you see them.</p>
                    <label className="flex items-center gap-2 text-sm sm:col-span-2">
                        <input
                            type="checkbox"
                            checked={d.stays ?? true}
                            onChange={(e) => set('stays', e.target.checked)}
                            className="accent-brand-green size-4"
                        />
                        Stays with the home when it's sold
                    </label>
                    {thing && (
                        <div className="flex flex-wrap items-center gap-2 sm:col-span-2">
                            {thing.receipt ? (
                                <>
                                    <a
                                        href={thing.receipt}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="text-brand-green flex items-center gap-1 text-sm font-semibold"
                                    >
                                        <FileText className="size-4" aria-hidden /> The receipt
                                    </a>
                                    <button
                                        type="button"
                                        className="text-brand-muted text-sm"
                                        onClick={() =>
                                            router.delete(`${base}/things/${thing.id}/receipt`, {
                                                preserveScroll: true,
                                                preserveState: true,
                                                onSuccess: onClose,
                                            })
                                        }
                                    >
                                        Remove it
                                    </button>
                                </>
                            ) : (
                                <Button type="button" variant="outline" className="rounded-full" onClick={() => receipt.current?.click()}>
                                    <FileText /> Add the receipt
                                </Button>
                            )}
                            <input
                                ref={receipt}
                                type="file"
                                accept="application/pdf,image/*"
                                className="sr-only"
                                aria-label="Receipt"
                                onChange={(e) => {
                                    const f = e.target.files?.[0];
                                    if (f)
                                        router.post(
                                            `${base}/things/${thing.id}/receipt`,
                                            { receipt: f },
                                            {
                                                forceFormData: true,
                                                preserveScroll: true,
                                                preserveState: true,
                                                onError: setErrors,
                                                onSuccess: onClose,
                                            },
                                        );
                                }}
                            />
                            {onPin && (
                                <Button type="button" variant="outline" className="rounded-full" onClick={() => onPin(thing)}>
                                    Show it on the photo
                                </Button>
                            )}
                            {errors.receipt && <span className="text-brand-orange w-full text-xs">{errors.receipt}</span>}
                        </div>
                    )}
                    {thing && (
                        <ValueEstimate
                            base={base}
                            thingId={thing.id}
                            condition={thing.condition ?? null}
                            value={thing.value ?? null}
                            photo={thing.photo ?? null}
                        />
                    )}
                </div>
                <DialogFooter className="gap-2 sm:justify-between">
                    {thing ? (
                        <Button
                            variant="outline"
                            className="text-brand-orange"
                            onClick={() =>
                                router.delete(`${base}/things/${thing.id}`, { preserveScroll: true, preserveState: true, onSuccess: onClose })
                            }
                        >
                            Remove it
                        </Button>
                    ) : (
                        <span />
                    )}
                    <Button onClick={save} disabled={busy || d.name.trim() === ''} className="bg-brand-green hover:bg-brand-green-dark text-white">
                        Save
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
