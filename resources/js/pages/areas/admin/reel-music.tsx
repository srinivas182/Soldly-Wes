import { useForm } from '@inertiajs/react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export type ReelTrack = {
    id: number;
    name: string;
    artist: string | null;
    licence: string;
    active: boolean;
    size: number;
    listen: string;
    added: string | null;
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';
const error = 'text-tone-red-fg block text-xs';

function TrackRow({ track }: { track: ReelTrack }) {
    const form = useForm({ name: track.name, artist: track.artist ?? '', licence: track.licence, active: track.active });

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.put(`/admin/reel-music/${track.id}`, { preserveScroll: true });
            }}
            className="border-brand-line grid gap-3 border-b pb-4 last:border-0 sm:grid-cols-4"
        >
            <label className="block text-sm font-medium">
                Name
                <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
            </label>
            <label className="block text-sm font-medium">
                Artist
                <input className={field} value={form.data.artist} onChange={(e) => form.setData('artist', e.target.value)} />
            </label>
            <label className="block text-sm font-medium sm:col-span-2">
                Where it came from and its licence
                <input className={field} value={form.data.licence} onChange={(e) => form.setData('licence', e.target.value)} />
                {form.errors.licence && <span className={error}>{form.errors.licence}</span>}
            </label>
            <audio controls preload="none" src={track.listen} className="w-full sm:col-span-2" aria-label={`Listen to ${track.name}`} />
            <label className="flex items-center gap-2 text-sm">
                <input type="checkbox" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} />
                Owners can choose it
            </label>
            <div className="flex items-center gap-3 text-sm">
                <button type="submit" disabled={form.processing} className="bg-brand-green rounded-xl px-4 py-2 font-medium text-white">
                    Save
                </button>
                <span className="text-brand-muted">
                    {track.size} MB{track.added ? `, added ${track.added}` : ''}
                </span>
            </div>
        </form>
    );
}

/** HQ's royalty-free music for listing videos (Sprint 46.2). */
export default function ReelMusic({ tracks }: { tracks: ReelTrack[] }) {
    const form = useForm<{ name: string; artist: string; licence: string; file: File | null; confirm: boolean }>({
        name: '',
        artist: '',
        licence: '',
        file: null,
        confirm: false,
    });

    return (
        <BackOfficeShell area="admin" title="Music for listing videos">
            <PageHeader
                title="Music for listing videos"
                description="Owners can add one of these tracks to their listing video. Music is off unless they choose it. Only add music you have the right to use, and say where it came from."
            />
            <FlashStatus />
            <SectionCard title="Add a track">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/admin/reel-music', { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() });
                    }}
                    className="grid gap-3 sm:grid-cols-2"
                >
                    <label className="block text-sm font-medium">
                        Name
                        <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        {form.errors.name && <span className={error}>{form.errors.name}</span>}
                    </label>
                    <label className="block text-sm font-medium">
                        Artist (optional)
                        <input className={field} value={form.data.artist} onChange={(e) => form.setData('artist', e.target.value)} />
                    </label>
                    <label className="block text-sm font-medium sm:col-span-2">
                        Where it came from and its licence
                        <input
                            className={field}
                            placeholder="For example: bought from a music library, licence for social media and websites"
                            value={form.data.licence}
                            onChange={(e) => form.setData('licence', e.target.value)}
                        />
                        {form.errors.licence && <span className={error}>{form.errors.licence}</span>}
                    </label>
                    <label className="block text-sm font-medium">
                        Music file (MP3 or M4A, up to 15 MB)
                        <input
                            type="file"
                            accept=".mp3,.m4a,.aac,audio/mpeg,audio/mp4"
                            className={field}
                            onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                        />
                        {form.errors.file && <span className={error}>{form.errors.file}</span>}
                    </label>
                    <label className="flex items-start gap-2 self-end text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.confirm}
                            onChange={(e) => form.setData('confirm', e.target.checked)}
                            className="mt-1"
                        />
                        HQ has the right to use this track in listing videos posted on social media.
                    </label>
                    {form.errors.confirm && <span className={`${error} sm:col-span-2`}>{form.errors.confirm}</span>}
                    <div className="sm:col-span-2">
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-brand-green rounded-xl px-4 py-2 text-sm font-medium text-white"
                        >
                            {form.processing ? 'Uploading…' : 'Add the track'}
                        </button>
                    </div>
                </form>
            </SectionCard>
            <SectionCard title={`Tracks (${tracks.length})`}>
                {tracks.length === 0 ? (
                    <p className="text-brand-muted text-sm">No music yet. Listing videos are made without sound until you add some.</p>
                ) : (
                    <div className="space-y-4">
                        {tracks.map((t) => (
                            <TrackRow key={t.id} track={t} />
                        ))}
                    </div>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
