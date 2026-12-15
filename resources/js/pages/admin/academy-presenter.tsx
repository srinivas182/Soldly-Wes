import { Link, useForm } from '@inertiajs/react';
import { Check, Volume2 } from 'lucide-react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Avatar {
    id: string;
    name: string;
    gender: string | null;
    image: string | null;
    video: string | null;
}

interface Voice {
    id: string;
    name: string;
    language: string;
    gender: string | null;
    sample: string | null;
    australian: boolean;
}

interface Props {
    connected: boolean;
    error: string | null;
    current: { avatar_id: string; voice_id: string; avatar_name: string; voice_name: string; image: string | null } | null;
    avatars: Avatar[];
    voices: Voice[];
    costPerMinute: number;
}

/** HQ chooses the presenter and voice for every Academy video (Sprint 42.4). */
export default function AcademyPresenter({ connected, error, current, avatars, voices, costPerMinute }: Props) {
    const form = useForm({
        avatar_id: current?.avatar_id ?? '',
        voice_id: current?.voice_id ?? '',
        avatar_name: current?.avatar_name ?? '',
        voice_name: current?.voice_name ?? '',
        image: current?.image ?? '',
    });
    const [ausOnly, setAusOnly] = useState(voices.some((v) => v.australian));
    const [gender, setGender] = useState('');
    const [search, setSearch] = useState('');
    const shownAvatars = avatars
        .filter((a) => (gender === '' || a.gender === gender) && a.name.toLowerCase().includes(search.toLowerCase()))
        .slice(0, 60);
    const shownVoices = voices.filter((v) => (!ausOnly || v.australian) && (gender === '' || v.gender === gender));

    return (
        <BackOfficeShell area="admin" title="Academy presenter">
            <p className="mb-2 text-sm">
                <Link href="/admin/academy" className="underline">
                    Academy
                </Link>
            </p>
            <PageHeader
                title="Presenter"
                description={`The presenter and voice for every Academy lesson video. Videos cost about US$${costPerMinute.toFixed(2)} a minute in HeyGen credits.`}
            />
            <FlashStatus />
            {!connected ? (
                <p className="rounded-xl bg-amber-50 p-4 text-sm">
                    Connect HeyGen first in{' '}
                    <Link href="/admin/integrations/heygen" className="font-semibold underline">
                        Admin › Integrations › HeyGen
                    </Link>
                    .
                </p>
            ) : error ? (
                <p role="alert" className="rounded-xl bg-red-50 p-4 text-sm text-red-800">
                    {error}
                </p>
            ) : (
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put('/admin/academy/presenter', { preserveScroll: true });
                    }}
                >
                    <div className="mb-4 flex flex-wrap items-end gap-3 text-sm">
                        <label>
                            Search presenters
                            <input
                                className="border-brand-line mt-1 block rounded-lg border bg-white px-2 py-1.5"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                            />
                        </label>
                        <label>
                            Show
                            <select
                                className="border-brand-line mt-1 block rounded-lg border bg-white px-2 py-1.5"
                                value={gender}
                                onChange={(e) => setGender(e.target.value)}
                            >
                                <option value="">Everyone</option>
                                <option value="female">Women</option>
                                <option value="male">Men</option>
                            </select>
                        </label>
                    </div>

                    <fieldset className="mb-6">
                        <legend className="mb-2 font-semibold">1. Presenter</legend>
                        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                            {shownAvatars.map((a) => {
                                const chosen = form.data.avatar_id === a.id;

                                return (
                                    <li key={a.id}>
                                        <label
                                            className={`block cursor-pointer overflow-hidden rounded-2xl border-2 bg-white ${chosen ? 'border-brand-ink' : 'border-transparent'}`}
                                        >
                                            <input
                                                type="radio"
                                                name="avatar"
                                                className="sr-only"
                                                checked={chosen}
                                                onChange={() =>
                                                    form.setData({ ...form.data, avatar_id: a.id, avatar_name: a.name, image: a.image ?? '' })
                                                }
                                            />
                                            {a.image ? (
                                                <img src={a.image} alt="" className="aspect-square w-full object-cover" loading="lazy" />
                                            ) : (
                                                <span className="block aspect-square bg-gray-100" />
                                            )}
                                            <span className="flex items-center justify-between gap-1 p-2 text-xs">
                                                <span className="truncate">{a.name}</span>
                                                {chosen && <Check className="size-4 shrink-0" aria-label="Chosen" />}
                                            </span>
                                        </label>
                                    </li>
                                );
                            })}
                        </ul>
                        {shownAvatars.length === 0 && <p className="text-sm">No presenters match.</p>}
                    </fieldset>

                    <fieldset className="mb-6">
                        <legend className="mb-2 font-semibold">2. Voice</legend>
                        <label className="mb-2 flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={ausOnly} onChange={() => setAusOnly(!ausOnly)} /> Australian voices only
                        </label>
                        <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {shownVoices.map((v) => {
                                const chosen = form.data.voice_id === v.id;

                                return (
                                    <li
                                        key={v.id}
                                        className={`flex items-center gap-2 rounded-xl border bg-white p-2 text-sm ${chosen ? 'border-brand-ink' : 'border-brand-line'}`}
                                    >
                                        <label className="flex flex-1 cursor-pointer items-center gap-2">
                                            <input
                                                type="radio"
                                                name="voice"
                                                checked={chosen}
                                                onChange={() => form.setData({ ...form.data, voice_id: v.id, voice_name: v.name })}
                                            />
                                            <span>
                                                {v.name}
                                                <span className="text-brand-muted block text-xs">
                                                    {[v.language, v.gender].filter(Boolean).join(' · ')}
                                                </span>
                                            </span>
                                        </label>
                                        {v.sample && (
                                            <button
                                                type="button"
                                                aria-label={`Play a sample of ${v.name}`}
                                                onClick={() => void new Audio(v.sample as string).play()}
                                                className="rounded-full p-2 hover:bg-gray-100"
                                            >
                                                <Volume2 className="size-4" aria-hidden="true" />
                                            </button>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                        {shownVoices.length === 0 && <p className="text-sm">No voices match. Untick "Australian voices only".</p>}
                    </fieldset>

                    {(form.errors.avatar_id || form.errors.voice_id) && <p className="mb-2 text-sm text-red-700">Choose a presenter and a voice.</p>}
                    <button
                        type="submit"
                        disabled={form.processing || !form.data.avatar_id || !form.data.voice_id}
                        className="bg-brand-ink min-h-11 rounded-full px-6 text-sm font-semibold text-white disabled:opacity-50"
                    >
                        Save presenter
                    </button>
                </form>
            )}
        </BackOfficeShell>
    );
}
