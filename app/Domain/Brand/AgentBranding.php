<?php

namespace App\Domain\Brand;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Listing\Media\ImageProcessor;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Each agent's own branding inside the agency's kit: headshot, title, mobile, a short line and
 * an email signature. When the agency asks for it, a new headshot waits for a principal's approval.
 */
class AgentBranding
{
    public function __construct(private readonly BrandKits $kits, private readonly ImageProcessor $images, private readonly AuditLogger $audit) {}

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()\-]{8,}$/'],
            'tagline' => ['nullable', 'string', 'max:80'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:min_width=300,min_height=300'],
            // The agent's own licence or registration (Sprint 24.3): on documents, and needed for Get Help jobs.
            'licence_number' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-\/ ]+$/'],
            'licence_state' => ['nullable', Rule::in(['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'])],
            'licence_expires_at' => ['nullable', 'date', 'after:today'],
        ];
    }

    public function profile(Agency $agency, User $user): AgentProfile
    {
        $profile = AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('user_id', $user->id)->first();
        if ($profile === null) {
            $profile = new AgentProfile;
            $profile->forceFill(['agency_id' => $agency->id, 'user_id' => $user->id, 'slug' => Str::slug($user->name).'-'.$user->id])->save();
        }

        return $profile;
    }

    /**
     * @param  array<string, mixed>  $data  validated with rules()
     *
     * @throws ValidationException
     */
    public function update(Agency $agency, User $user, array $data, ?UploadedFile $photo): AgentProfile
    {
        $profile = $this->profile($agency, $user);
        $profile->forceFill([
            'title' => self::clean($data['title'] ?? null),
            'phone' => self::clean($data['phone'] ?? null),
            'tagline' => self::clean($data['tagline'] ?? null),
        ]);
        if (array_key_exists('licence_number', $data)) {
            $number = self::clean($data['licence_number']);
            $profile->forceFill([
                'licence_number' => $number !== null ? strtoupper($number) : null,
                'licence_state' => $data['licence_state'] ?? $profile->licence_state,
                'licence_expires_at' => $data['licence_expires_at'] ?? null,
                // Without a licence the agent can't do Get Help jobs.
                'marketplace' => $number !== null && $profile->marketplace,
            ]);
        }
        if ($photo !== null) {
            try {
                // Re-encoded: upright, resized, location data removed.
                $processed = $this->images->process((string) file_get_contents((string) $photo->getRealPath()), false);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['photo' => $e->getMessage()]);
            }
            $path = 'agents/'.$agency->id.'/'.$user->id.'-'.Str::lower(Str::random(10)).'.jpg';
            Storage::disk('public')->put($path, $processed['variants']['medium'] ?? $processed['variants']['original']);
            if ($this->kits->agencyKit($agency)->approve_headshots) {
                $this->forget($profile->pending_photo_path);
                $profile->forceFill(['pending_photo_path' => $path]);
            } else {
                $this->forget($profile->photo_path);
                $profile->forceFill(['photo_path' => $path, 'photo_approved_at' => now()]);
            }
        }
        $profile->save();
        $this->audit->log('agent.brand_updated', $profile, [], ['photo' => $photo !== null], $user);

        return $profile;
    }

    public function decide(AgentProfile $profile, bool $approve, User $by): void
    {
        abort_if($profile->pending_photo_path === null, 404);
        if ($approve) {
            $this->forget($profile->photo_path);
            $profile->forceFill(['photo_path' => $profile->pending_photo_path, 'pending_photo_path' => null, 'photo_approved_at' => now()])->save();
        } else {
            $this->forget($profile->pending_photo_path);
            $profile->forceFill(['pending_photo_path' => null])->save();
        }
        $this->audit->log($approve ? 'agent.photo_approved' : 'agent.photo_declined', $profile, [], [], $by);
    }

    /**
     * An email signature built from the kit, as simple HTML tables that Outlook and Gmail keep.
     */
    public function signature(Brand $brand, User $user, ?AgentProfile $profile): string
    {
        $e = fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES);
        $font = $e(Fonts::LIST[$brand->bodyFont]['css']);
        $photo = $profile?->photo_path !== null ? url(Storage::disk('public')->url($profile->photo_path)) : null;
        $logo = $brand->logoUrl() !== null ? url($brand->logoUrl()) : null;
        $lines = array_filter([
            $profile?->title !== null ? $e($profile->title).' · '.$e($brand->name) : $e($brand->name),
            $profile?->tagline !== null ? '<em>'.$e($profile->tagline).'</em>' : null,
            $profile?->phone !== null ? 'M '.$e($profile->phone) : null,
            'E <a href="mailto:'.$e($user->email).'" style="color:'.$e($brand->colour()).';">'.$e($user->email).'</a>',
            $profile?->licence_number !== null ? 'Licence '.$e($profile->licence_number) : null,
        ]);

        return '<table cellpadding="0" cellspacing="0" style="font-family:'.$font.';font-size:13px;line-height:1.45;color:#1C2321;"><tr>'
            .($photo !== null ? '<td style="padding-right:14px;vertical-align:top;"><img src="'.$e($photo).'" width="72" height="72" alt="'.$e($user->name).'" style="border-radius:36px;display:block;"></td>' : '')
            .'<td style="border-left:3px solid '.$e($brand->colour()).';padding-left:12px;vertical-align:top;">'
            .'<div style="font-size:15px;font-weight:bold;">'.$e($user->name).'</div>'
            .'<div>'.implode('</div><div>', $lines).'</div>'
            .($logo !== null ? '<div style="margin-top:8px;"><img src="'.$e($logo).'" height="28" alt="'.$e($brand->name).'" style="display:block;height:28px;width:auto;"></div>' : '')
            .($brand->licensee !== null ? '<div style="margin-top:6px;font-size:11px;color:#5A615E;">'.$e(implode(' · ', $brand->legalLines())).'</div>' : '')
            .'</td></tr></table>';
    }

    private function forget(?string $path): void
    {
        if ($path !== null) {
            Storage::disk('public')->delete($path);
        }
    }

    private static function clean(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
