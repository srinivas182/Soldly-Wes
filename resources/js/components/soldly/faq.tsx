export interface FaqItem {
    question: string;
    answer: string;
}

interface FaqListProps {
    items: FaqItem[];
    headingLevel?: 'h2' | 'h3';
    /** 2 puts the cards in two columns on tablets and desktops. */
    columns?: 1 | 2;
}

/**
 * Questions and answers, always visible (not collapsed) so people, search engines and AI
 * answer engines can read every answer. The same questions are sent as FAQPage structured
 * data by the server (config/content.php).
 */
export function FaqList({ items, headingLevel = 'h3', columns = 1 }: FaqListProps) {
    const Heading = headingLevel;

    return (
        // Two columns on wider screens where there is room (Sprint 70.7); always one column on phones.
        <div className={columns === 2 ? 'grid items-start gap-3 md:grid-cols-2' : 'space-y-3'}>
            {items.map((item) => (
                <div key={item.question} className="border-brand-line rounded-2xl border bg-white px-5 py-4">
                    <Heading className="text-base font-semibold">{item.question}</Heading>
                    <p className="text-brand-muted mt-2 leading-relaxed">{item.answer}</p>
                </div>
            ))}
        </div>
    );
}
