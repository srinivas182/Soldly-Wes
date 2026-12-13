import { NewsletterEditor, type NewsletterEditorProps } from '@/components/soldly/newsletter-editor';

/** One newsletter: blocks, audience, preview and send (Sprint 33.5). */
export default function AgentNewsletter(props: NewsletterEditorProps) {
    return <NewsletterEditor area="agent" {...props} />;
}
