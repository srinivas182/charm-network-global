/**
 * Lesson text: paragraphs separated by blank lines, "## " headings and "- " bullet lists.
 * Rendered as plain React elements, never as HTML.
 */
export default function LessonBody({ text }: { text: string }) {
    const blocks = text
        .split(/\n{2,}/)
        .map((b) => b.trim())
        .filter(Boolean);

    return (
        <div className="grid gap-4 text-base leading-relaxed">
            {blocks.map((block, i) => {
                const lines = block.split('\n');
                if (lines[0].startsWith('## ')) {
                    const rest = lines.slice(1);
                    return (
                        <div key={i} className="grid gap-2">
                            <h2 className="text-lg font-semibold">{lines[0].slice(3)}</h2>
                            {rest.length > 0 && <LessonBody text={rest.join('\n')} />}
                        </div>
                    );
                }
                if (lines.every((l) => l.startsWith('- '))) {
                    return (
                        <ul key={i} className="list-disc space-y-1 pl-6">
                            {lines.map((l, j) => (
                                <li key={j}>{l.slice(2)}</li>
                            ))}
                        </ul>
                    );
                }
                return (
                    <p key={i} className="whitespace-pre-line">
                        {block}
                    </p>
                );
            })}
        </div>
    );
}
