import { LinkTabs } from '@/components/soldly/link-tabs';

/** The Team area's pages as one row of tabs (Sprint 55.6), instead of loose buttons and links. */
export const TEAM_TABS: { label: string; href: string }[] = [
    { label: 'People', href: '/agency/team' },
    { label: 'Lead routing', href: '/agency/team/routing' },
    { label: 'Earnings and splits', href: '/agency/earnings' },
    { label: 'Text numbers', href: '/agency/agent-numbers' },
    { label: 'Network agents', href: '/agency/network' },
    { label: 'AI credits', href: '/agency/ai-credits' },
];

/** Sprint 61.1 (QA v13): the same underline tabs as the rest of the back office. */
export function TeamTabs({ current }: { current: string }) {
    return <LinkTabs label="Team" tabs={TEAM_TABS} current={current} />;
}
