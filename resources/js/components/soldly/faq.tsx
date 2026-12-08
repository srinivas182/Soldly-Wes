export interface FaqItem {
    question: string;
    answer: string;
}

interface FaqListProps {
    items: FaqItem[];
    headingLevel?: 'h2' | 'h3';
}

/**
 * Questions and answers, always visible (not collapsed) so people, search engines and AI
 * answer engines can read every answer. The same questions are sent as FAQPage structured
 * data by the server (config/content.php).
 */
export function FaqList({ items, headingLevel = 'h3' }: FaqListProps) {
    const Heading = headingLevel;

    return (
        <div className="space-y-3">
            {items.map((item) => (
                <div key={item.question} className="border-brand-line rounded-2xl border bg-white px-5 py-4">
                    <Heading className="text-base font-semibold">{item.question}</Heading>
                    <p className="text-brand-muted mt-2 leading-relaxed">{item.answer}</p>
                </div>
            ))}
        </div>
    );
}
