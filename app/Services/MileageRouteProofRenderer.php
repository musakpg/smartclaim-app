<?php

namespace App\Services;

use App\Models\Claim;
use Carbon\Carbon;
use RuntimeException;

class MileageRouteProofRenderer
{
    public function render(Claim $claim): string
    {
        if (!extension_loaded('gd') || !function_exists('imagettftext')) {
            throw new RuntimeException('GD with FreeType support is required to render mileage route proofs.');
        }

        $regularFont = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
        $boldFont = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        if (!is_file($regularFont) || !is_file($boldFont)) {
            throw new RuntimeException('The bundled DejaVu fonts needed for route proof rendering are unavailable.');
        }

        $image = imagecreatetruecolor(1600, 1080);
        $colors = [
            'navy' => imagecolorallocate($image, 15, 35, 67),
            'blue' => imagecolorallocate($image, 37, 99, 235),
            'ink' => imagecolorallocate($image, 30, 41, 59),
            'muted' => imagecolorallocate($image, 100, 116, 139),
            'line' => imagecolorallocate($image, 203, 213, 225),
            'pale' => imagecolorallocate($image, 241, 245, 249),
            'white' => imagecolorallocate($image, 255, 255, 255),
            'green' => imagecolorallocate($image, 5, 150, 105),
        ];

        imagefill($image, 0, 0, $colors['pale']);
        imagefilledrectangle($image, 0, 0, 1599, 190, $colors['navy']);
        imagefilledrectangle($image, 1350, 28, 1530, 100, $colors['blue']);
        $this->text($image, $boldFont, 30, 72, 68, $colors['white'], 'ROUTE VERIFICATION & DISTANCE MATRIX PROOF');
        $this->text($image, $regularFont, 23, 74, 125, $colors['white'], 'Generated from submitted claim data. This is not GPS evidence.');
        $this->text($image, $boldFont, 22, 1365, 74, $colors['white'], 'CLM-' . $claim->claim_id);

        imagefilledrectangle($image, 70, 230, 1530, 420, $colors['white']);
        imagerectangle($image, 70, 230, 1530, 420, $colors['line']);
        $this->text($image, $boldFont, 23, 110, 282, $colors['muted'], 'VEHICLE PLATE');
        $this->text($image, $boldFont, 40, 110, 350, $colors['ink'], strtoupper($claim->vehicle_plate_number ?: 'NOT RECORDED'));
        $this->text($image, $boldFont, 23, 760, 282, $colors['muted'], 'RECORDED DISTANCE');
        $this->text($image, $boldFont, 44, 760, 350, $colors['blue'], number_format((float) $claim->mileage_km, 2) . ' KM');
        $this->text($image, $boldFont, 23, 1180, 282, $colors['muted'], 'CLAIMED ALLOWANCE');
        $this->text($image, $boldFont, 38, 1180, 350, $colors['green'], 'RM ' . number_format((float) $claim->amount, 2));

        imagefilledrectangle($image, 70, 450, 1530, 870, $colors['white']);
        imagerectangle($image, 70, 450, 1530, 870, $colors['line']);
        $this->text($image, $boldFont, 24, 110, 500, $colors['navy'], 'ORIGIN');
        $this->wrappedText($image, $regularFont, 27, 110, 550, 1380, $colors['ink'], $claim->start_location ?: 'Not recorded');
        imagefilledellipse($image, 135, 640, 28, 28, $colors['blue']);
        imagefilledellipse($image, 1465, 640, 28, 28, $colors['green']);
        imageline($image, 163, 640, 1436, 640, $colors['line']);
        imageline($image, 163, 632, 1436, 632, $colors['blue']);
        $this->text($image, $boldFont, 22, 110, 705, $colors['muted'], 'RECORDED ROUTE DISTANCE');
        $this->text($image, $boldFont, 30, 110, 750, $colors['ink'], number_format((float) $claim->mileage_km, 2) . ' km');
        $this->text($image, $boldFont, 24, 110, 800, $colors['navy'], 'DESTINATION');
        $this->wrappedText($image, $regularFont, 27, 110, 845, 1380, $colors['ink'], $claim->destination_location ?: 'Not recorded');

        imagefilledrectangle($image, 70, 910, 1530, 1030, $colors['white']);
        imagerectangle($image, 70, 910, 1530, 1030, $colors['line']);
        $recordedAt = $claim->created_at
            ? Carbon::parse($claim->created_at)->format('d M Y, H:i:s T')
            : 'Timestamp not recorded';
        $travelDate = $claim->transaction_date
            ? Carbon::parse($claim->transaction_date)->format('d M Y')
            : 'Travel date not recorded';
        $this->text($image, $boldFont, 20, 105, 952, $colors['muted'], 'TRAVEL DATE');
        $this->text($image, $regularFont, 24, 105, 995, $colors['ink'], $travelDate);
        $this->text($image, $boldFont, 20, 650, 952, $colors['muted'], 'CLAIM RECORD TIMESTAMP');
        $this->text($image, $regularFont, 24, 650, 995, $colors['ink'], $recordedAt);

        ob_start();
        imagepng($image, null, 8);
        $contents = ob_get_clean();
        imagedestroy($image);

        if ($contents === false || $contents === '') {
            throw new RuntimeException('Unable to encode mileage route proof as PNG.');
        }

        return $contents;
    }

    private function text($image, string $font, int $size, int $x, int $y, int $color, string $value): void
    {
        imagettftext($image, $size, 0, $x, $y, $color, $font, $this->safeText($value));
    }

    private function wrappedText($image, string $font, int $size, int $x, int $y, int $maxWidth, int $color, string $value): void
    {
        $words = preg_split('/\s+/u', $this->safeText($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $line = '';
        foreach ($words as $word) {
            $candidate = trim($line . ' ' . $word);
            $box = imagettfbbox($size, 0, $font, $candidate);
            if ($line !== '' && ($box[2] - $box[0]) > $maxWidth) {
                $this->text($image, $font, $size, $x, $y, $color, $line);
                $y += $size + 14;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }
        if ($line !== '') {
            $this->text($image, $font, $size, $x, $y, $color, $line);
        }
    }

    private function safeText(string $value): string
    {
        return trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? '');
    }
}
