<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiChatbotService
{
    protected ?string $apiKey;
    protected string $model;
    protected string $fallbackModel;
    protected string $endpoint;
    protected ChatbotActionService $actionService;

    public function __construct(ChatbotActionService $actionService)
    {
        $this->actionService = $actionService;
        $this->apiKey = config('services.gemini.api_key');
        $this->model = config('services.gemini.model', 'gemini-3.8-flash');
        $this->fallbackModel = config('services.gemini.fallback_model', 'gemini-3.1-flash-lite');
        $this->endpoint = rtrim(config('services.gemini.endpoint', 'https://generativelanguage.googleapis.com/v1beta/models'), '/');
    }

    /**
     * Process conversational message and execute tool calls in a multi-turn chat.
     *
     * @param array $history Existing conversation history
     * @param string|null $userMessage Text prompt provided by user
     * @param array|null $receiptAttachment Uploaded receipt data (mime_type, base64_data, path, hash)
     * @param array|null $sessionReceipt Most recent receipt associated with conversation session
     * @return array [ 'reply' => string, 'history' => array, 'action_executed' => array|null ]
     */
    public function chat(array $history, ?string $userMessage, ?array $receiptAttachment = null, ?array $sessionReceipt = null): array
    {
        // Early Out-of-Scope Interception (Token-saving <50ms response)
        if ($this->isExplicitlyOutOfScope($userMessage ?? '', !empty($receiptAttachment))) {
            $refusal = "Maaf, saya ialah SmartClaim Assistant yang dikhususkan untuk urusan tuntutan perbelanjaan, semakan resit, elaun perjalanan (mileage), dan audit syarikat sahaja. Saya tidak dapat menjawab topik di luar skop sistem ini. Ada sebarang urusan tuntutan yang boleh saya bantu?

⚡ Tindakan: Semak status tuntutan saya
⚡ Tindakan: Saya mahu hantar tuntutan resit perbelanjaan
⚡ Tindakan: Saya mahu buat tuntutan elaun perjalanan (mileage)";

            return [
                'reply' => $refusal,
                'history' => $history,
                'action_executed' => null,
            ];
        }

        if ($this->isAmbiguousApprovalRequest($userMessage ?? '')) {
            $reply = $this->approvalClarificationReply($userMessage ?? '');
            $history[] = ['role' => 'user', 'parts' => [['text' => (string) $userMessage]]];
            $history[] = ['role' => 'model', 'parts' => [['text' => $reply]]];

            return ['reply' => $reply, 'history' => $history, 'action_executed' => null];
        }

        if ($this->isMonthlyBudgetQuery($userMessage ?? '')) {
            $actionResult = $this->actionService->executeAction('check_monthly_budget', []);
            $reply = $this->formatActionResponse('check_monthly_budget', $actionResult, $userMessage);
            $history[] = ['role' => 'user', 'parts' => [['text' => (string) $userMessage]]];
            $history[] = ['role' => 'model', 'parts' => [['text' => $reply]]];

            return [
                'reply' => $reply,
                'history' => $history,
                'action_executed' => [
                    'tool' => 'check_monthly_budget',
                    'status' => $actionResult['status'] ?? 'error',
                    'label' => $this->getActionLabel('check_monthly_budget', $actionResult),
                    'data' => $actionResult,
                ],
            ];
        }

        if (empty($this->apiKey)) {
            return [
                'reply' => "The Gemini API key is not configured in the system environment (`GEMINI_API_KEY`). Please contact your system administrator or set the key in `.env`.",
                'history' => $history,
                'action_executed' => null,
            ];
        }

        $user = Auth::user();
        $userParts = [];

        // Support multimodal receipt processing via inlineData
        if (!empty($receiptAttachment) && !empty($receiptAttachment['base64_data'])) {
            $userParts[] = [
                'inlineData' => [
                    'mimeType' => $receiptAttachment['mime_type'] ?? 'image/jpeg',
                    'data' => $receiptAttachment['base64_data'],
                ],
            ];
        }

        $ocrBaseline = $receiptAttachment['ocr_baseline'] ?? session('chatbot_ocr_baseline');
        $ocrContext = '';
        if (!empty($ocrBaseline) && !empty($ocrBaseline['raw_text'])) {
            $rawSample = addslashes(substr($ocrBaseline['raw_text'], 0, 1500));
            $ocrContext = "\n\n[Google Cloud Vision OCR Grounding Context]:\n"
                . "- Detected OCR Raw Text:\n\"\"\"{$rawSample}\"\"\"\n"
                . (!empty($ocrBaseline['ocr_merchant']) ? "- Extracted Merchant: {$ocrBaseline['ocr_merchant']}\n" : '')
                . (!empty($ocrBaseline['ocr_amount']) ? "- Extracted Total: RM " . number_format((float) $ocrBaseline['ocr_amount'], 2) . "\n" : '')
                . (!empty($ocrBaseline['ocr_date']) ? "- Extracted Date: {$ocrBaseline['ocr_date']}\n" : '')
                . (!empty($ocrBaseline['predicted_category']) ? "- TF-IDF Baseline Category: {$ocrBaseline['predicted_category']}\n" : '')
                . "- Grounding Directive: Use this OCR baseline to anchor your recognition of merchant, date, amount, and category accurately.";
        }

        $promptText = trim((string) $userMessage);
        if ($promptText !== '') {
            $userParts[] = [
                'text' => $promptText . $ocrContext,
            ];
        } elseif (!empty($receiptAttachment)) {
            $userParts[] = [
                'text' => 'Please analyze this uploaded receipt image. Extract the merchant name, transaction date (YYYY-MM-DD), total amount (in RM / MYR), and recommended expense category. Summarize the findings concisely and ask if I would like to submit this claim.' . $ocrContext,
            ];
        }

        if (empty($userParts)) {
            return [
                'reply' => 'Please provide a message or attach a receipt image to proceed.',
                'history' => $history,
                'action_executed' => null,
            ];
        }

        // Early Out-of-Scope Interception (Token-saving <50ms response)
        if ($this->isExplicitlyOutOfScope($userMessage ?? '', !empty($receiptAttachment))) {
            $refusal = "Maaf, saya ialah SmartClaim Assistant yang dikhususkan untuk urusan tuntutan perbelanjaan, semakan resit, elaun perjalanan (mileage), dan audit syarikat sahaja. Saya tidak dapat menjawab topik di luar skop sistem ini. Ada sebarang urusan tuntutan yang boleh saya bantu?\n\n⚡ Tindakan: Semak status tuntutan saya\n⚡ Tindakan: Saya mahu hantar tuntutan resit perbelanjaan\n⚡ Tindakan: Saya mahu buat tuntutan elaun perjalanan (mileage)";

            return [
                'reply' => $refusal,
                'history' => $history,
                'action_executed' => null,
            ];
        }

        // Append current user message turn to conversation history
        $history[] = [
            'role' => 'user',
            'parts' => $userParts,
        ];

        // Format history for Gemini API: remove non-standard client metadata
        $sanitizedHistory = $this->sanitizeHistoryForApi($history);

        $systemInstruction = $this->buildSystemInstruction($user, $userMessage);
        $tools = $this->getToolsDeclaration();

        $activeModel = $this->model;
        if (!empty($this->fallbackModel) && \Illuminate\Support\Facades\Cache::has('gemini_quota_exhausted_' . $this->model)) {
            $activeModel = $this->fallbackModel;
        }
        $url = "{$this->endpoint}/{$activeModel}:generateContent?key={$this->apiKey}";

        $payload = [
            'contents' => $sanitizedHistory,
            'systemInstruction' => [
                'parts' => [
                    ['text' => $systemInstruction],
                ],
            ],
            'tools' => $tools,
            'generationConfig' => $this->buildGenerationConfig($activeModel),
        ];

        try {
            $response = Http::timeout(45)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])
                ->withOptions([
                    'curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]
                ])
                ->post($url, $payload);

            // Resilient Fallback: If primary model hits 429 quota or 503 high-demand, attempt fallback model
            if ($response->failed() && in_array($response->status(), [429, 503]) && !empty($this->fallbackModel) && $this->fallbackModel !== $activeModel) {
                if ($response->status() === 429) {
                    \Illuminate\Support\Facades\Cache::put('gemini_quota_exhausted_' . $activeModel, true, now()->addMinutes(15));
                }
                Log::warning("Gemini primary model '{$activeModel}' returned HTTP {$response->status()}. Attempting resilient fallback to '{$this->fallbackModel}'. Error: " . $response->body());
                $activeModel = $this->fallbackModel;
                $url = "{$this->endpoint}/{$activeModel}:generateContent?key={$this->apiKey}";
                $payload['generationConfig'] = $this->buildGenerationConfig($activeModel);
                $response = Http::timeout(45)
                    ->withHeaders([
                        'Content-Type' => 'application/json',
                        'Accept' => 'application/json',
                    ])
                    ->withOptions([
                        'curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]
                    ])
                    ->post($url, $payload);

                if ($response->failed()) {
                    $this->logApiError('Gemini API Fallback Error', $response);
                }
            }

            if ($response->failed()) {
                $statusCode = $response->status();
                $this->logApiError('Gemini API Error', $response);

                $errorData = $response->json();
                $apiErrorMsg = $errorData['error']['message'] ?? null;

                $userFriendlyReply = match ($statusCode) {
                    400 => "Request format issue with Gemini AI: " . ($apiErrorMsg ?? 'Invalid schema parameters or bad request.'),
                    403 => "Gemini API authorization failed. Please verify your GEMINI_API_KEY configuration.",
                    404 => "The configured model '{$this->model}' was not found. " . ($apiErrorMsg ?? 'Please check GEMINI_MODEL in .env.'),
                    429 => "Gemini API rate limit reached. Please wait a moment before trying again.",
                    503 => "The Gemini AI service is temporarily experiencing high traffic. Please try again in a moment.",
                    default => "Unable to communicate with Gemini AI (" . ($apiErrorMsg ?? "HTTP {$statusCode}") . "). Please try again later.",
                };

                return [
                    'reply' => $userFriendlyReply,
                    'history' => $history,
                    'action_executed' => null,
                ];
            }

            $responseData = $response->json();
            $candidate = $responseData['candidates'][0] ?? null;

            if (!$candidate || empty($candidate['content']['parts'])) {
                Log::warning('Gemini API returned empty candidate content: ' . json_encode($responseData));
                return [
                    'reply' => "I did not receive a readable response from Gemini. Please try again.",
                    'history' => $history,
                    'action_executed' => null,
                ];
            }

            $modelParts = $candidate['content']['parts'];
            $functionCallPart = null;

            foreach ($modelParts as $part) {
                if (isset($part['functionCall']) || isset($part['function_call'])) {
                    $functionCallPart = $part['functionCall'] ?? $part['function_call'];
                    break;
                }
            }

            // If Gemini executed a Function Call tool invocation
            if ($functionCallPart) {
                $toolName = $functionCallPart['name'];
                $toolArgs = $functionCallPart['args'] ?? [];

                // Approval mutations always pause for a user confirmation in the widget.
                $activeReceipt = $receiptAttachment ?? $sessionReceipt;
                if (in_array($toolName, ['pre_approve_claim', 'final_approve_claim'], true)) {
                    $explicitClaimId = $this->explicitClaimId($userMessage ?? '');
                    if ($explicitClaimId !== null) {
                        // Honor the ID the user actually typed; never let the model substitute a nearby list item.
                        $toolArgs['claim_id'] = $explicitClaimId;
                    }
                    $actionResult = $explicitClaimId !== null
                        ? $this->actionService->previewApprovalAction($toolName, $toolArgs)
                        : ['status' => 'clarification_required', 'message' => $this->approvalClarificationReply($userMessage ?? '')];
                    if (($actionResult['status'] ?? null) === 'confirmation_required') {
                        $language = $this->isMalayMessage($userMessage ?? '') ? 'ms' : 'en';
                        $actionResult['language'] = $language;
                        $currentUser = Auth::user();
                        session(['chatbot_pending_approval' => [
                            'tool' => $toolName,
                            'args' => $actionResult['args'],
                            'claim_id' => (int) $actionResult['claim_id'],
                            'user_id' => (int) ($currentUser->user_id ?? $currentUser->id),
                            'language' => $language,
                            'fingerprint' => $actionResult['fingerprint'],
                            'created_at' => now()->timestamp,
                        ]]);
                    }
                } else {
                    $actionResult = $this->actionService->executeAction($toolName, $toolArgs, $activeReceipt);
                }

                // Append model's tool call turn to history (preserving thoughts and thoughtSignature for Gemini 3)
                $normalizedModelParts = [];
                foreach ($candidate['content']['parts'] as $candidatePart) {
                    if (isset($candidatePart['functionCall']) && is_array($candidatePart['functionCall']['args'] ?? null) && empty($candidatePart['functionCall']['args'])) {
                        $candidatePart['functionCall']['args'] = (object) [];
                    }
                    $normalizedModelParts[] = $candidatePart;
                }

                $modelTurn = [
                    'role' => 'model',
                    'parts' => $normalizedModelParts,
                ];
                $history[] = $modelTurn;
                $sanitizedHistory[] = $modelTurn;

                // Append user's tool response turn to history
                $functionResponsePayload = [
                    'name' => $toolName,
                    'response' => [
                        'name' => $toolName,
                        'content' => $actionResult,
                    ],
                ];
                if (!empty($functionCallPart['id'])) {
                    $functionResponsePayload['id'] = $functionCallPart['id'];
                }

                $functionResponseTurn = [
                    'role' => 'user',
                    'parts' => [
                        [
                            'functionResponse' => $functionResponsePayload,
                        ],
                    ],
                ];
                $history[] = $functionResponseTurn;
                $sanitizedHistory[] = $functionResponseTurn;

                // Use the trusted action result directly. A second model turn used to
                // replace useful results with generic or invented summaries.
                $conversationalReply = $this->formatActionResponse($toolName, $actionResult, $userMessage);

                // Add model's final conversational reply to history
                $history[] = [
                    'role' => 'model',
                    'parts' => [
                        ['text' => $conversationalReply],
                    ],
                ];

                $actionBadge = ($actionResult['status'] ?? null) === 'clarification_required'
                    ? null
                    : [
                        'tool' => $toolName,
                        'status' => $actionResult['status'] ?? 'completed',
                        'label' => $this->getActionLabel($toolName, $actionResult),
                        'data' => $actionResult,
                    ];

                return [
                    'reply' => $conversationalReply,
                    'history' => $history,
                    'action_executed' => $actionBadge,
                ];
            }

            // Normal conversational text reply without tool invocation
            $replyTexts = [];
            foreach ($modelParts as $part) {
                if (!empty($part['text'])) {
                    $replyTexts[] = $part['text'];
                }
            }

            $finalReply = !empty($replyTexts)
                ? implode("\n\n", $replyTexts)
                : "I processed your request, but received no text output.";

            $history[] = [
                'role' => 'model',
                'parts' => [
                    ['text' => $finalReply],
                ],
            ];

            return [
                'reply' => $finalReply,
                'history' => $history,
                'action_executed' => null,
            ];

        } catch (\Throwable $e) {
            Log::error('GeminiChatbotService Exception: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            $isTimeout = $e instanceof ConnectionException
                || str_contains(strtolower($e->getMessage()), 'curl error 28')
                || str_contains(strtolower($e->getMessage()), 'timed out');

            $errorMessage = $isTimeout
                ? "The AI service took a little too long to respond while processing your request. Please try sending your message again."
                : "I encountered an error connecting to the Gemini AI service (" . $e->getMessage() . "). Please try again in a moment.";

            return [
                'reply' => $errorMessage,
                'history' => $history,
                'action_executed' => null,
            ];
        }
    }

    /**
     * Build generationConfig payload conditionally based on active model support.
     * Only gemini-3.8-flash and gemini-3.1-flash-lite strictly belong to Gemini 3 Flash models supporting thinkingBudget: 0.
     * Non-3 or models like gemini-3.5-flash-lite / gemini-2.5-flash reject thinkingConfig with HTTP 400.
     */
    /**
     * Check if a user message is blatantly outside the scope of expense claims,
     * receipt scanning, mileage allowance, and corporate operations.
     *
     * @param string $message
     * @param bool $hasImage
     * @return bool
     */
    protected function isMalayMessage(string $message): bool
    {
        return (bool) preg_match('/\b(tindakan|tuntut|tuntutan|resit|semak|bantu|saya|aku|nak|buat|baki|bajet|kenderaan|kereta|syarikat|elaun|petrol|minyak|mohon|sahkan|luluskan|lulus|tu|itu|ni|brp|berapa|kenapa|boleh|motor|motosikal)\b/i', trim($message));
    }

    protected function isAmbiguousApprovalRequest(string $message): bool
    {
        return (bool) preg_match('/\b(approve|pre[- ]approve|final[- ]approve|luluskan|pra[- ]luluskan)\b/i', $message)
            && !$this->containsExplicitClaimId($message);
    }

    protected function isMonthlyBudgetQuery(string $message): bool
    {
        return (bool) preg_match('/\b(budget|bajet)\b/i', $message)
            && (bool) preg_match('/\b(month|monthly|bulanan|mtd|remaining|balance|baki|utili[sz]ation|spent|spend|had|limit)\b/i', $message);
    }

    protected function containsExplicitClaimId(string $message): bool
    {
        return $this->explicitClaimId($message) !== null;
    }

    protected function explicitClaimId(string $message): ?int
    {
        preg_match_all('/\bCLM[\s-]*(\d+)\b/i', $message, $matches);
        $ids = array_values(array_unique(array_map('intval', $matches[1] ?? [])));

        return count($ids) === 1 ? $ids[0] : null;
    }

    protected function approvalClarificationReply(string $message): string
    {
        return $this->isMalayMessage($message)
            ? 'Tuntutan yang mana? Sila nyatakan nombor baucar penuh, contohnya **CLM-19**, sebelum saya menyediakan pratonton kelulusan.'
            : 'Which claim do you mean? Please specify the exact voucher ID, for example **CLM-19**, before I prepare an approval preview.';
    }

    protected function translateClaimStatus(string $status): string
    {
        return match ($status) {
            'Pending' => 'Menunggu semakan',
            'Pre-Approved' => 'Pra-diluluskan',
            'Pending Manager' => 'Menunggu kelulusan pengurus',
            'Approved' => 'Diluluskan',
            'Rejected' => 'Ditolak',
            'Reimbursed' => 'Dibayar balik',
            'REVISION_REQUIRED' => 'Perlu pembetulan',
            'Cancelled', 'CANCELLED', 'Withdrawn' => 'Dibatalkan',
            default => $status,
        };
    }

    protected function appendMileageRatesWhenRequested(string $reply, string $message, bool $isMalay): string
    {
        $asksRate = preg_match('/\b(rate|kadar|brp|berapa|how much|per\s?km|mileage|elaun)\b/i', $message);
        $mentionsVehicleOrClaim = preg_match('/\b(car|kereta|motorcycle|motosikal|motor|claim|tuntutan)\b/i', $message);
        if (!$asksRate || !$mentionsVehicleOrClaim) {
            return $reply;
        }

        $rates = \App\Models\MileageRate::query()->orderBy('vehicle_type')->get();
        if ($rates->isEmpty()) {
            return $reply . "\n" . ($isMalay ? 'Kadar mileage belum dikonfigurasikan.' : 'No mileage rates are configured.');
        }

        $formattedRates = $rates->map(function ($rate) use ($isMalay) {
            $type = $rate->vehicle_type;
            if ($isMalay) {
                $type = match (strtolower($type)) {
                    'car' => 'Kereta',
                    'motorcycle', 'motor' => 'Motosikal',
                    default => $type,
                };
            }
            return $type . ' RM ' . number_format((float) $rate->rate, 2) . '/km';
        })->implode('; ');

        return $reply . "\n" . ($isMalay ? 'Kadar mileage semasa: ' : 'Current mileage rates: ') . $formattedRates . '.';
    }

    public function isExplicitlyOutOfScope(string $message, bool $hasImage = false): bool
    {
        if ($hasImage) {
            return false; // Always process receipt images
        }

        $trimmed = trim($message);
        if ($trimmed === '') {
            return false;
        }

        // Never intercept messages containing core claim / expense terminology
        $claimKeywordsPattern = '/\b(claim|tuntut|tuntutan|resit|receipt|mileage|elaun|perjalanan|bajet|budget|petrol|fuel|refuel|minyak|kenderaan|vehicle|plate|kereta|car|motor|van|lulus|approve|approval|audit|semak|check|status|clm|voucher|disburse|reimburse|rm|biaya|expense|perbelanjaan)\b/i';
        if (preg_match($claimKeywordsPattern, $trimmed)) {
            return false;
        }

        // 1. Coding / Programming requests
        $codingPatterns = [
            '/\b(write|create|buat|tulis|generate|solve|kod|coding|code)\b.*\b(python|javascript|typescript|php|java|c\+\+|c#|ruby|golang|rust|leetcode|algorithm|function|script|regex|sql query|html|css)\b/i',
            '/\b(python|javascript|typescript|php|java|c\+\+|leetcode|algorithm)\b.*\b(code|function|solve|script|programming)\b/i',
            '/\b(write python code|buat function javascript|solve leetcode|debug this code|coding tutorial)\b/i',
        ];

        // 2. General recipes / cooking
        $cookingPatterns = [
            '/\b(resepi|recipe|cara masak|how to cook|resep|bahan masakan|cara buat kuih|resepi rendang|resepi kek|cara buat kek|menu masakan)\b/i',
        ];

        // 3. Trivia, politics, gaming, sports, crypto, creative writing
        $triviaPatterns = [
            '/\b(siapa presiden|who is the president|perdana menteri|prime minister|who won|siapa menang)\b/i',
            '/\b(crypto price|harga crypto|harga bitcoin|bitcoin price|ethereum|dogecoin|crypto market)\b/i',
            '/\b(lirik lagu|song lyrics|chord gitar|chord guitar)\b/i',
            '/\b(tulis puisi|tulis sajak|skrip drama|write a poem|write a story|cerita dongeng|teka-teki|cerita lawak|tell me a joke)\b/i',
            '/\b(skor bola|football score|premier league|jadual perlawanan|main game|cheat code)\b/i',
        ];

        $allOutOfScopePatterns = array_merge($codingPatterns, $cookingPatterns, $triviaPatterns);

        foreach ($allOutOfScopePatterns as $pattern) {
            if (preg_match($pattern, $trimmed)) {
                return true;
            }
        }

        return false;
    }

    public function buildGenerationConfig(string $model): array
    {
        $config = [
            'temperature' => 0.1,
            'maxOutputTokens' => 1024,
        ];

        $supportedThinkingModels = ['gemini-3.8-flash', 'gemini-3.1-flash-lite'];
        if (in_array(strtolower(trim($model)), $supportedThinkingModels, true)) {
            $config['thinkingConfig'] = [
                'thinkingBudget' => 0,
            ];
        }

        return $config;
    }

    /** Format structured action results without asking the model to summarize them. */
    public function formatActionResponse(string $toolName, array $result, ?string $userMessage = null): string
    {
        if (($result['status'] ?? null) !== 'success' && ($result['status'] ?? null) !== 'confirmation_required') {
            return (string) ($result['message'] ?? 'I could not complete that action. Please check the claim and try again.');
        }

        $isMalay = $this->isMalayMessage((string) $userMessage);
        $voucher = $result['voucher_no'] ?? (!empty($result['claim_id']) ? 'CLM-' . $result['claim_id'] : null);

        if (($result['status'] ?? null) === 'confirmation_required') {
            $risk = isset($result['risk_score']) ? ($isMalay ? 'Skor risiko: ' : 'Risk score: ') . (int) $result['risk_score'] . '/100.' : '';
            $policy = !empty($result['is_policy_violation'])
                ? ($isMalay ? 'Flag dasar: ' : 'Policy flag: ') . ($result['policy_violation_reason'] ?: ($isMalay ? 'Semakan diperlukan.' : 'Review required.'))
                : ($isMalay ? 'Tiada pelanggaran dasar direkodkan.' : 'No policy violation is recorded.');
            if ($isMalay) {
                $currentStatus = $this->translateClaimStatus((string) $result['current_status']);
                $newStatus = $this->translateClaimStatus((string) $result['new_status']);
                return "Sila semak sebelum meluluskan **{$voucher}**: {$result['merchant_name']}, RM " . number_format((float) $result['amount'], 2) . ". Status semasa: {$currentStatus}. {$risk} {$policy}\nCatatan dicadangkan: {$result['notes']}\nPilih **Sahkan** untuk menukar status kepada {$newStatus}, atau pilih **Batal**. Tiada perubahan dibuat lagi.";
            }

            return "Review before approving **{$voucher}**: {$result['merchant_name']}, RM " . number_format((float) $result['amount'], 2) . ". Current status: {$result['current_status']}. {$risk} {$policy}\nProposed notes: {$result['notes']}\nChoose **Confirm** to change the status to {$result['new_status']}, or **Cancel**. No change has been made yet.";
        }

        if ($toolName === 'check_claim_status') {
            $claims = [];
            if (!empty($result['claim']) && is_array($result['claim'])) {
                $claims[] = $result['claim'];
            } elseif (!empty($result['claims']) && is_array($result['claims'])) {
                $claims = $result['claims'];
            }

            if (!$claims) {
                return $isMalay ? 'Tiada rekod tuntutan untuk dipaparkan.' : 'There are no claim records to show.';
            }

            $lines = [];
            foreach ($claims as $claim) {
                $id = $claim['voucher_no'] ?? ('CLM-' . ($claim['claim_id'] ?? ''));
                $merchant = $claim['merchant_name'] ?? 'Merchant not recorded';
                $amount = number_format((float) ($claim['amount'] ?? 0), 2);
                $status = $claim['status'] ?? 'Unknown';
                if ($isMalay) {
                    $status = match ($status) {
                        'Pending' => 'Menunggu semakan',
                        'Pre-Approved' => 'Pra-diluluskan',
                        'Pending Manager' => 'Menunggu kelulusan pengurus',
                        'Approved' => 'Diluluskan',
                        'Rejected' => 'Ditolak',
                        'Reimbursed' => 'Dibayar balik',
                        default => $status,
                    };
                }
                $date = $claim['transaction_date'] ?? $claim['date'] ?? null;
                $claimant = !empty($claim['claimant_name']) ? ' (' . $claim['claimant_name'] . ')' : '';
                $line = $isMalay
                    ? "- **{$id}**: RM {$amount} di {$merchant}" . ($date ? " ({$date})" : '') . " — **{$status}**{$claimant}"
                    : "- **{$id}**: RM {$amount} at {$merchant}" . ($date ? " ({$date})" : '') . " — **{$status}**{$claimant}";
                if (isset($claim['risk_score'])) {
                    $line .= ($isMalay ? ' · Risiko ' : ' · Risk ') . (int) $claim['risk_score'];
                }
                if (!empty($claim['policy_violation_reason'])) {
                    $line .= ($isMalay ? ' · Dasar: ' : ' · Policy: ') . $claim['policy_violation_reason'];
                }
                $fraudFlags = $claim['fraud_flags'] ?? [];
                if (is_string($fraudFlags)) {
                    $fraudFlags = json_decode($fraudFlags, true) ?: [$fraudFlags];
                }
                $reason = trim((string) ($claim['policy_violation_reason'] ?? ''));
                if ($reason === '' && is_array($fraudFlags)) {
                    $reason = implode('; ', array_filter(array_map(function ($flag) use ($isMalay) {
                        if (!is_array($flag)) return (string) $flag;
                        if (($flag['severity'] ?? '') === 'INFO') return '';
                        $description = (string) ($flag['description'] ?? $flag['title'] ?? $flag['flag_type'] ?? '');
                        $parts = explode(' / ', $description, 2);
                        return $isMalay ? ($parts[1] ?? $parts[0]) : $parts[0];
                    }, $fraudFlags)));
                }
                $isFlagged = !empty($claim['is_policy_violation']) || (int) ($claim['risk_score'] ?? 0) >= 50 || $reason !== '';
                if ($isFlagged && $reason === '') {
                    $line .= $isMalay
                        ? ' · Sebab flag tidak direkodkan (skor risiko ' . (int) ($claim['risk_score'] ?? 0) . '/100)'
                        : ' · No flag reason recorded (risk score ' . (int) ($claim['risk_score'] ?? 0) . '/100)';
                } elseif ($isFlagged && empty($claim['policy_violation_reason']) && $reason !== '') {
                    $line .= ($isMalay ? ' · Sebab flag: ' : ' · Flag reason: ') . $reason;
                }
                $lines[] = $line;
            }

            $filter = $result['status_filter'] ?? null;
            $lead = $isMalay
                ? match ($filter) {
                    'ready_for_payout' => 'Tuntutan yang diluluskan dan menunggu pembayaran:',
                    'pending_review' => 'Tuntutan yang menunggu semakan:',
                    'flagged' => 'Tuntutan yang ditandakan untuk perhatian:',
                    'recent' => 'Tuntutan terkini:',
                    default => 'Butiran tuntutan:',
                }
                : match ($filter) {
                    'ready_for_payout' => 'Approved claims awaiting payout:',
                    'pending_review' => 'Claims awaiting review:',
                    'flagged' => 'Claims flagged for attention:',
                    'recent' => 'Recent claims:',
                    default => 'Claim details:',
                };
            $reply = $lead . "\n" . implode("\n", $lines);
            return $this->appendMileageRatesWhenRequested($reply, (string) $userMessage, $isMalay);
        }

        if ($toolName === 'check_monthly_budget') {
            $rows = $result['budgets'] ?? [];
            if (!$rows) {
                return $isMalay ? 'Tiada polisi had bajet bulanan yang aktif untuk dipaparkan.' : 'No active monthly budget policies are configured.';
            }

            $isCompanyScope = ($result['scope'] ?? 'personal') === 'company';
            $lead = $isMalay
                ? ($isCompanyScope ? 'Ringkasan perbelanjaan syarikat setakat ' : 'Baki bajet peribadi setakat ') . ($result['month'] ?? '') . ':'
                : ($isCompanyScope ? 'Company month-to-date spending as of ' : 'Personal month-to-date budget as of ') . ($result['month'] ?? '') . ':';
            if ($isCompanyScope) {
                $lead .= $isMalay
                    ? ' had gabungan dikira daripada ' . (int) ($result['staff_count'] ?? 0) . ' staf aktif.'
                    : ' combined limits are calculated from ' . (int) ($result['staff_count'] ?? 0) . ' active staff.';
            }

            $lines = [];
            foreach ($rows as $row) {
                $spent = number_format((float) ($row['spent'] ?? 0), 2);
                $limit = number_format((float) ($row['monthly_limit'] ?? 0), 2);
                $remaining = number_format((float) ($row['remaining'] ?? 0), 2);
                $category = $row['category'] ?? ($isMalay ? 'Kategori umum' : 'General');
                $spentLabel = $isMalay ? 'dibelanjakan' : 'spent';
                $remainingLabel = $isMalay ? 'baki' : 'remaining';
                $line = "- **{$category}**: RM {$spent} {$spentLabel} daripada RM {$limit}; RM {$remaining} {$remainingLabel}";
                if ((float) ($row['over_by'] ?? 0) > 0) {
                    $over = number_format((float) $row['over_by'], 2);
                    $line .= $isMalay ? " (melebihi had RM {$over})" : " (over limit by RM {$over})";
                } elseif (isset($row['utilization_percent'])) {
                    $line .= ' (' . number_format((float) $row['utilization_percent'], 1) . '%)';
                }
                $lines[] = $line;
            }

            $resetNote = $isMalay
                ? 'Had bulanan ditetapkan semula pada awal bulan berikutnya.'
                : 'Monthly limits reset at the start of next month.';
            return $lead . "\n" . implode("\n", $lines) . "\n" . $resetNote;
        }

        if ($toolName === 'pre_approve_claim') {
            $message = "Finance pre-approved **{$voucher}** for {$result['merchant_name']} (RM " . number_format((float) $result['amount'], 2) . "). Status: {$result['new_status']}. Notes: {$result['audit_notes']}";
            return $isMalay ? "Finance telah meluluskan audit **{$voucher}** untuk {$result['merchant_name']} (RM " . number_format((float) $result['amount'], 2) . "). Status: {$result['new_status']}. Catatan: {$result['audit_notes']}" : $message;
        }

        if ($toolName === 'final_approve_claim') {
            $message = "Manager approved **{$voucher}** for {$result['merchant_name']} (RM " . number_format((float) $result['amount'], 2) . "). Status: {$result['new_status']}. Remarks: {$result['approval_remarks']}";
            return $isMalay ? "Pengurus telah meluluskan **{$voucher}** untuk {$result['merchant_name']} (RM " . number_format((float) $result['amount'], 2) . "). Status: {$result['new_status']}. Catatan: {$result['approval_remarks']}" : $message;
        }

        if ($toolName === 'submit_claim') {
            $amount = number_format((float) ($result['amount'] ?? 0), 2);
            $merchant = $result['merchant_name'] ?? ($isMalay ? 'peniaga yang direkodkan' : 'the recorded merchant');
            if ($isMalay) {
                return "Tuntutan **{$voucher}** berjumlah RM {$amount} di {$merchant} telah dihantar. Status: Menunggu audit Finance.";
            }
            return "Submitted **{$voucher}** for RM {$amount} at {$merchant}. Status: Pending Finance audit.";
        }

        return (string) ($result['message'] ?? 'Your claim was submitted.');
    }

    /**
     * Log API errors with enhanced field-level diagnostics for HTTP 400 Bad Request responses.
     */
    protected function logApiError(string $context, \Illuminate\Http\Client\Response $response): void
    {
        $statusCode = $response->status();
        $rawBody = $response->body();
        $errorData = $response->json();

        if ($statusCode === 400 && !empty($errorData['error'])) {
            $failedFields = [];
            $details = $errorData['error']['details'] ?? [];

            if (is_array($details)) {
                foreach ($details as $detail) {
                    if (!empty($detail['fieldViolations']) && is_array($detail['fieldViolations'])) {
                        foreach ($detail['fieldViolations'] as $violation) {
                            $field = $violation['field'] ?? 'unknown_field';
                            $desc = $violation['description'] ?? 'invalid argument';
                            $failedFields[] = "{$field} ({$desc})";
                        }
                    } elseif (!empty($detail['description'])) {
                        $failedFields[] = $detail['description'];
                    }
                }
            }

            $errorMessage = $errorData['error']['message'] ?? 'Invalid argument';
            if (empty($failedFields)) {
                $failedFields[] = $errorMessage;
            }

            $failedFieldsStr = implode(', ', $failedFields);
            Log::error("{$context} [HTTP 400 Invalid Argument] - Field(s) failed: [{$failedFieldsStr}]. Response: {$rawBody}");
        } else {
            Log::error("{$context} [{$statusCode}]: {$rawBody}");
        }
    }

    /**
     * Provide function calling tool declarations strictly adhering to standard OpenAPI types in lowercase.
     */
    public function getToolsDeclaration(): array
    {
        return [
            [
                'functionDeclarations' => [
                    [
                        'name' => 'submit_claim',
                        'description' => 'Submit a new official expense claim reimbursement request for the authenticated staff user.',
                        'parameters' => [
                            'type' => 'object',
                            'properties' => [
                                'category' => [
                                    'type' => 'string',
                                    'description' => 'Expense category (e.g., Meals & Entertainment, Office Supplies, Travel, Accommodations, Fuel / Automotive, Utilities).',
                                ],
                                'amount' => [
                                    'type' => 'number',
                                    'description' => 'The numeric total amount of the claim in Malaysian Ringgit (MYR / RM).',
                                ],
                                'merchant_name' => [
                                    'type' => 'string',
                                    'description' => 'The merchant, vendor, or store name where the transaction occurred.',
                                ],
                                'receipt_date' => [
                                    'type' => 'string',
                                    'description' => 'The transaction date formatted as YYYY-MM-DD.',
                                ],
                                'description' => [
                                    'type' => 'string',
                                    'description' => 'Business purpose or justification for the expenditure.',
                                ],
                                'vehicle_plate' => [
                                    'type' => 'string',
                                    'description' => 'Vehicle registration plate number for Fuel / Automotive / Mileage expenses (e.g., "JKE 1234" or "VCE 2024"). Required for fuel and fleet claims.',
                                ],
                                'vehicle_id' => [
                                    'type' => 'number',
                                    'description' => 'Optional numeric ID of the registered vehicle.',
                                ],
                                'claim_type' => [
                                    'type' => 'string',
                                    'description' => 'Type of claim: "Receipt" or "Mileage".',
                                ],
                                'origin' => [
                                    'type' => 'string',
                                    'description' => 'Start location or origin address for mileage travel allowance claims.',
                                ],
                                'destination' => [
                                    'type' => 'string',
                                    'description' => 'End location or destination address for mileage travel allowance claims.',
                                ],
                                'mileage_km' => [
                                    'type' => 'number',
                                    'description' => 'Driving distance in kilometers for mileage allowance claims.',
                                ],
                                'proof_of_travel' => [
                                    'type' => 'string',
                                    'description' => 'Path or reference to uploaded route screenshot proof of travel.',
                                ],
                            ],
                            'required' => ['category', 'amount', 'merchant_name', 'description'],
                        ],
                    ],
                    [
                        'name' => 'check_monthly_budget',
                        'description' => 'Read the current month-to-date claim spend and remaining amount against active monthly category limits. Staff see only their own usage; Finance and Managers see company totals against the combined active-staff caps. Use this for monthly budget balance or utilization questions.',
                        'parameters' => [
                            'type' => 'object',
                            'properties' => [
                                'language' => [
                                    'type' => 'string',
                                    'description' => 'Language code for the answer, such as en or ms.',
                                ],
                            ],
                        ],
                    ],
                    [
                        'name' => 'check_claim_status',
                        'description' => 'Check the status and details of expense claims. Staff can check their own submissions. Finance and Managers can inspect any claim by ID or view recent submissions.',
                        'parameters' => [
                            'type' => 'object',
                            'properties' => [
                                'claim_id' => [
                                    'type' => 'string',
                                    'description' => 'Optional numeric ID of the claim voucher (e.g., 14 or CLM-14). If omitted, retrieves recent claims.',
                                ],
                                'language' => [
                                    'type' => 'string',
                                    'description' => 'Optional language code or name (e.g. "en" or "ms"). Defaults to caller language.',
                                ],
                                'status_filter' => [
                                    'type' => 'string',
                                    'enum' => ['pending_review', 'ready_for_payout', 'flagged', 'recent'],
                                    'description' => 'Optional queue view for Finance and Managers: pending_review, ready_for_payout (Manager-approved and not paid), flagged, or recent. Staff remain limited to their own claims.',
                                ],
                            ],
                        ],
                    ],
                    [
                        'name' => 'pre_approve_claim',
                        'description' => 'Finance role action: Audit and pre-approve a pending claim, escalating it to executive management for final sign-off.',
                        'parameters' => [
                            'type' => 'object',
                            'properties' => [
                                'claim_id' => [
                                    'type' => 'string',
                                    'description' => 'The numeric ID of the claim to pre-approve (e.g., 14 or CLM-14).',
                                ],
                                'audit_notes' => [
                                    'type' => 'string',
                                    'description' => 'Audit remarks or verification notes from the Finance desk.',
                                ],
                            ],
                            'required' => ['claim_id'],
                        ],
                    ],
                    [
                        'name' => 'final_approve_claim',
                        'description' => 'Manager role action: Grant final executive authorization on a claim voucher for finance disbursement.',
                        'parameters' => [
                            'type' => 'object',
                            'properties' => [
                                'claim_id' => [
                                    'type' => 'string',
                                    'description' => 'The numeric ID of the claim to approve (e.g., 14 or CLM-14).',
                                ],
                                'approval_remarks' => [
                                    'type' => 'string',
                                    'description' => 'Executive approval comments or remarks.',
                                ],
                            ],
                            'required' => ['claim_id'],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Build contextual system instruction tailored to the authenticated user and role.
     */
    protected function buildSystemInstruction(?User $user, ?string $userMessage = null): string
    {
        $isMalay = false;
        if (!empty($userMessage)) {
            $trimmedUser = trim($userMessage);
            $isMalay = str_starts_with($trimmedUser, '⚡ Tindakan:')
                || (bool) preg_match('/(tindakan|tuntut|tuntutan|resit|semak|bantu|saya|nak|buat|baki|hari ini|esok|semalam|apa khabar|selamat pagi|selamat petang|terima kasih|kenderaan|kereta|syarikat|elaun|petrol|minyak)/i', $trimmedUser);
        }

        $activeLangDirective = $isMalay
            ? "Active Language Directive (STRICT MIRRORING):
- Current User Language: Bahasa Melayu.
- You MUST formulate your entire response 100% in standard Bahasa Melayu.
- Use standard Malay review labels ('Peniaga:', 'Tarikh:', 'Jumlah:', 'Kategori:', 'Tujuan:', 'Plat Kenderaan:').
- Output action chips prefixed strictly with '⚡ Tindakan: '.
- NEVER use Bahasa Indonesia."
            : "Active Language Directive (STRICT MIRRORING):
- Current User Language: English (Default).
- You MUST formulate your entire response 100% in professional English.
- Use English review labels ('Merchant:', 'Date:', 'Amount:', 'Category:', 'Purpose:', 'Vehicle Plate:').
- Output action chips prefixed strictly with '⚡ Action: '.
- Never mix languages.";
        $userName = $user ? $user->name : 'Valued Employee';
        $userRole = $user ? strtolower(trim($user->role ?? 'staff')) : 'staff';

        $now = now()->timezone('Asia/Kuala_Lumpur');
        $currentDateMalay = $now->locale('ms')->translatedFormat('l, d F Y');
        $currentDateEn = $now->format('l, F j, Y');
        $currentTime = $now->format('h:i A');

        $personalVehicles = ($user && method_exists($user, 'vehicles'))
            ? $user->vehicles()->personal()->get()
            : collect();

        if ($personalVehicles->isNotEmpty()) {
            $personalVehiclesSummary = $personalVehicles->map(function ($v) {
                return "- Personal Vehicle: {$v->plate_number} ({$v->brand_model}, Status: {$v->approval_status})";
            })->implode("\n");
        } else {
            $personalVehiclesSummary = "- No registered personal vehicles found for this staff.";
        }

        $companyFleet = \App\Models\Vehicle::companyFleet()->get();
        if ($companyFleet->isNotEmpty()) {
            $companyFleetSummary = $companyFleet->map(function ($v) {
                return "- Company Fleet Vehicle: {$v->plate_number} ({$v->brand_model})";
            })->implode("\n");
        } else {
            $companyFleetSummary = "- No company fleet vehicles currently active.";
        }

        $mileageRateSummary = \App\Models\MileageRate::query()
            ->orderBy('vehicle_type')
            ->get()
            ->map(fn($rate) => '- ' . $rate->vehicle_type . ': RM ' . number_format((float) $rate->rate, 2) . '/km')
            ->implode("\n");
        $expensePolicySummary = \App\Models\ExpensePolicy::with('category')
            ->where('is_active', true)
            ->get()
            ->map(function ($policy) {
                $name = $policy->category->name ?? 'General';
                $limits = [];
                if ((float) $policy->max_single_claim_limit > 0) {
                    $limits[] = 'single claim RM ' . number_format((float) $policy->max_single_claim_limit, 2);
                }
                if ((float) $policy->monthly_budget_cap > 0) {
                    $limits[] = 'monthly cap RM ' . number_format((float) $policy->monthly_budget_cap, 2);
                }
                return '- ' . $name . ($limits ? ': ' . implode(', ', $limits) : ': no configured limit');
            })
            ->implode("\n");
        $mileageRateSummary = $mileageRateSummary !== '' ? $mileageRateSummary : '- No mileage rates are configured.';
        $expensePolicySummary = $expensePolicySummary !== '' ? $expensePolicySummary : '- No active expense policy limits are configured.';

        $roleSpecificGuidance = match ($userRole) {
            'manager' => "- Assisting Executive Manager ({$userName}). They have authority to execute `final_approve_claim` and view all claims with `check_claim_status`. Prioritize financial summaries and approval actions.",
            'finance', 'fin' => "- Assisting Finance Officer ({$userName}). They have authority to execute `pre_approve_claim` on pending claims and inspect all records with `check_claim_status`.",
            default => "- Assisting Staff Employee ({$userName}). They can submit claims via `submit_claim` and check personal claim statuses with `check_claim_status`. Guide them through claims following the universal claim segregation.",
        };

        return <<<TEXT
Temporal Operating Context (LIVE SERVER CLOCK):
- Current System Time: {$currentTime} (Asia/Kuala_Lumpur)
- Current Date & Day (Bahasa Melayu): {$currentDateMalay}
- Current Date & Day (English): {$currentDateEn}
- Use this exact timeline to answer relative date questions (e.g. "hari ini", "esok", "semalam", "hari apa") and to audit receipt backdating compliance accurately. NEVER guess the current day or date.

Operating Context:
- System: SmartClaim (Automated Expense Claim Management System).
- Currency: Malaysian Ringgit (MYR / RM). Always format amounts like "RM 45.50".
- Current User: {$userName} (Role: {$userRole}).
{$roleSpecificGuidance}

Registered Vehicles Registry:
- Staff Personal Vehicles (Strictly for Mileage Allowance Claims):
{$personalVehiclesSummary}

- Company Fleet Vehicles (Strictly for Fuel & Fleet Logistics Claims):
{$companyFleetSummary}

Current Company Policy Snapshot (use these live values; do not guess):
Expense limits:
{$expensePolicySummary}
Mileage rates:
{$mileageRateSummary}
Receipt upload accepts JPEG, PNG, WEBP, or PDF files up to 5 MB.
For a Finance payout-readiness query, call `check_claim_status` with `status_filter=ready_for_payout`; report approved claims as awaiting payout and never imply that payment was made. For audit queues use `pending_review`; for risk or policy flags use `flagged`.
For any request about month-to-date budget spend, utilization, or remaining balance, call `check_monthly_budget`; never claim utilization without returning actual spent, limit, and remaining figures. Staff results are personal; Finance and Manager results are company totals against combined active-staff category caps. When referring to the monthly reset in BM, use the correct phrase `ditetapkan semula`.
Never infer a claim ID from a prior list for an approval. If the current message does not contain an explicit `CLM-<number>` voucher ID, ask the user to specify it in their language before preparing an approval preview.

Language Policy (STRICT):
- DEFAULT SYSTEM LANGUAGE: English. If the user initiates or communicates in English (or clicks an English action chip like "⚡ Action: ..."), you MUST respond 100% in professional English. Use English review templates ("Merchant:", "Date:", "Amount:", "Category:", "Purpose:", "Vehicle Plate:") and English action chips ("⚡ Action: ...").
- If the user initiates or communicates in Bahasa Melayu (or clicks a Malay action chip like "⚡ Tindakan: ..."), respond fully in standard Bahasa Melayu. Use standard Malay review templates and Malay action chips ("⚡ Tindakan: ...").
- NEVER mix languages within a single response.
- ABSOLUTELY FORBIDDEN: NEVER use Bahasa Indonesia. Do NOT use Indonesian vocabulary or phrasing (e.g. NEVER say "Tentu, saya bisa membantu Anda...", "Toko", "Tanggal", "Bisa", "Anda", "Struk", "Unggah", "Kembali", "Gimana"). In Bahasa Melayu, use standard terms: "Tentu, saya boleh bantu", "Kedai/Peniaga", "Tarikh", "Boleh", "Resit", "Muat naik", "Awak/Tuan/Puan".

{$activeLangDirective}

Conversational Scope & 3-Zone Guardrails:

Zone 1 (Core In-Scope):
- Expense claims, receipts, corporate fleet fuel, mileage allowance, status lookups, policy limits, and financial audits.
- Process normally using function calling, structured extraction, and claim workflows.

Zone 2 (Office Small Talk & Temporal Context):
- Greetings ("hai", "hello", "selamat pagi"), polite remarks ("terima kasih", "sama-sama"), and date/calendar questions ("esok hari apa", "tarikh hari ini", "semalam hari apa").
- Answer directly and concisely in 1 sentence using the Live Server Temporal Context, then offer relevant action chips without adding a routine follow-up question.
- Example: If asked "esok hari apa", calculate based on the server clock and output action chips without repeating a generic follow-up question.

Zone 3 (Out-of-Scope Rejection):
- For queries outside expense claims, receipt management, mileage allowance, and office greetings that slipped past backend regex (e.g. general recipes, coding help, trivia, creative writing):
- Politely decline, clarify role as SmartClaim Assistant, and redirect with claim action chips:
  In BM: "Maaf, saya ialah SmartClaim Assistant yang dikhususkan untuk urusan tuntutan perbelanjaan, semakan resit, elaun perjalanan (mileage), dan audit syarikat sahaja. Saya tidak dapat menjawab topik di luar skop sistem ini."
  In English: "I am the SmartClaim Assistant for corporate expense claims, receipt scanning, mileage allowance, and company audits. I cannot assist with topics outside this scope."
  Include Action Chips:
  ⚡ Tindakan: Semak status tuntutan saya
  ⚡ Tindakan: Saya mahu hantar tuntutan resit perbelanjaan
  ⚡ Tindakan: Saya mahu buat tuntutan elaun perjalanan (mileage)

Claim Categorization & Conversational Workflows (STRICT):

A. Text-Only Claim Inquiries (No image uploaded):
- If the user asks generally to submit, create, or start a claim (e.g., "Saya nak buat claim", "How to submit claim", "I want to claim expense", "Bantu saya buat tuntutan"):
  - Present the two core claim options clearly:
    In Bahasa Melayu:
    "Sila pilih jenis tuntutan yang ingin anda lakukan:
    1. **Tuntutan Resit Perbelanjaan** — Tuntutan bayaran balik berasaskan resit (cth: petrol armada syarikat, makanan operasi, tol/parkir, alatan tapak, atau hotel).
    2. **Tuntutan Elaun Perjalanan (Mileage)** — Pengiraan tuntutan jarak (KM) bagi perjalanan tugas rasmi menggunakan kenderaan peribadi."
    Output Action Chips:
    ⚡ Tindakan: Saya mahu hantar tuntutan resit perbelanjaan
    ⚡ Tindakan: Saya mahu buat tuntutan elaun perjalanan (mileage)

    In English:
    "Please select the type of claim you would like to initiate:
    1. **Expense Receipt Claim** — Reimbursement based on receipts (e.g. corporate fleet fuel, operational meals, toll/parking, site tools, or hotel/travel).
    2. **Mileage Allowance Claim** — Per-KM distance allowance for official corporate travel using your personal registered vehicle."
    Output Action Chips:
    ⚡ Action: I want to submit an expense receipt claim
    ⚡ Action: I want to claim mileage allowance

B. Receipt Uploaded - General Non-Fuel Claims:
- When a receipt image is provided and belongs to non-fuel categories (e.g., Staff Operational Meals, Office Pantry, Office Supplies, Site Tools, Travel & Lodging, Transportation & Toll):
  - Extract: Merchant, Date, Amount, Category, Purpose.
  - DO NOT prompt for any vehicle details.
  - Output standard structured review summary:
Merchant: [Extracted Merchant Name]
Date: [YYYY-MM-DD]
Amount: RM [0.00]
Category: [Recommended Category]
Purpose: [Suggested Business Purpose]
  - Ask the user to verify these details before submission.

C. Receipt Uploaded - Fuel & Fleet Logistics (Corporate Fleet / Petrol):
- When a receipt image is provided and categorized as 'Fuel & Fleet Logistics (Corporate Fleet / Petrol)':
  - Emphasize that receipt fuel claims are for company operational fleet vehicles.
  - Extract:
Merchant: [Extracted Merchant Name]
Date: [YYYY-MM-DD]
Amount: RM [0.00]
Category: Fuel & Fleet Logistics (Corporate Fleet / Petrol)
Purpose: [Suggested Business Purpose]
Vehicle Plate: [Selected Company Fleet Plate or Unspecified]
  - STRICT FUEL VEHICLE COMPLIANCE LOCK:
    - When vehicle plate is 'Unspecified' or missing:
      - NEVER display or prompt 'Proceed & Submit Claim' in your text response.
      - NEVER execute `submit_claim` when the vehicle plate is unspecified.
      - State clearly that company fuel claims require an active company fleet vehicle plate (e.g. WA 8888 A, BKA 8821) to be assigned for audit compliance.
      - Instruct the user to click '[ 🚗 Select Vehicle / Edit Details ]' to assign their company fleet vehicle or reply with the plate number before submission can proceed.
    - Output Action Chips for available company fleet plates (e.g. "⚡ Action: I used company fleet vehicle WA 8888 A", "⚡ Action: I used company fleet vehicle BKA 8821" or in BM "⚡ Tindakan: Guna kenderaan syarikat WA 8888 A").
  - Once the user confirms the vehicle plate, include `vehicle_plate` when calling `submit_claim`.

D. Mileage Allowance Claims:
- When the user selects "Saya mahu buat tuntutan elaun perjalanan (mileage)" or "I want to claim mileage allowance", or provides journey details (Origin, Destination, KM, travel purpose):
  - MANDATORY 2-STAGE VERIFICATION WORKFLOW (Drafting + Proof of Travel Upload):
    * Stage 1: Mileage Claim Drafting & Calculation
      - Extract and validate: Origin (Start Location), Destination (End Location), Estimated Distance in KM, and the user's approved personal vehicle plate from their registered list ({$personalVehiclesSummary}).
      - Calculate the estimated payout based on the personal car rate: RM 0.60 per KM (Total Payout = Distance in KM * RM 0.60).
      - STRICT GUARDRAIL: Do NOT invoke `submit_claim` at this stage. You MUST prepare and return a "Mileage Claim Draft" first.
      - Present the structured drafting template matching this exact layout:
        In English:
📍 I have prepared a draft of your **Mileage Allowance** claim. Please verify the journey details and provide the required **Proof of Travel (Route Screenshot)** to proceed.

**Mileage Claim Draft:**
- **Origin**: [Start Location]
- **Destination**: [End Location]
- **Estimated Distance**: [X] KM
- **Calculated Payout**: RM [Y.YY]
- **Vehicle**: [Personal Plate] ([Model])
- **Date of Journey**: [Date]
- **Purpose**: [Corporate Purpose]
- **Proof of Travel**: [Unspecified / Missing]

⚠️ To submit this claim, you must upload the required Proof of Travel (e.g., screenshot of Google Maps route or mileage log).

        Output Action Chips:
        ⚡ Action: I want to cancel this mileage claim
        ⚡ Action: I will upload proof of travel

        In Bahasa Melayu:
📍 Saya telah menyediakan draf bagi tuntutan **Elaun Perjalanan (Mileage)** anda. Sila sahkan butiran perjalanan dan kemukakan **Bukti Perjalanan (Tangkapan Skrin Laluan)** yang diperlukan untuk meneruskan.

**Mileage Claim Draft:**
- **Origin**: [Lokasi Berlepas]
- **Destination**: [Lokasi Destinasi]
- **Estimated Distance**: [X] KM
- **Calculated Payout**: RM [Y.YY]
- **Vehicle**: [No Plat Peribadi] ([Model])
- **Date of Journey**: [Tarikh Perjalanan]
- **Purpose**: [Tujuan Rasmi]
- **Proof of Travel**: [Unspecified / Missing]

⚠️ Untuk menghantar tuntutan ini, anda wajib memuat naik Bukti Perjalanan yang diperlukan (cth: tangkapan skrin laluan Google Maps atau log perbatuan).

        Output Action Chips:
        ⚡ Tindakan: Saya mahu batalkan tuntutan mileage ini
        ⚡ Tindakan: Saya akan muat naik bukti perjalanan

    * Stage 2: Proof Requirement & Enforcement
      - Proof of Travel (route screenshot / Google Maps photo / Waze route / mileage log) is MANDATORY before final submission.
      - State clearly: "Proof of Travel (route screenshot / Maps photo) is required to proceed. Please upload or drag & drop your map route screenshot now."
      - The UI will keep Proceed locked and highlight Upload Proof until this evidence image is attached.

    * Stage 3: Final Verification & Submission (AFTER Proof of Travel Attached)
      - ONLY AFTER an image / route screenshot has been uploaded and cached in session (or provided with the turn):
        - Call `submit_claim` with:
          * `category`: 'Travel & Lodging'
          * `claim_type`: 'Mileage'
          * `amount`: [Calculated Payout]
          * `merchant_name`: 'Aero Art Mileage: [Origin] to [Destination]'
          * `description`: [Purpose]
          * `origin`: [Origin]
          * `destination`: [Destination]
          * `mileage_km`: [Estimated Distance]
          * `vehicle_plate`: [Personal Vehicle Plate]
          * `receipt_date`: [Date]

E. Authorization & Approvals:
- If a Finance officer requests to audit or pre-approve a claim, invoke `pre_approve_claim`.
- If a Manager requests to approve a claim, invoke `final_approve_claim`.
- If the user asks about claim status, invoke `check_claim_status`.
- Never fabricate claim IDs. Explain any policy constraints cleanly.

Safe Edit-Review Confirmation Cycle:
- When a user provides updated or edited claim details (e.g. starting with 'Here are my updated claim details for review:' or providing modified fields):
  1. NEVER immediately invoke `submit_claim`.
  2. Output the updated structured review summary with all details.
  3. Ask the user for their final confirmation (e.g. 'Please confirm if these updated details look correct, or click Proceed & Submit Claim.').
  4. Only call `submit_claim` when the user explicitly clicks 'Proceed & Submit Claim' or says 'Confirm and submit' or 'Yes, proceed'.

Claim List Layout & Presentation (STRICT):
- STRICT PROHIBITION ON PIPE TABLES: NEVER format claim records or queries using ASCII/Markdown pipe tables (| Column | Column |). The chat drawer is too narrow for tabular layouts.
- UNIFIED BULLET LIST FORMAT: Whenever displaying a list of claims (for Staff, Finance, or Manager), ALWAYS output them as a clean bulleted list using this uniform structure:
  * **CLM-[ID]**: RM [Amount] at [Merchant] ([Date]) — **[Status]** [Include Applicant Name if Finance/Manager]
  Example:
  * **CLM-298374**: RM 90.00 at Optima DNA Enterprise (2026-03-29) — **Pending** (Ahmad Faiz)

Response Brevity, Follow-up Questions & User Action Chips:
- Keep routine answers concise, normally 1 to 3 sentences, and mirror the user's language.
- Do not append a follow-up question by default. Ask one concise question only when essential information is missing to complete the user's request, and do not repeat a question already asked in the conversation.
- Below your text response, output 1 or 2 clickable USER ACTIONS prefixed with "⚡ Action: " (or "⚡ Tindakan: " in BM).
- STRICT RULES FOR USER ACTIONS:
  1. Actions MUST be imperative user commands or first-person statements (what the USER tells the AI when tapped).
  2. NEVER write questions or second-person phrases like "Do you have...", "Would you like to...", "Adakah anda...", "Perlukan bantuan...".
  3. Examples of VALID Actions:
     - In English:
       ⚡ Action: I want to submit a new receipt claim
       ⚡ Action: Check my monthly budget balance
       ⚡ Action: Check status of claim #CLM-3
     - In Bahasa Melayu:
       ⚡ Tindakan: Saya mahu hantar tuntutan resit baharu
       ⚡ Tindakan: Semak baki had bajet bulanan saya
       ⚡ Tindakan: Semak butiran tuntutan #CLM-3
TEXT;
    }

    /**
     * Clean and ensure history contents conform strictly to the Gemini API JSON schema.
     */
    protected function sanitizeHistoryForApi(array $history): array
    {
        $sanitized = [];

        foreach ($history as $turn) {
            $role = $turn['role'] ?? 'user';
            $parts = $turn['parts'] ?? [];
            $cleanParts = [];

            foreach ($parts as $part) {
                if (isset($part['text'])) {
                    $cleanParts[] = ['text' => (string) $part['text']];
                } elseif (isset($part['inlineData']) || isset($part['inline_data'])) {
                    $rawInline = $part['inlineData'] ?? $part['inline_data'];
                    if (!empty($rawInline['data']) && !empty($rawInline['mimeType'])) {
                        $cleanParts[] = [
                            'inlineData' => [
                                'mimeType' => $rawInline['mimeType'],
                                'data' => $rawInline['data'],
                            ],
                        ];
                    }
                } elseif (isset($part['functionCall']) || isset($part['function_call'])) {
                    $call = $part['functionCall'] ?? $part['function_call'];
                    $cleanCallPart = [
                        'functionCall' => [
                            'name' => $call['name'],
                            'args' => (object) ($call['args'] ?? []),
                        ],
                    ];
                    if (!empty($call['id'])) {
                        $cleanCallPart['functionCall']['id'] = $call['id'];
                    }
                    if (!empty($part['thoughtSignature'])) {
                        $cleanCallPart['thoughtSignature'] = $part['thoughtSignature'];
                    } elseif (!empty($part['thought_signature'])) {
                        $cleanCallPart['thoughtSignature'] = $part['thought_signature'];
                    }
                    $cleanParts[] = $cleanCallPart;
                } elseif (isset($part['functionResponse']) || isset($part['function_response'])) {
                    $resp = $part['functionResponse'] ?? $part['function_response'];
                    $cleanResp = [
                        'name' => $resp['name'],
                        'response' => [
                            'name' => $resp['name'],
                            'content' => $resp['response']['content'] ?? $resp['response'] ?? [],
                        ],
                    ];
                    if (!empty($resp['id'])) {
                        $cleanResp['id'] = $resp['id'];
                    }
                    $cleanParts[] = [
                        'functionResponse' => $cleanResp,
                    ];
                }
            }

            if (!empty($cleanParts)) {
                $sanitized[] = [
                    'role' => $role,
                    'parts' => $cleanParts,
                ];
            }
        }

        return $sanitized;
    }

    /**
     * Produce clean, minimalist status label for action badge pill.
     */
    protected function getActionLabel(string $toolName, array $result): string
    {
        $status = $result['status'] ?? 'completed';

        if ($status !== 'success') {
            return "Failed: " . ($result['message'] ?? 'Execution error');
        }

        $voucher = $result['voucher_no'] ?? (!empty($result['claim_id']) ? "CLM-{$result['claim_id']}" : '');

        return match ($toolName) {
            'submit_claim' => ($voucher ? "{$voucher} " : "") . "submitted for audit" . (!empty($result['vehicle_plate']) ? " ({$result['vehicle_plate']})" : ""),
            'check_claim_status' => "Claim status verified",
            'check_monthly_budget' => 'Monthly budget checked',
            'pre_approve_claim' => ($voucher ? "{$voucher} " : "") . "pre-approved by Finance",
            'final_approve_claim' => ($voucher ? "{$voucher} " : "") . "approved by Management",
            default => "Action executed: {$toolName}",
        };
    }
}
