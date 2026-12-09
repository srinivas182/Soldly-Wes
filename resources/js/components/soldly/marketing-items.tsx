export type MarketingItem = { item: string; cost: string };

/** Editable marketing items with their costs, and the total. */
export function MarketingItems({ items, onChange }: { items: MarketingItem[]; onChange: (items: MarketingItem[]) => void }) {
    const total = items.reduce((sum, i) => sum + (Number(i.cost) || 0), 0);
    const input = 'border-brand-line block w-full rounded-xl border bg-white px-3 py-2';

    return (
        <fieldset className="grid gap-2">
            <legend className="text-sm font-medium">Marketing plan</legend>
            {items.map((m, i) => (
                <div key={i} className="grid grid-cols-[1fr_8rem_auto] items-center gap-2">
                    <input
                        className={input}
                        aria-label={`Item ${i + 1}`}
                        value={m.item}
                        onChange={(e) => onChange(items.map((x, n) => (n === i ? { ...x, item: e.target.value } : x)))}
                    />
                    <input
                        className={input}
                        aria-label={`Cost of item ${i + 1} ($)`}
                        inputMode="decimal"
                        value={m.cost}
                        onChange={(e) => onChange(items.map((x, n) => (n === i ? { ...x, cost: e.target.value } : x)))}
                    />
                    <button type="button" className="text-sm underline" onClick={() => onChange(items.filter((_, n) => n !== i))}>
                        Remove
                    </button>
                </div>
            ))}
            <div className="flex items-center justify-between text-sm">
                <button type="button" className="underline" onClick={() => onChange([...items, { item: '', cost: '' }])}>
                    Add an item
                </button>
                <span>Total ${total.toLocaleString('en-AU', { maximumFractionDigits: 2 })}</span>
            </div>
        </fieldset>
    );
}
