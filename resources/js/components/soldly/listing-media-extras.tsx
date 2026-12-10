import { Play } from 'lucide-react';
import { useState } from 'react';

export interface ListingReel {
    video: string;
    poster: string;
    seconds: number | null;
}

export interface VideoPlayer {
    provider: 'youtube' | 'vimeo';
    embed: string;
    cover: string | null;
}

export interface TourEmbed {
    provider: 'matterport' | 'iguide';
    label: string;
    embed: string;
}

/**
 * The listing's reel, walkthrough video and 3D tour (Sprint 16.4). Video players and tours only load
 * when the buyer asks for them, so nothing from YouTube, Vimeo, iGUIDE or Matterport loads on its own.
 */
export function ListingMediaExtras({
    address,
    reel,
    video,
    tour,
    fallbackCover,
}: {
    address: string;
    reel?: ListingReel | null;
    video?: VideoPlayer | null;
    tour?: TourEmbed | null;
    fallbackCover?: string | null;
}) {
    const [playing, setPlaying] = useState(false);
    const [touring, setTouring] = useState(false);
    if (!reel && !video && !tour) {
        return null;
    }
    const cover = video?.cover ?? fallbackCover ?? null;

    return (
        <>
            {video && (
                <section aria-labelledby="walkthrough-title">
                    <h2 id="walkthrough-title" className="text-xl font-bold">
                        Video walkthrough
                    </h2>
                    {playing ? (
                        <iframe
                            src={video.embed}
                            title={`Video walkthrough of ${address}`}
                            className="mt-3 aspect-video w-full rounded-xl"
                            allow="autoplay; fullscreen; picture-in-picture"
                            referrerPolicy="strict-origin-when-cross-origin"
                        />
                    ) : (
                        <button
                            type="button"
                            onClick={() => setPlaying(true)}
                            className="bg-brand-ink focus-visible:ring-brand-green relative mt-3 block aspect-video w-full overflow-hidden rounded-xl focus-visible:ring-4 focus-visible:outline-none"
                        >
                            {cover && <img src={cover} alt="" className="h-full w-full object-cover opacity-80" loading="lazy" />}
                            <span className="absolute inset-0 flex items-center justify-center">
                                <span className="inline-flex items-center gap-2 rounded-full bg-white px-5 py-3 font-semibold text-black shadow">
                                    <Play className="size-5" aria-hidden="true" /> Play the walkthrough
                                </span>
                            </span>
                            <span className="sr-only">{`Plays a ${video.provider === 'youtube' ? 'YouTube' : 'Vimeo'} video with captions`}</span>
                        </button>
                    )}
                </section>
            )}
            {tour && (
                <section aria-labelledby="tour-title">
                    <h2 id="tour-title" className="text-xl font-bold">
                        {tour.label}
                    </h2>
                    {touring ? (
                        <iframe
                            src={tour.embed}
                            title={`${tour.label} of ${address}`}
                            className="mt-3 aspect-[4/3] w-full rounded-xl sm:aspect-video"
                            allow="fullscreen; xr-spatial-tracking; gyroscope; accelerometer"
                            referrerPolicy="strict-origin-when-cross-origin"
                        />
                    ) : (
                        <button
                            type="button"
                            onClick={() => setTouring(true)}
                            className="border-brand-line mt-3 inline-flex min-h-11 items-center gap-2 rounded-full border bg-white px-5 font-semibold"
                        >
                            <Play className="size-4" aria-hidden="true" /> Open the 3D tour
                        </button>
                    )}
                </section>
            )}
            {reel && (
                <section aria-labelledby="reel-title">
                    <h2 id="reel-title" className="text-xl font-bold">
                        Quick look
                    </h2>
                    <video
                        src={reel.video}
                        poster={reel.poster}
                        controls
                        muted
                        playsInline
                        preload="none"
                        className="mt-3 aspect-[9/16] w-full max-w-xs rounded-xl bg-black"
                        aria-label={`A ${reel.seconds ? Math.round(reel.seconds) + '-second ' : ''}video of the photos of ${address}, with the key facts as captions. It has no sound.`}
                    />
                </section>
            )}
        </>
    );
}
