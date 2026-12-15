<?php

namespace App\Domain\Leads\AppraisalQr;

use App\Domain\Agency\Models\Agency;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Marketing\Templates\PdfDocument;
use App\Domain\Marketing\Templates\QrCode;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Appraisal QR codes (Sprint 45.1). Scanning opens the agency's own site, which remembers the QR for the visit; an
 * appraisal requested in that visit goes to the QR's agent (or the agency's routing) and is counted against the QR, so
 * the agency sees which sign, flyer or card brings sellers in.
 */
class AppraisalQrs
{
    public const SESSION = 'appraisal_qr';

    public const WON_STAGES = ['authority_signed', 'listed', 'under_offer', 'sold', 'settled'];

    public function __construct(private readonly QrCode $qr) {}

    /**
     * The agent's (or agency's) codes; the first one is made automatically.
     *
     * @return Collection<int, AppraisalQrCode>
     */
    public function for(Agency $agency, ?User $agent): Collection
    {
        $q = AppraisalQrCode::query()->where('agency_id', $agency->id)->whereNull('archived_at')
            ->when($agent !== null, fn ($q) => $q->where('user_id', $agent?->id), fn ($q) => $q->whereNull('user_id'))->orderBy('id');
        if (! (clone $q)->exists()) {
            $this->make($agency, $agent, $agent !== null ? 'My Appraisal QR' : 'Agency Appraisal QR');
        }

        return $q->get();
    }

    public function make(Agency $agency, ?User $agent, string $label): AppraisalQrCode
    {
        for ($i = 0; $i < 5; $i++) {
            try {
                return AppraisalQrCode::query()->create(['agency_id' => $agency->id, 'user_id' => $agent?->id, 'label' => mb_substr(trim($label), 0, 80), 'code' => $this->code()]);
            } catch (QueryException) {
                // the rare clash: try another code
            }
        }
        throw new \RuntimeException('Could not make a QR code.');
    }

    /** The address the QR opens: the agency's own site. */
    public function url(AppraisalQrCode $qr): string
    {
        $site = Storefront::query()->where('agency_id', $qr->agency_id)->first();

        return ($site !== null ? rtrim($site->url('/'), '/') : rtrim((string) config('app.url'), '/')).'/q/'.$qr->code;
    }

    /** Counts a scan (once a day per visitor) and remembers the QR for this visit. */
    public function scanned(AppraisalQrCode $qr, Request $request): void
    {
        $visitor = hash('sha256', $qr->id.'|'.$request->ip().'|'.$request->userAgent().'|'.now('Australia/Sydney')->toDateString());
        if (Cache::add('appraisal-qr-scan:'.$visitor, 1, now()->addDay())) {
            $qr->increment('scans');
        }
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION, $qr->id);
        }
    }

    /** The QR remembered for this visit, if it belongs to the agency. */
    public function fromVisit(Request $request, int $agencyId): ?AppraisalQrCode
    {
        $id = $request->hasSession() ? $request->session()->get(self::SESSION) : null;

        return is_int($id) ? AppraisalQrCode::query()->whereKey($id)->where('agency_id', $agencyId)->whereNull('archived_at')->first() : null;
    }

    /** @return array{scans: int, requests: int, won: int} */
    public function results(AppraisalQrCode $qr): array
    {
        $deals = PipelineDeal::query()->where('appraisal_qr_id', $qr->id);

        return ['scans' => $qr->scans, 'requests' => (clone $deals)->count(), 'won' => (clone $deals)->whereIn('stage', self::WON_STAGES)->count()];
    }

    public function svg(AppraisalQrCode $qr): string
    {
        $m = $this->qr->matrix($this->url($qr));
        $n = count($m) + 8;
        $rects = '';
        foreach ($m as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $rects .= '<rect x="'.($x + 4).'" y="'.($y + 4).'" width="1" height="1"/>';
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$n.' '.$n.'" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/><g fill="#000">'.$rects.'</g></svg>';
    }

    public function png(AppraisalQrCode $qr, int $scale = 16): string
    {
        $m = $this->qr->matrix($this->url($qr));
        $n = (count($m) + 8) * $scale;
        $img = imagecreatetruecolor(max(1, $n), max(1, $n));
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 255, 255, 255));
        $black = (int) imagecolorallocate($img, 0, 0, 0);
        foreach ($m as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    imagefilledrectangle($img, ($x + 4) * $scale, ($y + 4) * $scale, ($x + 5) * $scale - 1, ($y + 5) * $scale - 1, $black);
                }
            }
        }
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    /** An A6 card ready to print: the QR, "Free appraisal" and who it is from. */
    public function pdf(AppraisalQrCode $qr): string
    {
        $who = $qr->user !== null ? $qr->user->name : $qr->agency->name;
        $pdf = (new PdfDocument('Appraisal QR'))->addPage(105, 148);
        $pdf->text(52.5, 18, 'Thinking of selling?', 13, true, '#111111', 'center')
            ->text(52.5, 27, 'Scan for a free price estimate', 10, false, '#333333', 'center')
            ->text(52.5, 33, 'and appraisal', 10, false, '#333333', 'center')
            ->qr($this->qr->matrix($this->url($qr)), 22.5, 42, 60)
            ->text(52.5, 114, $who, 11, true, '#111111', 'center', 90)
            ->text(52.5, 121, $qr->agency->name, 9, false, '#333333', 'center', 90);

        return $pdf->output();
    }

    private function code(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';

        return implode('', array_map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)], range(1, 8)));
    }
}
