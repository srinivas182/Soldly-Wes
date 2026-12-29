<?php

namespace App\Http\Controllers\Seller;

use App\Domain\Leads\SellerAgent;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Sprint 70.2: the seller's one free switch of agent. */
class YourAgentController extends Controller
{
    public function switch(Request $request, SellerAgent $agents): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return back()->with('status', $agents->switch($this->authUser($request), $data['reason'] ?? null)
            ? 'We’re finding you another agent. We’ll email you as soon as one accepts.'
            : 'You’ve already switched agent once. Reply to any of our emails and we’ll help.');
    }
}
