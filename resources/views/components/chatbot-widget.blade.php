@props([])

@php
    $currentUser = auth()->user();
    $role = strtolower(trim($currentUser->role ?? 'staff'));
    $userName = $currentUser->name ?? 'User';
    $roleBadge = match ($role) {
        'manager' => 'Manager Desk',
        'finance', 'fin' => 'Finance Auditor',
        default => 'Staff Assistant',
    };
    $launcherAccent = match ($role) {
        'manager' => 'bg-indigo-600 hover:bg-indigo-700 focus:ring-indigo-300 border-indigo-700/20',
        'finance', 'fin' => 'bg-emerald-600 hover:bg-emerald-700 focus:ring-emerald-300 border-emerald-700/20',
        default => 'bg-blue-600 hover:bg-blue-700 focus:ring-blue-300 border-blue-700/20',
    };
    $rolePillClass = match ($role) {
        'manager' => 'bg-indigo-50 text-indigo-700 border-indigo-200/80',
        'finance', 'fin' => 'bg-emerald-50 text-emerald-700 border-emerald-200/80',
        default => 'bg-blue-50 text-blue-700 border-blue-200/80',
    };
    $roleIconBoxClass = match ($role) {
        'manager' => 'bg-indigo-600 text-white',
        'finance', 'fin' => 'bg-emerald-600 text-white',
        default => 'bg-blue-600 text-white',
    };
    $roleBubbleClass = match ($role) {
        'manager' => 'bg-indigo-600 text-white',
        'finance', 'fin' => 'bg-emerald-600 text-white',
        default => 'bg-blue-600 text-white',
    };
    $roleChipHoverClass = match ($role) {
        'manager' => 'hover:border-indigo-300 hover:bg-indigo-50/70 hover:text-indigo-700',
        'finance', 'fin' => 'hover:border-emerald-300 hover:bg-emerald-50/70 hover:text-emerald-700',
        default => 'hover:border-blue-300 hover:bg-blue-50/70 hover:text-blue-700',
    };

    $categories = \App\Models\Category::where('is_active', true)->orderBy('name')->pluck('name')->toArray();
    if (empty($categories)) {
        $categories = [
            'Fuel & Fleet Logistics (Corporate Fleet / Petrol)',
            'Staff Operational Meals',
            'Office Pantry & Amenities',
            'Office Supplies & Stationery',
            'Site Tools & Hardware',
            'Transportation & Toll',
            'Travel & Lodging',
        ];
    }
    $companyFleetVehicles = \App\Models\Vehicle::companyFleet()->get()->map(fn($v) => [
        'vehicle_id' => $v->vehicle_id,
        'plate_number' => $v->plate_number,
        'brand_model' => $v->brand_model,
    ])->toArray();
    $personalVehicles = ($currentUser && method_exists($currentUser, 'vehicles'))
        ? $currentUser->vehicles()->personal()
            ->where('approval_status', 'Approved')
            ->whereDate('roadtax_expiry', '>=', now()->toDateString())
            ->get()->map(fn($v) => [
            'vehicle_id' => $v->vehicle_id,
            'plate_number' => $v->plate_number,
            'brand_model' => $v->brand_model,
            'vehicle_type' => $v->vehicle_type ?? 'Car',
        ])->toArray()
        : [];
@endphp

<div 
    x-data="chatbotWidget({
        role: '{{ $role }}',
        userName: '{{ addslashes($userName) }}',
        roleBadge: '{{ $roleBadge }}',
        csrfToken: '{{ csrf_token() }}',
        messageUrl: '{{ route('chatbot.message') }}',
        historyUrl: '{{ route('chatbot.history') }}',
        resetUrl: '{{ route('chatbot.reset') }}',
        googleMapsApiKey: '{{ config('services.google.maps_api_key') ?? config('services.google_maps.api_key') }}',
        categories: {{ \Illuminate\Support\Js::from($categories) }},
        companyFleet: {{ \Illuminate\Support\Js::from($companyFleetVehicles) }},
        personalVehicles: {{ \Illuminate\Support\Js::from($personalVehicles) }}
    })"
    class="relative z-50 font-sans"
    id="smartclaim-ai-chatbot-root"
