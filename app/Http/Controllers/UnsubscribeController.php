<?php

namespace App\Http\Controllers;

use App\Domain\Shared\Consent\ConsentRecorder;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One-click unsubscribe from tips and reminders (Spam Act 2003), from a signed link in the
 * email. Account and service emails are not affected.
 */
class UnsubscribeController extends Controller
{
    public function __invoke(User $user, ConsentRecorder $consents): Response
    {
        $consents->withdraw('marketing', $user->id, $user->email);

        return Inertia::render('platform/unsubscribed');
    }
}
