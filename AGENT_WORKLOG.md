# Agent Work Log

- Timestamp: 2026-12-10T19:37:48.970Z
- File: resources/views/claims/history.blade.php
- Reason: Correct Staff claim detail attachment previews.
- Change: Receipt previews fill their gray box with a 520px height cap; mileage proofs render full-width at natural height in a top-aligned card. Click-to-zoom is preserved.

- Timestamp: 2026-12-10T19:37:48.970Z
- File: resources/views/manager/verification.blade.php
- Reason: Correct Manager claim detail attachment previews.
- Change: Receipt image sizing and mileage card natural-height/full-width styling; retained zoom interaction.

- Timestamp: 2026-12-11T05:11:00+08:00
- File: app/Services/GeminiChatbotService.php
- Reason: Remove generic or model-invented follow-up text after chatbot actions and improve role-specific policy and queue responses.
- Change: Format claim, submission, and approval results from trusted action data; add live policy/rate context and explicit queue filters for review, payout-ready, flagged, and recent claims.

- Timestamp: 2026-12-11T05:11:00+08:00
- File: app/Services/ChatbotActionService.php
- Reason: Make approval actions reviewable before changing claim state and return payout-ready records for Finance queries.
- Change: Added role-checked, read-only approval previews and explicit queue filtering; action execution still rechecks role, conflict-of-interest, and current status.

- Timestamp: 2026-12-11T05:11:00+08:00
- File: app/Http/Controllers/ChatbotController.php
- Reason: Bind approval confirmation to the authenticated session, claim ID, and a short expiry, and clear it on reset.
- Change: Added confirm/cancel handling that only executes the server-stored pending approval after the user confirms; reset removes pending approvals.

- Timestamp: 2026-12-11T05:11:00+08:00
- File: resources/views/components/chatbot-widget.blade.php
- Reason: Improve narrow-width wrapping and give users a clear in-widget approval and history-reset flow.
- Change: Added message wrapping, a readable approval summary with Confirm/Cancel controls, and an accessible reset confirmation dialog that reports server failures without clearing the UI.

- Timestamp: 2026-12-11T05:11:00+08:00
- File: tests/Feature/ChatbotEndpointTest.php
- Reason: Cover language-aware structured responses, approval previews/confirmation, and Finance payout queue filtering.
- Change: Added tests for read-only approval preview, role gating, cancel versus confirm behavior, structured English/BM claim summaries, and Approved-only payout queue results.

- Timestamp: 2026-12-11T00:00:00+08:00
- File: resources/views/claims/history.blade.php
- Reason: Keep all claim attachments at natural aspect ratio and prevent the preview from stretching to the audit column height.
- Change: Removed fixed/max image and wrapper heights; padded gray preview at 2.5 spacing and set all previews to full-width, natural-height block images with click-to-zoom preserved.

- Timestamp: 2026-12-11T00:00:00+08:00
- File: resources/views/manager/verification.blade.php
- Reason: Apply the same natural-size preview behavior in Manager claim detail.
- Change: Removed capped/stretched receipt sizing; aligned the preview to the top with natural-height full-width images and retained click-to-zoom.

- Timestamp: 2026-12-11T00:30:00+08:00
- File: app/Services/ClaimRecordAttachmentRenderer.php
- Reason: Provide a truthful loadable visual fallback when source files are missing from the claims database.
- Change: Added GD renderers for receipt-claim record summaries and disbursement advices. Both carry prominent labels clarifying they are reconstructed from app records and are not original merchant or bank evidence.

- Timestamp: 2026-12-11T00:30:00+08:00
- File: app/Console/Commands/ReconstructMissingClaimAttachments.php
- Reason: Fill only missing/broken attachment records without modifying valid existing image rows.
- Change: Added a dry-run-first command that validates existing attachments, copies local-only valid files to TiDB, renders labeled record summaries for missing receipt/mileage images, and creates labeled advice only when payment reference and paid timestamp are present.

- Timestamp: 2026-12-11T00:32:00+08:00
- File: app/Console/Kernel.php
- Reason: Ensure the new reconstruction command is explicitly registered in Laravel's console kernel.
- Change: Registered `ReconstructMissingClaimAttachments` alongside automatic command discovery.

- Timestamp: 2026-12-11T00:00:00+08:00
- File: resources/views/finance/auditing.blade.php
- Reason: Apply the same natural-size preview behavior in Finance claim detail.
- Change: Removed capped/stretched receipt sizing; aligned the preview to the top with natural-height full-width images and retained click-to-zoom.

