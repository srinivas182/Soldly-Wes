import { PlansManager, type PlansPageProps } from '@/components/soldly/plans-manager';

/** The agent's follow-up plans (Sprint 33.4). */
export default function AgentPlans(props: PlansPageProps) {
    return <PlansManager area="agent" {...props} />;
}
