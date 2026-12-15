import { Check, CircleAlert } from 'lucide-react';
import { useState } from 'react';

/** One social post as it will appear (Sprint 46.3), with its checklist. */
export interface PostPreviewData {
    channel: 'facebook' | 'instagram' | 'linkedin' | 'instagram_reels';
    name: string;
    account: string | null;
    text: string;
    shown: string;
    more: boolean;
    image: string | null;
    video?: string | null;
    download?: string | null;
    link: { url: string; title: string } | null;
    checks: { key: string; label: string; ok: boolean; detail: string }[];
    ready: boolean;
    item_id?: number;
    status?: string;
    left_out?: boolean;
}

/**
 * A phone-sized frame showing the post the way the platform's feed shows it: who posts it, the image
 * (or LinkedIn's link card), and the words cut where the feed shows "…more" until opened.
 */
export function PostPreview({ post, brand, children }: { post: PostPreviewData; brand: string; children?: React.ReactNode }) {
    const [open, setOpen] = useState(false);
    const words = open || !post.more ? post.text : post.shown;
    const who = post.account ?? brand;
    const instagram = post.channel === 'instagram' || post.channel === 'instagram_reels';

    return (
        <figure
            className={`border-brand-line w-full max-w-xs rounded-[1.75rem] border-4 bg-white p-2 shadow-sm ${post.left_out ? 'opacity-60' : ''}`}
        >
            <figcaption className="mb-2 flex items-center justify-between px-1 text-xs font-semibold">
                <span>{post.name}</span>
                {post.left_out && <span className="text-tone-amber-fg">Left out</span>}
            </figcaption>
            <div className="overflow-hidden rounded-2xl border border-gray-200 text-[13px] leading-snug">
                <div className="flex items-center gap-2 p-2">
                    <span aria-hidden="true" className="bg-brand-green grid size-7 place-items-center rounded-full text-xs font-bold text-white">
                        {who.slice(0, 1).toUpperCase()}
                    </span>
                    <span className="font-semibold">{who}</span>
                </div>
                {!instagram && <Words words={words} more={post.more && !open} onMore={() => setOpen(true)} />}
                {post.video ? (
                    <video
                        src={post.video}
                        poster={post.image ?? undefined}
                        controls
                        muted
                        playsInline
                        preload="none"
                        className="aspect-[9/16] w-full bg-black object-cover"
                        aria-label={`${post.name} video`}
                    />
                ) : post.link ? (
                    <div className="border-t border-gray-200 bg-gray-50">
                        {post.image && <img src={post.image} alt="" className="aspect-[1.91/1] w-full object-cover" />}
                        <p className="truncate px-2 pt-1 text-[11px] text-gray-500">{hostOf(post.link.url)}</p>
                        <p className="px-2 pb-2 font-semibold">{post.link.title}</p>
                    </div>
                ) : post.image ? (
                    <img src={post.image} alt="" className="aspect-square w-full object-cover" />
                ) : (
                    <div className="grid aspect-square place-items-center bg-gray-100 p-4 text-center text-xs text-gray-500">No image yet</div>
                )}
                {instagram && <Words words={words} more={post.more && !open} onMore={() => setOpen(true)} prefix={who} />}
            </div>
            <ul className="mt-3 space-y-1 px-1 text-xs" aria-label={`${post.name} checks`}>
                {post.checks.map((c) => (
                    <li key={c.key} className="flex gap-1.5">
                        {c.ok ? (
                            <Check className="text-tone-green-fg mt-0.5 size-3.5 shrink-0" aria-label="OK" />
                        ) : (
                            <CircleAlert className="text-tone-orange-fg mt-0.5 size-3.5 shrink-0" aria-label="Needs a look" />
                        )}
                        <span>
                            <span className="font-medium">{c.label}:</span> {c.detail}
                        </span>
                    </li>
                ))}
            </ul>
            {post.download && (
                <a href={post.download} className="text-brand-green mt-3 block px-1 text-sm font-medium underline">
                    Download the video
                </a>
            )}
            {children && <div className="mt-3 px-1">{children}</div>}
        </figure>
    );
}

function Words({ words, more, onMore, prefix }: { words: string; more: boolean; onMore: () => void; prefix?: string }) {
    return (
        <p className="px-2 py-2 break-words whitespace-pre-line">
            {prefix && <span className="mr-1 font-semibold">{prefix}</span>}
            {words}
            {more && (
                <>
                    {'… '}
                    <button type="button" onClick={onMore} className="text-gray-500">
                        more
                    </button>
                </>
            )}
        </p>
    );
}

function hostOf(url: string): string {
    try {
        return new URL(url).host.toUpperCase();
    } catch {
        return url;
    }
}
