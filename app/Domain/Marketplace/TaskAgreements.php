<?php

namespace App\Domain\Marketplace;

use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Pdf\TextReport;
use App\Support\Brand;

/**
 * The short, task-only agreement between the seller and the agency (Sprint 10 decision 5). Plain
 * words; the property lawyer confirms the wording for each state before launch.
 */
class TaskAgreements
{
    public function pdf(HelpTask $task): string
    {
        $agency = $task->agency;
        $tz = (string) config("sale.timezones.{$task->state}", 'Australia/Sydney');
        $fee = (int) config('marketplace.fee_bps') / 100;
        $task->loadMissing(['seller', 'agent.user']);
        $guide = config("marketplace.agreements.{$task->state}");

        $report = (new TextReport('Get Help task agreement'))
            ->title('Get Help task agreement')
            ->line('A task-only agreement through '.Brand::name().'. It is not an exclusive agency agreement to sell the property.')
            ->heading('Who')
            ->field('Seller', $task->seller->name)
            ->field('Agency', ($agency->legal_name ?? $agency?->name).($agency?->abn ? ' (ABN '.$agency->abn.')' : ''))
            ->field('Agency licence', trim(($agency->licence_state ?? '').' '.($agency->licence_number ?? '')))
            ->field('Agent doing the job', $task->agent?->user !== null ? trim($task->agent->user->name.' ('.$task->agent->licence_state.' '.$task->agent->licence_number.')') : 'A licensed agent of the agency')
            ->heading('The job')
            ->field('Property', $task->address)
            ->field('Task', $task->label())
            ->field('What is included', (string) config("marketplace.tasks.{$task->task_type}.includes"))
            ->field('When', $task->scheduled_for?->copy()->setTimezone($tz)->format('l j F Y, g:ia') ?? ($task->due_by !== null ? 'By '.$task->due_by->format('l j F Y') : 'As agreed'))
            ->heading('Price and payment')
            ->field('Price (including GST)', $task->assisted ? 'Included in the seller\'s '.Brand::name().' Assisted package' : AgencyService::money($task->price_cents))
            ->line($task->assisted
                ? Brand::name().' pays the agency for this job. The seller pays nothing more.'
                : 'The seller pays only when they confirm the job is done (or 48 hours after the agency marks it done, if the seller says nothing). The agency is paid through its own Stripe account and gives the seller a tax invoice.')
            ->line(''.Brand::name()."'s fee: the agency pays ".Brand::name()." {$fee}% of the price. It is part of the price above, not added to it. ".Brand::name().' does not take payment for referrals on this job.')
            ->heading('Cancelling')
            ->line('The seller can cancel free until '.(int) config('marketplace.free_cancel_hours').' hours before the job. Later than that, '.((int) config('marketplace.late_cancel_bps') / 100).'% of the price is charged. If the agency cancels, the seller pays nothing.')
            ->heading('Access and privacy')
            ->line('For the length of the job the agency can see what it needs on '.Brand::name().' ('.$this->access($task->task_type).'). Everything it does there is recorded. Access ends when the job ends. The agency uses the seller\'s details only for this job.')
            ->heading('The agency\'s duties')
            ->line('The agency acts for the seller in this task, follows the law and the rules of conduct for agents in '.$task->state.', and does not ask the seller to sign any other agreement to do this job.');
        if (is_array($guide)) {
            $report->line("The seller was given the guide \"{$guide['guide']}\" before this agreement was sent ({$guide['guide_url']}).");
        }
        $report->heading('Signing')
            ->line(($agency->name ?? 'The agency').' accepted this job on '.Brand::name().' on '.$task->accepted_at?->copy()->setTimezone($tz)->format('j F Y, g:ia').'.')
            ->line($task->listing_id !== null ? 'The seller signs below, electronically.' : 'The seller agreed to these terms when booking, on '.$task->agreement_accepted_at?->copy()->setTimezone($tz)->format('j F Y, g:ia').'.');

        return $report->output();
    }

    private function access(string $taskType): string
    {
        $scopes = (array) config("marketplace.tasks.{$taskType}.access");

        return $scopes === [] ? 'the property details only' : implode(', ', array_map(fn ($s) => match ($s) {
            'inspections' => 'inspection times, check-in and attendees',
            'offers' => 'the offers room',
            'legal' => 'the legal page and the steps to settlement',
            default => $s,
        }, $scopes));
    }
}
