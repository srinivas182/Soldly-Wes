/** The fortnightly recognition pop-up (Sprint 42.7): HQ to the agency, or the principal to an agent. */
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Award } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

export interface RecognitionData {
    id: number;
    kind: 'agency' | 'agent';
    period: string;
    text: string;
    note: string | null;
    from: string | null;
    stats: { label: string; value: number }[];
}

let checked = false; // once per page load of the app

export function resetRecognitionCache(): void {
    checked = false;
}

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

export function RecognitionPopup({ area, onShown }: { area: 'agent' | 'agency'; onShown?: () => void }) {
    const [rec, setRec] = useState<RecognitionData | null>(null);
    const shown = useRef(onShown);
    shown.current = onShown;

    useEffect(() => {
        if (checked) return;
        checked = true;
        let live = true;
        fetch(`/${area}/recognition/latest`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : null))
            .then((data: { recognition: RecognitionData | null } | null) => {
                if (live && data?.recognition) {
                    setRec(data.recognition);
                    shown.current?.();
                }
            })
            .catch(() => undefined);
        return () => {
            live = false;
        };
    }, [area]);

    if (rec === null) return null;
    const close = () => {
        void fetch(`/${area}/recognition/${rec.id}/seen`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf() },
            credentials: 'same-origin',
        }).catch(() => undefined);
        setRec(null);
    };

    return (
        <Dialog open onOpenChange={(open) => !open && close()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <div className="mx-auto mb-2 flex size-14 items-center justify-center rounded-full bg-amber-100 sm:mx-0">
                        <Award aria-hidden className="size-7 text-amber-600" />
                    </div>
                    <DialogTitle>{rec.kind === 'agency' ? 'Your team’s fortnight' : 'Well done'}</DialogTitle>
                    <DialogDescription className="text-foreground text-base">{rec.text}</DialogDescription>
                </DialogHeader>
                {rec.stats.length > 0 && (
                    <dl className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        {rec.stats.map((s) => (
                            <div key={s.label} className="bg-muted/50 rounded-xl p-3 text-center">
                                <dt className="text-muted-foreground text-xs">{s.label}</dt>
                                <dd className="text-2xl font-semibold">{s.value}</dd>
                            </div>
                        ))}
                    </dl>
                )}
                {rec.note && <blockquote className="border-l-4 border-amber-300 pl-3 text-sm italic">{rec.note}</blockquote>}
                <p className="text-muted-foreground text-sm">
                    {rec.from ? `From ${rec.from}` : null}
                    {rec.from ? ' · ' : null}
                    {rec.period}
                </p>
                <DialogFooter>
                    <Button onClick={close} autoFocus>
                        Thank you
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
