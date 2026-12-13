<?php

namespace App\Domain\Site;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Network\Models\AgentSite;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * An agent's first home page (Sprint 33.2), filled in from what Soldly already knows about them:
 * their name, headline, photo, bio and video; then their homes for sale, verified reviews and a
 * contact form that goes to them.
 */
class AgentSiteStarter
{
    /** @return list<array<string, mixed>> */
    public static function home(AgentSite $site): array
    {
        $user = $site->user;
        $profile = AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $site->agency_id)->where('user_id', $site->user_id)->first();
        $first = Str::before((string) $user?->name, ' ') ?: 'me';
        $photo = $site->heroUrl() ?? ($profile?->photo_path !== null ? Storage::disk('public')->url($profile->photo_path) : null);
        $areas = $site->areas ?? [];
        $section = fn (string $type, array $data): array => ['id' => Str::lower(Str::random(10)), 'type' => $type, 'hidden' => false, 'data' => [...(array) SectionTypes::TYPES[$type]['defaults'], ...$data]];

        $sections = [
            $section('hero', array_filter([
                'eyebrow' => $profile?->title ?? 'Real estate agent',
                'heading' => $site->headline ?? (string) $user?->name,
                'text' => $areas !== [] ? 'Selling homes in '.implode(', ', array_slice($areas, 0, 4)).'.' : 'Selling homes with care, and with results you can check.',
                'primary_label' => 'Get in touch', 'primary_href' => '#contact',
                'secondary_label' => 'Book a free appraisal', 'secondary_href' => '#contact',
                'image' => $photo, 'style' => 'split', 'show_search' => false,
            ], fn ($v) => $v !== null)),
            $section('image_text', array_filter([
                'heading' => "About {$first}",
                'text' => $site->bio ?? 'Tell sellers and buyers how you work, where you know best and what clients say about you.',
                'image_side' => 'left',
            ], fn ($v) => $v !== null)),
            $section('listings', ['heading' => 'My homes for sale', 'count' => '6']),
            $section('testimonials', ['heading' => 'What my clients say', 'count' => '3', 'style' => 'cards']),
        ];
        if ($site->video_url !== null) {
            $sections[] = $section('video', ['heading' => "Meet {$first}", 'url' => $site->video_url, 'caption' => '']);
        }
        $sections[] = $section('contact_form', ['heading' => 'Get in touch', 'text' => "Your message goes straight to {$first}.", 'button_label' => 'Send']);

        return $sections;
    }
}
