/** The principal's fortnightly recognition page (Sprint 42.7): add a line, then send, signed by you. */
import { router } from '@inertiajs/react';
import { Award, Check } from 'lucide-react';
import { useState } from 'react';

import { SectionCard } from '@/components/soldly/section-card';
import { Button } from '@/components/ui/button';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Item {
    id: number;
    name: string | null;
    text: string;
    note: string | null;
    status: 'draft' | 'sent';
    from: string | null;
    stats: { label: string; value: number }[];
}

interface Props {
    on: boolean;
    hqOn: boolean;
    teamOn: boolean;
    period: string | null;
    agencyNote: Item | null;
    agents: Item[];
    earlier: { id: number; name: string | null; period: string; summary: string }[];
    signer: string;
}

export default function RecognitionManage({ on, hqOn, teamOn, period, agencyNote, agents, earlier, signer }: Props) {
    const drafts = agents.filter((a) => a.status === 'draft');
    const [picked, setPicked] = useState<number[]>(drafts.map((d) => d.id));
    const [notes, setNotes] = useState<Record<number, string>>({});
    const [sending, setSending] = useState(false);

    const send = () => {
        setSending(true);
        router.put('/agency/recognition/send', { ids: picked, notes }, { preserveScroll: true, onFinish: () => setSending(false) });
    };

    return (
        <BackOfficeShell area="agency" title="Recognition">
            <div className="max-w-3xl space-y-6">
                <header>
                    <h1 className="text-2xl font-semibold">Recognition</h1>
                    <p className="text-muted-foreground mt-1">
                        Every fortnight we write a short well done for each person on your team who had real wins, from their own numbers. Add a
                        personal line if you like, then send it. It comes from you, and they see it next time they open the back office.
                    </p>
                </header>

                {!on && (
                    <p role="status" className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950">
                        {!hqOn ? 'Recognition is switched off for everyone at the moment.' : 'Recognition is off for your agency.'}
                    </p>
                )}

                {period === null ? (
                    <SectionCard title="Nothing yet">
                        <p className="text-muted-foreground text-sm">
                            The first notes are written on the 1st or the 16th, for the fortnight just finished. People with no wins that fortnight
                            don’t get one, so every note means something.
                        </p>
                    </SectionCard>
                ) : (
                    <>
                        {agencyNote && (
                            <SectionCard title={`Your team’s fortnight (${period})`}>
                                <p className="flex gap-3 text-sm">
                                    <Award aria-hidden className="size-5 shrink-0 text-amber-600" />
                                    {agencyNote.text}
                                </p>
                            </SectionCard>
                        )}

                        <SectionCard title={`Your team (${period})`}>
                            {agents.length === 0 ? (
                                <p className="text-muted-foreground text-sm">No one on your team had wins to recognise this fortnight.</p>
                            ) : (
                                <ul className="space-y-4">
                                    {agents.map((a) => (
                                        <li key={a.id} className="rounded-xl border p-4">
                                            <div className="flex items-start gap-3">
                                                {a.status === 'draft' ? (
                                                    <input
                                                        type="checkbox"
                                                        className="mt-1"
                                                        aria-label={`Send to ${a.name ?? 'this person'}`}
                                                        checked={picked.includes(a.id)}
                                                        onChange={(e) =>
                                                            setPicked((p) => (e.target.checked ? [...p, a.id] : p.filter((id) => id !== a.id)))
                                                        }
                                                    />
                                                ) : (
                                                    <Check aria-label="Sent" className="mt-1 size-4 text-green-700" />
                                                )}
                                                <div className="min-w-0 flex-1 space-y-2">
                                                    <p className="font-medium">{a.name}</p>
                                                    <p className="text-sm">{a.text}</p>
                                                    {a.status === 'draft' ? (
                                                        <label className="block text-sm">
                                                            <span className="text-muted-foreground mb-1 block">Your own line (optional)</span>
                                                            <textarea
                                                                rows={2}
                                                                maxLength={300}
                                                                value={notes[a.id] ?? ''}
                                                                onChange={(e) => setNotes((n) => ({ ...n, [a.id]: e.target.value }))}
                                                                className="w-full rounded-md border px-3 py-2"
                                                                placeholder="That auction result on Saturday was brilliant."
                                                            />
                                                        </label>
                                                    ) : (
                                                        <p className="text-muted-foreground text-sm">
                                                            Sent{a.from ? ` by ${a.from}` : ''}
                                                            {a.note ? `: “${a.note}”` : ''}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {drafts.length > 0 && (
                                <div className="mt-4 flex flex-wrap items-center gap-3">
                                    <Button onClick={send} disabled={picked.length === 0 || sending}>
                                        Send to {picked.length} {picked.length === 1 ? 'person' : 'people'}
                                    </Button>
                                    <span className="text-muted-foreground text-sm">Signed by {signer}</span>
                                </div>
                            )}
                        </SectionCard>
                    </>
                )}

                {earlier.length > 0 && (
                    <SectionCard title="Sent before">
                        <ul className="space-y-2 text-sm">
                            {earlier.map((e) => (
                                <li key={e.id}>
                                    <span className="font-medium">{e.name}</span> <span className="text-muted-foreground">({e.period})</span>:{' '}
                                    {e.summary}
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}

                <SectionCard title="For your agency">
                    <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                        <p>{teamOn ? 'Fortnightly recognition is on.' : 'Fortnightly recognition is off.'}</p>
                        <Button variant="outline" onClick={() => router.put('/agency/recognition/team', { on: !teamOn }, { preserveScroll: true })}>
                            {teamOn ? 'Turn off' : 'Turn on'}
                        </Button>
                    </div>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
