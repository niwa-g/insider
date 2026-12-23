<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Catalog\Models\ClientServiceHistory;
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
            'lines.clientService.histories',
        ]);

        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'organization' => $invoice->organization,
            'client' => $invoice->client,
            'logoPath' => $this->logoDataUri($invoice),
            'appliedPeriods' => ClientServiceHistory::query()
                ->where('invoice_id', $invoice->id)
                ->get()
                ->keyBy('client_service_id'),
        ])->setPaper('a4');

        $filename = str_replace(['/', '\\'], '-', $invoice->number).'.pdf';

        return $pdf->download($filename);
    }

    private function logoDataUri(Invoice $invoice): ?string
    {
        $disk = Storage::disk('public');
        $path = $invoice->organization?->logo_path;

        if ($path && $disk->exists($path)) {
            return $this->encodeLogo($disk->get($path), $disk->mimeType($path) ?: null);
        }

        if ($invoice->organization?->slug === 'arkceylon') {
            $fallback = public_path('brand/arkceylon-logo.png');
            if (is_file($fallback)) {
                return $this->encodeLogo((string) file_get_contents($fallback), 'image/png');
            }
        }

        return null;
    }

    private function encodeLogo(string $binary, ?string $mime): string
    {
        $mime = $mime ?: 'image/png';

        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true) && function_exists('imagecreatefromstring')) {
            $image = @imagecreatefromstring($binary);
            if ($image !== false) {
                ob_start();
                imagepng($image);
                $binary = (string) ob_get_clean();
                imagedestroy($image);
                $mime = 'image/png';
            }
        }

        return 'data:'.$mime.';base64,'.base64_encode($binary);
    }
}
