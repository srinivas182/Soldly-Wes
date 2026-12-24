import { router } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { FilterTabs, StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';

type Group = 'alerts' | 'sign_ins' | 'uploads';

export interface SecurityRow {
    id: number;
    event: string;
    at: string;
    who: { name: string; email: string } | null;
    ip: string | null;
    details: Record<string, unknown>;
}

interface SecurityLogProps {
    rows: SecurityRow[];
    show: Group;
    counts24h: Record<Group, number>;
}

const GROUPS: { key: Group; label: string }[] = [
    { key: 'alerts', label: 'Alerts' },
    { key: 'sign_ins', label: 'Sign-ins' },
    { key: 'uploads', label: 'Blocked uploads' },
];

const EVENT_LABELS: Record<string, string> = {
    'security.alert.failed_logins': 'Many failed sign-ins',
    'security.alert.lockout': 'Account locked after too many attempts',
    'security.alert.upload_blocked': 'Unsafe upload blocked',
    'security.alert.account_secured': 'Account secured ("This wasn\'t me")',
    'security.alert.staff_new_device': 'HQ account on a new device',
    'auth.failed': 'Wrong password',
    'auth.two_factor_failed': 'Wrong two-step code',
    'auth.new_device': 'Signed in on a new device',
    'auth.account_secured': 'Secured the account',
    'auth.signed_out_others': 'Signed out other devices',
    'auth.device_signed_out': 'Signed out a device',
    'auth.device_trusted': 'Trusted a device',
    'security.upload_blocked': 'Upload blocked',
    'security.upload_scanner_unavailable': 'Virus scanner not reachable',
};

/** The plain sentence for an entry: the alert summary, or what was blocked and why. */
export function describe(row: SecurityRow): string {
    const d = row.details;
    if (typeof d.summary === 'string') return d.summary;
    if (typeof d.file === 'string') return `${d.file}: ${String(d.detail ?? '')}`;
    if (typeof d.device === 'string') return d.device;
    if (typeof d.email === 'string') return d.email;
    return '';
}

/** HQ → Security (Sprint 62.2): alerts, sign-in events and blocked uploads from the last 30 days. */
export default function SecurityLog({ rows, show, counts24h }: SecurityLogProps) {
    const change = (key: Group) => router.get('/admin/security', { show: key }, { preserveScroll: true, preserveState: true });

    return (
        <BackOfficeShell area="admin" title="Security">
            <PageHeader
                title="Security"
                description="Alerts, sign-in events and blocked uploads from the last 30 days. Super admins are emailed each alert, at most once an hour."
            />
            <StatStrip
                stats={[
                    { label: 'Alerts, last 24 hours', value: counts24h.alerts, tone: counts24h.alerts > 0 ? 'alert' : 'normal' },
                    { label: 'Sign-in events, last 24 hours', value: counts24h.sign_ins },
                    { label: 'Blocked uploads, last 24 hours', value: counts24h.uploads, tone: counts24h.uploads > 0 ? 'alert' : 'normal' },
                ]}
            />
            <div className="mb-4">
                <FilterTabs label="Show" tabs={GROUPS} value={show} onChange={change} />
            </div>
            {rows.length === 0 ? (
                <EmptyState icon={ShieldCheck} title="Nothing here">
                    Nothing in the last 30 days.
                </EmptyState>
            ) : (
                <div className="border-brand-line overflow-x-auto rounded-2xl border bg-white">
                    <table className="w-full text-left text-sm">
                        <thead className="text-brand-muted border-brand-line border-b">
                            <tr>
                                <th scope="col" className="px-4 py-3 font-medium">
                                    When
                                </th>
                                <th scope="col" className="px-4 py-3 font-medium">
                                    What
                                </th>
                                <th scope="col" className="px-4 py-3 font-medium">
                                    Details
                                </th>
                                <th scope="col" className="px-4 py-3 font-medium">
                                    Account
                                </th>
                                <th scope="col" className="px-4 py-3 font-medium">
                                    IP
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-brand-line divide-y">
                            {rows.map((r) => (
                                <tr key={r.id} className="align-top">
                                    <td className="px-4 py-3 whitespace-nowrap">
                                        {new Date(r.at).toLocaleString('en-AU', {
                                            day: 'numeric',
                                            month: 'short',
                                            hour: 'numeric',
                                            minute: '2-digit',
                                        })}
                                    </td>
                                    <td className="px-4 py-3 font-medium">{EVENT_LABELS[r.event] ?? r.event}</td>
                                    <td className="text-brand-muted max-w-md px-4 py-3 break-words">{describe(r)}</td>
                                    <td className="px-4 py-3">{r.who ? r.who.email : ''}</td>
                                    <td className="px-4 py-3 whitespace-nowrap">{r.ip ?? ''}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </BackOfficeShell>
    );
}
