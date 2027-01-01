import { Camera, Check } from 'lucide-react';
import { type ReactNode, useState } from 'react';

/** The gold ring with how much of the card is done (Sprint 72.1). */
export function ProgressRing({ percent, size = 76, dark = true }: { percent: number; size?: number; dark?: boolean }) {
    const stroke = Math.max(6, Math.round(size / 11));
    const r = (size - stroke) / 2;
    const c = 2 * Math.PI * r;
    const done = percent >= 100;
    return (
        <div className="relative shrink-0" style={{ width: size, height: size }} role="img" aria-label={`${percent}% done`}>
            <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} className="-rotate-90">
                <circle
                    cx={size / 2}
                    cy={size / 2}
                    r={r}
                    fill={dark ? 'rgba(16,36,31,.82)' : '#fff'}
                    stroke={dark ? 'rgba(255,255,255,.25)' : 'var(--color-brand-line)'}
                    strokeWidth={stroke}
                />
                <circle
                    cx={size / 2}
                    cy={size / 2}
                    r={r}
                    fill="none"
                    stroke={done ? 'var(--color-brand-green)' : 'var(--color-brand-gold)'}
                    strokeWidth={stroke}
                    strokeLinecap="round"
                    strokeDasharray={`${(c * Math.min(100, percent)) / 100} ${c}`}
                />
            </svg>
            <span
                className={`absolute inset-0 grid place-items-center font-bold ${dark ? 'text-white' : 'text-brand-ink'}`}
                style={{ fontSize: size / 4.2 }}
            >
                {percent}%
            </span>
        </div>
    );
}

/** A room as a photo tile, or an empty tile that asks for a photo. */
export function RoomTile({
    label,
    sub,
    photo,
    done,
    parts,
    children,
}: {
    label: string;
    sub: string;
    photo: string | null;
    done: boolean;
    parts?: string;
    children?: ReactNode;
}) {
    return (
        <div
            className={`relative aspect-[4/3.2] overflow-hidden rounded-xl ${photo ? 'bg-brand-mint' : 'border-[1.5px] border-dashed border-[#b9cbbf] bg-[repeating-linear-gradient(135deg,#eef3ef_0_10px,#e8eee9_10px_20px)]'}`}
        >
            {photo ? (
                <>
                    <img src={photo} alt="" className="absolute inset-0 h-full w-full object-cover" loading="lazy" />
                    <span className="absolute inset-0 bg-[linear-gradient(180deg,rgba(0,0,0,0)_45%,rgba(10,25,20,.8))]" aria-hidden />
                </>
            ) : (
                <span
                    className="text-brand-green absolute top-[38%] left-1/2 grid size-8 -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full bg-white shadow-sm"
                    aria-hidden
                >
                    <Camera className="size-4" />
                </span>
            )}
            {done ? (
                <span
                    className="bg-brand-green absolute top-2 right-2 grid size-6 place-items-center rounded-full border-2 border-white text-white"
                    aria-label="Done"
                >
                    <Check className="size-3.5" />
                </span>
            ) : parts ? (
                <span className="bg-brand-gold text-brand-ink absolute top-2 right-2 rounded-full px-2 py-0.5 text-[11px] font-bold">{parts}</span>
            ) : null}
            <span className={`absolute right-10 bottom-2 left-2.5 ${photo ? 'text-white' : 'text-brand-ink'}`}>
                <b className="block truncate text-sm">{label}</b>
                <span className={`block truncate text-xs ${photo ? 'opacity-90' : 'text-brand-muted'}`}>{sub}</span>
            </span>
            {children}
        </div>
    );
}

