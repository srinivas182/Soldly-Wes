import { AdsList, type AdsListProps } from '@/components/soldly/ads-pages';

/** Paid ads (Sprint 33.8). */
export default function AgentAds(props: AdsListProps) {
    return <AdsList area="agent" {...props} />;
}
