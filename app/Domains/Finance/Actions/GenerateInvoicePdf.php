<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class GenerateInvoicePdf
{
    public function handle(Invoice $invoice): Response
    {
        $invoice->loadMissing([
            'client',
            'organization',
            'discountReason',
            'payments',
            'lines.clientService.serviceType',
        ]);

        $logoPath = null;
        if ($invoice->organization?->logo_path) {
            $stored = Storage::disk('public')->path($invoice->organization->logo_path);
            $logoPath = is_file($stored) ? $stored : null;
        }
        if (! $logoPath && $invoice->organization?->slug === 'arkceylon') {
            $fallback = public_path('brand/arkceylon-logo.png');
            $logoPath = is_file($fallback) ? $fallback : null;
        }

        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'organization' => $invoice->organization,
            'client' => $invoice->client,
            'logoPath' => $logoPath,
        ])->setPaper('a4');

        $filename = str_replace(['/', '\\'], '-', $invoice->number).'.pdf';

        return $pdf->download($filename);
    }
}
