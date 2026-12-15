/** Social posts for each platform, written from the listing's facts, to copy and post anywhere (Sprint 46.1). */
import { PostPreview, type PostPreviewData } from '@/components/soldly/post-preview';
import { Copy, Download, Sparkles } from 'lucide-react';
import { useState } from 'react';

const MOMENTS: Record<string, string> = {
    just_listed: 'Just listed',
    open_home: 'Open home',
    price_update: 'New price',
    under_offer: 'Under offer',
    sold: 'Just sold',
};
const TONES: Record<string, string> = { warm: 'Warm', premium: 'Premium', straightforward: 'Straightforward' };
const PLATFORMS: Record<string, string> = {
    facebook: 'Facebook',
    instagram: 'Instagram',
    linkedin: 'LinkedIn',
    sms: 'Text message',
    alt_text: 'Image description',
};

type Captions = Record<'facebook' | 'instagram' | 'linkedin' | 'sms' | 'alt_text', string>;
type Issues = Record<string, { key: string; message: string; found: string }[]>;

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/**
 * Since Sprint 46.3 the panel also shows each post as it will look in the feed, with its checks, and
 * the image and video to download for posting on your own accounts.
 */
export function SocialCaptions({ base, video }: { base: string; video?: string | null }) {
    const [moment, setMoment] = useState('just_listed');
    const [tone, setTone] = useState('warm');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [result, setResult] = useState<{ captions: Captions; issues: Issues; previews?: PostPreviewData[] } | null>(null);
    const [copied, setCopied] = useState<string | null>(null);

    const write = async () => {
        setBusy(true);
        setError(null);
        try {
            const res = await fetch(`${base}/marketing/captions`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ moment, tone }),
            });
            const json = await res.json();
            if (!res.ok) throw new Error(json.message ?? 'Something went wrong.');
            setResult(json);
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Something went wrong.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="border-brand-line mt-4 rounded-xl border p-3">
            <h3 className="text-sm font-semibold">Social posts</h3>
            <p className="text-brand-muted mt-1 text-xs">
                A post for each platform, written only from your listing’s details. Check it, then copy it into the app.
            </p>
            <div className="mt-2 flex flex-wrap items-end gap-2 text-sm">
                <label>
                    <span className="block text-xs font-medium">What it’s about</span>
                    <select
                        className="border-brand-line mt-1 rounded-lg border bg-white px-2 py-1.5"
                        value={moment}
                        onChange={(e) => setMoment(e.target.value)}
                    >
                        {Object.entries(MOMENTS).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    <span className="block text-xs font-medium">Tone</span>
                    <select
                        className="border-brand-line mt-1 rounded-lg border bg-white px-2 py-1.5"
                        value={tone}
                        onChange={(e) => setTone(e.target.value)}
                    >
                        {Object.entries(TONES).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <button
                    type="button"
                    disabled={busy}
                    onClick={() => void write()}
                    className="bg-brand-ink inline-flex min-h-10 items-center gap-1.5 rounded-full px-4 font-semibold text-white disabled:opacity-50"
                >
                    <Sparkles className="size-4" aria-hidden="true" /> {busy ? 'Writing…' : result ? 'Write again' : 'Write the posts'}
                </button>
            </div>
            {error && (
                <p role="alert" className="mt-2 text-sm text-red-700">
                    {error}
                </p>
            )}
            {result?.previews && result.previews.length > 0 && (
                <div className="mt-3">
                    <h4 className="text-sm font-medium">How the posts will look</h4>
                    <div className="mt-2 flex flex-wrap gap-4">
                        {result.previews.map((p) => (
                            <PostPreview key={p.channel} post={p} brand="You">
                                <div className="flex flex-wrap gap-3 text-xs">
                                    {p.image && (
                                        <a href={p.image} download className="inline-flex items-center gap-1 font-medium underline">
                                            <Download className="size-3.5" aria-hidden="true" /> Download the image
                                        </a>
                                    )}
                                    {video && (p.channel === 'facebook' || p.channel === 'instagram') && (
                                        <a href={video} className="inline-flex items-center gap-1 font-medium underline">
                                            <Download className="size-3.5" aria-hidden="true" /> Download the video
                                        </a>
                                    )}
                                </div>
                            </PostPreview>
                        ))}
                    </div>
                </div>
            )}
            {result && (
                <ul className="mt-3 space-y-3">
                    {Object.entries(PLATFORMS).map(([k, label]) => (
                        <li key={k} className="rounded-lg bg-white p-3 text-sm">
                            <div className="flex items-center justify-between gap-2">
                                <span className="font-medium">{label}</span>
                                <button
                                    type="button"
                                    className="inline-flex items-center gap-1 text-xs underline"
                                    onClick={() => {
                                        void navigator.clipboard?.writeText(result.captions[k as keyof Captions]);
                                        setCopied(k);
                                    }}
                                    aria-label={`Copy the ${label} post`}
                                >
                                    <Copy className="size-3.5" aria-hidden="true" /> {copied === k ? 'Copied' : 'Copy'}
                                </button>
                            </div>
                            <p className="mt-1 whitespace-pre-line">{result.captions[k as keyof Captions]}</p>
                            {(result.issues[k] ?? []).map((i) => (
                                <p key={i.key + i.found} className="text-tone-orange-fg mt-1 text-xs">
                                    “{i.found}”: {i.message}
                                </p>
                            ))}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
