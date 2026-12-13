import { AdsList, type AdsListProps } from '@/components/soldly/ads-pages';

/** Paid ads (Sprint 33.8). */
export default function AgencyAds(props: AdsListProps) {
    return <AdsList area="agency" {...props} />;
}