- Timestamp: 2026-12-10T19:37:48.970Z
- File: resources/views/finance/auditing.blade.php
- Reason: Correct Finance claim detail attachment previews.
- Change: Receipt image sizing and mileage card natural-height/full-width styling; retained zoom interaction.
# 2026-12-11 06:03 +08:00
- File: `routes/web.php`
  - Reason: Chrome received the static manifest with `application/json`, and the manifest URL needed public, explicit MIME handling.
  - Change: Added an unauthenticated `/manifest.json` route serving the PWA manifest as `application/manifest+json` with safe cache and nosniff headers.
- File: `resources/pwa/manifest.json`
  - Reason: Provide a source manifest for the public Laravel endpoint and a stable login start URL.
  - Change: Defined complete install metadata, root scope/start URL, and separate standard and maskable 192px/512px PNG icons.
- File: `public/manifest.json`
  - Reason: The public static file bypassed Laravel's manifest MIME response.
  - Change: Removed the static copy so `/manifest.json` resolves through the public route.
- Files: `public/icons/icon-maskable-192x192.png`, `public/icons/icon-maskable-512x512.png`
  - Reason: The existing icon artwork was edge-to-edge and unsuitable when masked by supported launchers.
  - Change: Added centered padded variants sized for maskable icon safe zones.
- File: `public/favicon.ico`
  - Reason: The existing favicon was a zero-byte file.
  - Change: Replaced it with a validated 32x32 ICO image.
- File: `public/sw.js`
  - Reason: The service worker did not cache shell assets and needed explicit safeguards around authenticated content.
  - Change: Added a small public shell-asset cache, old-cache cleanup, network-only navigation, and exclusions for private files and API routes.
- Files: `resources/views/layouts/partials/pwa-head.blade.php`, `resources/views/layouts/partials/notification-bell.blade.php`
  - Reason: Keep manifest linking consistent and avoid duplicate service-worker registration.
  - Change: Pointed the shared PWA head at the explicit manifest route, linked the validated favicon, and surfaced registration errors; removed the second registration attempt.
- Files: `resources/views/claims/pdf_voucher.blade.php`, `resources/views/exports/claim-voucher-pdf.blade.php`, `resources/views/errors/403.blade.php`, `resources/views/errors/404.blade.php`, `resources/views/errors/419.blade.php`, `resources/views/errors/500.blade.php`
  - Reason: Keep PWA manifest discovery consistent on standalone web views.
  - Change: Updated PDF manifest links and included the shared PWA head on app error pages.
- File: `tests/Feature/PwaAssetsTest.php`
  - Reason: Guard the install metadata, MIME type, required icon dimensions, login link, and service-worker cache boundaries.
  - Change: Added feature coverage for the public manifest and shell-cache safety.
# 2026-12-11 06:39 +08:00
- File: `public/sw.js`
  - Reason: Android Chrome's install sheet could stall while the service worker waited on shell asset network fetches during install.
  - Change: Removed network pre-caching from the install event; the worker now activates promptly and keeps network-first navigation plus runtime shell caching and private/API exclusions.
- File: `app/Services/ChatbotActionService.php`
  - Reason: Monthly budget answers lacked actual MTD usage and claim status results omitted recorded audit context.
  - Change: Added role-scoped MTD budget aggregation against active category policies and included policy/fraud flags in status results.
- File: `app/Services/GeminiChatbotService.php`
  - Reason: Budget requests needed live figures, compound status/rate prompts lost one answer, and approval pronouns could infer a claim.
  - Change: Added budget tool/formatter guidance, mileage-rate append for compound lookups, flag-reason rendering, ambiguous approval clarification, BM approval rendering, and matching action label.
- File: `app/Http/Controllers/ChatbotController.php`
  - Reason: Approval confirmation language needed to remain consistent with the preview language.
  - Change: Carried the pending preview language through confirmation and formatted the confirmation outcome in that language.
- File: `resources/views/components/chatbot-widget.blade.php`
  - Reason: BM-speaking users needed approval preview cards and explicit action buttons in BM.
  - Change: Added localized BM confirmation card while preserving the existing English card and explicit confirm/cancel controls.
- File: `tests/Feature/ChatbotEndpointTest.php`
  - Reason: Cover the reported budget, query-composition, ambiguity, and localization regressions.
  - Change: Added tests for personal/company MTD calculations, compound flagged claim plus mileage-rate output, ambiguous approval clarification, and BM preview wording.
- File: `tests/Feature/PwaAssetsTest.php`
  - Reason: Guard Android install icon variants and prevent network-blocking service-worker install logic from returning.
  - Change: Validate all four declared icon variants as compact readable PNGs and assert the install handler skips waiting without network fetches.
