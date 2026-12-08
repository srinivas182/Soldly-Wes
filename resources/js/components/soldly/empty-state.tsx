import { type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

interface EmptyStateProps {
    icon: LucideIcon;
    title: string;
    children?: ReactNode;
    action?: ReactNode;
}

export function EmptyState({ icon: Icon, title, children, action }: EmptyStateProps) {
    return (
        <div className="flex flex-col items-center px-6 py-10 text-center">
            <span className="bg-brand-mint text-brand-green mb-4 inline-flex size-12 items-center justify-center rounded-xl" aria-hidden="true">
                <Icon className="size-6" />
            </span>
            <h3 className="font-semibold">{title}</h3>
            {children && <div className="text-brand-muted mt-1 max-w-md text-sm">{children}</div>}
            {action && <div className="mt-4">{action}</div>}
        </div>
    );
}
