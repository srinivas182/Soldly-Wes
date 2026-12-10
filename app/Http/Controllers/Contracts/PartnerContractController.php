<?php

namespace App\Http\Controllers\Contracts;

use App\Domain\Compliance\Contracts\ContractBundles;
use App\Domain\Compliance\Contracts\ContractOrder;
use App\Domain\Sale\EmailCode;
use App\Domain\Shared\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The partner conveyancer's job page for a contract bundle (Sprint 17.1): a private link plus a code
 * emailed to the firm, no account. It shows the property and the owners, and takes the documents
 * straight into the seller's vault.
 */
class PartnerContractController extends Controller
{
    public function __construct(private readonly ContractBundles $contracts) {}

    public static function routes(): void
    {
        $token = '[A-Za-z0-9]{40}';
        Route::get('contracts/{token}', [self::class, 'show'])->where('token', $token)->middleware('throttle:60,1')->name('contracts.partner.show');
        Route::post('contracts/{token}/code', [self::class, 'code'])->where('token', $token)->middleware('throttle:public-forms')->name('contracts.partner.code');
        Route::post('contracts/{token}/verify', [self::class, 'verify'])->where('token', $token)->middleware('throttle:10,1')->name('contracts.partner.verify');
        Route::post('contracts/{token}/start', [self::class, 'start'])->where('token', $token)->middleware('throttle:30,1')->name('contracts.partner.start');
        Route::post('contracts/{token}/documents', [self::class, 'upload'])->where('token', $token)->middleware('throttle:30,1')->name('contracts.partner.upload');
    }

    public function show(Request $request, string $token): Response
    {
        $contract = $this->contract($token);
        $verified = $this->verified($request, $contract);
        $listing = $contract->listing;
        abort_if($listing === null, 404);

        return Inertia::render('contracts/partner', [
            'token' => $token,
            'verified' => $verified,
            'partner' => $contract->partner_name,
            'email' => self::mask((string) $contract->partner_email),
            'job' => [
                'status' => $contract->status,
                'label' => $contract->label(),
                'state' => $contract->state,
                'due_at' => $contract->due_at?->toIso8601String(),
                'bundle' => $this->contracts->bundle($listing)['label'] ?? 'Contract of sale',
            ],
            'property' => $verified ? [
                'address' => trim($listing->street_number.' '.$listing->street_name.', '.$listing->suburb_name.' '.$listing->state.' '.$listing->postcode),
                'type' => $listing->property_type,
                'land' => $listing->land_area !== null ? number_format((float) $listing->land_area).' '.($listing->land_area_unit ?? 'm²') : null,
                'sale_method' => $listing->sale_method?->label(),
                'owners' => $contract->owners ?? [],
                'title_reference' => $contract->title_reference,
                'notes' => $contract->notes,
                'seller' => $listing->seller !== null ? ['name' => $listing->seller->name, 'email' => $listing->seller->email, 'phone' => $listing->seller->phone] : null,
            ] : null,
            'items' => $verified ? $this->contracts->items($contract) : [],
        ]);
    }

    public function code(string $token, EmailCode $codes): RedirectResponse
    {
        $contract = $this->contract($token);
        abort_if($contract->partner_email === null, 404);
        $codes->send($contract->partner_email, 'contract-'.$contract->id);

        return back()->with('status', 'We have emailed a code to '.self::mask($contract->partner_email).'.');
    }

    public function verify(Request $request, string $token, EmailCode $codes): RedirectResponse
    {
        $contract = $this->contract($token);
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        if ($contract->partner_email === null || ! $codes->check($contract->partner_email, 'contract-'.$contract->id, (string) $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new one.']);
        }
        $request->session()->put($this->key($contract), true);
        app(AuditLogger::class)->log('contract.partner_opened', $contract->listing, [], ['contract_order' => $contract->id]);

        return back();
    }

    public function start(Request $request, string $token): RedirectResponse
    {
        $contract = $this->verifiedContract($request, $token);
        $this->contracts->start($contract);

        return back()->with('status', 'Marked as started. The seller can see it.');
    }

    public function upload(Request $request, string $token): RedirectResponse
    {
        $contract = $this->verifiedContract($request, $token);
        $data = $request->validate([
            'item' => ['required', 'integer'],
            'file' => ['required', 'file', 'max:'.(int) config('compliance.vault.max_kb'), 'mimes:'.implode(',', (array) config('compliance.vault.mimes'))],
            'issued_on' => ['nullable', 'date', 'before_or_equal:today'],
        ], ['file.mimes' => 'Upload a PDF, Word document, JPEG or PNG.']);
        $file = $request->file('file');
        abort_unless($file !== null && ! is_array($file), 422);
        $this->contracts->upload($contract, (int) $data['item'], $file, $data['issued_on'] ?? null);
        $fresh = $contract->fresh();

        return back()->with('status', $fresh?->status === 'ready' ? 'Everything is in. The seller has been told, thank you.' : 'Uploaded to the seller\'s vault.');
    }

    private function contract(string $token): ContractOrder
    {
        $contract = $this->contracts->byToken($token);
        abort_if($contract === null, 404);

        return $contract;
    }

    private function verifiedContract(Request $request, string $token): ContractOrder
    {
        $contract = $this->contract($token);
        abort_unless($this->verified($request, $contract), 403);

        return $contract;
    }

    private function verified(Request $request, ContractOrder $contract): bool
    {
        return $request->session()->get($this->key($contract)) === true;
    }

    private function key(ContractOrder $contract): string
    {
        return 'contract-partner.'.$contract->id.'.'.substr((string) $contract->token_hash, 0, 12);
    }

    private static function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return Str::substr($name, 0, 2).str_repeat('•', max(1, Str::length($name) - 2)).'@'.$domain;
    }
}
