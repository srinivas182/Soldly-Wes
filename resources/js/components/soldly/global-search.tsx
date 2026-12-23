import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { type KeyboardEvent, useEffect, useMemo, useRef, useState } from 'react';

export type SearchArea = 'agency' | 'agent' | 'seller' | 'admin';

interface Group {
    group: string;
    items: { label: string; detail: string | null; href: string }[];
}

/**
 * Search from anywhere in the back office (Sprint 14.7): a button, or Ctrl+K / ⌘K. Finds listings,
 * people (by name, email or phone), prospects, conversations and offers you're allowed to open.
 */
export function GlobalSearch({ area, compact = false }: { area: SearchArea; compact?: boolean }) {
    const [open, setOpen] = useState(false);
    const [q, setQ] = useState('');
    const [groups, setGroups] = useState<Group[]>([]);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [active, setActive] = useState(0);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const flat = useMemo(() => groups.flatMap((g) => g.items), [groups]);

    useEffect(() => {
        if (compact) return; // the phone header's copy doesn't take the shortcut
        const onKey = (e: globalThis.KeyboardEvent) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                setOpen(true);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [compact]);

    useEffect(() => {
        if (timer.current) clearTimeout(timer.current);
        if (q.trim().length < 2) {
            setGroups([]);
            return;
        }
        timer.current = setTimeout(async () => {
            setBusy(true);
            setError(null);
            try {
                const url =
                    area === 'admin' ? `/admin/search?q=${encodeURIComponent(q.trim())}` : `/search?area=${area}&q=${encodeURIComponent(q.trim())}`;
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!response.ok) throw new Error();
                setGroups(((await response.json()) as { groups: Group[] }).groups);
                setActive(0);
            } catch {
                setError('Search isn’t working right now. Try again in a moment.');
            } finally {
                setBusy(false);
            }
        }, 200);
    }, [q, area]);

    const go = (href: string) => {
        setOpen(false);
        setQ('');
        if (href.endsWith('/pdf'))
            window.location.assign(href); // a file, not a page
        else router.visit(href);
    };

    const onKeyDown = (e: KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setActive((a) => Math.min(a + 1, flat.length - 1));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setActive((a) => Math.max(a - 1, 0));
        } else if (e.key === 'Enter' && flat[active]) {
            e.preventDefault();
            go(flat[active].href);
        }
    };

    let index = -1;
    const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);

    return (
        <>
            {compact ? (
                <button
                    type="button"
                    data-tour="search"
                    onClick={() => setOpen(true)}
                    className="inline-flex size-11 items-center justify-center rounded-full"
                    aria-label="Search"
                >
                    <Search className="size-5" aria-hidden="true" />
                </button>
            ) : (
                <button
                    type="button"
                    data-tour="search"
                    onClick={() => setOpen(true)}
                    className="border-brand-line text-brand-muted inline-flex min-h-11 min-w-64 items-center gap-2 rounded-full border bg-white px-4 text-sm"
                >
                    <Search className="size-4" aria-hidden="true" />
                    <span>Search</span>
                    <kbd className="ml-auto rounded border px-1.5 text-xs">{isMac ? '⌘K' : 'Ctrl K'}</kbd>
                </button>
            )}
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="top-[12%] translate-y-0 gap-0 p-0 sm:max-w-xl">
                    <DialogTitle className="sr-only">Search</DialogTitle>
                    <DialogDescription className="sr-only">
                        Find listings, people, prospects, conversations and offers. Use the arrow keys to choose a result.
                    </DialogDescription>
                    <div className="border-brand-line flex items-center gap-2 border-b px-4">
                        <Search className="text-brand-muted size-5" aria-hidden="true" />
                        <input
                            autoFocus
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            onKeyDown={onKeyDown}
                            placeholder={area === 'admin' ? 'Agency, licence, ABN, person or invoice' : 'Address, name, email or phone'}
                            aria-label="Search"
                            role="combobox"
                            aria-expanded={flat.length > 0}
                            aria-controls="search-results"
                            aria-activedescendant={flat[active] ? `search-result-${active}` : undefined}
                            className="min-h-14 flex-1 bg-transparent text-base outline-none"
                        />
                    </div>
                    <div id="search-results" role="listbox" aria-label="Search results" className="max-h-[60vh] overflow-y-auto p-2">
                        {busy && flat.length === 0 && <p className="text-brand-muted p-3 text-sm">Searching…</p>}
                        {error && (
                            <p role="alert" className="p-3 text-sm text-red-800">
                                {error}
                            </p>
                        )}
                        {!busy && !error && q.trim().length >= 2 && flat.length === 0 && (
                            <p className="p-3 text-sm">Nothing found for “{q.trim()}”.</p>
                        )}
                        {q.trim().length < 2 && (
                            <p className="text-brand-muted p-3 text-sm">
                                Type at least two letters or numbers. Phone numbers work with or without spaces.
                            </p>
                        )}
                        {groups.map((g) => (
                            <div key={g.group} role="group" aria-label={g.group} className="mb-2">
                                <p className="text-brand-muted px-3 pt-2 pb-1 text-xs font-semibold uppercase">{g.group}</p>
                                {g.items.map((item) => {
                                    index += 1;
                                    const i = index;
                                    return (
                                        <div
                                            key={`${g.group}-${item.href}-${i}`}
                                            id={`search-result-${i}`}
                                            role="option"
                                            aria-selected={i === active}
                                            onMouseEnter={() => setActive(i)}
                                            onClick={() => go(item.href)}
                                            className={`cursor-pointer rounded-lg px-3 py-2 ${i === active ? 'bg-brand-cream' : ''}`}
                                        >
                                            <p className="text-sm font-semibold">{item.label}</p>
                                            {item.detail && <p className="text-brand-muted text-xs">{item.detail}</p>}
                                        </div>
                                    );
                                })}
                            </div>
                        ))}
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