>
    <!-- Scoped Custom Minimalist Scrollbars (Linear / Stripe aesthetic) -->
    <style>
        .smartclaim-chat-scroll {
            scrollbar-width: thin;
            scrollbar-color: rgba(148, 163, 184, 0.28) transparent;
        }
        .smartclaim-chat-scroll::-webkit-scrollbar {
            width: 5px;
            height: 5px;
        }
        .smartclaim-chat-scroll::-webkit-scrollbar-track {
            background: transparent;
        }
        .smartclaim-chat-scroll::-webkit-scrollbar-thumb {
            background-color: rgba(148, 163, 184, 0.28);
            border-radius: 9999px;
            transition: background-color 0.2s ease-in-out;
        }
        .smartclaim-chat-scroll:hover::-webkit-scrollbar-thumb {
            background-color: rgba(100, 116, 139, 0.55);
        }
        .dark .smartclaim-chat-scroll {
            scrollbar-color: rgba(71, 85, 105, 0.4) transparent;
        }
        .dark .smartclaim-chat-scroll::-webkit-scrollbar-thumb {
            background-color: rgba(71, 85, 105, 0.4);
        }
        .dark .smartclaim-chat-scroll:hover::-webkit-scrollbar-thumb {
            background-color: rgba(100, 116, 139, 0.7);
        }
        /* Custom thin scrollbar for textarea */
        .chatbot-input-scroll {
            scrollbar-width: thin;
            scrollbar-color: rgba(156, 163, 175, 0.4) transparent;
        }
        .chatbot-input-scroll::-webkit-scrollbar {
            width: 4px;
        }
        .chatbot-input-scroll::-webkit-scrollbar-track {
            background: transparent;
        }
        .chatbot-input-scroll::-webkit-scrollbar-thumb {
            background-color: rgba(156, 163, 175, 0.4);
            border-radius: 9999px;
        }
        .chatbot-input-scroll::-webkit-scrollbar-thumb:hover {
            background-color: rgba(156, 163, 175, 0.7);
        }

        /* Google Places Autocomplete dropdown z-index elevation above modal */
        .pac-container {
            position: absolute !important;
            z-index: 99999 !important;
            max-width: calc(100vw - 2rem) !important;
            border-radius: 0.75rem;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.2), 0 8px 10px -6px rgba(0, 0, 0, 0.2);
            border: 1px solid rgba(226, 232, 240, 0.8);
            font-family: inherit;
        }
    </style>

    <!-- Floating Action Button (FAB) - 48px Brand-Matched Launcher -->
    <div class="fixed bottom-20 right-4 lg:bottom-6 lg:right-6 z-40">
        <button 
            type="button"
            @click="toggleOpen()"
            class="group relative flex items-center justify-center w-12 h-12 rounded-full {{ $launcherAccent }} text-white shadow-lg border hover:scale-105 active:scale-95 transition-all duration-200 focus:outline-none focus:ring-2 cursor-pointer"
            aria-label="SmartClaim Assistant"
            title="SmartClaim Assistant"
        >
            <!-- Clean white chat SVG when closed -->
            <span x-show="!isOpen" class="flex items-center justify-center">
                <svg class="w-5 h-5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                    <path d="M8 9h8"></path>
                    <path d="M8 13h5"></path>
                </svg>
            </span>

            <!-- Clean white close SVG when open -->
            <span x-show="isOpen" x-cloak class="flex items-center justify-center">
                <svg class="w-5 h-5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18"></path>
                    <path d="m6 6 12 12"></path>
                </svg>
            </span>

            <!-- Minimalist Unread Badge -->
            <span 
                x-show="unreadCount > 0 && !isOpen" 
                x-cloak 
                x-text="unreadCount"
                class="absolute -top-1 -right-1 flex items-center justify-center min-w-4.5 h-4.5 px-1 rounded-full bg-rose-500 text-white text-[10px] font-semibold shadow-sm"
            ></span>

            <!-- Active Status Dot -->
            <span 
                x-show="!isOpen && unreadCount === 0" 
                class="absolute top-0 right-0 w-2.5 h-2.5 rounded-full bg-emerald-400 ring-2 ring-white"
            ></span>
        </button>
    </div>

    <!-- Chat Modal Window Drawer (Clean White / Light-Slate Enterprise Surface) -->
    <div 
        x-show="isOpen"
        x-cloak
        x-transition:enter="transition ease-out duration-250 transform"
        x-transition:enter-start="opacity-0 translate-y-4 scale-98"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-150 transform"
        x-transition:leave-start="opacity-100 translate-y-0 scale-100"
        x-transition:leave-end="opacity-0 translate-y-4 scale-98"
        @keydown.escape.window="closeChat()"
        class="fixed bottom-[8.5rem] left-3 right-3 sm:left-auto sm:right-6 lg:bottom-20 z-50 w-auto sm:w-[400px] max-h-[76vh] h-[560px] flex flex-col bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden"
    >
        <!-- Clean Enterprise Light Header Bar -->
        <div class="px-4 py-3 bg-white text-slate-900 flex items-center justify-between shrink-0 border-b border-slate-200">
            <div class="flex items-center space-x-2.5 min-w-0">
                <div class="w-8 h-8 rounded-xl {{ $roleIconBoxClass }} flex items-center justify-center shrink-0 shadow-xs">
                    <svg class="w-4 h-4 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                    </svg>
                </div>
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="text-xs font-bold tracking-tight text-slate-900 truncate">SmartClaim Assistant</h3>
                        <span class="text-[9px] font-bold tracking-wide uppercase px-1.5 py-0.5 rounded-md border {{ $rolePillClass }} shrink-0">
                            {{ $roleBadge }}
                        </span>
                    </div>
                    <p class="text-[10px] text-slate-500 flex items-center gap-1.5 mt-0.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 inline-block"></span>
                        <span>Ready to assist</span>
                    </p>
                </div>
            </div>

            <div class="flex items-center space-x-1 shrink-0">
                <!-- Reset Chat -->
                <button 
                    type="button" 
                    @click="resetConfirmOpen = true"
                    title="Reset Session"
                    class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors focus:outline-none cursor-pointer"
                    aria-label="Reset Conversation"
                >
                    <i class="fa-solid fa-arrow-rotate-right text-xs"></i>
                </button>

                <!-- Close Modal -->
                <button 
                    type="button" 
                    @click="closeChat()" 
                    title="Close"
                    class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors focus:outline-none cursor-pointer"
                    aria-label="Close Chat"
                >
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>
        </div>

        <!-- Conversation Scroll Area with Minimalist Scrollbar -->
        <div 
            x-ref="chatScroll" 
            class="smartclaim-chat-scroll flex-1 overflow-y-auto p-3.5 space-y-3 bg-slate-50/70 scroll-smooth"
        >
            <!-- Message Items Feed -->
            <template x-for="(msg, index) in messages" :key="msg.id || index">
                <div class="min-w-0">
                    <!-- User Message Bubble (Right Aligned) -->
                    <template x-if="msg.sender === 'user'">
                        <div class="flex flex-col items-end space-y-1">
                            <div class="max-w-[85%] min-w-0 break-words rounded-2xl rounded-tr-sm {{ $roleBubbleClass }} py-2 px-3 shadow-2xs text-xs sm:text-[13px] leading-normal">
                                <!-- Uploaded Image Thumbnail Preview -->
                                <template x-if="msg.image_preview">
                                    <div class="mb-1.5 rounded-lg overflow-hidden border border-white/20 bg-black/10">
                                        <img :src="msg.image_preview" alt="Receipt preview" class="max-h-32 w-full object-cover rounded-md" />
                                    </div>
                                </template>
                                <div class="leading-normal" x-html="formatMarkdown(msg.text)"></div>
                            </div>
                            <span class="text-[10px] text-slate-400 pr-1 font-mono" x-text="msg.timestamp"></span>
                        </div>
                    </template>

                    <!-- Assistant Message Bubble (Left Aligned) -->
                    <template x-if="msg.sender === 'bot'">
                        <div class="flex items-start space-x-2">
                            <div class="w-6 h-6 rounded-lg bg-white text-slate-600 flex items-center justify-center shrink-0 mt-0.5 text-[10px] font-semibold border border-slate-200 shadow-2xs">
                                <i class="fa-solid fa-headset"></i>
                            </div>
                            <div class="flex min-w-0 max-w-[88%] flex-col items-start space-y-1">
                                <div 
                                    class="min-w-0 break-words rounded-2xl rounded-tl-sm py-2.5 px-3 text-xs sm:text-[13px] shadow-2xs border leading-normal w-full"
                                    :class="msg.is_error 
                                        ? 'bg-rose-50 text-rose-800 border-rose-200'
                                        : 'bg-white text-slate-800 border-slate-200/80'"
                                >
                                    <div class="leading-normal" x-html="formatMarkdown(msg.text)"></div>

                                    <!-- Interactive Review: Shortcut Confirmation & Edit Details Buttons for General Claims -->
                                    <template x-if="isCurrentPreview(msg) && hasStructuredDetails(msg.text) && !isMileageDraft(msg.text) && (!msg.action || msg.action.status !== 'success')">
                                        <div class="mt-2.5 pt-2 border-t border-slate-200/70 dark:border-slate-700/70 flex flex-wrap items-center gap-1.5">
                                            <!-- Fuel & Fleet Compliance Lock: When plate is missing or unspecified, hide Proceed and show Select Vehicle / Edit Details -->
                                            <template x-if="isFuelMissingPlate(msg.text)">
                                                <button 
                                                    type="button"
                                                    @click="openEditModal(msg.text)"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-[11px] font-semibold shadow-xs transition cursor-pointer"
                                                >
                                                    <i class="fa-solid fa-car text-[10px]"></i>
                                                    <span>Select Vehicle / Edit Details</span>
                                                </button>
                                            </template>

                                            <!-- Proceed & Submit Claim (Only shown when not missing vehicle plate) -->
                                            <template x-if="!isFuelMissingPlate(msg.text)">
                                                <button 
                                                    type="button"
                                                    @click="sendQuickPrompt('Yes, proceed and submit this claim')"
                                                    :disabled="isLoading"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-semibold shadow-xs transition cursor-pointer disabled:opacity-40"
                                                >
                                                    <i class="fa-solid fa-check text-[10px]"></i>
                                                    <span>Proceed & Submit Claim</span>
                                                </button>
                                            </template>

                                            <template x-if="!isFuelMissingPlate(msg.text)">
                                                <button 
                                                    type="button"
                                                    @click="openEditModal(msg.text)"
                                                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-medium bg-white hover:bg-slate-50 dark:bg-slate-900 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 transition cursor-pointer shadow-2xs"
                                                    title="Edit claim details"
                                                >
                                                    <i class="fa-solid fa-pen-to-square text-[10px] text-slate-500"></i>
                                                    <span>Edit Details</span>
                                                </button>
                                            </template>
                                        </div>
                                    </template>

                                    <!-- Interactive Mileage Draft Compliance & Review UI Card -->
                                    <template x-if="isCurrentPreview(msg) && isMileageDraft(msg.text) && (!msg.action || msg.action.status !== 'success')">
                                        <div class="mt-2.5 pt-2 border-t border-slate-200/70 dark:border-slate-700/70 space-y-2 w-full">
                                            <!-- Dashed Proof of Travel Upload Box -->
                                            <div class="p-1 rounded-xl border border-dashed border-blue-400/80 dark:border-blue-500/60 bg-blue-50/20 dark:bg-blue-950/20">
                                                <!-- No file selected -->
                                                <template x-if="!selectedFile && !sessionReceiptPreview">
                                                    <button 
                                                        type="button" 
                                                        @click="$refs.fileInput.click()" 
                                                        class="w-full py-2 px-3 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shadow-xs flex items-center justify-center gap-1.5 cursor-pointer transition"
                                                    >
                                                        <i class="fa-solid fa-paperclip text-[11px]"></i>
                                                        <span>Upload Proof of Travel (No file selected)</span>
                                                    </button>
                                                </template>

                                                <!-- File attached -->
                                                <template x-if="selectedFile || sessionReceiptPreview">
                                                    <div class="flex items-center justify-between py-1.5 px-3 rounded-lg bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30 text-xs font-medium">
                                                        <div class="flex items-center gap-1.5 truncate">
                                                            <i class="fa-solid fa-paperclip text-emerald-600 dark:text-emerald-400"></i>
                                                            <span class="truncate">Proof of Travel Attached: <strong class="font-semibold" x-text="selectedFile ? selectedFile.name : 'Route Screenshot Attached'"></strong></span>
                                                        </div>
                                                        <button 
                                                            type="button" 
                                                            @click="removeSelectedFile()" 
                                                            class="text-slate-400 hover:text-rose-500 ml-2 text-sm transition cursor-pointer"
                                                            title="Remove attached proof"
                                                        >
                                                            &times;
                                                        </button>
                                                    </div>
                                                </template>
                                            </div>

                                            <!-- Proceed / Lock Button -->
                                            <div>
                                                <!-- Locked / Disabled when missing proof -->
                                                <template x-if="isMileageMissingEvidence(msg.text)">
                                                    <button 
                                                        type="button" 
                                                        disabled 
                                                        class="w-full py-2 px-3 rounded-lg bg-slate-100 text-slate-400 text-xs font-semibold flex items-center justify-center gap-1.5 cursor-not-allowed border border-slate-200"
                                                    >
                                                        <i class="fa-solid fa-lock text-[11px]"></i>
                                                        <span>Upload proof to proceed</span>
                                                    </button>
                                                </template>

                                                <!-- Enabled Proceed & Submit Claim button when proof is attached -->
                                                <template x-if="!isMileageMissingEvidence(msg.text)">
                                                    <button 
                                                        type="button" 
                                                        @click="sendQuickPrompt('Here is my proof of travel route screenshot. Please proceed and submit this mileage claim.')" 
                                                        :disabled="isLoading" 
                                                        class="w-full py-2 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-xs flex items-center justify-center gap-1.5 cursor-pointer transition disabled:opacity-40"
                                                    >
                                                        <i class="fa-solid fa-check text-[11px]"></i>
                                                        <span>Proceed & Submit Claim</span>
                                                    </button>
                                                </template>
                                            </div>

                                            <!-- Edit Journey Details Button -->
                                            <div>
                                                <button 
                                                    type="button" 
                                                    @click="openEditModal(msg.text)" 
                                                    class="w-full py-1.5 px-3 rounded-lg bg-white hover:bg-slate-50 text-slate-700 text-xs font-medium border border-slate-200 flex items-center justify-center gap-1.5 cursor-pointer transition shadow-2xs"
                                                >
                                                    <i class="fa-solid fa-pen text-[10px]"></i>
                                                    <span>Edit Journey Details</span>
                                                </button>
                                            </div>
                                        </div>
                                    </template>

                                    <!-- Post-Submission Rich Voucher Card -->
                                    <template x-if="msg.action && msg.action.tool === 'submit_claim' && msg.action.status === 'success'">
                                        <div class="mt-2.5 p-3 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-xs space-y-2.5 w-full">
                                            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                                                    <span class="text-[10px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/40 px-2 py-0.5 rounded">
                                                        Pending Audit
                                                    </span>
                                                </div>
                                                <span class="text-[11px] font-mono font-bold text-slate-800 dark:text-slate-200" x-text="'#' + (msg.action.data.voucher_no || ('CLM-' + msg.action.data.claim_id))"></span>
                                            </div>
                                            
                                            <div class="flex items-center gap-2.5">
                                                <!-- Receipt Thumbnail -->
                                                <template x-if="msg.action.data.receipt_preview || sessionReceiptPreview">
                                                    <div class="w-12 h-12 rounded-lg overflow-hidden border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-800 shrink-0">
                                                        <img :src="msg.action.data.receipt_preview || sessionReceiptPreview" alt="Receipt Thumbnail" class="w-full h-full object-cover" />
                                                    </div>
                                                </template>
                                                <div class="flex-1 min-w-0">
                                                    <p class="text-xs font-semibold text-slate-900 dark:text-white truncate" x-text="msg.action.data.merchant_name || 'Expense Claim'"></p>
                                                    <p class="text-xs font-bold text-emerald-600 dark:text-emerald-400" x-text="'RM ' + (parseFloat(msg.action.data.amount || 0).toFixed(2))"></p>
                                                    <p class="text-[10px] text-slate-400 dark:text-slate-500 truncate" x-text="msg.action.data.category || ''"></p>
                                                </div>
                                            </div>

                                            <div class="pt-1.5 flex items-center justify-between border-t border-slate-100 dark:border-slate-800/80">
                                                <span class="text-[10px] text-slate-400">Submitted for Finance audit</span>
                                                <a 
                                                    :href="'{{ route('claims.history') }}?claim_id=' + (msg.action.data.claim_id || '')" 
                                                    class="inline-flex items-center gap-1 text-[11px] font-semibold text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 transition"
                                                >
                                                    <span>View Claims History</span>
                                                    <i class="fa-solid fa-arrow-right text-[10px]"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </template>

                                    <!-- Explicit read-before-write confirmation for approval actions -->
                                    <template x-if="msg.action && msg.action.status === 'confirmation_required' && ['pre_approve_claim', 'final_approve_claim'].includes(msg.action.tool) && msg.action.data.language !== 'ms'">
                                        <section class="mt-3 w-full rounded-xl border border-amber-200 bg-amber-50 p-3 text-amber-950" aria-label="Approval confirmation">
                                            <div class="flex items-start gap-2">
                                                <i class="fa-solid fa-triangle-exclamation mt-0.5 text-amber-700" aria-hidden="true"></i>
                                                <div class="min-w-0 flex-1 text-[11px] leading-relaxed">
                                                    <p class="font-semibold" x-text="msg.action.tool === 'pre_approve_claim' ? 'Confirm Finance pre-approval' : 'Confirm Manager approval'"></p>
                                                    <p class="mt-1 break-words"><span class="font-semibold" x-text="msg.action.data.voucher_no"></span> · <span x-text="msg.action.data.merchant_name"></span> · RM <span x-text="Number(msg.action.data.amount || 0).toFixed(2)"></span></p>
                                                    <p class="mt-0.5">Status: <span x-text="msg.action.data.current_status"></span> → <span class="font-semibold" x-text="msg.action.data.new_status"></span></p>
                                                    <p class="mt-1" x-text="msg.action.data.is_policy_violation ? (msg.action.data.policy_violation_reason || 'Policy review required.') : 'No policy violation is recorded.'"></p>
                                                    <p class="mt-1 break-words">Notes: <span x-text="msg.action.data.notes"></span></p>
                                                </div>
                                            </div>
                                            <div class="mt-3 flex flex-wrap justify-end gap-2">
                                                <button type="button" @click="sendApprovalConfirmation('cancel', msg.action.data.claim_id)" :disabled="isLoading" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-50" aria-label="Cancel approval">Cancel</button>
                                                <button type="button" @click="sendApprovalConfirmation('confirm', msg.action.data.claim_id)" :disabled="isLoading" class="rounded-lg bg-emerald-700 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-800 disabled:opacity-50" aria-label="Confirm approval">Confirm</button>
                                            </div>
                                        </section>
                                    </template>

                                    <template x-if="msg.action && msg.action.status === 'confirmation_required' && ['pre_approve_claim', 'final_approve_claim'].includes(msg.action.tool) && msg.action.data.language === 'ms'">
                                        <section class="mt-3 w-full rounded-xl border border-amber-200 bg-amber-50 p-3 text-amber-950" aria-label="Pengesahan kelulusan">
                                            <div class="flex items-start gap-2">
                                                <i class="fa-solid fa-triangle-exclamation mt-0.5 text-amber-700" aria-hidden="true"></i>
                                                <div class="min-w-0 flex-1 text-[11px] leading-relaxed">
                                                    <p class="font-semibold" x-text="msg.action.tool === 'pre_approve_claim' ? 'Sahkan pra-kelulusan Finance' : 'Sahkan kelulusan Pengurus'"></p>
                                                    <p class="mt-1 break-words"><span class="font-semibold" x-text="msg.action.data.voucher_no"></span> · <span x-text="msg.action.data.merchant_name"></span> · RM <span x-text="Number(msg.action.data.amount || 0).toFixed(2)"></span></p>
                                                    <p class="mt-0.5">Status: <span x-text="({'Pending':'Menunggu semakan','Pre-Approved':'Pra-diluluskan','Pending Manager':'Menunggu kelulusan pengurus','Approved':'Diluluskan'}[msg.action.data.current_status] || msg.action.data.current_status)"></span> → <span class="font-semibold" x-text="({'Pending':'Menunggu semakan','Pre-Approved':'Pra-diluluskan','Pending Manager':'Menunggu kelulusan pengurus','Approved':'Diluluskan'}[msg.action.data.new_status] || msg.action.data.new_status)"></span></p>
                                                    <p class="mt-1" x-text="msg.action.data.is_policy_violation ? ('Flag dasar: ' + (msg.action.data.policy_violation_reason || 'Semakan diperlukan.')) : 'Tiada pelanggaran dasar direkodkan.'"></p>
                                                    <p class="mt-1" x-text="'Skor risiko: ' + Number(msg.action.data.risk_score || 0) + '/100'"></p>
                                                    <p class="mt-1 break-words">Catatan dicadangkan: <span x-text="msg.action.data.notes"></span></p>
                                                </div>
                                            </div>
                                            <div class="mt-3 flex flex-wrap justify-end gap-2">
                                                <button type="button" @click="sendApprovalConfirmation('cancel', msg.action.data.claim_id, 'ms')" :disabled="isLoading" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-50" aria-label="Batalkan kelulusan">Batal</button>
                                                <button type="button" @click="sendApprovalConfirmation('confirm', msg.action.data.claim_id, 'ms')" :disabled="isLoading" class="rounded-lg bg-emerald-700 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-800 disabled:opacity-50" aria-label="Sahkan kelulusan">Sahkan</button>
                                            </div>
                                        </section>
                                    </template>

                                    <template x-if="msg.action?.status === 'confirmation_required' && msg.action.data.decision_summary">
                                        <p class="mt-2 text-xs text-slate-700" x-text="(msg.action.data.language === 'ms' ? 'Bajet bulan ini: RM ' : 'Month-to-date budget: RM ') + Number(msg.action.data.decision_summary.monthly_spent).toFixed(2) + ' / RM ' + Number(msg.action.data.decision_summary.monthly_cap).toFixed(2) + (msg.action.data.decision_summary.near_monthly_limit ? ' (near limit / menghampiri had)' : '')"></p>
                                    </template>
                                    <!-- Standard Action Pill Tag -->
                                    <template x-if="msg.action && msg.action.tool !== 'submit_claim' && msg.action.status !== 'confirmation_required'">
                                        <div class="mt-2.5 flex items-center">
                                            <span 
                                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-medium border"
                                                :class="msg.action.status === 'success' 
                                                    ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800/60' 
                                                    : 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800/60'"
                                            >
                                                <i :class="msg.action.status === 'success' ? 'fa-solid fa-check text-emerald-600 dark:text-emerald-400' : 'fa-solid fa-xmark text-rose-600 dark:text-rose-400'"></i>
                                                <span x-text="msg.action.label"></span>
                                            </span>
                                        </div>
                                    </template>
                                </div>

                                <!-- First-Person User Action Command Chips -->
                                <template x-if="getActions(msg.text).length > 0">
                                    <div class="mt-1.5 flex flex-wrap gap-1.5 pl-0.5">
                                        <template x-for="(actionItem, aIdx) in getActions(msg.text)" :key="aIdx">
                                            <button 
                                                type="button" 
                                                @click="sendQuickPrompt(actionItem)"
                                                :disabled="isLoading"
                                                class="text-[11px] font-medium px-2.5 py-1 rounded-full bg-white text-slate-700 border border-slate-200 {{ $roleChipHoverClass }} transition shadow-2xs flex items-center gap-1.5 cursor-pointer disabled:opacity-40"
                                            >
                                                <i class="fa-solid fa-chevron-right text-[9px] opacity-70"></i>
                                                <span x-text="actionItem"></span>
                                            </button>
                                        </template>
                                    </div>
                                </template>

                                <span class="text-[10px] text-slate-400 pl-1 font-mono" x-text="msg.timestamp"></span>
                            </div>
                        </div>
                    </template>
                </div>
            </template>

            <!-- Loading Thinking State -->
            <div x-show="isLoading" x-cloak class="flex items-start space-x-2">
                <div class="w-6 h-6 rounded-lg bg-white text-slate-600 flex items-center justify-center shrink-0 mt-0.5 text-[10px] border border-slate-200 shadow-2xs">
                    <i class="fa-solid fa-headset"></i>
                </div>
                <div class="rounded-2xl rounded-tl-sm px-3 py-2.5 bg-white border border-slate-200/80 shadow-2xs flex items-center space-x-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400 animate-bounce [animation-delay:-0.3s]"></span>
                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400 animate-bounce [animation-delay:-0.15s]"></span>
                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400 animate-bounce"></span>
                </div>
            </div>

            <!-- Role-Specific Quick Suggestion Chips -->
            <template x-if="messages.length <= 1">
                <div class="pt-1.5 flex flex-wrap gap-1.5">
                    <template x-for="chip in quickChips" :key="chip.label">
                        <button 
                            type="button"
                            @click="sendQuickPrompt(chip.prompt)"
                            class="text-[11px] font-medium px-2.5 py-1.5 rounded-lg bg-white text-slate-700 border border-slate-200 {{ $roleChipHoverClass }} transition-colors shadow-2xs flex items-center gap-1.5 cursor-pointer"
                        >
                            <i :class="chip.icon" class="text-slate-400 text-[10px]"></i>
                            <span x-text="chip.label"></span>
                        </button>
                    </template>
                </div>
            </template>
        </div>

        <div class="px-3 text-xs text-slate-600" role="status">
            <template x-if="savedDraft"><p>Continue where you left <button type="button" @click="resumeChatDraft()" class="underline">Resume</button> <button type="button" @click="discardChatDraft()" class="underline">Discard</button></p></template>
            <p x-text="draftNotice"></p>
            <button type="button" @click="saveChatDraft(); draftNotice = 'Draft saved on this browser.'" class="underline">Save draft</button>
        </div>
        <!-- Receipt Image Preview Chip (if selected) -->
        <template x-if="selectedFile">
            <div class="px-3.5 py-2 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs">
                <div class="flex items-center space-x-2 truncate">
                    <template x-if="imagePreview">
                        <img :src="imagePreview" alt="Attachment" class="w-7 h-7 rounded object-cover border border-slate-200 shrink-0" />
                    </template>
                    <div class="truncate">
                        <p class="font-medium text-slate-800 truncate text-[11px]" x-text="selectedFile.name"></p>
                        <p class="text-[9px] text-slate-400 font-mono" x-text="(selectedFile.size / 1024).toFixed(1) + ' KB'"></p>
                    </div>
                </div>
                <button 
                    type="button" 
                    @click="removeSelectedFile()" 
                    class="p-1 rounded text-slate-400 hover:text-rose-500 transition-colors cursor-pointer"
                    title="Remove receipt"
                >
                    <i class="fa-solid fa-xmark text-xs"></i>
                </button>
            </div>
        </template>

        <!-- Message Input Footer -->
        <div class="p-3 bg-white border-t border-slate-200 shrink-0">
            <form @submit.prevent="sendMessage()" class="flex items-end space-x-2">
                <!-- Hidden Receipt File Input -->
                <input 
                    type="file" 
                    x-ref="fileInput" 
                    @change="onFileSelected($event)" 
                    accept="image/jpeg,image/png,image/webp,application/pdf"
                    class="hidden"
                />

                <!-- File Attachment Trigger Button -->
                <button 
                    type="button" 
                    @click="$refs.fileInput.click()" 
                    title="Attach Receipt (Image / PDF)"
                    class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors focus:outline-none shrink-0 cursor-pointer"
                    aria-label="Attach Receipt"
                >
                    <i class="fa-solid fa-paperclip text-sm"></i>
                </button>

                <!-- Textarea Input (Dynamic Auto-Resize with Custom Scrollbar) -->
                <div class="relative flex-1">
                    <textarea 
                        x-ref="messageInput"
                        x-model="userInput"
                        @input="autoResizeInput($el)"
                        @keydown.enter.prevent="if (!$event.shiftKey) { sendMessage(); resetInputHeight($el); }"
                        rows="1"
                        placeholder="Ask assistant or upload a receipt..."
                        class="w-full resize-none overflow-y-auto max-h-[130px] py-2 px-3 text-xs sm:text-[13px] rounded-xl bg-slate-50 text-slate-900 border border-slate-200 focus:border-slate-400 focus:bg-white focus:outline-none transition-all placeholder-slate-400 scrollbar-thin chatbot-input-scroll"
                    ></textarea>
                </div>

                <!-- Send Button -->
                <button 
                    type="submit" 
                    :disabled="isLoading || (!userInput.trim() && !selectedFile)"
                    class="p-2.5 rounded-xl {{ $launcherAccent }} text-white disabled:opacity-35 disabled:cursor-not-allowed transition-all shadow-2xs focus:outline-none shrink-0 cursor-pointer"
                    aria-label="Send Message"
                >
                    <i class="fa-solid fa-arrow-up text-xs sm:text-sm"></i>
                </button>
            </form>
            <div class="hidden sm:flex mt-1.5 items-center justify-between text-[10px] text-slate-400 px-1">
                <span>Enter to send &middot; Shift + Enter for new line</span>
            </div>
        </div>

    </div>

    <!-- In-widget history reset confirmation -->
    <div x-show="resetConfirmOpen" x-cloak class="fixed inset-0 z-[110] flex items-center justify-center bg-slate-950/50 p-4" role="dialog" aria-modal="true" aria-labelledby="chat-reset-title" @keydown.escape.window="resetConfirmOpen = false">
        <div class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl" @click.away="resetConfirmOpen = false">
            <h2 id="chat-reset-title" class="text-sm font-bold text-slate-900">Clear conversation?</h2>
            <p class="mt-1.5 text-xs leading-relaxed text-slate-600">This clears the chat history and any receipt attached to this session.</p>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" @click="resetConfirmOpen = false" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Keep chat</button>
                <button type="button" @click="resetChat()" class="rounded-lg bg-rose-700 px-3 py-2 text-xs font-semibold text-white hover:bg-rose-800">Clear history</button>
            </div>
        </div>
    </div>

    <!-- Modal Overlay -->
    <div 
        x-show="editModalOpen" 
        x-cloak 
        class="fixed inset-0 z-[100] flex items-center justify-center p-3 sm:p-4 bg-slate-950/80"
        @keydown.escape.window="editModalOpen = false"
    >
        <div 
            x-show="editModalOpen"
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            class="relative w-full max-w-sm sm:max-w-md bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-slate-800 flex flex-col max-h-[88vh] overflow-hidden"
            @click.away="editModalOpen = false"
        >
            <!-- Modal Header -->
            <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-slate-50 dark:bg-slate-950 shrink-0">
                <div class="flex items-center gap-2">
                    <span class="w-6 h-6 rounded-md bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 flex items-center justify-center text-xs">
                        <i class="fa-solid fa-pen-to-square"></i>
                    </span>
                    <h4 class="text-xs font-semibold text-slate-900 dark:text-white" x-text="draftClaim.is_mileage ? 'Edit Journey Details' : 'Edit Claim Details'">Edit Claim Details</h4>
                </div>
                <button 
                    type="button" 
                    @click="editModalOpen = false" 
                    class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-300 p-1 cursor-pointer transition"
                >
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
            </div>

            <!-- Modal Form Body -->
            <div class="p-4 space-y-3 overflow-y-auto smartclaim-chat-scroll text-xs">
                <!-- Journey Details Form (when is_mileage) -->
                <template x-if="draftClaim.is_mileage">
                    <div class="space-y-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Origin / Lokasi Berlepas</label>
                            <input 
                                type="text" 
                                x-ref="modalOriginInput"
                                x-model="draftClaim.origin" 
                                @change="calculateDistance()"
                                placeholder="Search origin location via Google Places..."
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-blue-500 focus:outline-none"
                            >
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Destination / Lokasi Destinasi</label>
                            <input 
                                type="text" 
                                x-ref="modalDestInput"
                                x-model="draftClaim.destination" 
                                @change="calculateDistance()"
                                placeholder="Search destination address via Google Places..."
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-blue-500 focus:outline-none"
                            >
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Distance / Jarak (KM)</label>
                                <input 
                                    type="number" 
                                    step="0.1" 
                                    x-model="draftClaim.distance_km" 
                                    readonly
                                    placeholder="Auto-calculated via Places..."
                                    class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-600 dark:text-slate-400 focus:outline-none cursor-not-allowed font-medium"
                                >
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Calculated Payout (RM 0.60/KM)</label>
                                <input 
                                    type="text" 
                                    :value="'RM ' + (parseFloat(draftClaim.amount || 0).toFixed(2))" 
                                    readonly
                                    class="w-full bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-600 dark:text-slate-400 focus:outline-none cursor-not-allowed font-semibold"
                                >
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Personal Vehicle Plate</label>
                                <select 
                                    x-model="draftClaim.vehicle_plate"
                                    class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-blue-500 focus:outline-none"
                                >
                                    <option value="">-- Select Personal Vehicle --</option>
                                    <template x-for="v in personalVehicles" :key="'pveh-' + v.plate_number">
                                        <option :value="v.plate_number" x-text="v.plate_number + ' (' + (v.brand_model || v.vehicle_type || 'Car') + ')'"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Date of Journey</label>
                                <input 
                                    type="date" 
                                    x-model="draftClaim.date" 
                                    :max="new Date().toISOString().split('T')[0]"
                                    class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-blue-500 focus:outline-none"
                                >
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Corporate Purpose / Tujuan</label>
                            <textarea 
                                x-model="draftClaim.description" 
                                rows="2"
                                placeholder="Brief description of official journey..."
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-blue-500 focus:outline-none resize-none"
                            ></textarea>
                        </div>
                    </div>
                </template>

                <!-- Standard Receipt Claim Form (when not is_mileage) -->
                <template x-if="!draftClaim.is_mileage">
                    <div class="space-y-3">
                        <!-- Merchant -->
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Merchant / Peniaga</label>
                            <input 
                                type="text" 
                                x-model="draftClaim.merchant_name" 
                                placeholder="e.g. Petronas, McDonald's"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-blue-500 focus:outline-none"
                            >
                        </div>

                        <!-- Date & Amount (Row) -->
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Date / Tarikh</label>
                                <input 
                                    type="date" 
                                    x-model="draftClaim.date" 
                                    class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-blue-500 focus:outline-none"
                                >
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Amount (RM)</label>
                                <input 
                                    type="number" 
                                    step="0.01" 
                                    x-model="draftClaim.amount" 
                                    placeholder="0.00"
                                    class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-blue-500 focus:outline-none"
                                >
                            </div>
                        </div>

                        <!-- Expense Category (Dropdown) -->
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Expense Category</label>
                            <select 
                                x-model="draftClaim.category"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-blue-500 focus:outline-none"
                            >
                                <template x-for="cat in categories" :key="cat">
                                    <option :value="cat" x-text="cat" :selected="draftClaim.category === cat"></option>
                                </template>
                            </select>
                        </div>

                        <!-- Vehicle Plate (Conditional on Fuel Category) -->
                        <div x-show="isFuelCategory(draftClaim.category)" x-cloak class="space-y-1.5 p-2.5 rounded-xl bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200/80 dark:border-amber-800/60">
                            <div class="flex items-center justify-between">
                                <label class="block text-[11px] font-semibold text-amber-900 dark:text-amber-300">
                                    <i class="fa-solid fa-gas-pump mr-1"></i> Company Fleet Vehicle <span class="text-rose-500">*</span>
                                </label>
                                <span class="text-[9px] uppercase tracking-wider text-amber-700 dark:text-amber-400 font-bold bg-amber-100 dark:bg-amber-900/60 px-1.5 py-0.2 rounded">Required</span>
                            </div>
                            <select 
                                x-model="draftClaim.vehicle_plate"
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-blue-500 focus:outline-none"
                            >
                                <option value="">-- Select Company Fleet Vehicle --</option>
                                <template x-for="v in companyFleet" :key="'fleet-' + v.plate_number">
                                    <option :value="v.plate_number" x-text="v.plate_number + ' - ' + v.brand_model"></option>
                                </template>
                            </select>
                        </div>

                        <!-- Purpose -->
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Business Purpose / Description</label>
                            <textarea 
                                x-model="draftClaim.description" 
                                rows="2"
                                placeholder="Brief reason for expense..."
                                class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-blue-500 focus:outline-none resize-none"
                            ></textarea>
                        </div>
                    </div>
                </template>
            </div>

            <!-- Modal Footer -->
            <div class="px-4 py-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-end gap-2 bg-slate-50 dark:bg-slate-950 shrink-0">
                <button 
                    type="button" 
                    @click="editModalOpen = false" 
                    class="px-3.5 py-1.5 rounded-xl text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-800 text-xs font-medium transition cursor-pointer"
                >
                    Cancel
                </button>
                <button 
                    type="button" 
                    @click="saveEditedDetails()" 
                    class="px-3.5 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shadow-xs transition cursor-pointer flex items-center gap-1.5"
                >
                    <i class="fa-solid fa-check text-[10px]"></i>
                    <span>Save & Update Details</span>
                </button>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('js/claim-drafts.js') }}"></script>
