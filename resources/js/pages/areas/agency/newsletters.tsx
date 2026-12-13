import { NewslettersList, type NewslettersPageProps } from '@/components/soldly/newsletters-list';

/** Newsletters and the monthly market update (Sprint 33.5). */
export default function AgencyNewsletters(props: NewslettersPageProps) {
    return <NewslettersList area="agency" {...props} />;
}
