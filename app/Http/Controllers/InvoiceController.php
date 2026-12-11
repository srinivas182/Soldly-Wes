<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Invoices\InvoicePdf;
use App\Domain\Billing\Models\Invoice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Downloads an invoice or adjustment note as a PDF: for the buyer, the issuing agency's
 * principal and admins, and SoldSolo staff.
 */
class InvoiceController extends Controller
{
    public function __invoke(Request $request, Invoice $invoice, InvoicePdf $pdf): Response
    {
        $user = $this->authUser($request);
        abort_unless($this->canSee($user, $invoice), 404);

        return response($pdf->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$invoice->fileName().'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function canSee(User $user, Invoice $invoice): bool
    {
        if ($user->isPlatformStaff() || ($invoice->user_id !== null && $invoice->user_id === $user->id)) {
            return true;
        }

        // The issuing agency, or the agency that bought (a SoldSolo subscription invoice).
        $agencyId = $invoice->agency_id ?? $invoice->order?->agency_id;
        if ($agencyId === null) {
            return false;
        }

        return $user->roleIn($agencyId)?->canManageBilling() === true;
    }
}
