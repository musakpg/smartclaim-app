<?php

namespace App\Console\Commands;

use App\Models\Claim;
use App\Models\ClaimAttachment;
use App\Services\ClaimRecordAttachmentRenderer;
use App\Services\MileageRouteProofRenderer;
use App\Services\PrivateAttachmentStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReconstructMissingClaimAttachments extends Command
{
    protected $signature = 'attachments:reconstruct-missing {--execute : Persist missing claim summaries and payment advices to the configured database}';
    protected $description = 'Add clearly labeled claim-record reconstructions when original attachments are unavailable.';

    public function handle(
        PrivateAttachmentStorage $storage,
        MileageRouteProofRenderer $mileageRenderer,
        ClaimRecordAttachmentRenderer $recordRenderer
    ): int {
        $execute = (bool) $this->option('execute');
        $claims = Claim::with('items')->orderBy('claim_id')->get();
        $receiptAdded = 0;
        $paymentAdded = 0;
        $skipped = 0;
        $errors = 0;

        foreach ($claims as $claim) {
            try {
                if ($this->ensureReceiptImage($claim, $storage, $mileageRenderer, $recordRenderer, $execute)) {
                    $receiptAdded++;
                } else {
                    $skipped++;
                }

                if ($claim->status === 'Reimbursed' && $this->ensurePaymentImage($claim, $storage, $recordRenderer, $execute)) {
                    $paymentAdded++;
                }
            } catch (Throwable $exception) {
                $errors++;
                $this->error("CLM-{$claim->claim_id}: {$exception->getMessage()}");
            }
        }

        $this->newLine();
        $this->info(($execute ? 'Persisted' : 'Dry run') . ": {$receiptAdded} missing claim image(s), {$paymentAdded} missing disbursement advice image(s); {$skipped} existing claim image(s) preserved; {$errors} error(s)." );
        if (!$execute) {
            $this->comment('Review this summary, then use --execute to write only missing or invalid image records. Existing valid images are preserved.');
        }

        return $errors ? self::FAILURE : self::SUCCESS;
    }

    private function ensureReceiptImage(
        Claim $claim,
        PrivateAttachmentStorage $storage,
        MileageRouteProofRenderer $mileageRenderer,
        ClaimRecordAttachmentRenderer $recordRenderer,
        bool $execute
    ): bool {
        $path = $claim->receipt_image_path;
        if ($path && ($contents = $this->readableImage($path, $storage)) !== null) {
            if (!ClaimAttachment::where('path', $path)->exists() && $execute) {
                $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: 'image/jpeg';
                $storage->persist($path, $contents, $mime, basename($path));
            }
            return false;
        }

        $path = $claim->claim_type === 'Mileage'
            ? "receipts/route-proof/claim-{$claim->claim_id}.png"
            : "receipts/reconstruction/claim-{$claim->claim_id}.png";
        $contents = $claim->claim_type === 'Mileage'
            ? $mileageRenderer->render($claim)
            : $recordRenderer->renderReceiptReconstruction($claim);

        if ($execute) {
            DB::transaction(function () use ($claim, $path, $contents, $storage) {
                $storage->storeBytes($path, $contents, 'image/png', "CLM-{$claim->claim_id}-claim-record-reconstruction.png");
                $claim->receipt_image_path = $path;
                $claim->save();
            });
        }
        $this->line("CLM-{$claim->claim_id}: " . ($execute ? 'stored' : 'would store') . " clearly labeled {$claim->claim_type} reconstruction at {$path}.");
        return true;
    }

    private function ensurePaymentImage(Claim $claim, PrivateAttachmentStorage $storage, ClaimRecordAttachmentRenderer $renderer, bool $execute): bool
    {
        $path = $claim->payment_proof_path;
        if ($path && ($existing = $this->readableAttachment($path, $storage)) !== null) {
            if (!ClaimAttachment::where('path', $path)->exists() && $execute) {
                $storage->persist($path, $existing['contents'], $existing['mime_type'], $existing['original_name']);
            }
            return false;
        }
        if (!$claim->payment_reference || !$claim->paid_at) {
            $this->warn("CLM-{$claim->claim_id}: no payment advice generated because reference or paid_at is absent.");
            return false;
        }

        $path = "payments/reconstruction/claim-{$claim->claim_id}.png";
        $contents = $renderer->renderPaymentAdvice($claim);
        if ($execute) {
            DB::transaction(function () use ($claim, $path, $contents, $storage) {
                $storage->storeBytes($path, $contents, 'image/png', "CLM-{$claim->claim_id}-system-generated-disbursement-advice.png");
                $claim->payment_proof_path = $path;
                $claim->save();
            });
        }
        $this->line("CLM-{$claim->claim_id}: " . ($execute ? 'stored' : 'would store') . " system-generated advice (not bank confirmation).");
        return true;
    }

    private function readableImage(string $path, PrivateAttachmentStorage $storage): ?string
    {
        $attachment = $this->readableAttachment($path, $storage);
        if (!$attachment || !str_starts_with($attachment['mime_type'], 'image/')) {
            return null;
        }
        return @getimagesizefromstring($attachment['contents']) ? $attachment['contents'] : null;
    }

    private function readableAttachment(string $path, PrivateAttachmentStorage $storage): ?array
    {
        try {
            return $storage->retrieve($path);
        } catch (Throwable) {
            return null;
        }
    }
}
