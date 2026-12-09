<?php

namespace App\Domain\Marketing\Notifications;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Gst;
use App\Domain\Marketing\Models\MarketingTemplate;
use App\Domain\Marketing\Models\TemplatePurchase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The tax invoice for a template bought from the library (Sprint 12.3). */
class TemplateTaxInvoice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly TemplatePurchase $purchase) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->purchase;
        $template = MarketingTemplate::query()->findOrFail($p->marketing_template_id);
        $agency = Agency::query()->findOrFail($p->agency_id);
        $registered = (bool) config('soldly.legal.gst_registered', true);
        $abn = config('soldly.legal.abn');
        $mail = (new MailMessage)->subject(($registered ? 'Tax invoice ' : 'Invoice ').$p->invoice_number.': '.$template->name)
            ->line(($registered ? 'Tax invoice' : 'Invoice').' '.$p->invoice_number.', '.($p->paid_at ?? now())->timezone('Australia/Sydney')->format('j F Y').'.')
            ->line('From: '.config('soldly.legal.entity_name').(is_string($abn) && $abn !== '' ? ', ABN '.$abn : '').'.')
            ->line('To: '.($agency->legal_name ?? $agency->name).($agency->abn !== null ? ', ABN '.$agency->abn : '').'.')
            ->line('Template "'.$template->name.'": '.Gst::dollars($p->price_cents).($registered ? ' including GST of '.Gst::dollars($p->gst_cents) : '').'.')
            ->line('It is now in your templates under Brand and marketing, for every listing.')
            ->action('Open your templates', url('/agency/marketing/templates'));

        return $mail;
    }
}
