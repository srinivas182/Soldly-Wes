import { Briefcase, Gavel, Handshake, Home, LineChart, type LucideIcon, Search, Sparkles, Users } from 'lucide-react';

/** A course cover drawn from its topic (Sprint 42.1), until a video thumbnail exists. Decorative only. */
const TOPICS: Record<string, { icon: LucideIcon; from: string; to: string }> = {
    prospecting: { icon: Search, from: '#0f3d2e', to: '#1f7a5a' },
    selling: { icon: Home, from: '#173a5e', to: '#2f6fa8' },
    negotiation: { icon: Gavel, from: '#4a1d5e', to: '#8a3fa8' },
    buyers: { icon: Users, from: '#5e3a10', to: '#b5701f' },
    upselling: { icon: Sparkles, from: '#5e1d2e', to: '#b03d5a' },
    market: { icon: LineChart, from: '#10425e', to: '#1f8ab5' },
    interviews: { icon: Briefcase, from: '#2e2e2e', to: '#5a5a5a' },
};

export function CourseCover({ topic, className = '', size = 'md' }: { topic: string; className?: string; size?: 'sm' | 'md' | 'lg' }) {
    const t = TOPICS[topic] ?? { icon: Handshake, from: '#1f2937', to: '#4b5563' };
    const Icon = t.icon;
    const icon = size === 'lg' ? 'size-14' : size === 'sm' ? 'size-6' : 'size-10';

    return (
        <div
            aria-hidden="true"
            className={`relative flex items-center justify-center overflow-hidden ${className}`}
            style={{ backgroundImage: `linear-gradient(135deg, ${t.from}, ${t.to})` }}
        >
            <span className="absolute -top-6 -right-6 size-24 rounded-full bg-white/10" />
            <span className="absolute -bottom-8 -left-4 size-20 rounded-full bg-white/5" />
            <Icon className={`${icon} text-white/90`} strokeWidth={1.5} />
        </div>
    );
}
