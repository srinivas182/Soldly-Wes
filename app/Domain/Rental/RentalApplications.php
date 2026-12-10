<?php

namespace App\Domain\Rental;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Rental\Models\RentalApplicant;
use App\Domain\Rental\Models\RentalApplication;
use App\Domain\Rental\Models\RentalApplicationDocument;
use App\Domain\Rental\Notifications\RentalApplicationReceived;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Vault\DocumentScanner;
use App\Domain\Vault\InfectedFile;
use App\Domain\Vault\Vault;
use App\Domain\Verification\BuyerIdentity;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Online rental applications (Sprint 17.3). A renter fills in their details once (household, pets,
 * work and income, rental history, documents and an ID check) and applies for any rental home with
 * a few extra answers. Documents are stored encrypted and deleted 90 days after a decision.
 */
class RentalApplications
{
    public const MAX_DOCUMENTS = 15;

    public const KEEP_DAYS_AFTER_DECISION = 90;

    public function __construct(private readonly DocumentScanner $scanner, private readonly AuditLogger $audit, private readonly Outbox $outbox) {}

    public function applicant(string $email): RentalApplicant
    {
        $applicant = RentalApplicant::query()->firstOrCreate(['email' => Str::lower(trim($email))]);
        $this->linkVerification($applicant);

        return $applicant;
    }

    /**
     * The profile form's rules.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'mobile' => ['required', 'string', 'max:30'],
            'current_address' => ['nullable', 'string', 'max:200'],
            'adults' => ['required', 'array', 'min:1', 'max:8'],
            'adults.*.name' => ['required', 'string', 'max:120'],
            'adults.*.email' => ['nullable', 'email', 'max:190'],
            'children' => ['nullable', 'integer', 'min:0', 'max:12'],
            'pets' => ['nullable', 'array', 'max:6'],
            'pets.*.type' => ['required', 'string', 'max:60'],
            'pets.*.details' => ['nullable', 'string', 'max:200'],
            'employment' => ['nullable', 'array', 'max:4'],
            'employment.*.employer' => ['required', 'string', 'max:120'],
            'employment.*.role' => ['nullable', 'string', 'max:120'],
            'employment.*.since' => ['nullable', 'date'],
            'employment.*.contact' => ['nullable', 'string', 'max:160'],
            'income_per_week' => ['required', 'integer', 'min:0', 'max:100000'],
            'other_income' => ['nullable', 'string', 'max:200'],
            'history' => ['nullable', 'array', 'max:6'],
            'history.*.address' => ['required', 'string', 'max:200'],
            'history.*.from' => ['nullable', 'date'],
            'history.*.to' => ['nullable', 'date'],
            'history.*.rent_per_week' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'history.*.reference_name' => ['nullable', 'string', 'max:120'],
            'history.*.reference_contact' => ['nullable', 'string', 'max:160'],
            'about' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    public function saveProfile(RentalApplicant $applicant, array $data): void
    {
        $profile = collect($data)->except(['name', 'mobile'])->all();
        $applicant->forceFill(['name' => trim((string) $data['name']), 'mobile' => trim((string) $data['mobile']), 'profile' => $profile])->save();
        $this->linkVerification($applicant);
    }

    /**
     * What's still missing before the renter can apply.
     *
     * @return list<string>
     */
    public function missing(RentalApplicant $applicant): array
    {
        $p = $applicant->profile ?? [];

        return array_values(array_filter([
            blank($applicant->name) || blank($applicant->mobile) ? 'your name and mobile' : null,
            empty($p['adults']) ? 'who will live there' : null,
            ! isset($p['income_per_week']) ? 'your income' : null,
        ]));
    }

