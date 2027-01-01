import { Camera, Check } from 'lucide-react';
import { type ReactNode } from 'react';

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