- File: `AGENT_WORKLOG.md`
  - Reason: Record the accountability trail for every file changed in this fix.
  - Change: Added timestamped reasons and change summaries for the PWA, chatbot, and regression-test updates.

# 2026-12-11 07:07 +08:00
- File: `app/Services/ClaimReviewService.php`
  - Reason: Date-policy and near-duplicate checks were inconsistent across submission and review paths.
  - Change: Added configured date validation, advisory near-duplicate findings, policy rechecks, and live budget decision summaries.
- File: `config/claims.php`
  - Reason: Avoid scattered validity and timeout magic values.
  - Change: Centralize default 90-day validity, warning action, near-budget threshold, confirmation expiry and request timeout.
- File: `database/migrations/2026_12_11_000002_add_claim_validity_to_expense_policies.php`
  - Reason: Persist company policy validity settings on MySQL and TiDB.
  - Change: Add validity_days and date_violation_action with safe warning defaults.
- File: `public/js/claim-drafts.js`
  - Reason: Unsubmitted form and chatbot fields were lost on navigation.
  - Change: Add per-user browser draft storage, expiry, resume and discard without file bytes or confirmation tokens.
- File: `resources/views/components/claim-decision-review.blade.php`
  - Reason: Approval needed an inspectable editable review step.
  - Change: Show live budget/risk/flags, notes, optional receipt corrections and explicit confirmation checkbox.
- File: `resources/views/components/claim-draft-resume.blade.php`
  - Reason: Dashboard needed a restrained draft recovery entry.
  - Change: Show browser-scoped unfinished form/chat drafts with resume/discard and reattachment guidance.
- File: `tests/Feature/ClaimPhaseTwoTest.php`
  - Reason: Protect date, duplicate, correction, confirmation and audit boundaries.
  - Change: Add behavior tests for configured validity, advisory matches, cross-role restrictions, atomic edits, rejection/revision logs and stale confirmations.
- File: `app/Http/Controllers/ChatbotController.php`
  - Reason: Old confirmations survived topic changes and claim changes after a preview.
  - Change: Clear topic-switched/idle state, use configured expiry, and verify a locked claim fingerprint before confirmation.
- File: `app/Http/Controllers/Finance/ClaimAuditingController.php`
  - Reason: Finance decision panels needed real budget context.
  - Change: Supply decision summaries for visible paginated/AJAX claims.
- File: `app/Http/Controllers/Manager/ClaimVerificationController.php`
  - Reason: Reviewers needed controlled corrections and accurate decision history.
  - Change: Validate allowlisted receipt corrections under the existing row lock, recompute review flags, preserve notes, and record actual pre-save fields/status; enforce demo separation.
- File: `app/Http/Controllers/Manager/ExpensePolicyController.php`
  - Reason: Managers needed validated date-policy settings.
  - Change: Accept bounded validity-day values and warn/block/ignore choices.
- File: `app/Http/Controllers/Staff/ClaimSubmissionController.php`
  - Reason: Form submission/resubmission needed common review and draft completion signaling.
  - Change: Apply date/duplicate/policy checks in the transaction, propagate validation failures safely, and signal successful draft completion.
- File: `app/Models/AuditLog.php`
  - Reason: Event metadata needed consistent role and timestamp.
  - Change: Attach actor role and ISO timestamp to recorded after-state payloads.
- File: `app/Models/ExpensePolicy.php`
  - Reason: Date validity was not configurable per policy.
  - Change: Allow validity-day and date-action policy fields.
- File: `app/Services/BudgetEnforcementService.php`
  - Reason: Budget enforcement differed from MTD reporting and could count the edited claim twice.
  - Change: Use inclusive transaction-date MTD bounds, exclude returned/cancelled claims, and allow excluding the current claim.
- File: `app/Services/ChatbotActionService.php`
  - Reason: Chatbot submission bypassed advisory checks and approval source states were too broad.
  - Change: Apply common claim review, return decision summaries/fingerprints, restrict preview states/demo scope, and include soft/date warnings in flagged queues.
- File: `app/Services/GeminiChatbotService.php`
  - Reason: Structured flag arrays printed poorly and pending approvals needed a snapshot.
  - Change: Render meaningful localized flag descriptions, ignore check-only findings, attach preview fingerprint, and extend status translations.
- File: `resources/views/auth/login.blade.php`
  - Reason: Cold-start sign-in gave no progress feedback.
  - Change: Show immediate sign-in status and delayed server wake-up guidance during the normal browser POST.
- File: `resources/views/claims/create.blade.php`
  - Reason: Claim fields needed intentional and automatic draft recovery.
  - Change: Watch editable fields, save on changes/navigation, restore safely, and require file reattachment.
