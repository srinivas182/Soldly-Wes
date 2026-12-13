import { NewslettersList, type NewslettersPageProps } from '@/components/soldly/newsletters-list';

/** Newsletters and the monthly market update (Sprint 33.5). */
export default function AgentNewsletters(props: NewslettersPageProps) {
    return <NewslettersList area="agent" {...props} />;
}
