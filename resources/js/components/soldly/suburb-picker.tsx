import { X } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';

export interface SuburbOption {
    id: number;
    label: string;
}

interface SuburbPickerProps {
    value: SuburbOption[];
    onChange: (value: SuburbOption[]) => void;
    max?: number;
    error?: string;
    fetchSuburbs?: (query: string) => Promise<SuburbOption[]>;
    /** The field's label (Sprint 24.3: it said "Suburbs you want to buy in" everywhere). */
    label?: string;
}

async function fetchSuburbSuggestions(query: string): Promise<SuburbOption[]> {
    const response = await fetch(`/suburb-suggestions?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });

    return response.ok ? ((await response.json()) as { data: SuburbOption[] }).data : [];
}

/** Choose one or more suburbs: type, pick from the list, remove with the × buttons. */
export function SuburbPicker({
    value,
    onChange,
    max = 10,
    error,
    fetchSuburbs = fetchSuburbSuggestions,
    label = 'Suburbs you want to buy in',
}: SuburbPickerProps) {
    const id = useId();
    const [query, setQuery] = useState('');
    const [options, setOptions] = useState<SuburbOption[]>([]);
    const [active, setActive] = useState(0);
    const ticket = useRef(0);

    useEffect(() => {
        const text = query.trim();
        if (text.length < 2) {
            setOptions([]);
            return;
        }
        const mine = ++ticket.current;
        const timer = setTimeout(() => {
            fetchSuburbs(text).then((results) => {
                if (mine === ticket.current) {
                    setOptions(results.filter((r) => !value.some((v) => v.id === r.id)));
                    setActive(0);
                }
            });
        }, 200);

        return () => clearTimeout(timer);
    }, [query, value, fetchSuburbs]);

    const add = (option: SuburbOption) => {
        if (value.length < max) {
            onChange([...value, option]);
        }
        setQuery('');
        setOptions([]);
    };

    return (
        <div className="relative">
            <label htmlFor={`${id}-input`} className="font-medium">
                {label}
            </label>
            {value.length > 0 && (
                <ul className="mt-2 flex flex-wrap gap-2" aria-label="Chosen suburbs">
                    {value.map((s) => (
                        <li key={s.id} className="bg-brand-mint inline-flex items-center gap-1 rounded-full py-1 pr-1 pl-3 text-sm font-medium">
                            {s.label}
                            <button
                                type="button"
                                className="inline-flex size-7 items-center justify-center rounded-full hover:bg-white"
                                aria-label={`Remove ${s.label}`}
                                onClick={() => onChange(value.filter((v) => v.id !== s.id))}
                            >
                                <X className="size-4" aria-hidden="true" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <input
                id={`${id}-input`}
                role="combobox"
                aria-autocomplete="list"
                aria-expanded={options.length > 0}
                aria-controls={`${id}-list`}
                aria-activedescendant={options.length > 0 ? `${id}-opt-${active}` : undefined}
                aria-invalid={error ? true : undefined}
                autoComplete="off"
                disabled={value.length >= max}
                placeholder={value.length >= max ? `Up to ${max} suburbs` : 'Type a suburb or postcode'}
                className="border-brand-line focus-visible:ring-brand-green mt-2 block w-full rounded-xl border bg-white px-4 py-3 outline-none focus-visible:ring-2"
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                onKeyDown={(e) => {
                    if (options.length === 0) {
                        return;
                    }
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        setActive((a) => Math.min(options.length - 1, a + 1));
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        setActive((a) => Math.max(0, a - 1));
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        add(options[active]);
                    } else if (e.key === 'Escape') {
                        setOptions([]);
                    }
                }}
            />
            {error && <p className="mt-1 text-sm text-red-700">{error}</p>}
            {options.length > 0 && (
                <ul
                    id={`${id}-list`}
                    role="listbox"
                    aria-label="Matching suburbs"
                    className="border-brand-line absolute z-20 mt-1 w-full overflow-hidden rounded-xl border bg-white shadow-lg"
                >
                    {options.map((o, i) => (
                        <li
                            key={o.id}
                            id={`${id}-opt-${i}`}
                            role="option"
                            aria-selected={i === active}
                            className={`cursor-pointer px-4 py-3 ${i === active ? 'bg-brand-mint' : ''}`}
                            onMouseDown={(e) => {
                                e.preventDefault();
                                add(o);
                            }}
                        >
                            {o.label}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