    public function addDocument(RentalApplicant $applicant, UploadedFile $file, string $kind): RentalApplicationDocument
    {
        if (! array_key_exists($kind, RentalApplicationDocument::KINDS)) {
            throw ValidationException::withMessages(['kind' => 'Choose what this document is.']);
        }
        if ($applicant->documents()->count() >= self::MAX_DOCUMENTS) {
            throw ValidationException::withMessages(['file' => 'You can keep up to '.self::MAX_DOCUMENTS.' documents. Remove one first.']);
        }
        $bytes = (string) file_get_contents($file->getRealPath() ?: '');
        $mime = Vault::sniff($bytes);
        if ($bytes === '' || $mime === null) {
            throw ValidationException::withMessages(['file' => 'Upload a PDF, Word document, JPEG or PNG.']);
        }
        try {
            $this->scanner->scan($bytes);
        } catch (InfectedFile) {
            throw ValidationException::withMessages(['file' => 'This file failed the virus check, so it was not saved.']);
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => 'We could not check this file for viruses just now. Try again in a minute.']);
        }
        $disk = (string) config('compliance.vault.disk');
        $path = 'rental-applicants/'.$applicant->id.'/'.Str::lower((string) Str::ulid()).'.bin';
        Storage::disk($disk)->put($path, Crypt::encryptString($bytes));

        return RentalApplicationDocument::query()->create(['rental_applicant_id' => $applicant->id, 'kind' => $kind, 'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
            'mime' => $mime, 'size_bytes' => strlen($bytes), 'disk' => $disk, 'path' => $path]);
    }

    public function removeDocument(RentalApplicationDocument $document): void
    {
        $sent = RentalApplication::query()->where('rental_applicant_id', $document->rental_applicant_id)->whereJsonContains('document_ids', $document->id)
            ->whereIn('status', RentalApplication::OPEN)->exists();
        if ($sent) {
            // Still part of an application being looked at: off the saved list now, deleted once that's decided.
            $document->forceFill(['removed_at' => now()])->save();

            return;
        }
        $this->deleteFile($document);
    }

    public function read(RentalApplicationDocument $document): string
    {
        abort_if($document->file_deleted_at !== null, 410, 'This document has been deleted.');

        return Crypt::decryptString((string) Storage::disk($document->disk)->get($document->path));
    }

    /**
     * Apply for a rental home with the saved details.
     *
     * @param  array{move_in_on?: string|null, lease_months?: int|null, rent_per_week?: int|null, message?: string|null, document_ids?: list<int>}  $data
     */
    public function apply(RentalApplicant $applicant, Listing $listing, array $data): RentalApplication
    {
        if ($listing->listing_type !== ListingType::Rental || ! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true)) {
            throw ValidationException::withMessages(['listing' => 'This home is not taking applications.']);
        }
        if (($missing = $this->missing($applicant)) !== []) {
            throw ValidationException::withMessages(['profile' => 'Add '.implode(', ', $missing).' first.']);
        }
        $existing = RentalApplication::query()->where('listing_id', $listing->id)->where('rental_applicant_id', $applicant->id)->first();
        if ($existing !== null && ! in_array($existing->status, ['withdrawn'], true)) {
            throw ValidationException::withMessages(['listing' => 'You have already applied for this home.']);
        }
        $docs = $applicant->documents()->whereIn('id', $data['document_ids'] ?? [])->pluck('id')->all();
        $this->linkVerification($applicant);

        $application = DB::transaction(function () use ($applicant, $listing, $data, $docs, $existing): RentalApplication {
            $application = $existing ?? new RentalApplication(['listing_id' => $listing->id, 'rental_applicant_id' => $applicant->id]);
            $application->fill([
                'agency_id' => $listing->agency_id, 'status' => 'submitted',
                'snapshot' => ['name' => $applicant->name, 'email' => $applicant->email, 'mobile' => $applicant->mobile, ...($applicant->profile ?? [])],
                'document_ids' => array_values(array_map('intval', $docs)), 'move_in_on' => $data['move_in_on'] ?? null, 'lease_months' => $data['lease_months'] ?? null,
                'rent_per_week' => $data['rent_per_week'] ?? $listing->rent_per_week, 'message' => filled($data['message'] ?? null) ? Str::limit(trim((string) $data['message']), 2000, '') : null,
                'id_verified' => $applicant->idVerified(), 'submitted_at' => now(), 'decided_at' => null, 'decided_by' => null, 'decision_message' => null,
            ])->save();

            return $application;
        });
        $this->audit->log('rental.application_submitted', $listing, [], ['application' => $application->id]);
        $this->outbox->record('rental_application', $application->id, 'rental_application.submitted', ['listing_id' => $listing->id], $listing->agency_id);
        $recipients = app(ListingEnquiries::class)->recipients($listing);
        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new RentalApplicationReceived($application));
        }

        return $application;
    }

    public function withdraw(RentalApplication $application): void
    {
        abort_unless(in_array($application->status, RentalApplication::OPEN, true), 422);
        $application->forceFill(['status' => 'withdrawn', 'decided_at' => now()])->save();
        $this->scheduleDeletion($application);
        $this->audit->log('rental.application_withdrawn', $application->listing, [], ['application' => $application->id]);
    }

    /** Documents an application used are deleted 90 days after it's decided, unless an open application still uses them. */
    public function scheduleDeletion(RentalApplication $application): void
    {
        foreach (RentalApplicationDocument::query()->whereIn('id', $application->document_ids ?? [])->get() as $doc) {
            $open = RentalApplication::query()->where('rental_applicant_id', $doc->rental_applicant_id)->whereIn('status', RentalApplication::OPEN)
                ->whereJsonContains('document_ids', $doc->id)->exists();
            if (! $open) {
                $doc->forceFill(['delete_after' => now()->addDays(self::KEEP_DAYS_AFTER_DECISION)])->save();
            }
        }
    }

    /** Delete documents past their date. Returns how many. */
    public function purge(): int
    {
        $n = 0;
        RentalApplicationDocument::query()->whereNull('file_deleted_at')
            ->where(fn ($q) => $q->where('delete_after', '<=', now())->orWhereNotNull('removed_at'))
            ->each(function (RentalApplicationDocument $doc) use (&$n): void {
                $open = RentalApplication::query()->where('rental_applicant_id', $doc->rental_applicant_id)->whereIn('status', RentalApplication::OPEN)
                    ->whereJsonContains('document_ids', $doc->id)->exists();
                if (! $open) {
                    $this->deleteFile($doc);
                    $n++;
                }
            });

        return $n;
    }

    /** A verified ID already on file for this renter's email or mobile (from an offer or an earlier check). */
    public function linkVerification(RentalApplicant $applicant): void
    {
        $current = BuyerIdentity::currentFor($applicant->email, $applicant->mobile);
        if ($current !== null && $current->id !== $applicant->buyer_verification_id) {
            $applicant->forceFill(['buyer_verification_id' => $current->id])->save();
            $applicant->setRelation('verification', $current);
        }
    }

    private function deleteFile(RentalApplicationDocument $document): void
    {
        Storage::disk($document->disk)->delete($document->path);
        $document->forceFill(['file_deleted_at' => now()])->save();
    }
}
