import { StatusBadge, type Tone } from '@/components/soldly/status-badge';

export type IntegrationStatus = 'connected' | 'server' | 'not_set' | 'failed';

const labels: Record<IntegrationStatus, [string, Tone]> = {
    connected: ['Connected', 'green'],
    server: ['Set on the server', 'blue'],
    not_set: ['Not set up', 'gray'],
    failed: ['Last test failed', 'red'],
};

/** An integration's status in plain words (Sprint 28.1). */
export function IntegrationStatusBadge({ status }: { status: IntegrationStatus }) {
    const [label, tone] = labels[status];

    return <StatusBadge tone={tone}>{label}</StatusBadge>;
}