/** Small pictures of each material (Sprint 72.2), drawn in CSS so nothing is downloaded. Always shown with the word. */
const MATERIAL: Record<string, string> = {
    'Polished tile':
        'repeating-linear-gradient(0deg,#d9d9d6 0 1px,transparent 1px 23px),repeating-linear-gradient(90deg,#d9d9d6 0 1px,#f6f6f4 1px 29px)',
    'Matte tile':
        'repeating-linear-gradient(0deg,#b9b6ae 0 1px,transparent 1px 23px),repeating-linear-gradient(90deg,#b9b6ae 0 1px,#d3d0c8 1px 29px)',
    Timber: 'repeating-linear-gradient(90deg,#a86f40 0 13px,#c08a57 13px 14px,#b07a4a 14px 27px,#c9955f 27px 28px)',
    'Engineered timber': 'repeating-linear-gradient(90deg,#d4b48a 0 18px,#c7a57a 18px 19px,#dcbf97 19px 37px,#c9a87e 37px 38px)',
    Carpet: 'radial-gradient(circle at 30% 30%,#9c9384 0 1px,transparent 2px) 0 0/5px 5px,radial-gradient(circle at 70% 60%,#8d8475 0 1px,transparent 2px) 0 0/7px 7px,#a9a090',
    'Vinyl plank': 'repeating-linear-gradient(90deg,#cdb79a 0 22px,#bca385 22px 23px,#d6c2a6 23px 45px,#bfa686 45px 46px)',
    Laminate: 'repeating-linear-gradient(90deg,#ddc9ab 0 15px,#cfb995 15px 16px,#e3d1b5 16px 31px)',
    'Polished concrete':
        'radial-gradient(circle at 30% 40%,#c9c8c3 0 8px,transparent 14px),radial-gradient(circle at 75% 70%,#bdbcb6 0 10px,transparent 18px),#d2d1cc',
    'Painted plaster': '#f3f0ea',
    Plaster: 'radial-gradient(circle at 40% 40%,#ece7dd 0 20px,transparent 30px),#e5dfd3',
    'Full height tile':
        'repeating-linear-gradient(0deg,#c8d2cf 0 1px,transparent 1px 11px),repeating-linear-gradient(90deg,#c8d2cf 0 1px,#eef2f1 1px 22px)',
    'Half height tile':
        'linear-gradient(180deg,#f3f0ea 0 50%,transparent 50%),repeating-linear-gradient(0deg,#c8d2cf 0 1px,transparent 1px 11px),repeating-linear-gradient(90deg,#c8d2cf 0 1px,#eef2f1 1px 22px)',
    'Feature panel': 'repeating-linear-gradient(90deg,#5d6f66 0 6px,#52635a 6px 8px)',
    'Exposed brick':
        'repeating-linear-gradient(0deg,#e9ddd2 0 2px,transparent 2px 12px),repeating-linear-gradient(90deg,#e9ddd2 0 2px,transparent 2px 24px),#a9543b',
    'Engineered stone':
        'linear-gradient(115deg,transparent 40%,rgba(150,150,150,.35) 42%,transparent 46%),linear-gradient(60deg,transparent 60%,rgba(150,150,150,.25) 62%,transparent 65%),#f4f3f0',
    'Natural stone': 'linear-gradient(120deg,transparent 30%,rgba(80,80,80,.4) 33%,transparent 37%),#e6e1d8',
    'Stainless steel': 'linear-gradient(135deg,#d8dcdf,#f2f4f5 40%,#c6cbcf 70%,#e7eaec)',
    Concrete: 'radial-gradient(circle at 60% 30%,#b3b2ac 0 6px,transparent 12px),#c4c3bd',
    Decorative: 'repeating-radial-gradient(circle at 50% 50%,#efe9df 0 6px,#e2dacb 6px 8px)',
    'Exposed beams': 'repeating-linear-gradient(90deg,#f3f0ea 0 14px,#9b6a3f 14px 20px)',
};

export function Swatches({
    label,
    options,
    value,
    onChange,
}: {
    label: string;
    options: string[];
    value: string | null;
    onChange: (v: string | null) => void;
}) {
    const own = value !== null && value !== '' && !options.includes(value);
    const [typing, setTyping] = useState(own);
    return (
        <fieldset>
            <legend className="text-sm font-bold">{label}</legend>
            <div className="mt-2 grid grid-cols-4 gap-2 sm:grid-cols-6">
                {options.map((o) => {
                    const on = value === o;
                    return (
                        <button
                            key={o}
                            type="button"
                            aria-pressed={on}
                            onClick={() => onChange(on ? null : o)}
                            className="flex flex-col items-center gap-1 text-center text-[11px] leading-tight font-medium"
                        >
                            <span
                                className={`relative block h-11 w-full max-w-16 rounded-lg border-2 ${on ? 'border-brand-green outline-brand-green outline-2 outline-offset-1' : 'outline-brand-line border-transparent outline-1'}`}
                                style={{ background: MATERIAL[o] ?? '#eee' }}
                                aria-hidden
                            >
                                {on && (
                                    <span className="bg-brand-green absolute -top-2 -right-2 grid size-4.5 place-items-center rounded-full text-white">
                                        <Check className="size-3" />
                                    </span>
                                )}
                            </span>
                            {o}
                        </button>
                    );
                })}
            </div>
            {typing ? (
                <input
                    autoFocus={!own}
                    value={own ? value : ''}
                    onChange={(e) => onChange(e.target.value === '' ? null : e.target.value)}
                    placeholder="In your own words"
                    maxLength={60}
                    aria-label={`${label}, in your own words`}
                    className="border-brand-line mt-2 h-10 w-full rounded-lg border bg-white px-3 text-sm"
                />
            ) : (
                <button type="button" onClick={() => setTyping(true)} className="text-brand-green mt-2 text-sm font-semibold">
                    Something else
                </button>
            )}
        </fieldset>
    );
}

/** The room drawn from above, to scale, with the area in it. */
export function RoomPlan({ long, wide, area }: { long: number | null; wide: number | null; area: number | null }) {
    const max = 96;
    const l = long ?? 0;
    const w = wide ?? 0;
    const scale = l > 0 && w > 0 ? max / Math.max(l, w) : 0;
    const bw = scale ? Math.max(24, l * scale) : 76;
    const bh = scale ? Math.max(24, w * scale) : 58;
    return (
        <div
            className="grid size-[116px] shrink-0 place-items-center rounded-lg bg-[repeating-linear-gradient(0deg,#e3eee8_0_1px,transparent_1px_11px),repeating-linear-gradient(90deg,#e3eee8_0_1px,transparent_1px_11px)]"
            role="img"
            aria-label={area !== null ? `The room drawn to scale: ${area} square metres` : 'Type the size to see the room drawn to scale'}
        >
            <span
                className={`grid place-items-center text-sm font-bold ${area !== null ? 'border-brand-green text-brand-green-dark border-[2.5px] bg-[rgba(31,92,74,.08)]' : 'border-brand-line text-brand-muted border-2 border-dashed'}`}
                style={{ width: bw, height: bh }}
            >
                {area !== null ? `${area} m²` : '?'}
            </span>
        </div>
    );
}
