import { MapPin } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';

export interface AddressOption {
    label: string;
    ref: string;
    street_address: string | null;
    suburb: string;
    state: string;
    postcode: string;
    is_street_address: boolean;
}

interface AddressComboboxProps {
    initialQuery?: string;
    onSelect: (option: AddressOption | null) => void;
    /** Where suggestions come from; replaced in tests. */
    fetchSuggestions?: (query: string) => Promise<AddressOption[]>;
    error?: string;
}

export async function fetchAddressSuggestions(query: string): Promise<AddressOption[]> {
    const response = await fetch(`/address-suggestions?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });
    if (!response.ok) {
        return [];
    }
    const json = (await response.json()) as { data: AddressOption[] };

    return json.data;
}

/**
 * Accessible address autocomplete (WAI-ARIA combobox pattern): type, then pick with the
 * mouse or the arrow keys and Enter.
 */
export function AddressCombobox({ initialQuery = '', onSelect, fetchSuggestions = fetchAddressSuggestions, error }: AddressComboboxProps) {
    const id = useId();
    const [query, setQuery] = useState(initialQuery);
    const [options, setOptions] = useState<AddressOption[]>([]);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(-1);
    const [selected, setSelected] = useState<AddressOption | null>(null);
    const [searched, setSearched] = useState('');
    const request = useRef(0);

    useEffect(() => {
        if (selected && selected.label === query) {
            return;
        }
        const text = query.trim();
        if (text.length < 2) {
            setOptions([]);
            return;
        }
        const ticket = ++request.current;
        const timer = setTimeout(() => {
            fetchSuggestions(text).then((results) => {
                if (ticket === request.current) {
                    setSearched(text);
                    setOptions(results);
                    setActive(results.length > 0 ? 0 : -1);
                    setOpen(true);
                }
            });
        }, 200);

        return () => clearTimeout(timer);
    }, [query, selected, fetchSuggestions]);

    const choose = (option: AddressOption) => {
        setSelected(option);
        setQuery(option.label);
        setOpen(false);
        onSelect(option);
    };

    const listId = `${id}-list`;

    return (
        <div className="relative">
            <label htmlFor={`${id}-input`} className="font-medium">
                Property address
            </label>
            <div className="border-brand-line focus-within:ring-brand-green mt-1.5 flex items-center gap-2 rounded-xl border bg-white px-4 focus-within:ring-2">
                <MapPin className="text-brand-muted size-5 shrink-0" aria-hidden="true" />
                <input
                    id={`${id}-input`}
                    role="combobox"
                    aria-autocomplete="list"
                    aria-expanded={open && options.length > 0}
                    aria-controls={listId}
                    aria-activedescendant={open && active >= 0 ? `${id}-opt-${active}` : undefined}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${id}-error` : `${id}-hint`}
                    autoComplete="off"
                    placeholder="Start typing, e.g. 12 Smith Street"
                    className="min-h-12 w-full bg-transparent text-base outline-none"
                    value={query}
                    onChange={(e) => {
                        setQuery(e.target.value);
                        if (selected) {
                            setSelected(null);
                            onSelect(null);
                        }
                    }}
                    onKeyDown={(e) => {
                        if (!open || options.length === 0) {
                            return;
                        }
                        if (e.key === 'ArrowDown') {
                            e.preventDefault();
                            setActive((a) => Math.min(options.length - 1, a + 1));
                        } else if (e.key === 'ArrowUp') {
                            e.preventDefault();
                            setActive((a) => Math.max(0, a - 1));
                        } else if (e.key === 'Enter' && active >= 0) {
                            e.preventDefault();
                            choose(options[active]);
                        } else if (e.key === 'Escape') {
                            setOpen(false);
                        }
                    }}
                    onBlur={() => setTimeout(() => setOpen(false), 150)}
                    onFocus={() => options.length > 0 && !selected && setOpen(true)}
                />
            </div>
            {/* One message at a time: the hint, or the error (retest 30 Dec 2026, Sprint 70.10). */}
            {!error && (
                <p id={`${id}-hint`} className="text-brand-muted mt-1 text-sm">
                    Start typing your street and suburb, then choose your address from the list.
                </p>
            )}
            {/* Nothing matched: say how to find it instead of showing an empty list. */}
            {!selected && searched !== '' && searched === query.trim() && options.length === 0 && (
                <p role="status" className="border-brand-line mt-2 rounded-xl border bg-white px-4 py-3 text-sm">
                    No matching address yet. Add your suburb after the street, for example <strong>12 Smith Street, Seaview</strong>, or type just the
                    suburb or postcode.
                </p>
            )}
            {error && (
                <p id={`${id}-error`} className="mt-1 text-sm text-red-700">
                    {error}
                </p>
            )}
            {open && options.length > 0 && (
                <ul
                    id={listId}
                    role="listbox"
                    aria-label="Matching addresses"
                    className="border-brand-line absolute z-20 mt-1 w-full overflow-hidden rounded-xl border bg-white shadow-lg"
                >
                    {options.map((option, i) => (
                        <li
                            key={option.ref}
                            id={`${id}-opt-${i}`}
                            role="option"
                            aria-selected={i === active}
                            className={`cursor-pointer px-4 py-3 ${i === active ? 'bg-brand-mint' : ''}`}
                            onMouseDown={(e) => {
                                e.preventDefault();
                                choose(option);
                            }}
                        >
                            {option.label}
                            {!option.is_street_address && <span className="text-brand-muted ml-2 text-sm">(whole suburb)</span>}
                        </li>
                    ))}
                </ul>
            )}
            <p className="sr-only" aria-live="polite">
                {open && options.length > 0 ? `${options.length} addresses found. Use the arrow keys to choose.` : ''}
            </p>
        </div>
    );
}
