import { AdDetail, type AdDetailProps } from '@/components/soldly/ads-pages';

/** One paid ad (Sprint 33.8). */
export default function AgentAd(props: AdDetailProps) {
    return <AdDetail area="agent" {...props} />;
}