- File: `resources/views/components/chatbot-widget.blade.php`
  - Reason: Duplicate submit chips, stale buttons, drafts and stalled requests harmed interaction.
  - Change: Deduplicate submit suggestions, invalidate old approval controls, add browser draft recovery and bounded request handling with safe retry guidance.
- File: `resources/views/dashboard.blade.php`
  - Reason: Saved drafts were undiscoverable and successful submissions left stale drafts.
  - Change: Include draft recovery card and clear the submitted form draft after successful persistence.
- File: `resources/views/finance/auditing.blade.php`
  - Reason: Finance pre-approval lacked an explicit review/edit step.
  - Change: Include the shared decision summary/correction/notes controls before pre-approval.
- File: `resources/views/manager/expense-policies.blade.php`
  - Reason: Policy validity settings needed an editable interface.
  - Change: Add validity days and warning/block/ignore settings to the existing policy editor.
- File: `resources/views/manager/verification.blade.php`
  - Reason: Manager approval lacked an explicit review/edit step.
  - Change: Include shared decision summary/correction/notes controls before final approval.
- File: `AGENT_WORKLOG.md`
  - Reason: Maintain the required per-file accountability trail.
  - Change: Record each Phase 1/2 implementation and regression-test change.
- Local tooling (outside repository): `phase2_edit.py`, `phase2_ui.py`, `phase2_drafts.py`, `phase2_finish.py`, `phase2_tests.py` in the agent working directory.
  - Reason: Apply bounded replacements and construct regression cases without changing unrelated files.
  - Change: Created local edit helpers; these are not release files.

- Follow-up: tests/Feature/ClaimPhaseTwoTest.php now distinguishes pre-existing observer logs from decision logs and refreshes the fixture before a second transition.

- Follow-up: `resources/views/components/chatbot-widget.blade.php`
  - Reason: OCR previews must be saved automatically and old submit cards must not remain actionable after a topic change.
  - Change: Save parsed preview fields without opening a modal; restore through the existing editor with proof reattachment; clear completed/reset drafts and limit submit cards to the current reply.
- Follow-up: `app/Http/Controllers/ChatbotController.php`
  - Reason: Topic switches must not retain old uploaded proof as active submission evidence.
  - Change: Clear receipt/OCR context on budget, policy, status, queue or payout questions.
- File: `tests/Browser/claim-drafts.test.cjs`
  - Reason: Verify draft persistence and recovery, user isolation and receipt submit-chip deduplication independently of an LLM or production database.
  - Change: Added Node behavior tests for storage, expiry, deduplicated suggestions and automatic OCR draft recovery without restoring file bytes.

- Follow-up: `resources/views/finance/auditing.blade.php` and `tests/Feature/ClaimPhaseTwoTest.php`
  - Reason: Finance needed a visible structured rejection path alongside the existing revision and pre-approval controls.
  - Change: Added reason, mandatory notes and explicit rejection confirmation using the existing locked decision endpoint; exercise Finance rejection in the decision regression test.

- Follow-up: `resources/views/claims/create.blade.php`, `resources/views/components/chatbot-widget.blade.php`, `resources/views/components/claim-draft-resume.blade.php`, `tests/Browser/claim-drafts.test.cjs`
  - Reason: Discarded or completed drafts must not be recreated by a subsequent navigation save.
  - Change: Suppress unchanged discarded form drafts, reset discarded chat fields, hide successfully submitted drafts before card initialization, and add a discard/auto-save regression case.


- File: `app/Http/Controllers/PolicyConfigController.php`
  - Reason: Company Policy did not load category-specific claim date settings or apply configured defaults to the view.
  - Change: Eager-load policy categories, normalize missing values from the 90-day/flag defaults, and pass defaults to the view.
- File: `resources/views/policy/index.blade.php`
  - Reason: Staff and managers could not see the configured claim validity period or how missing, future, and expired dates are handled.
  - Change: Add a readable category-by-category date rules section, read-only indicator for non-managers, and a Manager-only link to the protected editor.
- File: `resources/views/manager/expense-policies.blade.php`
  - Reason: Existing manager controls did not explain the 90-day default or clearly group the date handling choices.
  - Change: Clarify validity and handling labels and describe the default window.
- File: `tests/Feature/CompanyPolicyVisibilityTest.php`
  - Reason: Cover Staff read-only visibility and Manager configuration access without production data.
  - Change: Add role-based feature tests for rendered policy values, protected editor access, and denied Staff edits.

- File: `resources/views/layouts/partials/manager-sidebar.blade.php`
  - Reason: Managers had no direct navigation entry to the shared Company Policy rules page.
  - Change: Add a role-protected sidebar link to Company Policy & Date Rules.
