<?php

namespace App\Services;

use App\Models\AiFeedback;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Claim;
use App\Models\ExpensePolicy;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ChatbotActionService
{
    /**
     * Execute the designated tool action with strict role-based access control.
     */
    public function executeAction(string $name, array $args, ?array $sessionReceipt = null): array
    {
        $user = Auth::user();
        if (!$user) {
            return [
                'status' => 'error',
                'message' => 'Unauthenticated session. Please log in to proceed.',
            ];
        }

        return match ($name) {
            'submit_claim' => $this->submitClaim($args, $sessionReceipt, $user),
            'check_claim_status' => $this->checkClaimStatus($args, $user),
            'check_monthly_budget' => $this->checkMonthlyBudget($user),
            'pre_approve_claim' => $this->preApproveClaim($args, $user),
            'final_approve_claim' => $this->finalApproveClaim($args, $user),
            default => [
                'status' => 'error',
                'message' => "Unknown tool or action '{$name}' requested.",
            ],
        };
    }

    /**
     * Validate an approval request and return a read-only preview for explicit confirmation.
     */
    public function previewApprovalAction(string $name, array $args): array
    {
        $user = Auth::user();
        if (!$user) {
            return ['status' => 'error', 'message' => 'Unauthenticated session. Please log in to proceed.'];
        }

        $role = strtolower(trim($user->role ?? ''));
        if ($name === 'pre_approve_claim' && !in_array($role, ['finance', 'fin'], true)) {
            return ['status' => 'forbidden', 'message' => 'Access Denied: Only Finance officers are authorized to pre-approve claims.'];
        }
        if ($name === 'final_approve_claim' && $role !== 'manager') {
            return ['status' => 'forbidden', 'message' => 'Access Denied: Only Managers are authorized to grant final executive claim approval.'];
        }
        if (!in_array($name, ['pre_approve_claim', 'final_approve_claim'], true)) {
            return ['status' => 'error', 'message' => 'This action does not require an approval preview.'];
        }

        $rawClaimId = $args['claim_id'] ?? null;
        if (empty($rawClaimId) || !preg_match('/(\d+)/', (string) $rawClaimId, $matches)) {
            return ['status' => 'error', 'message' => 'A valid numeric claim ID is required for approval.'];
        }

        $claim = Claim::with('user')->where('is_demo', (bool) $user->is_demo)->find((int) $matches[1]);
        if (!$claim) {
            return ['status' => 'not_found', 'message' => 'The requested claim was not found.'];
        }

        $currentUserId = (int) ($user->user_id ?? $user->id);
        if ((int) $claim->user_id === $currentUserId) {
            return ['status' => 'forbidden', 'message' => 'Conflict of Interest: You cannot approve your own claim.'];
        }
        if ($name === 'pre_approve_claim' && $claim->status !== 'Pending') {
            return ['status' => 'invalid_state', 'message' => "CLM-{$claim->claim_id} is {$claim->status}; Finance pre-approval is only available while it is Pending."];
        }
        if ($name === 'final_approve_claim' && !in_array($claim->status, ['Pending', 'Pre-Approved', 'Pending Manager'], true)) {
            return ['status' => 'invalid_state', 'message' => "CLM-{$claim->claim_id} is already {$claim->status} and cannot be approved again."];
        }

        $notesKey = $name === 'pre_approve_claim' ? 'audit_notes' : 'approval_remarks';
        $defaultNotes = $name === 'pre_approve_claim' ? 'Reviewed via SmartClaim Assistant' : 'Approved via SmartClaim Assistant';
        $notes = trim((string) ($args[$notesKey] ?? '')) ?: $defaultNotes;
        $args[$notesKey] = $notes;

        return [
            'status' => 'confirmation_required',
            'action' => $name,
            'claim_id' => $claim->claim_id,
            'voucher_no' => "CLM-{$claim->claim_id}",
            'claimant_name' => $claim->user->name ?? 'Staff User',
            'merchant_name' => $claim->merchant_name,
            'amount' => (float) $claim->amount,
            'current_status' => $claim->status,
            'new_status' => $name === 'pre_approve_claim' ? 'Pre-Approved' : 'Approved',
            'risk_score' => $claim->risk_score,
            'is_policy_violation' => (bool) $claim->is_policy_violation,
            'policy_violation_reason' => $claim->policy_violation_reason,
            'notes' => $notes,
            'decision_summary' => app(ClaimReviewService::class)->summary($claim),
            'fingerprint' => hash('sha256', json_encode($claim->getAttributes())),
            'args' => $args,
        ];
    }

    /**
     * Submit an expense claim voucher on behalf of the authenticated staff member.
     */
    protected function submitClaim(array $args, ?array $sessionReceipt, User $user): array
    {
        $amount = (float) ($args['amount'] ?? 0);
        if ($amount <= 0) {
            return [
                'status' => 'error',
                'message' => 'The claim amount must be a positive number greater than RM 0.00.',
            ];
        }

        $merchantName = trim($args['merchant_name'] ?? '');
        if (empty($merchantName)) {
            $merchantName = 'Unknown Merchant';
        }

        $categoryInput = trim($args['category'] ?? 'Office Supplies');
        $categoryRecord = Category::where('name', $categoryInput)
            ->orWhere('code', $categoryInput)
            ->orWhere('name', 'like', "%{$categoryInput}%")
            ->first();

        $categoryName = $categoryRecord ? $categoryRecord->name : $categoryInput;
        $categoryId = $categoryRecord ? $categoryRecord->id : null;

        $rawDate = $args['receipt_date'] ?? null;
        try {
            $targetDate = $rawDate ? Carbon::parse($rawDate)->format('Y-m-d') : Carbon::today()->format('Y-m-d');
        } catch (\Throwable $e) {
            $targetDate = Carbon::today()->format('Y-m-d');
        }

        $description = trim($args['description'] ?? 'Expense submitted via SmartClaim AI Assistant');

        // Check if this is a Mileage Allowance Claim
        $isMileage = (isset($args['claim_type']) && strtolower($args['claim_type']) === 'mileage')
            || !empty($args['mileage_km'])
            || !empty($args['distance_km'])
            || str_contains(strtolower($categoryName), 'mileage')
            || (str_contains(strtolower($categoryName), 'travel') && (
                str_contains(strtolower($description), 'mileage')
                || str_contains(strtolower($description), 'travel allowance')
                || str_contains(strtolower($description), 'elaun perjalanan')
                || str_contains(strtolower($merchantName), 'mileage')
                || str_contains(strtolower($merchantName), 'travel allowance')
            ))
            || str_contains(strtolower($description), 'mileage')
            || str_contains(strtolower($description), 'travel allowance')
            || str_contains(strtolower($merchantName), 'mileage');

        $activeReceipt = $sessionReceipt ?? session('chatbot_last_receipt');
        $hasProofOfTravel = (!empty($activeReceipt['path']) && !empty($activeReceipt['hash']))
            || !empty($args['proof_of_travel'])
            || !empty($args['receipt_image'])
            || !empty($args['receipt_image_path']);

        // Mandatory Proof of Travel Compliance Lock for Mileage
        if ($isMileage && !$hasProofOfTravel) {
            return [
                'status' => 'error',
                'message' => 'Evidence Missing: Mileage claims require uploading a Route Screenshot or Proof of Travel (Google Maps/Waze) before they can be finalized.',
            ];
        }

        // Manage receipt image attachment and SHA-256 binary hash validation
        $imagePath = 'receipts/default.png';
        $imageHash = null;

        if (!empty($activeReceipt['path']) && !empty($activeReceipt['hash'])) {
            $imagePath = $activeReceipt['path'];
            $imageHash = $activeReceipt['hash'];

            // Physical Image Hash Duplicate Check against historical database entries
            $duplicateClaim = Claim::where('receipt_image_hash', $imageHash)->first();
            if ($duplicateClaim) {
                return [
                    'status' => 'error',
                    'message' => "Fraud Prevention Alert: This exact physical receipt was already submitted under voucher #CLM-{$duplicateClaim->claim_id}. Please upload an authentic receipt.",
                    'duplicate_claim_id' => $duplicateClaim->claim_id,
                ];
            }
        } elseif (!empty($args['proof_of_travel']) && is_string($args['proof_of_travel'])) {
            $imagePath = $args['proof_of_travel'];
            $imageHash = hash('sha256', $imagePath . '|' . microtime(true));
        } elseif (!empty($args['receipt_image']) && is_string($args['receipt_image'])) {
            $imagePath = $args['receipt_image'];
            $imageHash = hash('sha256', $imagePath . '|' . microtime(true));
        } elseif (!empty($args['receipt_image_path']) && is_string($args['receipt_image_path'])) {
            $imagePath = $args['receipt_image_path'];
            $imageHash = hash('sha256', $imagePath . '|' . microtime(true));
        } else {
            $imageHash = hash('sha256', ($user->user_id ?? $user->id) . '|' . $merchantName . '|' . $amount . '|' . microtime(true));
        }

        // Vehicle Compliance Handling
        $currentUserId = (int) ($user->user_id ?? $user->id);
        $vehiclePlate = trim($args['vehicle_plate'] ?? $args['vehicle_plate_number'] ?? '');
        $vehicleId = !empty($args['vehicle_id']) ? (int) $args['vehicle_id'] : null;
        $vehicleType = 'Car';

        if ($isMileage) {
            if (empty($vehiclePlate) && empty($vehicleId)) {
                $userPersonalVehicles = Vehicle::where('user_id', $currentUserId)
                    ->where('ownership_type', 'personal')
                    ->where('status', 'Active')
                    ->get();
                if ($userPersonalVehicles->isNotEmpty()) {
                    $matched = $userPersonalVehicles->first();
                    $vehicleId = $matched->vehicle_id;
                    $vehiclePlate = $matched->plate_number;
                    $vehicleType = ucfirst(strtolower($matched->vehicle_type ?? 'Car'));
                }
            } elseif (!empty($vehiclePlate) && !$vehicleId) {
                $cleanPlate = str_replace(' ', '', strtoupper($vehiclePlate));
                $matched = Vehicle::where('status', 'Active')
                    ->whereRaw("REPLACE(UPPER(plate_number), ' ', '') = ?", [$cleanPlate])
                    ->first();
                if ($matched) {
                    $vehicleId = $matched->vehicle_id;
                    $vehiclePlate = $matched->plate_number;
                    $vehicleType = ucfirst(strtolower($matched->vehicle_type ?? 'Car'));
                }
            }

            if ($merchantName === 'Unknown Merchant' || empty($merchantName)) {
                $origin = $args['origin'] ?? $args['start_location'] ?? '';
                $dest = $args['destination'] ?? $args['destination_location'] ?? '';
                $merchantName = ($origin && $dest) ? "Aero Art Mileage: {$origin} to {$dest}" : "Aero Art Mileage ({$vehicleType})";
            }
        }

        $isFuelOrAutomotive = in_array(strtolower($categoryName), [
            'fuel / automotive',
            'fuel',
            'automotive',
            'petrol',
            'fuel & fleet logistics (corporate fleet / petrol)',
            'fuel & fleet logistics',
        ])
            || str_contains(strtolower($categoryName), 'fuel')
            || str_contains(strtolower($categoryName), 'petrol');

        if (!empty($vehiclePlate) && !$vehicleId && !$isMileage) {
            $cleanPlate = str_replace(' ', '', strtoupper($vehiclePlate));

            // Prefer company fleet vehicle match first
            $matchedVehicle = Vehicle::where('status', 'Active')
                ->where('ownership_type', 'company')
                ->whereRaw("REPLACE(UPPER(plate_number), ' ', '') = ?", [$cleanPlate])
                ->first();

            // Fallback to any active vehicle (e.g. personal vehicle explicitly provided)
            if (!$matchedVehicle) {
                $matchedVehicle = Vehicle::where('status', 'Active')
                    ->whereRaw("REPLACE(UPPER(plate_number), ' ', '') = ?", [$cleanPlate])
                    ->first();
            }

            if ($matchedVehicle) {
                $vehicleId = $matchedVehicle->vehicle_id;
                $vehiclePlate = $matchedVehicle->plate_number;
            }
        } elseif ($vehicleId && empty($vehiclePlate) && !$isMileage) {
            $matchedVehicle = Vehicle::where('status', 'Active')->find($vehicleId);
            if ($matchedVehicle) {
                $vehiclePlate = $matchedVehicle->plate_number;
            }
        }

        // If fuel claim and vehicle plate is missing, enforce compliance
        if ($isFuelOrAutomotive && empty($vehiclePlate) && empty($vehicleId)) {
            $companyFleet = Vehicle::companyFleet()->get();
            $userVehicles = Vehicle::where('user_id', $currentUserId)->where('status', 'Active')->get();

            if ($companyFleet->isNotEmpty()) {
                $fleetPlates = $companyFleet->pluck('plate_number')->implode(', ');
                return [
                    'status' => 'error',
                    'message' => "Vehicle Compliance Required: Fuel & Fleet Logistics claims must specify which company fleet vehicle was used ({$fleetPlates}).",
                ];
            } elseif ($userVehicles->isNotEmpty()) {
                $platesList = $userVehicles->pluck('plate_number')->implode(', ');
                return [
                    'status' => 'error',
                    'message' => "Vehicle Compliance Required: Fuel claims must specify which registered vehicle plate was used ({$platesList}).",
                ];
            }
        }

        // Policy & Budget Cap Verification
        $policyCheck = BudgetEnforcementService::checkPolicy(
            $currentUserId,
            $categoryName,
            $amount
        );

        $km = (float) ($args['mileage_km'] ?? $args['distance_km'] ?? $args['estimated_distance'] ?? ($isMileage && $amount > 0 ? round($amount / 0.60, 2) : 0));
        $startLocation = $args['origin'] ?? $args['start_location'] ?? null;
        $destLocation = $args['destination'] ?? $args['destination_location'] ?? null;

        // Atomic Database Transaction for Claim Persistence
        $claim = DB::transaction(function () use (
            $user, $currentUserId, $merchantName, $targetDate, $amount, $categoryName, 
            $categoryId, $description, $imagePath, $imageHash, $policyCheck, 
            $vehicleId, $vehiclePlate, $isMileage, $km, $startLocation, $destLocation, $vehicleType, $args
        ) {
            $claim = Claim::create([
                'user_id' => $currentUserId,
                'vehicle_id' => $vehicleId,
                'vehicle_plate_number' => $vehiclePlate ?: null,
                'claim_type' => $isMileage ? 'Mileage' : 'Receipt',
                'title' => $isMileage 
                    ? ($args['title'] ?? ("Mileage Allowance: " . ($startLocation ?: 'Origin') . " to " . ($destLocation ?: 'Destination')))
                    : ('Claim at ' . $merchantName),
                'merchant_name' => $merchantName,
                'location_address' => $isMileage ? ($startLocation ?: 'Captured via AI Assistant') : 'Captured via AI Assistant',
                'start_location' => $isMileage ? $startLocation : null,
                'destination_location' => $isMileage ? $destLocation : null,
                'mileage_km' => $isMileage ? ($km > 0 ? $km : null) : null,
                'vehicle_type' => $isMileage ? ($vehicleType ?? 'Car') : null,
                'receipt_invoice_no' => 'AI-' . strtoupper(Str::random(6)),
                'transaction_date' => $targetDate,
                'amount' => $amount,
                'payment_method' => $isMileage ? 'Allowance' : 'Cash',
                'predicted_category' => $categoryName,
                'category_id' => $categoryId,
                'business_purpose' => $description,
                'receipt_image_path' => $imagePath,
                'receipt_image_hash' => $imageHash,
                'risk_score' => $policyCheck['is_violation'] ? 45 : 10,
                'fraud_flags' => $policyCheck['is_violation']
                    ? [['flag_type' => 'POLICY_BREACH', 'severity' => 'HIGH', 'description' => $policyCheck['reason']]]
                    : [],
                'status' => 'Pending',
                'is_policy_violation' => (bool) $policyCheck['is_violation'],
                'policy_violation_reason' => $policyCheck['reason'] ?? null,
                'estimated_payout_date' => Carbon::now()->addWeekdays(5)->toDateString(),
                'is_demo' => (bool) ($user->is_demo ?? false),
            ]);

            app(ClaimReviewService::class)->apply($claim);
            $claim->save();

            AuditLog::log(
                'CLAIM_SUBMITTED',
                $claim->claim_id,
                null,
                [
                    'type' => $isMileage ? 'Mileage' : 'Receipt',
                    'amount' => $amount,
                    'merchant' => $merchantName,
                    'vehicle_plate' => $vehiclePlate ?: null,
                    'start_location' => $claim->start_location,
                    'destination_location' => $claim->destination_location,
                    'mileage_km' => $claim->mileage_km,
                    'submission_mode' => 'AI Chatbot Assistant',
                    'is_violation' => $policyCheck['is_violation'],
                ],
                $currentUserId
            );

            NotificationService::send(
                $currentUserId,
                'Claim Submitted via AI',
                $isMileage
                    ? "Your mileage claim voucher #CLM-{$claim->claim_id} for RM " . number_format($amount, 2) . ($claim->mileage_km ? " ({$claim->mileage_km} KM)" : "") . " has been submitted for audit."
                    : "Your claim voucher #CLM-{$claim->claim_id} for RM " . number_format($amount, 2) . " at {$merchantName} has been submitted for audit.",
                'info',
                route('claims.history')
            );

            return $claim;
        });

        // Active Learning Feedback Ledger Integration:
        $baseline = session('chatbot_ocr_baseline');
        if ($baseline && !empty($baseline['predicted_category'])) {
            $finalCategory = $claim->predicted_category;
            $predictedCategory = $baseline['predicted_category'];
            $isDiscrepancy = strcasecmp((string) $predictedCategory, (string) $finalCategory) !== 0;

            if (class_exists(AiFeedback::class)) {
                AiFeedback::create([
                    'claim_id' => $claim->claim_id ?? $claim->id,
                    'user_id' => $user->user_id ?? $user->id,
                    'source' => 'chatbot',
                    'extracted_text' => $baseline['raw_text'] ?? '',
                    'predicted_category' => $predictedCategory,
                    'actual_category' => $finalCategory,
                    'is_discrepancy' => $isDiscrepancy,
                    'field_name' => 'category',
                    'predicted_value' => $predictedCategory,
                    'actual_value' => $finalCategory,
                    'correction_status' => $isDiscrepancy ? 'corrected_by_staff' : 'accepted_by_staff',
                    'confidence_score' => $baseline['confidence'] ?? 88.50,
                    'raw_text_sample' => $baseline['raw_text'] ?? '',
                    'receipt_reference' => $claim->receipt_invoice_no ?? ('CHATBOT-' . ($claim->claim_id ?? time())),
                    'created_at' => now(),
                ]);
            }

            session()->forget('chatbot_ocr_baseline');
        }

        return [
            'status' => 'success',
            'action' => 'submit_claim',
            'claim_id' => $claim->claim_id,
            'voucher_no' => "CLM-{$claim->claim_id}",
            'merchant_name' => $claim->merchant_name,
            'amount' => (float) $claim->amount,
            'category' => $claim->predicted_category,
            'claim_type' => $claim->claim_type,
            'start_location' => $claim->start_location,
            'destination_location' => $claim->destination_location,
            'mileage_km' => $claim->mileage_km,
            'transaction_date' => $claim->transaction_date ? $claim->transaction_date->format('Y-m-d') : $targetDate,
            'vehicle_plate' => $claim->vehicle_plate_number,
            'vehicle_id' => $claim->vehicle_id,
            'is_policy_violation' => (bool) $claim->is_policy_violation,
            'policy_reason' => $claim->policy_violation_reason,
            'receipt_path' => $claim->receipt_image_path,
            'receipt_preview' => !empty($activeReceipt['base64_data']) ? "data:{$activeReceipt['mime_type']};base64,{$activeReceipt['base64_data']}" : null,
            'message' => $isMileage
                ? "Mileage claim voucher #CLM-{$claim->claim_id} for RM " . number_format($amount, 2) . ($claim->mileage_km ? " ({$claim->mileage_km} KM)" : "") . ($claim->vehicle_plate_number ? " (Vehicle: {$claim->vehicle_plate_number})" : "") . " has been successfully created and submitted for audit."
                : "Claim voucher #CLM-{$claim->claim_id} for RM " . number_format($amount, 2) . " at {$merchantName}" . ($claim->vehicle_plate_number ? " (Vehicle: {$claim->vehicle_plate_number})" : "") . " has been successfully created and submitted for audit.",
        ];
    }

    protected function checkClaimStatus(array $args, User $user): array
    {
        $role = strtolower(trim($user->role ?? 'staff'));
        $rawClaimId = $args['claim_id'] ?? null;
        $claimId = null;

        if (!empty($rawClaimId)) {
            if (preg_match('/(\d+)/', (string) $rawClaimId, $matches)) {
                $claimId = (int) $matches[1];
            }
        }

        $userId = (int) ($user->user_id ?? $user->id);

        // Staff claimant scope: strictly restrict visibility to their own records
        if (!in_array($role, ['finance', 'fin', 'manager', 'admin'])) {
            if ($claimId) {
                $claim = Claim::where('user_id', $userId)->where('claim_id', $claimId)->first();
                if (!$claim) {
                    return [
                        'status' => 'not_found',
                        'message' => "Claim #CLM-{$claimId} was not found or does not belong to your account.",
                    ];
                }

                return [
                    'status' => 'success',
                    'action' => 'check_claim_status',
                    'claim' => [
                        'claim_id' => $claim->claim_id,
                        'voucher_no' => "CLM-{$claim->claim_id}",
                        'merchant_name' => $claim->merchant_name,
                        'amount' => (float) $claim->amount,
                        'status' => $claim->status,
                        'category' => $claim->predicted_category,
                        'is_policy_violation' => (bool) $claim->is_policy_violation,
                        'policy_violation_reason' => $claim->policy_violation_reason,
                        'risk_score' => $claim->risk_score,
                        'fraud_flags' => $claim->fraud_flags ?? [],
                        'transaction_date' => $claim->transaction_date ? $claim->transaction_date->format('Y-m-d') : null,
                        'created_at' => $claim->created_at ? $claim->created_at->format('Y-m-d H:i') : null,
                        'remarks' => $claim->remarks ?? $claim->revision_reason ?? $claim->rejection_reason,
                    ],
                ];
            }

            $statusFilter = $args['status_filter'] ?? 'recent';
            $claimsQuery = Claim::where('user_id', $userId);
            if ($statusFilter === 'ready_for_payout') {
                $claimsQuery->where('status', 'Approved');
            } elseif ($statusFilter === 'pending_review') {
                $claimsQuery->whereIn('status', ['Pending', 'Pre-Approved', 'Pending Manager']);
            } elseif ($statusFilter === 'flagged') {
                $claimsQuery->where(function ($query) {
                    $query->where('risk_score', '>=', 50)->orWhere('is_policy_violation', true)
                        ->orWhere('fraud_flags', 'like', '%SOFT_DUPLICATE_CANDIDATE%')->orWhere('fraud_flags', 'like', '%CLAIM_DATE_INVALID%');
                });
            }

            $claims = $claimsQuery->orderBy('created_at', 'desc')
                ->limit(5)
                ->get()
                ->map(fn($c) => [
                    'claim_id' => $c->claim_id,
                    'voucher_no' => "CLM-{$c->claim_id}",
                    'merchant_name' => $c->merchant_name,
                    'amount' => (float) $c->amount,
                    'status' => $c->status,
                    'category' => $c->predicted_category,
                    'date' => $c->transaction_date ? $c->transaction_date->format('Y-m-d') : null,
                    'is_policy_violation' => (bool) $c->is_policy_violation,
                    'policy_violation_reason' => $c->policy_violation_reason,
                    'risk_score' => $c->risk_score,
                    'fraud_flags' => $c->fraud_flags ?? [],
                ])
                ->toArray();

            $lang = strtolower(trim($args['language'] ?? ''));
            $isMalay = in_array($lang, ['ms', 'bm', 'malay']);

            $msg = $isMalay
                ? (count($claims) > 0 ? "Memaparkan " . count($claims) . " rekod tuntutan terkini anda." : "Anda belum mempunyai sebarang rekod tuntutan.")
                : (count($claims) > 0 ? "Retrieved your " . count($claims) . " most recent claim submissions." : "You have not submitted any claims yet.");

            return [
                'status' => 'success',
                'action' => 'check_claim_status',
                'status_filter' => $statusFilter,
                'total_found' => count($claims),
                'claims' => $claims,
                'message' => $msg,
            ];
        }

        // Finance and Manager scope: system-wide inspection allowed
        if ($claimId) {
            $claim = Claim::with('user')->find($claimId);
            if (!$claim) {
                return [
                    'status' => 'not_found',
                    'message' => "Claim #CLM-{$claimId} was not found in the system.",
                ];
            }

            return [
                'status' => 'success',
                'action' => 'check_claim_status',
                'claim' => [
                    'claim_id' => $claim->claim_id,
                    'voucher_no' => "CLM-{$claim->claim_id}",
                    'claimant_name' => $claim->user->name ?? 'Staff User',
                    'merchant_name' => $claim->merchant_name,
                    'amount' => (float) $claim->amount,
                    'status' => $claim->status,
                    'category' => $claim->predicted_category,
                    'is_policy_violation' => (bool) $claim->is_policy_violation,
                    'policy_violation_reason' => $claim->policy_violation_reason,
                    'fraud_flags' => $claim->fraud_flags ?? [],
                    'risk_score' => $claim->risk_score,
                    'transaction_date' => $claim->transaction_date ? $claim->transaction_date->format('Y-m-d') : null,
                    'created_at' => $claim->created_at ? $claim->created_at->format('Y-m-d H:i') : null,
                    'remarks' => $claim->remarks ?? $claim->revision_reason ?? $claim->rejection_reason,
                ],
            ];
        }

        // Keep role-specific queue queries explicit so Finance's payout view does not
        // accidentally return the generic pending-review list.
        $statusFilter = $args['status_filter'] ?? 'pending_review';
        $claimsQuery = Claim::with('user');
        if ($statusFilter === 'ready_for_payout') {
            $claimsQuery->where('status', 'Approved');
        } elseif ($statusFilter === 'flagged') {
            $claimsQuery->where(function ($query) {
                $query->where('risk_score', '>=', 50)->orWhere('is_policy_violation', true)
                        ->orWhere('fraud_flags', 'like', '%SOFT_DUPLICATE_CANDIDATE%')->orWhere('fraud_flags', 'like', '%CLAIM_DATE_INVALID%');
            });
        } elseif ($statusFilter === 'recent') {
            // No status restriction.
        } else {
            $statusFilter = 'pending_review';
            $claimsQuery->whereIn('status', ['Pending', 'Pre-Approved', 'Pending Manager']);
        }

        $pendingClaims = $claimsQuery->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(fn($c) => [
                'claim_id' => $c->claim_id,
                'voucher_no' => "CLM-{$c->claim_id}",
                'claimant_name' => $c->user->name ?? 'Staff User',
                'merchant_name' => $c->merchant_name,
                'amount' => (float) $c->amount,
                'status' => $c->status,
                'category' => $c->predicted_category,
                'risk_score' => $c->risk_score,
                'is_policy_violation' => (bool) $c->is_policy_violation,
                'policy_violation_reason' => $c->policy_violation_reason,
                'fraud_flags' => $c->fraud_flags ?? [],
            ])
            ->toArray();

        return [
            'status' => 'success',
            'action' => 'check_claim_status',
            'status_filter' => $statusFilter,
            'total_found' => count($pendingClaims),
            'claims' => $pendingClaims,
            'message' => "Retrieved " . count($pendingClaims) . ' ' . str_replace('_', ' ', $statusFilter) . ' claim(s).',
        ];
    }

    /** Return live month-to-date spend against configured category budget caps. */
    protected function checkMonthlyBudget(User $user): array
    {
        $role = strtolower(trim($user->role ?? 'staff'));
        $isStaff = !in_array($role, ['finance', 'fin', 'manager', 'admin'], true);
        $staffCount = $isStaff
            ? 1
            : User::whereIn('role', ['Staff', 'staff'])->where('is_active', true)->count();
        $start = now()->startOfMonth()->toDateString();
        $end = now()->toDateString();
        $policies = ExpensePolicy::with('category')
            ->where('is_active', true)
            ->orderBy('category_id')
            ->get();

        $budgets = $policies->map(function (ExpensePolicy $policy) use ($user, $isStaff, $staffCount, $start, $end) {
            $categoryName = $policy->category->name ?? 'General';
            $claims = Claim::query()
                ->whereDate('transaction_date', '>=', $start)
                ->whereDate('transaction_date', '<=', $end)
                ->whereNotIn('status', ['Rejected', 'REVISION_REQUIRED', 'Cancelled', 'CANCELLED', 'Withdrawn', 'Draft'])
                ->where(function ($query) use ($categoryName, $policy) {
                    $query->where('predicted_category', $categoryName);
                    if ($policy->category_id) {
                        $query->orWhere('category_id', $policy->category_id);
                    }
                });

            if ($isStaff) {
                $claims->where('user_id', (int) ($user->user_id ?? $user->id));
            }

            $spent = (float) (clone $claims)->sum('amount');
            $claimCount = (int) (clone $claims)->count();
            $perStaffLimit = (float) $policy->monthly_budget_cap;
            $limit = $isStaff ? $perStaffLimit : $perStaffLimit * $staffCount;

            return [
                'category' => $categoryName,
                'monthly_limit_per_staff' => $perStaffLimit,
                'monthly_limit' => $limit,
                'spent' => $spent,
                'remaining' => max(0, $limit - $spent),
                'over_by' => max(0, $spent - $limit),
                'utilization_percent' => $limit > 0 ? round(($spent / $limit) * 100, 1) : null,
                'claim_count' => $claimCount,
            ];
        })->values()->all();

        return [
            'status' => 'success',
            'action' => 'check_monthly_budget',
            'scope' => $isStaff ? 'personal' : 'company',
            'staff_count' => $isStaff ? null : $staffCount,
            'month' => now()->format('F Y'),
            'period_start' => $start,
            'period_end' => $end,
            'budgets' => $budgets,
            'message' => $budgets
                ? 'Retrieved month-to-date spending and remaining budget by category.'
                : 'No active monthly budget policies are configured.',
        ];
    }

    /**
     * Conduct Finance role pre-approval audit with pessimistic row locking.
     */
    protected function preApproveClaim(array $args, User $user): array
    {
        $role = strtolower(trim($user->role ?? ''));
        if (!in_array($role, ['finance', 'fin'])) {
            return [
                'status' => 'forbidden',
                'message' => 'Access Denied: Only Finance officers are authorized to pre-approve claims.',
            ];
        }

        $rawClaimId = $args['claim_id'] ?? null;
        $claimId = null;
        if (!empty($rawClaimId) && preg_match('/(\d+)/', (string) $rawClaimId, $matches)) {
            $claimId = (int) $matches[1];
        }

        if (!$claimId) {
            return [
                'status' => 'error',
                'message' => 'A valid numeric claim ID is required for pre-approval.',
            ];
        }

        $currentUserId = (int) ($user->user_id ?? $user->id);

        return DB::transaction(function () use ($claimId, $args, $user, $currentUserId) {
            $claim = Claim::lockForUpdate()->find($claimId);

            if (!$claim) {
                return [
                    'status' => 'not_found',
                    'message' => "Claim #CLM-{$claimId} was not found.",
                ];
            }

            if ($claim->user_id == $currentUserId) {
                return [
                    'status' => 'forbidden',
                    'message' => 'Conflict of Interest: You cannot audit or pre-approve your own claim.',
                ];
            }

            if ($claim->status !== 'Pending') {
                return [
                    'status' => 'invalid_state',
                    'message' => "Claim #CLM-{$claimId} is currently in '{$claim->status}' status (expected 'Pending').",
                ];
            }

            $auditNotes = trim($args['audit_notes'] ?? 'Pre-approved via AI Assistant');
            $oldStatus = $claim->status;
            $claim->status = 'Pre-Approved';
            $claim->remarks = $auditNotes;
            $claim->save();

            AuditLog::log(
                'CLAIM_Pre-Approved',
                $claim->claim_id,
                ['status' => $oldStatus],
                [
                    'status' => 'Pre-Approved',
                    'signed_by' => $user->name ?? 'Finance Officer',
                    'actor_role' => 'Finance',
                    'remarks' => $auditNotes,
                ],
                $currentUserId
            );

            NotificationService::send(
                $claim->user_id,
                'Claim Status: Pre-Approved',
                "Your claim voucher #CLM-{$claim->claim_id} ({$claim->merchant_name}, RM " . number_format($claim->amount, 2) . ") has been audited and pre-approved by Finance.",
                'info',
                route('claims.history')
            );

            NotificationService::notifyManagers(
                "Claim Escalated for Approval: #CLM-{$claim->claim_id}",
                "Finance officer " . ($user->name ?? 'Finance') . " has pre-approved claim #CLM-{$claim->claim_id} ({$claim->merchant_name}, RM " . number_format($claim->amount, 2) . "). Awaiting executive authorization.",
                'info',
                route('manager.verification')
            );

            return [
                'status' => 'success',
                'action' => 'pre_approve_claim',
                'claim_id' => $claim->claim_id,
                'voucher_no' => "CLM-{$claim->claim_id}",
                'merchant_name' => $claim->merchant_name,
                'amount' => (float) $claim->amount,
                'new_status' => 'Pre-Approved',
                'audit_notes' => $auditNotes,
                'message' => "Claim voucher #CLM-{$claim->claim_id} has been successfully pre-approved and escalated to Managers for final authorization.",
            ];
        });
    }

    /**
     * Conduct Manager role executive approval with pessimistic row locking.
     */
    protected function finalApproveClaim(array $args, User $user): array
    {
        $role = strtolower(trim($user->role ?? ''));
        if ($role !== 'manager') {
            return [
                'status' => 'forbidden',
                'message' => 'Access Denied: Only Managers are authorized to grant final executive claim approval.',
            ];
        }

        $rawClaimId = $args['claim_id'] ?? null;
        $claimId = null;
        if (!empty($rawClaimId) && preg_match('/(\d+)/', (string) $rawClaimId, $matches)) {
            $claimId = (int) $matches[1];
        }

        if (!$claimId) {
            return [
                'status' => 'error',
                'message' => 'A valid numeric claim ID is required for final approval.',
            ];
        }

        $currentUserId = (int) ($user->user_id ?? $user->id);

        return DB::transaction(function () use ($claimId, $args, $user, $currentUserId) {
            $claim = Claim::lockForUpdate()->find($claimId);

            if (!$claim) {
                return [
                    'status' => 'not_found',
                    'message' => "Claim #CLM-{$claimId} was not found.",
                ];
            }

            if ($claim->user_id == $currentUserId) {
                return [
                    'status' => 'forbidden',
                    'message' => 'Conflict of Interest: You cannot grant final approval on your own claim.',
                ];
            }

            if (in_array($claim->status, ['Approved', 'Reimbursed', 'Rejected'])) {
                return [
                    'status' => 'invalid_state',
                    'message' => "Claim #CLM-{$claimId} has already been marked as '{$claim->status}'.",
                ];
            }

            $approvalRemarks = trim($args['approval_remarks'] ?? 'Authorized via AI Assistant');
            $oldStatus = $claim->status;
            $claim->status = 'Approved';
            $claim->remarks = $approvalRemarks;
            $claim->save();

            AuditLog::log(
                'CLAIM_Approved',
                $claim->claim_id,
                ['status' => $oldStatus],
                [
                    'status' => 'Approved',
                    'signed_by' => $user->name ?? 'Manager',
                    'actor_role' => 'Manager',
                    'remarks' => $approvalRemarks,
                ],
                $currentUserId
            );

            NotificationService::send(
                $claim->user_id,
                'Claim Status: Approved',
                "Your claim voucher #CLM-{$claim->claim_id} ({$claim->merchant_name}, RM " . number_format($claim->amount, 2) . ") has been officially Approved by Management.",
                'success',
                route('claims.history')
            );

            NotificationService::notifyFinance(
                "Claim Approved for Reimbursement: #CLM-{$claim->claim_id}",
                "Manager " . ($user->name ?? 'Manager') . " has authorized claim #CLM-{$claim->claim_id} ({$claim->merchant_name}, RM " . number_format($claim->amount, 2) . ") for payment disbursement.",
                'success',
                route('finance.disbursement')
            );

            return [
                'status' => 'success',
                'action' => 'final_approve_claim',
                'claim_id' => $claim->claim_id,
                'voucher_no' => "CLM-{$claim->claim_id}",
                'merchant_name' => $claim->merchant_name,
                'amount' => (float) $claim->amount,
                'new_status' => 'Approved',
                'approval_remarks' => $approvalRemarks,
                'message' => "Claim voucher #CLM-{$claim->claim_id} has been officially approved for payment disbursement.",
            ];
        });
    }
}
