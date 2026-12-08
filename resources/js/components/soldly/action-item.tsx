import { type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

import { cn } from '@/lib/utils';
import { type Tone } from './status-badge';

const iconTones: Record<Tone, string> = {
    green: 'bg-tone-green-bg text-tone-green-fg',
    orange: 'bg-tone-orange-bg text-tone-orange-fg',
    red: 'bg-tone-red-bg text-tone-red-fg',
    gray: 'bg-tone-gray-bg text-tone-gray-fg',
    blue: 'bg-tone-blue-bg text-tone-blue-fg',
    purple: 'bg-tone-purple-bg text-tone-purple-fg',
};

interface ActionItemProps {
    icon: LucideIcon;
    tone?: Tone;
    title: ReactNode;
    description?: ReactNode;
    action?: ReactNode;
}

export function ActionItem({ icon: Icon, tone = 'green', title, description, action }: ActionItemProps) {
    return (
        <li className="border-brand-line flex items-center gap-3 border-b py-3 last:border-b-0">
            <span className={cn('inline-flex size-9 shrink-0 items-center justify-center rounded-xl', iconTones[tone])} aria-hidden="true">
                <Icon className="size-[18px]" />
            </span>
            <div className="min-w-0 flex-1">
                <div className="text-sm">{title}</div>
                {description && <div className="text-brand-muted text-xs">{description}</div>}
            </div>
            {action}
        </li>
    );
}
