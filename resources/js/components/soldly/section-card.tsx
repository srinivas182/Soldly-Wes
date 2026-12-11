import { Link } from '@inertiajs/react';
import { type ReactNode } from 'react';

import { cn } from '@/lib/utils';

interface SectionCardProps {
    title: string;
    action?: { label: string; href: string };
    children: ReactNode;
    className?: string;
}

export function SectionCard({ title, action, children, className }: SectionCardProps) {
    return (
        <section
            className={cn('border-brand-line rounded-2xl border bg-white p-5 shadow-[0_1px_2px_rgba(16,40,32,0.04)]', className)}
            aria-label={title}
        >
            <div className="mb-4 flex items-center justify-between gap-4">
                <h2 className="text-base font-semibold">{title}</h2>
                {action && (
                    <Link href={action.href} className="text-brand-green text-sm font-medium hover:underline">
                        {action.label}
                    </Link>
                )}
            </div>
            {children}
        </section>
    );
}
