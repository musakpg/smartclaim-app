<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Claim;
use App\Services\MileageRouteProofRenderer;
use App\Services\PrivateAttachmentStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class BackfillClaimAttachments extends Command
{
    protected $signature = 'attachments:backfill {--dry-run : Report available inputs without writing attachments or claim paths}';
    protected $description = 'Persist receipt and mileage proof attachments in TiDB, retaining private disk fallback.';

    public function handle(PrivateAttachmentStorage $storage, MileageRouteProofRenderer $renderer): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $sourceNumbers = array_values(array_filter(range(1, 24), fn ($number) => $number !== 19));
        $receiptClaims = Claim::where('claim_type', 'Receipt')
            ->where(function ($query) {
                $query->where('is_demo', false)->orWhereNull('is_demo');
            })
            ->orderBy('claim_id')
            ->get();
        $missingSources = [];
        $receiptCount = 0;

        foreach ($receiptClaims as $index => $claim) {
            if (!isset($sourceNumbers[$index])) {
                $this->warn("No permitted receipt source number for claim {$claim->claim_id}; skipped.");
                continue;
            }

            $sourceNumber = $sourceNumbers[$index];
            $sourcePath = $this->findReceiptSource($sourceNumber);
            if (!$sourcePath) {
                $missingSources[] = $sourceNumber;
                continue;
            }

            try {
                $contents = $this->compressedJpeg($sourcePath);
                $targetPath = "receipts/backfill/claim-{$claim->claim_id}.jpg";
                if (!$dryRun) {
                    DB::transaction(function () use ($storage, $claim, $targetPath, $contents, $sourceNumber) {
                        $storage->storeBytes($targetPath, $contents, 'image/jpeg', "resit{$sourceNumber}.jpeg");
                        $claim->receipt_image_path = $targetPath;
                        $claim->save();
                    });
                }
                $receiptCount++;
            } catch (Throwable $exception) {
                $this->error("Receipt claim {$claim->claim_id} could not be backfilled: {$exception->getMessage()}");
            }
        }

        $mileageClaims = Claim::where('claim_type', 'Mileage')->orderBy('claim_id')->get();
        $mileageCount = 0;
        foreach ($mileageClaims as $claim) {
            try {
                $contents = $renderer->render($claim);
                $targetPath = "receipts/route-proof/claim-{$claim->claim_id}.png";
                if (!$dryRun) {
                    DB::transaction(function () use ($storage, $claim, $targetPath, $contents) {
                        $storage->storeBytes($targetPath, $contents, 'image/png', "CLM-{$claim->claim_id}-route-proof.png");
                        $claim->receipt_image_path = $targetPath;
                        $claim->save();
                    });
                }
                $mileageCount++;
            } catch (Throwable $exception) {
                $this->error("Mileage claim {$claim->claim_id} could not be backfilled: {$exception->getMessage()}");
            }
        }

        $paymentCount = $this->backfillRecordedPaymentProofs($storage, $dryRun);
        $this->newLine();
        $this->info(($dryRun ? 'Dry run' : 'Backfill') . " summary: {$receiptCount} receipt source(s) available, {$mileageCount} mileage proof(s) " . ($dryRun ? 'renderable' : 'persisted') . ", {$paymentCount} recorded payment proof(s) " . ($dryRun ? 'available' : 'persisted') . '.');
        if ($missingSources) {
            $this->warn('Receipt source files not found for resit numbers: ' . implode(', ', $missingSources) . '. These claims were left unchanged.');
        }
        if ($receiptClaims->count() > count($sourceNumbers)) {
            $this->warn('There are more non-demo receipt claims than permitted receipt source files; excess claims were left unchanged.');
        }
        $disbursedCount = Claim::where('status', 'Reimbursed')->count();
        if ($paymentCount < $disbursedCount) {
            $this->warn(($disbursedCount - $paymentCount) . ' disbursed claim(s) have no recorded payment-proof source; no substitute slips were created.');
        }

        return $missingSources || $receiptCount < $receiptClaims->count() || $mileageCount < $mileageClaims->count()
            ? self::FAILURE
            : self::SUCCESS;
    }

    private function findReceiptSource(int $number): ?string
    {
        if ($number < 1 || $number > 24 || $number === 19) {
            return null;
        }

        $candidates = [
            base_path("test_receipt/resit{$number}.jpeg"),
            base_path("test_receipt/resit{$number}.jpg"),
            base_path("test_receipt/resit{$number}.png"),
            base_path("test_receipt/demo/resit{$number}.jpeg"),
            base_path("test_receipt/demo/resit{$number}.jpg"),
            base_path("test_receipt/demo/resit{$number}.png"),
            base_path("storage/app/public/receipts/resit_{$number}.jpeg"),
            base_path("storage/app/public/receipts/resit_{$number}.jpg"),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function compressedJpeg(string $sourcePath): string
    {
        $source = imagecreatefromstring(file_get_contents($sourcePath));
        if (!$source) {
            throw new \RuntimeException('The receipt source is not a readable image.');
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min(1, 1800 / max($sourceWidth, $sourceHeight));
        $width = max(1, (int) round($sourceWidth * $scale));
        $height = max(1, (int) round($sourceHeight * $scale));
        $image = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($image, 255, 255, 255);
        imagefill($image, 0, 0, $white);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);

        ob_start();
        imagejpeg($image, null, 84);
        $contents = ob_get_clean();
        imagedestroy($source);
        imagedestroy($image);

        if ($contents === false || $contents === '') {
            throw new \RuntimeException('Receipt image compression failed.');
        }

        return $contents;
    }

    private function backfillRecordedPaymentProofs(PrivateAttachmentStorage $storage, bool $dryRun): int
    {
        $count = 0;
        $claims = Claim::where('status', 'Reimbursed')->whereNotNull('payment_reference')->get();

        foreach ($claims as $claim) {
            $paths = array_filter([$claim->payment_proof_path]);
            $events = AuditLog::where('claim_id', $claim->claim_id)
                ->whereIn('action', ['PAYMENT_DISBURSED', 'PAYMENT_DISBURSED_BATCH'])
                ->orderByDesc('id')
                ->get();
            foreach ($events as $event) {
                $proofFile = $event->new_values['proof_file'] ?? null;
                if (is_string($proofFile)) {
                    $paths[] = $proofFile;
                }
            }

            foreach (array_unique($paths) as $path) {
                if (!Storage::disk('private')->exists($path)) {
                    continue;
                }
                $contents = Storage::disk('private')->get($path);
                if (!$dryRun) {
                    $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: 'application/octet-stream';
                    $storage->persist($path, $contents, $mimeType, basename($path));
                    if (!$claim->payment_proof_path) {
                        $claim->payment_proof_path = $path;
                        $claim->save();
                    }
                }
                $count++;
                break;
            }
        }

        return $count;
    }
}
