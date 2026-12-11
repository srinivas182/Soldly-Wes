<?php

namespace App\Http\Controllers;

use App\Domain\Marketing\Enums\EnquiryStatus;
use App\Domain\Marketing\Enums\EnquiryType;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The "Feedback" button beta testers see on every signed-in page (Sprint 22.4). Feedback lands in
 * Admin > Enquiries (Beta feedback) and is emailed to the team.
 */
class FeedbackController extends Controller
{
    private const KINDS = ['problem' => 'Something is not working', 'idea' => 'An idea', 'question' => 'A question'];

    public function store(Request $request): RedirectResponse
    {
        abort_unless(config('soldly.beta.feedback'), 404);
        $data = $request->validate([
            'kind' => ['required', 'in:'.implode(',', array_keys(self::KINDS))],
            'message' => ['required', 'string', 'min:5', 'max:3000'],
            'page' => ['nullable', 'string', 'max:500'],
        ], ['message.required' => 'Tell us what happened or what you would like.', 'message.min' => 'Tell us a little more.']);

        /** @var User $user */
        $user = $request->user();
        $kind = self::KINDS[(string) $data['kind']];
        $page = (string) ($data['page'] ?? '');
        $page = str_starts_with($page, '/') ? $page : ''; // only a path on this site
        $message = (string) $data['message'];
        $enquiry = PartnerEnquiry::query()->create([
            'type' => EnquiryType::Feedback,
            'status' => EnquiryStatus::New,
            'name' => $user->name,
            'email' => $user->email,
            'message' => $kind.($page !== '' ? " on {$page}" : '').":\n\n".$message,
            'ip_address' => $request->ip(),
        ]);

        $to = config('soldly.contact.enquiries_email');
        if (is_string($to) && $to !== '') {
            try {
                Mail::raw("{$user->name} ({$user->email}) sent beta feedback.\n\n{$enquiry->message}\n\nSee it in Admin > Enquiries > Beta feedback.",
                    fn ($m) => $m->to($to)->subject('['.config('app.name').' beta] '.$kind));
            } catch (Throwable) {
                // Saved either way.
            }
        }

        return back()->with('status', 'feedback-sent');
    }
}
