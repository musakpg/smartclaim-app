<?php

namespace App\Console\Commands;

use App\Models\Claim;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class DemoResetCommand extends Command
{
    protected $signature = 'smartclaim:demo-reset {--force : Run without an interactive confirmation}';
    protected $description = 'Remove known QA demo artifacts while preserving core accounts and historical claims.';

    private const CORE_ACCOUNTS = [
        'manager@aeroart.com',
        'finance@aeroart.com',
        'staff@aeroart.com',
    ];

    private const QA_ACCOUNTS = [
        'newstaff.demo@aeroart.com',
    ];

    public function handle(): int
    {
        if (!$this->option('force') && !$this->confirm('Remove known QA demo accounts and receipt hashes?')) {
            $this->info('Demo reset cancelled.');
            return self::SUCCESS;
        }

        foreach (self::CORE_ACCOUNTS as $email) {
            if (!User::where('email', $email)->exists()) {
                $this->error("Required core demo account is missing: {$email}. No data was changed.");
                return self::FAILURE;
            }
        }

        $qaUsers = User::whereIn('email', self::QA_ACCOUNTS)->get();
        $qaUserIds = $qaUsers->pluck('user_id')->all();
        $hashes = $this->testReceiptHashes();

        try {
            $result = DB::transaction(function () use ($qaUsers, $qaUserIds, $hashes) {
                $qaClaimIds = Claim::whereIn('user_id', $qaUserIds)->pluck('claim_id')->all();

                if ($qaUserIds) {
                    foreach (['ai_feedback', 'ai_learning_feedbacks', 'audit_logs'] as $table) {
                        if (Schema::hasTable($table) && Schema::hasColumn($table, 'user_id')) {
                            DB::table($table)->whereIn('user_id', $qaUserIds)->delete();
                        }
                    }
                    $pushTable = config('webpush.table_name', 'push_subscriptions');
                    if (Schema::hasTable($pushTable)) {
                        DB::table($pushTable)
                            ->where('subscribable_type', User::class)
                            ->whereIn('subscribable_id', $qaUserIds)
                            ->delete();
                    }
                    if (Schema::hasTable('pending_registrations')) {
                        DB::table('pending_registrations')->whereIn('email', self::QA_ACCOUNTS)->delete();
                    }
                }

                $hashesCleared = $hashes
                    ? Claim::whereIn('receipt_image_hash', $hashes)->update(['receipt_image_hash' => null])
                    : 0;

                $historicalClaimIds = Claim::whereNotIn('user_id', $qaUserIds ?: [0])
                    ->orderByDesc('created_at')
                    ->orderByDesc('claim_id')
                    ->pluck('claim_id')
                    ->all();
                if (count($historicalClaimIds) < 5) {
                    throw new \RuntimeException('Reset would leave fewer than five historical claims.');
                }

                $keptHistoryIds = array_slice($historicalClaimIds, 0, 10);
                $trimmedHistoryIds = array_slice($historicalClaimIds, 10);
                $claimsToRemove = array_values(array_unique(array_merge($qaClaimIds, $trimmedHistoryIds)));
                $this->deleteClaimRecords($claimsToRemove);
                if ($qaUserIds) {
                    User::whereIn('user_id', $qaUserIds)->delete();
                }

                return [
                    'qa_claims' => count($qaClaimIds),
                    'trimmed_claims' => count($trimmedHistoryIds),
                    'qa_accounts' => $qaUsers->count(),
                    'hashes_cleared' => $hashesCleared,
                    'historical_claims' => count($keptHistoryIds),
                ];
            });
        } catch (\Throwable $exception) {
            $this->error('Demo reset stopped safely: ' . $exception->getMessage());
            return self::FAILURE;
        }

        $this->info("QA accounts removed: {$result['qa_accounts']}; QA claims removed: {$result['qa_claims']}; excess old claims trimmed: {$result['trimmed_claims']}; test receipt hashes cleared: {$result['hashes_cleared']}; historical claims preserved: {$result['historical_claims']}.");
        return self::SUCCESS;
    }

    private function deleteClaimRecords(array $claimIds): void
    {
        if (!$claimIds) {
            return;
        }

        foreach (['claim_items', 'ai_feedback', 'audit_logs'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'claim_id')) {
                DB::table($table)->whereIn('claim_id', $claimIds)->delete();
            }
        }
        Claim::whereIn('claim_id', $claimIds)->delete();
    }

    private function testReceiptHashes(): array
    {
        $directory = base_path('test_receipt');
        if (!is_dir($directory)) {
            return [];
        }

        $hashes = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->isFile()) {
                $hash = hash_file('sha256', $file->getPathname());
                if ($hash !== false) {
                    $hashes[] = $hash;
                }
            }
        }

        return array_values(array_unique($hashes));
    }
}
