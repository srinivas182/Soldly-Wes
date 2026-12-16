<?php

namespace App\Domain\Analytics\Notifications;

use App\Domain\Analytics\RevenueReport;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sprint 15A.3: last month against the month before, to super admins on the 1st. */
class MonthlySummary extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, int|string|float|null>  $last
     * @param  array<string, int|string|float|null>  $before
     */
    public function __construct(public readonly array $last, public readonly array $before) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $month = \DateTimeImmutable::createFromFormat('!Y-m', (string) $this->last['month']);
        $name = $month === false ? (string) $this->last['month'] : $month->format('F Y');
        $mail = (new MailMessage)->subject(Brand::name()." in {$name}: ".self::money($this->last['net_cents']).' net revenue')
            ->line("Here is {$name} against the month before. Money is ".Brand::name().'’s own, without GST.');
        foreach (self::LINES as $key => [$label, $isMoney]) {
            $mail->line("{$label}: ".self::value($this->last[$key] ?? null, $isMoney).' ('.self::change($this->last[$key] ?? null, $this->before[$key] ?? null, $isMoney).')');
        }

        return $mail->action('Open Revenue and growth', url('/admin/revenue'))
            ->line('Turn this email off on the Revenue and growth page.');
    }

    /** @var array<string, array{0: string, 1: bool}> */
    public const LINES = [
        'net_cents' => ['Net revenue', true],
        'subscriptions_cents' => ['Agency plans', true],
        'packages_cents' => ['Seller packages', true],
        'mrr_cents' => ['Monthly recurring revenue at month end', true],
        'new_agencies' => ['New agencies', false],
        'new_agents' => ['New agents', false],
        'new_sellers' => ['New private sellers', false],
        'new_listings' => ['Homes listed', false],
        'sold' => ['Homes sold', false],
        'enquiries' => ['Enquiries', false],
    ];

    private static function money(int|string|float|null $cents): string
    {
        return '$'.number_format(((int) $cents) / 100, 0);
    }

    private static function value(int|string|float|null $v, bool $isMoney): string
    {
        return $v === null ? 'not recorded' : ($isMoney ? self::money($v) : number_format((int) $v));
    }

    private static function change(int|string|float|null $now, int|string|float|null $before, bool $isMoney): string
    {
        if ($now === null || $before === null) {
            return 'no earlier figure';
        }
        $diff = (int) $now - (int) $before;
        if ($diff === 0) {
            return 'same as the month before';
        }
        $amount = $isMoney ? self::money(abs($diff)) : number_format(abs($diff));

        return ($diff > 0 ? 'up ' : 'down ').$amount;
    }

    /** Last month against the month before, built from the report (the figures travel with the queued mail). */
    public static function for(RevenueReport $report): self
    {
        $rows = $report->monthly(3); // [two months ago, last month, this month]

        return new self($rows[1], $rows[0]);
    }
}
