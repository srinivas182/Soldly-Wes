import { Link } from '@inertiajs/react';

import { cn } from '@/lib/utils';

import { type Tone } from './status-badge';

export interface Notice {
    tone: Tone;
    text: string;
    action: string | null;
    href: string | null;
}

const tones: Record<Tone, string> = {
    green: 'bg-tone-green-bg text-tone-green-fg',
    orange: 'bg-tone-orange-bg text-tone-orange-fg',
    red: 'bg-tone-red-bg text-tone-red-fg',
    gray: 'bg-tone-gray-bg text-tone-gray-fg',
    blue: 'bg-tone-blue-bg text-tone-blue-fg',
    purple: 'bg-tone-purple-bg text-tone-purple-fg',
};

/** One-line account notice at the top of a back-office page (trial, payment, licence). */
export function NoticeBanner({ notice, className }: { notice: Notice | null; className?: string }) {
    if (!notice) {
        return null;
    }

    return (
        <div
            role={notice.tone === 'red' ? 'alert' : 'status'}
            className={cn('mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl px-5 py-4', tones[notice.tone], className)}
        >
            <p className="font-medium">{notice.text}</p>
            {notice.action && notice.href && (
                <Link
                    href={notice.href}
                    className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-5 text-sm font-semibold text-white"
                >
                    {notice.action}
                </Link>
            )}
        </div>
    );
}
