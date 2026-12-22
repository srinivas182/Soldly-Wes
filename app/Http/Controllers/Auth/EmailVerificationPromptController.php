<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\EmailCodes\EmailCode;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailVerificationPromptController extends Controller
{
    /**
     * Show the email verification prompt page.
     */
    public function __invoke(Request $request): Response|RedirectResponse
    {
        return $this->authUser($request)->hasVerifiedEmail()
                    ? redirect()->intended(route('dashboard', absolute: false))
                    : Inertia::render('auth/verify-email', [
                        'status' => $request->session()->get('status'),
                        'email' => $this->authUser($request)->email,
                        'testCode' => app(EmailCode::class)->testCodeWorks(), // Sprint 53.2
                    ]);
    }
}
