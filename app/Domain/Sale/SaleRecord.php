<?php

namespace App\Domain\Sale;

use App\Domain\Esign\Models\Envelope;
use App\Domain\Offer\OfferRegister;
use App\Domain\Pdf\TextReport;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Models\SaleMilestone;
use App\Domain\Sale\Models\SaleParty;
use App\Domain\Vault\DisclosureRecord;
use App\Domain\Vault\Models\DisclosureLink;
use App\Domain\Vault\Vault;
use App\Support\Brand;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * The whole sale in one file, kept seven years (Sprint 8 decision 10): a summary with every step
 * and who did it, the offers register, each buyer's disclosure record and every signed document.
 */
class SaleRecord
{
    public function __construct(private readonly Vault $vault) {}

    public function summary(Sale $sale): string
    {
        $report = new TextReport('Sale record');
        $report->title('Sale record')->line($sale->listing->displayAddress(), 12, true)
            ->line('Made '.TextReport::when(now()).' (Sydney time). Status: '.$sale->statusLabel().'.', 9)->gap();
        $report->heading('Agreed terms');
        foreach (app(SaleAdvice::class)->fields($sale) as $label => $value) {
            $report->field($label, $value);
        }
        $report->heading('Steps to settlement');
        $rows = SaleMilestone::query()->where('sale_id', $sale->id)->get()->keyBy('key');
        foreach (Sales::steps($sale) as $key => $label) {
            $m = $rows->get($key);
            $report->line($label.': '.($m?->done_at !== null ? 'done '.TextReport::when($m->done_at).($m->done_by !== null ? ' by '.$m->done_by : '') : ($m?->due_at !== null ? 'due '.TextReport::when($m->due_at) : 'no date')).($m?->note ? ' ('.$m->note.')' : ''), 9.5);
        }
        $report->heading('Conveyancers');
        foreach (SaleParty::query()->where('listing_id', $sale->listing_id)->orderBy('id')->get() as $p) {
            $report->line(ucfirst($p->side).': '.$p->label().' <'.$p->email.'>'.($p->revoked_at !== null ? ' (removed '.TextReport::when($p->revoked_at).')' : ''), 9.5);
        }
        $report->heading('Documents signed on '.Brand::name());
        foreach (Envelope::query()->where('listing_id', $sale->listing_id)->orderBy('id')->get() as $e) {
            $report->line($e->title.': '.(Envelope::STATUSES[$e->status] ?? $e->status).($e->completed_at !== null ? ' '.TextReport::when($e->completed_at) : '').($e->sealed_sha256 !== null ? ', SHA-256 '.$e->sealed_sha256 : ''), 9.5);
        }

        return $report->output();
    }

    /** A zip of the whole record. Returns the path of a temporary file; the caller removes it. */
    public function zip(Sale $sale): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'sale-record');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not make the sale record.');
        }
        $zip->addFromString('sale-record.pdf', $this->summary($sale));
        $zip->addFromString('offers-register.pdf', app(OfferRegister::class)->pdf($sale->listing));
        foreach (DisclosureLink::query()->where('listing_id', $sale->listing_id)->orderBy('id')->get() as $link) {
            $zip->addFromString('disclosure-records/'.Str::slug($link->name).'-'.$link->id.'.pdf', app(DisclosureRecord::class)->pdf($link));
        }
        foreach (Envelope::query()->with('signedVersion.document')->where('listing_id', $sale->listing_id)->whereNotNull('signed_version_id')->orderBy('id')->get() as $e) {
            if ($e->signedVersion !== null && $e->signedVersion->file_deleted_at === null) {
                $zip->addFromString('signed/'.Vault::fileName($e->signedVersion), $this->vault->read($e->signedVersion));
            }
        }
        $zip->close();

        return $path;
    }
}
