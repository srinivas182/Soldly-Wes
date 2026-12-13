<?php

namespace App\Domain\Vault;

use App\Domain\Pdf\TextReport;
use App\Domain\Vault\Models\DisclosureLink;
use App\Domain\Vault\Models\DocumentShare;
use App\Support\Brand;

/**
 * Proof of disclosure for one buyer: every document version they were given, its fingerprint, and
 * when they opened, downloaded and acknowledged it. Answers "Did the buyer have the Form 2 before
 * they signed?" with evidence.
 */
class DisclosureRecord
{
    public function pdf(DisclosureLink $link): string
    {
        $report = new TextReport('Disclosure record');
        $report->title('Disclosure record')
            ->line($link->listing->displayAddress(), 12, true)
            ->line('Buyer: '.$link->name.' (mobile ending '.substr($link->mobile, -3).($link->email !== null ? ', '.$link->email : '').')')
            ->line('Made '.TextReport::when(now()).' (Sydney time) from the '.Brand::name().' sharing log.', 9)
            ->line('The buyer opens their link only after entering a code sent to the mobile above.', 9)
            ->field('Link first opened', TextReport::when($link->first_opened_at))
            ->field('Link revoked', TextReport::when($link->revoked_at));

        $shares = DocumentShare::query()->with(['document', 'version'])->where('disclosure_link_id', $link->id)->orderBy('id')->get();
        if ($shares->isEmpty()) {
            $report->gap()->line('Nothing has been shared with this buyer.');
        }
        foreach ($shares as $s) {
            $report->heading($s->document->title.', version '.$s->version->version.($s->superseded_at !== null ? ' (replaced by a newer version)' : ''))
                ->field('File', $s->version->original_name.' ('.number_format($s->version->size_bytes).' bytes)')
                ->field('SHA-256', $s->version->sha256)
                ->field('Given', TextReport::when($s->given_at))
                ->field('Opened', TextReport::when($s->opened_at) ?: 'not yet')
                ->field('Downloaded', TextReport::when($s->downloaded_at) ?: 'not yet')
                ->field('Acknowledged', $s->acknowledged_at !== null ? TextReport::when($s->acknowledged_at).' from '.($s->ack_ip ?? 'unknown address') : 'not yet')
                ->field('Replaced', TextReport::when($s->superseded_at));
        }
        $report->gap()->line('Buyers receive stamped copies: the original file is unchanged underneath, so its SHA-256 matches the first bytes of every copy.', 8);

        return $report->output();
    }
}
