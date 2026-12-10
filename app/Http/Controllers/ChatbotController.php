<?php

namespace App\Http\Controllers;

use App\Models\Claim;
use App\Services\ChatbotActionService;
use App\Services\GeminiChatbotService;
use App\Services\PrivateAttachmentStorage;
use App\Services\ReceiptOcrService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class ChatbotController extends Controller
{
    protected GeminiChatbotService $geminiService;
    protected ReceiptOcrService $ocrService;
    protected ChatbotActionService $actionService;

    public function __construct(GeminiChatbotService $geminiService, ReceiptOcrService $ocrService, ChatbotActionService $actionService)
    {
        $this->geminiService = $geminiService;
        $this->ocrService = $ocrService;
        $this->actionService = $actionService;
    }

    /**
     * Handle incoming chatbot conversational prompt and optional multimodal receipt upload.
     */
    public function sendMessage(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'message' => 'nullable|string|max:3000',
            'receipt' => 'nullable|file|mimes:jpeg,png,webp,pdf|max:5120',
            'approval_confirmation' => 'nullable|in:confirm,cancel',
            'approval_confirmation_id' => 'required_with:approval_confirmation|nullable|integer|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $lastActive = (int) $request->session()->get('chatbot_last_active', now()->timestamp);
        if (now()->timestamp - $lastActive > (int) config('claims.confirmation_timeout_seconds')) {
            $request->session()->forget(['chatbot_pending_approval', 'chatbot_last_receipt', 'chatbot_ocr_baseline', 'chatbot_history']);
        }
        $request->session()->put('chatbot_last_active', now()->timestamp);
        $userMessage = $request->input('message');
        if (!$request->filled('approval_confirmation') && preg_match('/\b(budget|bajet|policy|polisi|check.*status|semak.*status|queue|payout)\b/i', (string) $userMessage)) {
            $request->session()->forget(['chatbot_last_receipt', 'chatbot_ocr_baseline']);
        }
        $receiptFile = $request->file('receipt');
        if ($request->filled('approval_confirmation')) {
            if ($receiptFile) {
                return response()->json(['status' => 'error', 'message' => 'Remove the attachment before confirming an approval.'], 422);
            }
            return $this->handleApprovalConfirmation($request, (string) $userMessage);
        }

        if (empty($userMessage) && !$receiptFile) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please provide a message or upload a receipt image.',
            ], 422);
        }

        // Any new conversational turn invalidates the previous approval buttons.
        $request->session()->forget('chatbot_pending_approval');
        $request->session()->forget('chatbot_submission_confirmation');
        $receiptAttachment = null;

        if ($receiptFile) {
            try {
                // Cryptographic SHA-256 binary hash generation per fraud prevention guardrails
                $realPath = $receiptFile->getRealPath();
                $receiptHash = hash_file('sha256', $realPath);

                // Early Receipt Duplicate Fraud Detection on Upload (<30ms, save OCR & AI tokens)
                $duplicateClaim = Claim::where('receipt_image_hash', $receiptHash)->first();
                if ($duplicateClaim) {
                    $history = session('chatbot_history', []);
                    $recentHistoryText = collect($history)->pluck('parts')->flatten()->pluck('text')->implode(' ');
                    $fullContext = ($userMessage ?? '') . ' ' . $recentHistoryText;
                    $isMalay = (bool) preg_match('/(?:saya|nak|buat|tuntutan|resit|elaun|perjalanan|tindakan|terima|kasih|mohon|semak|bantu|petrol|tarikh)/i', $fullContext);

                    $claimUrl = route('claims.show', $duplicateClaim->claim_id);

                    $bmRefusal = "Untuk makluman anda, imej resit ini telah pun dihantar sebelum ini dan direkodkan di bawah baucar tuntutan [CLM-{$duplicateClaim->claim_id}]({$claimUrl}). Sistem pencegahan penipuan tidak membenarkan penghantaran semula resit yang sama bagi mengelakkan pertindihan tuntutan.\n\n⚡ Tindakan: Semak status tuntutan saya\n⚡ Tindakan: Saya mahu hantar tuntutan resit perbelanjaan";

                    $enRefusal = "Fraud Prevention Alert: This exact receipt image was already submitted under claim voucher [CLM-{$duplicateClaim->claim_id}]({$claimUrl}). Resubmission of duplicate receipts is prohibited by company audit policies.\n\n⚡ Action: What is the status of my recent claims?\n⚡ Action: I want to submit an expense receipt claim";

                    $refusal = $isMalay ? $bmRefusal : $enRefusal;

                    $mimeType = $receiptFile->getMimeType();
                    $base64Data = base64_encode(file_get_contents($realPath));

                    $uiMessages = session('chatbot_ui_messages', []);
                    $uiMessages[] = [
                        'id' => (int) (microtime(true) * 1000),
                        'sender' => 'user',
                        'text' => $userMessage ?? 'Uploaded receipt image',
                        'timestamp' => now()->format('h:i A'),
                        'image_preview' => "data:{$mimeType};base64,{$base64Data}",
                        'action' => null,
                    ];
                    $uiMessages[] = [
                        'id' => (int) (microtime(true) * 1000) + 1,
                        'sender' => 'bot',
                        'text' => $refusal,
                        'timestamp' => now()->format('h:i A'),
                        'action' => null,
                        'is_error' => false,
                    ];
                    session(['chatbot_ui_messages' => $uiMessages]);

                    return response()->json([
                        'status' => 'success',
                        'reply' => $refusal,
                        'duplicate_detected' => true,
                        'action_executed' => null,
                    ]);
                }

                // Store receipt binary safely in private disk storage
                $storedPath = app(PrivateAttachmentStorage::class)->storeUploadedFile($receiptFile, 'receipts');

                $mimeType = $receiptFile->getMimeType();
                $base64Data = base64_encode(file_get_contents($realPath));

                $receiptAttachment = [
                    'mime_type' => $mimeType,
                    'base64_data' => $base64Data,
                    'path' => $storedPath,
                    'hash' => $receiptHash,
                    'original_name' => $receiptFile->getClientOriginalName(),
                ];

                // Run Unified OCR & TF-IDF Prediction Pipeline via Google Cloud Vision
                try {
                    $ocrResult = $this->ocrService->extractReceiptData($receiptFile);
                    if (!empty($ocrResult['success'])) {
                        session([
                            'chatbot_ocr_baseline' => [
                                'predicted_category' => $ocrResult['category'] ?? $ocrResult['suggested_category'] ?? null,
                                'raw_text' => $ocrResult['raw_text'] ?? null,
                                'ocr_merchant' => $ocrResult['merchant'] ?? null,
                                'ocr_amount' => $ocrResult['amount'] ?? null,
                                'ocr_date' => $ocrResult['date'] ?? null,
                                'confidence' => $ocrResult['confidence'] ?? 88.50,
                            ]
                        ]);
                    }
                } catch (\Throwable $ocrEx) {
                    Log::warning('Chatbot ReceiptOcrService invocation warning: ' . $ocrEx->getMessage());
                }

                $receiptAttachment['ocr_baseline'] = session('chatbot_ocr_baseline');

                // Cache in session so follow-up confirmations can utilize the uploaded receipt
                session(['chatbot_last_receipt' => $receiptAttachment]);
            } catch (\Throwable $fileEx) {
                Log::error('Chatbot receipt processing failed: ' . $fileEx->getMessage());
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to process receipt image: ' . $fileEx->getMessage(),
                ], 200);
            }
        }

        $history = session('chatbot_history', []);
        $sessionReceipt = session('chatbot_last_receipt');
        $uiMessages = session('chatbot_ui_messages', []);

        $userUiMessage = [
            'id' => (int) (microtime(true) * 1000),
            'sender' => 'user',
            'text' => $userMessage ?? 'Uploaded receipt image',
            'timestamp' => now()->format('h:i A'),
            'image_preview' => $receiptAttachment ? "data:{$receiptAttachment['mime_type']};base64,{$receiptAttachment['base64_data']}" : null,
            'action' => null,
        ];

        // Early Out-of-Scope Backend Interception (<50ms, zero AI tokens spent)
        if ($this->geminiService->isExplicitlyOutOfScope($userMessage ?? '', !empty($receiptAttachment))) {
            $refusal = "Maaf, saya ialah SmartClaim Assistant yang dikhususkan untuk urusan tuntutan perbelanjaan, semakan resit, elaun perjalanan (mileage), dan audit syarikat sahaja. Saya tidak dapat menjawab topik di luar skop sistem ini. Ada sebarang urusan tuntutan yang boleh saya bantu?

⚡ Tindakan: Semak status tuntutan saya
⚡ Tindakan: Saya mahu hantar tuntutan resit perbelanjaan
⚡ Tindakan: Saya mahu buat tuntutan elaun perjalanan (mileage)";

            $botUiMessage = [
                'id' => (int) (microtime(true) * 1000) + 1,
                'sender' => 'bot',
                'text' => $refusal,
                'timestamp' => now()->format('h:i A'),
                'action' => null,
                'is_error' => false,
            ];

            $uiMessages[] = $userUiMessage;
            $uiMessages[] = $botUiMessage;
            session(['chatbot_ui_messages' => $uiMessages]);

            return response()->json([
                'status' => 'success',
                'reply' => $refusal,
                'action_executed' => null,
            ]);
        }

        try {
            $result = $this->geminiService->chat(
                $history,
                $userMessage,
                $receiptAttachment,
                $sessionReceipt
            );

            // Retain sanitized conversation history in session
            session(['chatbot_history' => $result['history']]);

            $botUiMessage = [
                'id' => (int) (microtime(true) * 1000) + 1,
                'sender' => 'bot',
                'text' => $result['reply'],
                'timestamp' => now()->format('h:i A'),
                'action' => $result['action_executed'],
                'is_error' => false,
            ];

            $uiMessages[] = $userUiMessage;
            $uiMessages[] = $botUiMessage;
            session(['chatbot_ui_messages' => $uiMessages]);

            return response()->json([
                'status' => 'success',
                'reply' => $result['reply'],
                'action_executed' => $result['action_executed'],
            ]);
        } catch (\Throwable $e) {
            Log::error('ChatbotController chat invocation exception: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            $isTimeout = $e instanceof \Illuminate\Http\Client\ConnectionException
                || str_contains(strtolower($e->getMessage()), 'curl error 28');

            $errorMessage = $isTimeout
                ? 'The AI service took a little too long to respond while processing your request. Please try sending your message again.'
                : 'The AI assistant is temporarily unavailable. Please try again in a moment.';

            $botUiMessage = [
                'id' => (int) (microtime(true) * 1000) + 1,
                'sender' => 'bot',
                'text' => $errorMessage,
                'timestamp' => now()->format('h:i A'),
                'action' => null,
                'is_error' => true,
            ];

            $uiMessages[] = $userUiMessage;
            $uiMessages[] = $botUiMessage;
            session(['chatbot_ui_messages' => $uiMessages]);

            return response()->json([
                'status' => 'error',
                'message' => $errorMessage,
            ], 200);
        }
    }

    /**
     * Retrieve the current session's UI conversation turns and active receipt thumbnail.
     */
    public function getHistory(Request $request): JsonResponse
    {
        $uiMessages = session('chatbot_ui_messages', []);
        $sessionReceipt = session('chatbot_last_receipt');
        $receiptPreview = !empty($sessionReceipt['base64_data']) && !empty($sessionReceipt['mime_type'])
            ? "data:{$sessionReceipt['mime_type']};base64,{$sessionReceipt['base64_data']}"
            : null;

        return response()->json([
            'status' => 'success',
            'messages' => $uiMessages,
            'has_active_receipt' => !empty($sessionReceipt),
            'session_receipt_preview' => $receiptPreview,
        ]);
    }

    /**
     * Clear and reset the conversation history for the current session.
     */
    public function resetSession(Request $request): JsonResponse
    {
        $request->session()->forget(['chatbot_history', 'chatbot_last_receipt', 'chatbot_ui_messages', 'chatbot_pending_approval', 'chatbot_last_active', 'chatbot_ocr_baseline']);

        return response()->json([
            'status' => 'success',
            'message' => 'Chatbot conversation history reset successfully.',
        ]);
    }

    private function handleApprovalConfirmation(Request $request, string $userMessage): JsonResponse
    {
        $decision = (string) $request->input('approval_confirmation');
        $claimId = (int) $request->input('approval_confirmation_id');
        $pending = $request->session()->get('chatbot_pending_approval');
        $user = $request->user();
        $userId = (int) ($user->user_id ?? $user->id);
        $isMalay = isset($pending['language'])
            ? $pending['language'] === 'ms'
            : (bool) preg_match('/\b(sahkan|luluskan|batalkan|jangan|tuntutan|saya|batal|tu|aku)\b/i', $userMessage);

        if (!is_array($pending)
            || !in_array($pending['tool'] ?? null, ['pre_approve_claim', 'final_approve_claim'], true)
            || (int) ($pending['claim_id'] ?? 0) !== $claimId
            || (int) ($pending['user_id'] ?? 0) !== $userId
            || (now()->timestamp - (int) ($pending['created_at'] ?? 0)) > (int) config('claims.confirmation_timeout_seconds')) {
            $request->session()->forget('chatbot_pending_approval');
            $reply = $isMalay
                ? 'Pengesahan ini telah tamat tempoh. Sila minta semakan baharu sebelum meluluskan.'
                : 'This approval confirmation has expired. Please request a new review before approving.';
            $status = 'expired';
            $action = null;
        } elseif ($decision === 'cancel') {
            $request->session()->forget('chatbot_pending_approval');
            $reply = $isMalay ? "Dibatalkan. Tiada perubahan dibuat pada CLM-{$claimId}." : "Cancelled. No changes were made to CLM-{$claimId}.";
            $status = 'cancelled';
            $action = null;
        } else {
            $result = \Illuminate\Support\Facades\DB::transaction(function () use ($pending, $claimId) {
                $claim = Claim::lockForUpdate()->find($claimId);
                if (!$claim || (isset($pending['fingerprint']) && !hash_equals($pending['fingerprint'], hash('sha256', json_encode($claim->getAttributes()))))) {
                    return ['status' => 'expired', 'message' => 'Claim details changed after this preview. Request a new review before confirming.'];
                }
                return $this->actionService->executeAction($pending['tool'], $pending['args']);
            });
            $request->session()->forget('chatbot_pending_approval');
            $languagePrompt = $isMalay ? 'Sahkan CLM-' . $claimId : $userMessage;
            $reply = $this->geminiService->formatActionResponse($pending['tool'], $result, $languagePrompt);
            $status = $result['status'] ?? 'error';
            $action = [
                'tool' => $pending['tool'],
                'status' => $status,
                'label' => $status === 'success'
                    ? (($pending['tool'] === 'pre_approve_claim' ? 'Finance pre-approved ' : 'Manager approved ') . 'CLM-' . $claimId)
                    : ('Failed: ' . ($result['message'] ?? 'Approval could not be completed.')),
                'data' => $result,
            ];
        }

        $visibleUserMessage = $userMessage !== ''
            ? $userMessage
            : (($decision === 'confirm' ? 'Confirm approval for ' : 'Cancel approval for ') . 'CLM-' . $claimId);
        $now = now()->format('h:i A');
        $uiMessages = $request->session()->get('chatbot_ui_messages', []);
        $uiMessages[] = [
            'id' => (int) (microtime(true) * 1000),
            'sender' => 'user',
            'text' => $visibleUserMessage,
            'timestamp' => $now,
            'action' => null,
        ];
        $uiMessages[] = [
            'id' => (int) (microtime(true) * 1000) + 1,
            'sender' => 'bot',
            'text' => $reply,
            'timestamp' => $now,
            'action' => $action,
            'is_error' => $status === 'error' || $status === 'expired',
        ];
        $request->session()->put('chatbot_ui_messages', $uiMessages);

        $history = $request->session()->get('chatbot_history', []);
        $history[] = ['role' => 'user', 'parts' => [['text' => $visibleUserMessage]]];
        $history[] = ['role' => 'model', 'parts' => [['text' => $reply]]];
        $request->session()->put('chatbot_history', $history);

        return response()->json([
            'status' => 'success',
            'reply' => $reply,
            'action_executed' => $action,
            'confirmation_status' => $status,
        ]);
    }
}
