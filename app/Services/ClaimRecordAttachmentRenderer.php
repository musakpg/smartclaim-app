<?php

namespace App\Services;

use App\Models\Claim;
use Carbon\Carbon;
use RuntimeException;

/**
 * Produces clearly labeled summaries when the original attachment is unavailable.
 * These images are not merchant receipts or bank confirmations.
 */
class ClaimRecordAttachmentRenderer
{
    private string $regularFont;
    private string $boldFont;

    public function __construct()
    {
        $this->regularFont = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
        $this->boldFont = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
    }

    public function renderReceiptReconstruction(Claim $claim): string
    {
        $this->assertRendererAvailable();
        $items = $claim->items ?? collect();
        $height = max(1500, 950 + (count($items) * 105));
        $image = imagecreatetruecolor(1200, $height);
        $c = $this->colors($image);
        imagefill($image, 0, 0, $c['paper']);
        imagefilledrectangle($image, 35, 35, 1165, $height - 35, $c['white']);
        imagerectangle($image, 35, 35, 1165, $height - 35, $c['line']);

        $y = 95;
        $this->text($image, 25, 70, $y, $c['warning'], 'SYSTEM-GENERATED CLAIM RECORD RECONSTRUCTION');
        $y += 55;
        $this->text($image, 20, 70, $y, $c['muted'], 'NOT AN ORIGINAL MERCHANT RECEIPT. Details below are transcribed from this claim record.');
        $y += 75;
        $this->text($image, 32, 70, $y, $c['ink'], $this->value($claim->merchant_name, 'Merchant not recorded'));
        $y += 48;
        $this->text($image, 20, 70, $y, $c['ink'], 'Address: ' . $this->value($claim->location_address, 'Not recorded'));
        $y += 45;
        $this->text($image, 20, 70, $y, $c['ink'], 'Claim: CLM-' . $claim->claim_id);
        $this->text($image, 20, 600, $y, $c['ink'], 'Invoice: ' . $this->value($claim->receipt_invoice_no, 'Not recorded'));
        $y += 45;
        $date = $claim->transaction_date ? Carbon::parse($claim->transaction_date)->format('d M Y') : 'Not recorded';
        $this->text($image, 20, 70, $y, $c['ink'], 'Transaction date: ' . $date);
        $this->text($image, 20, 600, $y, $c['ink'], 'Payment method: ' . $this->value($claim->payment_method, 'Not recorded'));
        $y += 50;
        imageline($image, 70, $y, 1130, $y, $c['line']);
        $y += 55;
        $this->text($image, 22, 70, $y, $c['ink'], 'ITEMS RECORDED IN CLAIM');
        $y += 48;

        if ($items->isEmpty()) {
            $this->text($image, 19, 70, $y, $c['muted'], 'No separate item breakdown was recorded.');
            $y += 40;
        } else {
            foreach ($items as $item) {
                $qty = max(1, (int) ($item->quantity ?? 1));
                $name = $this->value($item->item_name ?? null, 'Item not recorded');
                $line = $name . '  x' . $qty;
                $this->text($image, 19, 70, $y, $c['ink'], $line);
                $this->text($image, 19, 900, $y, $c['ink'], 'RM ' . number_format((float) ($item->subtotal ?? 0), 2));
                $y += 38;
                if ($y > $height - 180) {
                    break;
                }
            }
        }

        $y = min($height - 155, max($y + 35, 1050));
        imageline($image, 70, $y, 1130, $y, $c['line']);
        $y += 60;
        $this->text($image, 24, 70, $y, $c['ink'], 'CLAIM TOTAL');
        $this->text($image, 30, 880, $y, $c['ink'], 'RM ' . number_format((float) $claim->amount, 2));
        $contents = $this->encode($image);
        imagedestroy($image);
        return $contents;
    }

    public function renderPaymentAdvice(Claim $claim): string
    {
        $this->assertRendererAvailable();
        $image = imagecreatetruecolor(1600, 1050);
        $c = $this->colors($image);
        imagefill($image, 0, 0, $c['pale']);
        imagefilledrectangle($image, 55, 55, 1545, 995, $c['white']);
        imagerectangle($image, 55, 55, 1545, 995, $c['line']);
        imagefilledrectangle($image, 55, 55, 1545, 250, $c['navy']);
        $this->text($image, 34, 105, 125, $c['white'], 'SYSTEM-GENERATED DISBURSEMENT ADVICE');
        $this->text($image, 22, 105, 185, $c['white'], 'NOT A BANK-ISSUED SLIP OR TRANSFER CONFIRMATION');
        $this->text($image, 25, 105, 345, $c['muted'], 'CLAIM');
        $this->text($image, 34, 105, 405, $c['ink'], 'CLM-' . $claim->claim_id);
        $this->text($image, 25, 820, 345, $c['muted'], 'RECORDED AMOUNT');
        $this->text($image, 38, 820, 405, $c['green'], 'RM ' . number_format((float) $claim->amount, 2));
        $this->text($image, 25, 105, 525, $c['muted'], 'PAYMENT REFERENCE IN CLAIM RECORD');
        $this->text($image, 30, 105, 590, $c['ink'], $this->value($claim->payment_reference, 'Not recorded'));
        $paidAt = $claim->paid_at ? Carbon::parse($claim->paid_at)->format('d M Y, H:i:s T') : 'Not recorded';
        $this->text($image, 25, 105, 710, $c['muted'], 'RECORDED PAYMENT TIME');
        $this->text($image, 28, 105, 775, $c['ink'], $paidAt);
        $this->text($image, 19, 105, 910, $c['warning'], 'Generated from application claim data. It does not independently verify a bank transfer.');
        $contents = $this->encode($image);
        imagedestroy($image);
        return $contents;
    }

    private function assertRendererAvailable(): void
    {
        if (!extension_loaded('gd') || !function_exists('imagettftext')) {
            throw new RuntimeException('GD with FreeType support is required to render claim reconstruction images.');
        }
        if (!is_file($this->regularFont) || !is_file($this->boldFont)) {
            throw new RuntimeException('Bundled DejaVu fonts required for claim reconstruction are unavailable.');
        }
    }

    private function colors($image): array
    {
        return [
            'paper' => imagecolorallocate($image, 250, 248, 240),
            'white' => imagecolorallocate($image, 255, 255, 255),
            'pale' => imagecolorallocate($image, 241, 245, 249),
            'navy' => imagecolorallocate($image, 15, 35, 67),
            'ink' => imagecolorallocate($image, 30, 41, 59),
            'muted' => imagecolorallocate($image, 100, 116, 139),
            'line' => imagecolorallocate($image, 203, 213, 225),
            'warning' => imagecolorallocate($image, 185, 28, 28),
            'green' => imagecolorallocate($image, 5, 150, 105),
        ];
    }

    private function text($image, int $size, int $x, int $y, int $color, string $value): void
    {
        $font = $size >= 24 ? $this->boldFont : $this->regularFont;
        $value = trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? '');
        imagettftext($image, $size, 0, $x, $y, $color, $font, mb_substr($value, 0, 150));
    }

    private function value($value, string $fallback): string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : $fallback;
    }

    private function encode($image): string
    {
        ob_start();
        imagepng($image, null, 8);
        $contents = ob_get_clean();
        if (!is_string($contents) || $contents === '') {
            throw new RuntimeException('Unable to encode claim reconstruction image.');
        }
        return $contents;
    }
}
