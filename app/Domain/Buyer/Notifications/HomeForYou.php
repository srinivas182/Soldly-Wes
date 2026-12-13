<?php

namespace App\Domain\Buyer\Notifications;

use App\Domain\Buyer\Models\BuyerInvitation;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A seller or agency sent their home to a matched buyer who asked to hear from sellers. SoldSolo
 * sends it: the sender does not know who the buyer is.
 */
class HomeForYou extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly BuyerInvitation $invitation) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        /** @var Listing $listing */
        $listing = $this->invitation->listing;
        $listings = app(PublicListings::class);
        $preview = $this->invitation->kind === 'preview';
        $where = $listing->suburb_name;
        $why = $this->invitation->reasons ? 'Why it matches: '.implode(', ', $this->invitation->reasons).'.' : null;
        $base = rtrim((string) config('app.url'), '/');

        $mail = (new MailMessage)
            ->subject($preview ? "Coming soon in {$where}: a home that matches your search" : "A seller in {$where} thinks their home suits you")
            ->line($preview
                ? "Before it goes on the market, the owner of this {$listings->typeLabel($listing)} in {$where} is showing it to a few buyers whose search matches."
                : "The owner of this {$listings->typeLabel($listing)} in {$where} asked us to send it to buyers whose search matches. We haven't told them who you are.");
        if ($why !== null) {
            $mail->line($why);
        }

        return $mail
            ->action($preview ? 'See the preview' : 'See the home', $this->invitation->url())
            ->line('If you are interested, reply from that page and the seller will get your name and email. If not, you need not do anything.')
            ->line('You get this because you turned on "Let sellers and agents send me matching homes" on '.Brand::name().'.')
            ->line("[Stop homes from sellers]({$this->invitation->url()}/stop) · [Stop all alert emails]({$base}/buyer/ready)");
    }
}
