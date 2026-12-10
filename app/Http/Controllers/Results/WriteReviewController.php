<?php

namespace App\Http\Controllers\Results;

use App\Domain\Sale\Results\SaleReviews;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The seller's or buyer's review of a settled sale, by the private link in their email (Sprint 17.2). */
class WriteReviewController extends Controller
{
    public function __construct(private readonly SaleReviews $reviews) {}

    public function show(string $token): Response
    {
        $review = $this->reviews->byToken($token);
        abort_if($review === null || $review->status === 'removed', 404);

        return Inertia::render('reviews/write', [
            'token' => $token,
            'subject' => SaleReviews::subject($review),
            'address' => $review->listing?->displayAddress(),
            'role' => $review->role,
            'name' => $review->name,
            'done' => $review->status !== 'requested',
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $review = $this->reviews->byToken($token);
        abort_if($review === null, 404);
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'text' => ['nullable', 'string', 'max:3000'],
            'name' => ['nullable', 'string', 'max:120'],
        ], ['rating.required' => 'Choose from 1 to 5 stars.']);
        $this->reviews->submit($review, (int) $data['rating'], $data['text'] ?? null, $data['name'] ?? null);

        return back()->with('status', 'Thank you. Your review is live.');
    }
}
