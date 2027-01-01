import { router, useForm } from '@inertiajs/react';
import { Send, UserRound } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

export interface CardHolder {
    owner: string | null;
    email: string | null;
    sent: string | null;
    until: string | null;
    area: 'agent' | 'agency';
    back: string | null;
}

/** Sprint 72.8: the agent's view while they hold the card: whose it will be, and "Send it to the owner". */
export function AgentBanner({ base, holder }: { base: string; holder: CardHolder }) {
    const [editing, setEditing] = useState(false);
    const form = useForm({ email: holder.email ?? '' });
    const send = (email?: string) =>
        router.post(`${base}/send`, email ? { email } : {}, { preserveScroll: true, onSuccess: () => setEditing(false) });

    return (
        <section aria-label="For the owner" className="border-brand-gold/60 mb-4 rounded-2xl border bg-[#fff8e8] p-4 text-sm">
            <p className="font-bold">
                You're filling this in for {holder.owner} ({holder.email}).
            </p>
            {holder.sent === null ? (
                <p className="mt-1">
                    Walk through the home with them. When you're done, send it. It becomes theirs when they say yes, and then you can no longer open
                    it.
                </p>
            ) : (
                <p className="mt-1">
                    Sent on {holder.sent}. Waiting for them to say yes. With no answer it is deleted on {holder.until}.
                </p>
            )}
            <div className="mt-3 flex flex-wrap gap-2">
                <Button onClick={() => send()} className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white">
                    <Send /> {holder.sent === null ? 'Send it to the owner' : 'Send it again'}
                </Button>
                <Button variant="outline" className="rounded-full" onClick={() => setEditing(true)}>
                    Change the email
                </Button>
                {holder.back && (
                    <Button asChild variant="ghost" className="rounded-full">
                        <a href={holder.back}>Back to the prospect</a>
                    </Button>
                )}
            </div>
            <Dialog open={editing} onOpenChange={setEditing}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>The owner's email</DialogTitle>
                        <DialogDescription>They sign in with this email to take the card. It is sent to them straight away.</DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(`${base}/send`, { preserveScroll: true, onSuccess: () => setEditing(false) });
                        }}
                        className="grid gap-3 text-sm"
                    >
                        <label>
                            Email
                            <input
                                type="email"
                                value={form.data.email}
                                onChange={(e) => form.setData('email', e.target.value)}
                                className="border-brand-line mt-1 block h-10 w-full rounded-lg border bg-white px-3"
                            />
                            <InputError message={form.errors.email} />
                        </label>
                        <Button type="submit" className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white">
                            Send it to this email
                        </Button>
                    </form>
                </DialogContent>
            </Dialog>
        </section>
    );
}

/** Sprint 72.8: after the owner takes the card, the agent shows only as "Your agent"; the owner changes or removes it. */
export function YourAgent({ base, agent }: { base: string; agent: { name: string | null; agency: string | null } }) {
    const [changing, setChanging] = useState(false);
    const form = useForm({ email: '' });

    return (
        <section aria-label="Your agent" className="border-brand-line mt-6 flex flex-wrap items-center gap-3 rounded-2xl border bg-white p-4 text-sm">
            <span className="bg-brand-mint text-brand-green grid size-9 place-items-center rounded-xl" aria-hidden>
                <UserRound className="size-4" />
            </span>
            <span className="min-w-0 flex-1">
                <b className="block">Your agent: {agent.name}</b>
                <span className="text-brand-muted">{agent.agency ? `${agent.agency}. ` : ''}Only shown to you. Your agent can't open your card.</span>
            </span>
            <Button variant="outline" className="rounded-full" onClick={() => setChanging(true)}>
                Change
            </Button>
            <Button variant="ghost" className="rounded-full" onClick={() => router.put(`${base}/agent`, { email: '' }, { preserveScroll: true })}>
                Remove
            </Button>
            <Dialog open={changing} onOpenChange={setChanging}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Change your agent</DialogTitle>
                        <DialogDescription>Type your agent's email. They are not told, and they can't open your card.</DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.put(`${base}/agent`, { preserveScroll: true, onSuccess: () => setChanging(false) });
                        }}
                        className="grid gap-3 text-sm"
                    >
                        <label>
                            Your agent's email
                            <input
                                type="email"
                                value={form.data.email}
                                onChange={(e) => form.setData('email', e.target.value)}
                                className="border-brand-line mt-1 block h-10 w-full rounded-lg border bg-white px-3"
                            />
                            <InputError message={form.errors.email} />
                        </label>
                        <Button type="submit" className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white">
                            Save
                        </Button>
                    </form>
                </DialogContent>
            </Dialog>
        </section>
    );
}
