import { useEffect, useId, useRef, useState } from 'react';

import { type SuburbOption } from '@/components/soldly/suburb-picker';

interface SuburbInputProps {
    label: string;
    value: string;
    onChange: (value: string) => void;
    /** Where suggestions come from: '/suggest/suburbs' on the main site, '/suburb-suggestions' on storefronts. */
    suggestUrl: string;
    placeholder?: string;
    className?: string;
    labelClassName?: string;
    /** Hides the label visually (it is still read out). */
    hideLabel?: boolean;
    /** Replaced in tests. */
    fetchSuburbs?: (url: string, query: string) => Promise<SuburbOption[]>;
}

async function fetchSuggestions(url: string, query: string): Promise<SuburbOption[]> {
    try {
        const response = await fetch(`${url}?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });
        return response.ok ? ((await response.json()) as { data: SuburbOption[] }).data : [];
    } catch {
        return [];
    }
}

/**
 * A suburb or postcode box that suggests real suburbs as you type (Sprint 29.4). Picking one fills
 * in "Manly NSW 2095", so the search matches exactly; typed text still works (WAI-ARIA combobox).
 */
export function SuburbInput({
    label,
    value,
    onChange,
    suggestUrl,
    placeholder,
    className = '',
    labelClassName = 'text-sm font-medium',
    hideLabel = false,
    fetchSuburbs = fetchSuggestions,
}: SuburbInputProps) {
    const id = useId();
    const [options, setOptions] = useState<SuburbOption[]>([]);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
    const typed = useRef(false);
    const ticket = useRef(0);

    useEffect(() => {
        const text = value.trim();
        if (!typed.current || text.length < 2) {
            setOptions([]);
            return;
        }
        const mine = ++ticket.current;
        const timer = setTimeout(() => {
            fetchSuburbs(suggestUrl, text).then((results) => {
                if (mine === ticket.current) {
                    setOptions(results);
                    setActive(0);
                    setOpen(results.length > 0);
                }
            });
        }, 200);

        return () => clearTimeout(timer);
    }, [value, suggestUrl, fetchSuburbs]);

    const pick = (option: SuburbOption) => {
        typed.current = false;
        onChange(option.label);
        setOpen(false);
        setOptions([]);
    };

    return (
        <label className={`relative block ${labelClassName}`}>
            <span className={hideLabel ? 'sr-only' : undefined}>{label}</span>
            <input
                role="combobox"
                aria-expanded={open}
                aria-controls={`${id}-list`}
                aria-autocomplete="list"
                aria-activedescendant={open && options[active] ? `${id}-${active}` : undefined}
                autoComplete="off"
                value={value}
                maxLength={60}
                placeholder={placeholder}
                className={className}
                onChange={(e) => {
                    typed.current = true;
                    onChange(e.target.value);
                }}
                onBlur={() => setTimeout(() => setOpen(false), 150)}
                onKeyDown={(e) => {
                    if (!open || options.length === 0) return;
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        setActive((a) => (a + 1) % options.length);
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        setActive((a) => (a - 1 + options.length) % options.length);
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        pick(options[active]);
                    } else if (e.key === 'Escape') {
                        setOpen(false);
                    }
                }}
            />
            {open && (
                <ul
                    id={`${id}-list`}
                    role="listbox"
                    className="border-brand-line text-brand-ink absolute z-30 mt-1 max-h-64 w-full overflow-auto rounded-xl border bg-white py-1 text-left shadow-lg"
                >
                    {options.map((option, i) => (
                        <li
                            key={option.id}
                            id={`${id}-${i}`}
                            role="option"
                            aria-selected={i === active}
                            onMouseDown={(e) => {
                                e.preventDefault();
                                pick(option);
                            }}
                            className={`cursor-pointer px-3 py-2 text-sm font-normal ${i === active ? 'bg-brand-cream' : ''}`}
                        >
                            {option.label}
                        </li>
                    ))}
                </ul>
            )}
        </label>
    );
}
