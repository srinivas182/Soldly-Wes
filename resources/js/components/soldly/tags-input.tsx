import { useState } from 'react';

/** Tags typed with commas (Sprint 33.1). */
export function TagsInput({
    id,
    value,
    onChange,
    className,
}: {
    id?: string;
    value: string[];
    onChange: (tags: string[]) => void;
    className?: string;
}) {
    const [text, setText] = useState(value.join(', '));

    return (
        <input
            id={id}
            className={className}
            value={text}
            placeholder="buyer, investor, Belmont"
            onChange={(e) => {
                setText(e.target.value);
                onChange(
                    e.target.value
                        .split(',')
                        .map((t) => t.trim())
                        .filter((t) => t !== ''),
                );
            }}
        />
    );
}
