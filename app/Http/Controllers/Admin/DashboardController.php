<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Enums\EnquiryStatus;
use App\Domain\Marketing\Models\PartnerEnquiry;
use App\Http\Controllers\Controller;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Super admin overview. The full dashboard (mockup 07) is built in later sprints.
 */
class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('admin/dashboard', [
            'stats' => [
                'agencies' => Agency::query()->count(),
                'users' => User::query()->count(),
                'new_enquiries' => PartnerEnquiry::query()->where('status', EnquiryStatus::New)->count(),
            ],
        ]);
    }
}
