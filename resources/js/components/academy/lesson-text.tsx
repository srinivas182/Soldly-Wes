/**
 * Lesson text (Sprint 41.1): plain text where blank lines separate paragraphs and lines starting "- " are a list.
 * Rendered as text nodes, never as HTML.
 */
export function LessonText({ body }: { body: string | null }) {
    if (!body) {
        return null;
    }
    const blocks = body.replace(/\r\n/g, '\n').split(/\n{2,}/);

    return (
        <div className="space-y-3 text-[15px] leading-relaxed">
            {blocks.map((block, i) => {
                const lines = block.split('\n').filter((l) => l.trim() !== '');
                if (lines.length > 0 && lines.every((l) => l.trimStart().startsWith('- '))) {
                    return (
                        <ul key={i} className="list-disc space-y-1 pl-5">
                            {lines.map((l, j) => (
                                <li key={j}>{l.trimStart().slice(2)}</li>
                            ))}
                        </ul>
                    );
                }

                return <p key={i}>{lines.join(' ')}</p>;
            })}
        </div>
    );
}
