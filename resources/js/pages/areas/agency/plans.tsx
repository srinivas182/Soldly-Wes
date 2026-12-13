import { PlansManager, type PlansPageProps } from '@/components/soldly/plans-manager';

/** The agency's follow-up plans: approve the wording, switch plans on or off (Sprint 33.4). */
export default function AgencyPlans(props: PlansPageProps) {
    return <PlansManager area="agency" {...props} />;
}