<script>
function chatbotWidget(config) {
    return {
        isOpen: false,
        unreadCount: 0,
        messages: [],
        userInput: '',
        draftNotice: '',
        savedDraft: null,
        selectedFile: null,
        imagePreview: null,
        sessionReceiptPreview: null,
        isLoading: false,
        role: config.role || 'staff',
        userName: config.userName || 'User',
        roleBadge: config.roleBadge || 'Assistant',
        csrfToken: config.csrfToken,
        messageUrl: config.messageUrl,
        historyUrl: config.historyUrl,
        resetUrl: config.resetUrl,
        quickChips: [],
        categories: config.categories || [],
        companyFleet: config.companyFleet || [],
        personalVehicles: config.personalVehicles || [],
        googleMapsApiKey: config.googleMapsApiKey || '',
        originAutocomplete: null,
        destAutocomplete: null,
        editModalOpen: false,
        resetConfirmOpen: false,
        draftClaim: {
            is_mileage: false,
            origin: '',
            destination: '',
            distance_km: '',
            merchant_name: '',
            date: '',
            amount: '',
            category: '',
            vehicle_plate: '',
            description: ''
        },

        init() {
            this.setupQuickChips();
            this.$watch('draftClaim', () => this.saveChatDraft());
            this.$watch('userInput', () => this.saveChatDraft());
            window.addEventListener('pagehide', () => this.saveChatDraft());
            window.addEventListener('resume-chat-draft', () => this.resumeChatDraft());
            window.addEventListener('discard-chat-draft', () => this.discardChatDraft());
            setTimeout(() => { this.savedDraft = window.smartClaimDrafts?.read('{{ auth()->id() }}', 'chat'); }, 500);

            const savedIsOpen = sessionStorage.getItem('smartclaim_chatbot_open');
            if (savedIsOpen === 'true') {
                this.isOpen = true;
            }

            const savedUnread = parseInt(sessionStorage.getItem('smartclaim_chatbot_unread') || '0', 10);
            this.unreadCount = isNaN(savedUnread) ? 0 : savedUnread;

            this.loadHistory();

            this.$watch('userInput', () => {
                this.$nextTick(() => {
                    this.autoResizeInput(this.$refs.messageInput);
                });
            });
        },

        discardChatDraft() {
            window.smartClaimDrafts?.discard('{{ auth()->id() }}', 'chat');
            this.savedDraft = null;
            this.draftClaim = { is_mileage: false, merchant_name: '', amount: '', category: '', vehicle_plate: '', description: '' };
            this.userInput = '';
            this.draftNotice = 'Draft discarded.';
        },
        saveChatDraft() {
            if (this.isLoading || !window.smartClaimDrafts) return;
            if (!this.userInput.trim() && !this.draftClaim.merchant_name && !this.draftClaim.origin) return;
            smartClaimDrafts.save('{{ auth()->id() }}', 'chat', { userInput: this.userInput, draftClaim: this.draftClaim });
        },
        resumeChatDraft() {
            const draft = window.smartClaimDrafts?.read('{{ auth()->id() }}', 'chat');
            if (!draft) return;
            this.userInput = String(draft.fields.userInput || '');
            this.draftClaim = { ...this.draftClaim, ...draft.fields.draftClaim };
            this.isOpen = true;
            this.savedDraft = null;
            this.draftNotice = 'Draft restored. Reattach proof and request a fresh preview before submitting.';
            if (this.draftClaim.merchant_name || this.draftClaim.origin) this.editModalOpen = true;
        },
        async loadHistory() {
            try {
                if (!this.historyUrl) {
                    this.setupInitialGreeting();
                    return;
                }

                const res = await fetch(this.historyUrl, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                if (!res.ok) {
                    this.setupInitialGreeting();
                    return;
                }

                const data = await res.json();
                if (data && data.status === 'success' && Array.isArray(data.messages) && data.messages.length > 0) {
                    this.messages = data.messages;
                    if (data.session_receipt_preview) {
                        this.sessionReceiptPreview = data.session_receipt_preview;
                    }
                    this.scrollToBottom();
                } else {
                    this.setupInitialGreeting();
                }
            } catch (e) {
                this.setupInitialGreeting();
            }
        },

        setupInitialGreeting() {
            let greetingText = '';
            if (this.role === 'manager') {
                greetingText = `Hello ${this.userName}. I can help review pending claims, inspect policy compliance, and check claim details.`;
            } else if (this.role === 'finance' || this.role === 'fin') {
                greetingText = `Hello ${this.userName}. I can help inspect claim vouchers, verify receipt integrity, and review disbursement queues.`;
            } else {
                greetingText = `Hello ${this.userName}. Upload a receipt, calculate mileage, or check your claim status below.`;
            }

            this.messages = [
                {
                    id: Date.now(),
                    sender: 'bot',
                    text: greetingText,
                    timestamp: this.formatTime(new Date()),
                    action: null
                }
            ];
        },

        setupQuickChips() {
            if (this.role === 'manager') {
                this.quickChips = [
                    { label: 'Pending Approvals', prompt: 'List recent claims awaiting manager approval.', icon: 'fa-regular fa-clock' },
                    { label: 'Flagged Claims', prompt: 'Show high-risk or flagged claims needing review.', icon: 'fa-solid fa-shield-halved' },
                    { label: 'Check Claim #CLM-1', prompt: 'Check the status and details of claim #CLM-1.', icon: 'fa-solid fa-magnifying-glass' }
                ];
            } else if (this.role === 'finance' || this.role === 'fin') {
                this.quickChips = [
                    { label: 'Pending Audits', prompt: 'Show recent pending claims awaiting audit.', icon: 'fa-solid fa-list-check' },
                    { label: 'Ready for Payout', prompt: 'List manager-approved claims ready for disbursement.', icon: 'fa-solid fa-money-bill-transfer' },
                    { label: 'Check Claim #CLM-1', prompt: 'Check the details and risk score for claim #CLM-1.', icon: 'fa-solid fa-magnifying-glass' }
                ];
            } else {
                this.quickChips = [
                    { label: 'My Recent Claims', prompt: 'What is the status of my recent claims?', icon: 'fa-solid fa-list-ul' },
                    { label: 'Submit Receipt Claim', prompt: 'I want to submit an expense receipt claim', icon: 'fa-solid fa-receipt' },
                    { label: 'Claim Mileage', prompt: 'I want to claim mileage allowance', icon: 'fa-solid fa-route' },
                    { label: 'Monthly Budget', prompt: 'Check my remaining monthly budget limits', icon: 'fa-solid fa-chart-pie' }
                ];
            }
        },

        autoResizeInput(el) {
            if (!el) return;
            el.style.height = 'auto';
            const maxHeight = 130; // Maximum height in pixels (~5 lines ceiling)
            el.style.height = Math.min(el.scrollHeight, maxHeight) + 'px';
        },

        resetInputHeight(el) {
            if (el) {
                el.style.height = 'auto';
            }
        },

        toggleOpen() {
            this.isOpen = !this.isOpen;
            sessionStorage.setItem('smartclaim_chatbot_open', this.isOpen ? 'true' : 'false');
            if (this.isOpen) {
                this.unreadCount = 0;
                sessionStorage.setItem('smartclaim_chatbot_unread', '0');
                this.$nextTick(() => {
                    this.scrollToBottom();
                    if (this.$refs.messageInput) {
                        this.$refs.messageInput.focus();
                    }
                });
            }
        },

        closeChat() {
            this.isOpen = false;
            sessionStorage.setItem('smartclaim_chatbot_open', 'false');
        },

        onFileSelected(event) {
            const file = event.target.files[0];
            if (!file) return;

            if (file.size > 5 * 1024 * 1024) {
                alert('File size exceeds the 5MB limit. Please upload a smaller receipt image.');
                event.target.value = '';
                return;
            }

            this.selectedFile = file;

            if (file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = (e) => {
                    this.imagePreview = e.target.result;
                    this.sessionReceiptPreview = e.target.result;
                };
                reader.readAsDataURL(file);
            } else {
                this.imagePreview = null;
            }
        },

        removeSelectedFile() {
            this.selectedFile = null;
            this.imagePreview = null;
            if (this.$refs.fileInput) {
                this.$refs.fileInput.value = '';
            }
        },

        sendQuickPrompt(prompt) {
            this.userInput = prompt;
            this.sendMessage();
        },

        sendApprovalConfirmation(decision, claimId, language = 'en') {
            this.userInput = language === 'ms'
                ? (decision === 'confirm' ? `Sahkan kelulusan CLM-${claimId}` : `Batalkan kelulusan CLM-${claimId}`)
                : (decision === 'confirm' ? `Confirm approval for CLM-${claimId}` : `Cancel approval for CLM-${claimId}`);
            this.sendMessage(decision, claimId);
        },

        async sendMessage(approvalConfirmation = null, approvalConfirmationId = null) {
            const text = this.userInput.trim();
            const file = this.selectedFile;

            if (!text && !file && !approvalConfirmation) return;
            if (this.isLoading) return;

            // Old confirmation cards cannot be used after a topic change or decision.
            this.messages.forEach(message => {
                if (message.action?.status === 'confirmation_required') message.action = null;
            });
            const previewSnapshot = this.imagePreview;
            if (previewSnapshot) {
                this.sessionReceiptPreview = previewSnapshot;
            }

            // Push User Message to Feed
            this.messages.push({
                id: Date.now(),
                sender: 'user',
                text: text || (file ? `[Attached: ${file.name}]` : ''),
                timestamp: this.formatTime(new Date()),
                image_preview: previewSnapshot
            });

            // Reset input fields
            this.userInput = '';
            this.resetInputHeight(this.$refs.messageInput);
            this.removeSelectedFile();
            this.isLoading = true;
            this.scrollToBottom();

            // Prepare Form Data payload
            const formData = new FormData();
            if (text) formData.append('message', text);
            if (file) formData.append('receipt', file);
            if (approvalConfirmation) {
                formData.append('approval_confirmation', approvalConfirmation);
                formData.append('approval_confirmation_id', String(approvalConfirmationId));
            }

            const requestController = new AbortController();
            const requestTimer = setTimeout(() => requestController.abort(), {{ config('claims.request_timeout_seconds') }} * 1000);
            try {
                const response = await fetch(this.messageUrl, {
                    signal: requestController.signal,
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken,
                        'Accept': 'application/json'
                    },
                    body: formData
                });

                const data = await response.json();

                if (response.ok && data.status === 'success') {
                    if (!data.action_executed && (this.hasStructuredDetails(data.reply) || this.isMileageDraft(data.reply))) this.openEditModal(data.reply, false);
                    if (data.action_executed?.tool === 'submit_claim' && data.action_executed?.status === 'success') {
                        window.smartClaimDrafts?.discard('{{ auth()->id() }}', 'chat');
                        this.savedDraft = null;
                        this.draftClaim = { is_mileage: false, merchant_name: '', amount: '', category: '', vehicle_plate: '', description: '' };
                    }
                    this.messages.push({
                        id: Date.now() + 1,
                        sender: 'bot',
                        text: data.reply || 'Request processed.',
                        timestamp: this.formatTime(new Date()),
                        action: data.action_executed || null,
                        is_error: false
                    });
                } else {
                    this.messages.push({
                        id: Date.now() + 1,
                        sender: 'bot',
                        text: data.message || (data.reply ?? 'Unable to process the request at this time.'),
                        timestamp: this.formatTime(new Date()),
                        action: null,
                        is_error: true
                    });
                }

                if (!this.isOpen) {
                    this.unreadCount++;
                    sessionStorage.setItem('smartclaim_chatbot_unread', String(this.unreadCount));
                }

            } catch (err) {
                this.messages.push({
                    id: Date.now() + 1,
                    sender: 'bot',
                    text: 'The request could not be completed in time. Check claim history before retrying a submission or approval. Your draft is kept.',
                    timestamp: this.formatTime(new Date()),
                    action: null,
                    is_error: true
                });
            } finally {
                clearTimeout(requestTimer);
                this.isLoading = false;
                this.saveChatDraft();
                this.scrollToBottom();
            }
        },

        async resetChat() {
            try {
                const response = await fetch(this.resetUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken,
                        'Accept': 'application/json'
                    }
                });
                if (!response.ok) return;
            } catch (e) {
                return;
            }

            window.smartClaimDrafts?.discard('{{ auth()->id() }}', 'chat');
            this.savedDraft = null;
            this.draftClaim = { is_mileage: false, merchant_name: '', amount: '', category: '', vehicle_plate: '', description: '' };
            this.userInput = '';
            this.draftNotice = '';
            this.resetConfirmOpen = false;
            sessionStorage.removeItem('smartclaim_chatbot_open');
            sessionStorage.removeItem('smartclaim_chatbot_unread');
            this.setupInitialGreeting();
            this.removeSelectedFile();
            this.sessionReceiptPreview = null;
            this.unreadCount = 0;
            this.scrollToBottom();
        },

        scrollToBottom() {
            this.$nextTick(() => {
                const container = this.$refs.chatScroll;
                if (container) {
                    container.scrollTop = container.scrollHeight;
                }
            });
        },

        formatTime(date) {
            return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        },

        formatMarkdown(rawText) {
            if (!rawText) return '';

            let safe = String(rawText)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');

            // Linkify Claim IDs (e.g. CLM-298374, #CLM-3) into clickable badges
            safe = safe.replace(/(?:#|\b)CLM-?(\d+)\b/gi, (match, id) => {
                return `<a href="{{ route('claims.history') }}?claim_id=${id}" class="inline-flex items-center gap-1 font-mono font-semibold text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 bg-blue-50 dark:bg-blue-950/60 hover:bg-blue-100 dark:hover:bg-blue-900/40 px-1.5 py-0.5 rounded border border-blue-200/80 dark:border-blue-800 transition text-[11px] underline underline-offset-2" title="Click to view voucher details in history"><span>CLM-${id}</span> <i class="fa-solid fa-arrow-up-right-from-square text-[9px]"></i></a>`;
            });

            // Bold
            safe = safe.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
            // Italic
            safe = safe.replace(/(^|[^\*])\*([^\*]+)\*([^\*]|$)/g, '$1<em>$2</em>$3');

            // Headings
            safe = safe.replace(/^### (.*$)/gim, '<p class="font-bold text-slate-900 dark:text-white mt-1.5 mb-0.5">$1</p>');
            safe = safe.replace(/^## (.*$)/gim, '<p class="font-bold text-slate-900 dark:text-white mt-2 mb-1">$1</p>');
            safe = safe.replace(/^# (.*$)/gim, '<p class="font-bold text-slate-900 dark:text-white mt-2 mb-1">$1</p>');

            let lines = safe.split('\n');
            let inList = false;
            let formatted = [];

            for (let line of lines) {
                let trimmed = line.trim();

                // Actions and suggestions are extracted and rendered as interactive buttons below
                if (/^(?:⚡\s*(?:Action|Tindakan):|💡\s*(?:Suggestion|Cadangan):)/i.test(trimmed)) {
                    continue;
                }

                // Sanitize and flatten any Markdown pipe table lines (| Col | Col |)
                if (/^\|(?:\s*:?-+:?\s*\|)+$/.test(trimmed)) {
                    continue; // Skip table header separator |---|---|
                }
                if (trimmed.startsWith('|') && trimmed.endsWith('|') && trimmed.length > 2) {
                    let cells = trimmed.slice(1, -1).split('|').map(c => c.trim()).filter(c => c.length > 0);
                    // Skip table header label rows
                    if (cells.length > 0 && /^(?:id|no|claim|amount|jumlah|date|tarikh|merchant|peniaga|status)/i.test(cells[0])) {
                        continue;
                    }
                    if (cells.length > 0) {
                        trimmed = '* ' + cells.join(' — ');
                    }
                }

                if (trimmed.startsWith('* ') || trimmed.startsWith('- ')) {
                    if (!inList) {
                        inList = true;
                        formatted.push('<ul class="my-1 space-y-0.5 pl-4 list-disc list-outside">');
                    }
                    formatted.push('<li class="leading-snug">' + trimmed.substring(2) + '</li>');
                } else {
                    if (inList) {
                        inList = false;
                        formatted.push('</ul>');
                    }
                    if (trimmed.length > 0) {
                        if (/^(Merchant|Date|Amount|Category|Purpose|Vehicle Plate|Peniaga|Tarikh|Jumlah|Kategori|Tujuan|Plat Kenderaan):/i.test(trimmed)) {
                            formatted.push('<p class="font-mono text-[11px] leading-tight py-0.5 text-slate-700 dark:text-slate-300 font-medium">' + trimmed + '</p>');
                        } else {
                            formatted.push('<p class="mb-1 last:mb-0 leading-normal">' + trimmed + '</p>');
                        }
                    }
                }
            }

            if (inList) {
                formatted.push('</ul>');
            }

            return formatted.join('');
        },

        getActions(text) {
            if (!text) return [];
            const actions = [];
            const lines = String(text).split('\n');
            for (let line of lines) {
                const trimmed = line.trim();
                const actionMatch = trimmed.match(/^⚡\s*(?:Action|Tindakan):\s*(.+)$/i);
                if (actionMatch) {
                    let act = this.normalizeActionText(actionMatch[1].trim());
                    if (act) actions.push(act);
                    continue;
                }

                const suggMatch = trimmed.match(/^💡\s*(?:Suggestion|Cadangan):\s*(.+)$/i);
                if (suggMatch) {
                    let act = this.normalizeActionText(suggMatch[1].trim());
                    if (act) actions.push(act);
                }
            }
            return [...new Set(actions)].filter(action => {
                const hasPrimary = this.hasStructuredDetails(text) || this.isMileageDraft(text);
                return !hasPrimary || !/(proceed.*submit|submit.*claim|hantar.*tuntutan|teruskan.*hantar)/i.test(action);
            });
        },

        normalizeActionText(text) {
            if (!text) return '';
            let str = text.trim();

            if (str.endsWith('?')) {
                if (/^would you like (?:me )?to submit a new (?:receipt )?claim/i.test(str) || /^do you want to submit (?:a )?new claim/i.test(str) || /^do you have a receipt ready to submit/i.test(str)) {
                    return 'I want to submit a new receipt claim';
                }
                if (/^would you like (?:me )?to check (?:the status of )?(?:your )?recent claims/i.test(str)) {
                    return 'What is the status of my recent claims?';
                }
                if (/^would you like (?:me )?to check your (?:remaining )?monthly budget/i.test(str)) {
                    return 'Check my monthly budget balance';
                }
                if (/^adakah anda (?:ingin|mahu) (?:membuat|menghantar) tuntutan baharu/i.test(str) || /^adakah anda mempunyai resit/i.test(str)) {
                    return 'Saya mahu hantar tuntutan resit baharu';
                }
                if (/^adakah anda (?:ingin|mahu) (?:saya )?menyemak (?:status )?tuntutan/i.test(str)) {
                    return 'Semak status tuntutan terkini saya';
                }
                if (/^adakah anda (?:ingin|mahu) (?:saya )?menyemak (?:baki )?bajet/i.test(str)) {
                    return 'Semak baki had bajet bulanan saya';
                }

                str = str.replace(/^(Would you like to |Do you want to |Would you like me to )/i, '')
                         .replace(/^(Adakah anda ingin |Adakah anda mahu )/i, '')
                         .replace(/\?+$/, '')
                         .trim();
                if (str.length > 0) {
                    str = str.charAt(0).toUpperCase() + str.slice(1);
                }
            }

            return str;
        },

        isCurrentPreview(message) {
            const last = this.messages.filter(item => item.sender === 'bot').at(-1);
            return last?.id === message.id && !this.isLoading;
        },
        hasStructuredDetails(text) {
            if (!text) return false;
            return /(?:Merchant|Peniaga|Kedai):\s*[^\n]+/i.test(text) &&
                   /(?:Amount|Jumlah):\s*RM\s*[\d\.]+/i.test(text);
        },

        isMileageDraft(text) {
            if (!text) return false;
            return /Mileage Claim Draft/i.test(text) || /Draf Tuntutan Mileage/i.test(text);
        },

        isMileageMissingEvidence(text) {
            if (!this.isMileageDraft(text)) return false;
            if (this.selectedFile || this.sessionReceiptPreview) return false;
            const proofMatch = text.match(/(?:Proof of Travel|Bukti Perjalanan):\s*([^\n\r]+)/i);
            if (proofMatch) {
                const val = proofMatch[1].replace(/^\*\*|\*\*$/g, '').trim().toLowerCase();
                return val === 'unspecified' || val === 'missing' || val === 'tiada' || val === '-' || val.includes('unspecified') || val.includes('missing');
            }
            return true;
        },

        isFuelCategory(cat) {
            return /fuel|petrol/i.test(cat || '');
        },

        isFuelMissingPlate(text) {
            if (!text) return false;
            const isFuel = /Category:\s*Fuel/i.test(text) || /Kategori:\s*(?:Fuel|Petrol)/i.test(text);
            if (!isFuel) return false;
            const plateMatch = text.match(/(?:Vehicle Plate|Plat Kenderaan):\s*([^\n\r]+)/i);
            if (!plateMatch) return true;
            const plateVal = plateMatch[1].trim();
            return plateVal.toLowerCase() === 'unspecified' || plateVal === '-' || plateVal === '';
        },

        ensureGoogleMapsLoaded(callback) {
            if (typeof google !== 'undefined' && google.maps && google.maps.places) {
                callback();
                return;
            }
            if (window.googleMapsScriptLoading) {
                window.addEventListener('google-maps-loaded', callback, { once: true });
                return;
            }
            if (document.getElementById('google-maps-script')) {
                window.addEventListener('google-maps-loaded', callback, { once: true });
                return;
            }
            if (!this.googleMapsApiKey) {
                return;
            }
            window.googleMapsScriptLoading = true;
            const existingCallback = window.initGoogleMapsCallback;
            window.initGoogleMapsCallback = function() {
                if (typeof existingCallback === 'function') existingCallback();
                window.dispatchEvent(new Event('google-maps-loaded'));
                callback();
            };
            const script = document.createElement('script');
            script.id = 'google-maps-script';
            script.src = `https://maps.googleapis.com/maps/api/js?key=${this.googleMapsApiKey}&libraries=places,geometry&callback=initGoogleMapsCallback`;
            script.async = true;
            script.defer = true;
            document.head.appendChild(script);
        },

        initPlacesAutocomplete() {
            this.ensureGoogleMapsLoaded(() => {
                const originEl = this.$refs.modalOriginInput;
                const destEl = this.$refs.modalDestInput;
                if (!originEl || !destEl || typeof google === 'undefined' || !google.maps || !google.maps.places) return;

                const options = {
                    componentRestrictions: { country: 'my' }
                };

                if (!this.originAutocomplete) {
                    this.originAutocomplete = new google.maps.places.Autocomplete(originEl, options);
                    this.originAutocomplete.addListener('place_changed', () => {
                        const place = this.originAutocomplete.getPlace();
                        this.draftClaim.origin = place.formatted_address || place.name || originEl.value;
                        this.calculateDistance();
                    });
                }

                if (!this.destAutocomplete) {
                    this.destAutocomplete = new google.maps.places.Autocomplete(destEl, options);
                    this.destAutocomplete.addListener('place_changed', () => {
                        const place = this.destAutocomplete.getPlace();
                        this.draftClaim.destination = place.formatted_address || place.name || destEl.value;
                        this.calculateDistance();
                    });
                }
            });
        },

        calculateDistance() {
            if (!this.draftClaim.origin || !this.draftClaim.destination) return;
            if (typeof google === 'undefined' || !google.maps || !google.maps.DistanceMatrixService) return;

            const service = new google.maps.DistanceMatrixService();
            service.getDistanceMatrix({
                origins: [this.draftClaim.origin],
                destinations: [this.draftClaim.destination],
                travelMode: google.maps.TravelMode.DRIVING,
                unitSystem: google.maps.UnitSystem.METRIC,
            }, (response, status) => {
                if (status === 'OK' && response.rows[0]?.elements[0]?.status === 'OK') {
                    const meters = response.rows[0].elements[0].distance.value;
                    const km = (meters / 1000).toFixed(1);
                    this.draftClaim.distance_km = km;
                    this.updateMileagePayout();
                }
            });
        },

        updateMileagePayout() {
            const km = parseFloat(this.draftClaim.distance_km || 0);
            this.draftClaim.amount = (km * 0.60).toFixed(2);
        },

        openEditModal(text, showModal = true) {
            if (this.isMileageDraft(text)) {
                let origin = '';
                let destination = '';
                let distance = '';
                let payout = '';
                let vehicle = '';
                let journeyDate = '';
                let purpose = '';

                const lines = String(text).split('\n');
                for (const line of lines) {
                    const mOrigin = line.match(/(?:Origin|Lokasi Berlepas):\s*([^\n\r]+)/i);
                    if (mOrigin) origin = mOrigin[1].replace(/^\*\*|\*\*$/g, '').trim();

                    const mDest = line.match(/(?:Destination|Lokasi Destinasi):\s*([^\n\r]+)/i);
                    if (mDest) destination = mDest[1].replace(/^\*\*|\*\*$/g, '').trim();

                    const mDist = line.match(/(?:Estimated Distance|Anggaran Jarak):\s*([0-9]+(?:\.[0-9]+)?)/i);
                    if (mDist) distance = mDist[1].trim();

                    const mPayout = line.match(/(?:Calculated Payout|Pengiraan Bayaran):\s*(?:RM\s*)?([0-9]+(?:\.[0-9]+)?)/i);
                    if (mPayout) payout = mPayout[1].trim();

                    const mVeh = line.match(/(?:Vehicle|Kenderaan):\s*([^\n\r]+)/i);
                    if (mVeh) {
                        const rawVeh = mVeh[1].replace(/^\*\*|\*\*$/g, '').trim();
                        const plateOnly = rawVeh.split('(')[0].trim();
                        vehicle = plateOnly;
                    }

                    const mDate = line.match(/(?:Date of Journey|Tarikh Perjalanan|Date|Tarikh):\s*([^\n\r]+)/i);
                    if (mDate) journeyDate = mDate[1].replace(/^\*\*|\*\*$/g, '').trim();

                    const mPurp = line.match(/(?:Purpose|Tujuan):\s*([^\n\r]+)/i);
                    if (mPurp) purpose = mPurp[1].replace(/^\*\*|\*\*$/g, '').trim();
                }

                if (!payout && distance) {
                    payout = (parseFloat(distance) * 0.60).toFixed(2);
                }

                let matchedVehicle = '';
                if (vehicle) {
                    const found = this.personalVehicles.find(v => v.plate_number.toUpperCase() === vehicle.toUpperCase());
                    if (found) {
                        matchedVehicle = found.plate_number;
                    }
                }
                if (!matchedVehicle && this.personalVehicles.length > 0) {
                    matchedVehicle = this.personalVehicles[0].plate_number;
                }

                let normalizedDate = new Date().toISOString().split('T')[0];
                if (journeyDate) {
                    const ymdMatch = journeyDate.match(/\b([0-9]{4}-[0-9]{2}-[0-9]{2})\b/);
                    if (ymdMatch) {
                        normalizedDate = ymdMatch[1];
                    } else {
                        const parsed = new Date(journeyDate);
                        if (!isNaN(parsed.getTime())) {
                            normalizedDate = parsed.toISOString().split('T')[0];
                        }
                    }
                }

                this.draftClaim = {
                    is_mileage: true,
                    origin: origin,
                    destination: destination,
                    distance_km: distance,
                    amount: payout,
                    merchant_name: origin && destination ? `Aero Art Mileage: ${origin} to ${destination}` : 'Aero Art Mileage',
                    date: normalizedDate,
                    category: 'Travel & Lodging',
                    vehicle_plate: matchedVehicle,
                    description: purpose || (origin && destination ? `Official travel from ${origin} to ${destination}` : 'Mileage Allowance'),
                };

                this.editModalOpen = showModal;
                this.$nextTick(() => {
                    if (showModal) this.initPlacesAutocomplete();
                });
                return;
            }

            let merchant = '';
            let date = '';
            let amount = '';
            let category = '';
            let description = '';
            let vehiclePlate = '';

            const lines = String(text).split('\n');
            for (const line of lines) {
                const mMerch = line.match(/^(?:Merchant|Peniaga):\s*(.+)$/i);
                if (mMerch) merchant = mMerch[1].trim();

                const mDate = line.match(/^(?:Date|Tarikh):\s*([0-9]{4}-[0-9]{2}-[0-9]{2})/i);
                if (mDate) date = mDate[1].trim();

                const mAmt = line.match(/^(?:Amount|Jumlah):\s*(?:RM\s*)?([0-9]+(?:\.[0-9]+)?)/i);
                if (mAmt) amount = mAmt[1].trim();

                const mCat = line.match(/^(?:Category|Kategori):\s*(.+)$/i);
                if (mCat) category = mCat[1].trim();

                const mDesc = line.match(/^(?:Purpose|Tujuan):\s*(.+)$/i);
                if (mDesc) description = mDesc[1].trim();

                const mPlate = line.match(/^(?:Vehicle Plate|Plat Kenderaan):\s*(.+)$/i);
                if (mPlate) vehiclePlate = mPlate[1].trim();
            }

            let matchedCat = this.categories[0] || 'Staff Operational Meals';
            if (category) {
                const lowerCat = category.toLowerCase();
                const found = this.categories.find(c => c.toLowerCase() === lowerCat || c.toLowerCase().includes(lowerCat) || lowerCat.includes(c.toLowerCase()));
                if (found) matchedCat = found;
                else if (lowerCat.includes('fuel') || lowerCat.includes('petrol')) matchedCat = 'Fuel & Fleet Logistics (Corporate Fleet / Petrol)';
                else if (lowerCat.includes('meal') || lowerCat.includes('food')) matchedCat = 'Staff Operational Meals';
                else if (lowerCat.includes('pantry') || lowerCat.includes('grocer')) matchedCat = 'Office Pantry & Amenities (Groceries, Supplies)';
                else if (lowerCat.includes('supplies') || lowerCat.includes('stationery')) matchedCat = 'Office Supplies & Stationery';
                else if (lowerCat.includes('hardware') || lowerCat.includes('tools')) matchedCat = 'Site Tools & Hardware (Mr. DIY, Tools, Repairs)';
                else if (lowerCat.includes('transport') || lowerCat.includes('toll')) matchedCat = 'Transportation & Toll';
                else if (lowerCat.includes('travel') || lowerCat.includes('lodging')) matchedCat = 'Travel & Lodging';
            }

            let matchedFleetPlate = '';
            if (vehiclePlate && vehiclePlate.toLowerCase() !== 'unspecified' && vehiclePlate !== '-') {
                const inFleet = this.companyFleet.find(v => v.plate_number.toUpperCase() === vehiclePlate.toUpperCase());
                if (inFleet) {
                    matchedFleetPlate = inFleet.plate_number;
                }
            }

            let normalizedReceiptDate = new Date().toISOString().split('T')[0];
            if (date) {
                const ymdMatch = date.match(/\b([0-9]{4}-[0-9]{2}-[0-9]{2})\b/);
                if (ymdMatch) {
                    normalizedReceiptDate = ymdMatch[1];
                } else {
                    const parsed = new Date(date);
                    if (!isNaN(parsed.getTime())) {
                        normalizedReceiptDate = parsed.toISOString().split('T')[0];
                    }
                }
            }

            this.draftClaim = {
                is_mileage: false,
                origin: '',
                destination: '',
                distance_km: '',
                merchant_name: merchant,
                date: normalizedReceiptDate,
                amount: amount,
                category: matchedCat,
                vehicle_plate: matchedFleetPlate,
                description: description || 'Expense submitted via SmartClaim AI Assistant',
            };

            this.editModalOpen = showModal;
        },

        editDetails(text) {
            this.openEditModal(text);
        },

        saveEditedDetails() {
            this.editModalOpen = false;
            const plate = (this.draftClaim.vehicle_plate || '').trim();

            if (this.draftClaim.is_mileage) {
                const dist = parseFloat(this.draftClaim.distance_km || 0);
                const payout = (dist * 0.60).toFixed(2);
                let message = `Here are my updated journey details for review:\n` +
                    `Origin: ${this.draftClaim.origin || ''}\n` +
                    `Destination: ${this.draftClaim.destination || ''}\n` +
                    `Estimated Distance: ${dist} KM\n` +
                    `Calculated Payout: RM ${payout}\n` +
                    `Vehicle: ${plate || 'Personal Vehicle'}\n` +
                    `Date of Journey: ${this.draftClaim.date || ''}\n` +
                    `Purpose: ${this.draftClaim.description || 'Official travel'}`;
                this.userInput = message;
                this.sendMessage();
                return;
            }

            let message = `Here are my updated claim details for review:\n` +
                `Merchant: ${this.draftClaim.merchant_name || 'Merchant'}\n` +
                `Date: ${this.draftClaim.date || ''}\n` +
                `Amount: RM ${parseFloat(this.draftClaim.amount || 0).toFixed(2)}\n` +
                `Category: ${this.draftClaim.category || 'Office Supplies'}\n` +
                `Purpose: ${this.draftClaim.description || 'Expense claim'}`;
            if (this.isFuelCategory(this.draftClaim.category)) {
                message += `\nVehicle Plate: ${plate || 'Unspecified'}`;
            }
            this.userInput = message;
            this.sendMessage();
        }
    };
}
</script>
