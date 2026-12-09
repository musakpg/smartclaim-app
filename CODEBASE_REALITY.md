# SmartClaim Codebase Reality — Phase 0 Read-Only Recon

Recon date: 2026-12-09 (Asia/Kuala_Lumpur)
Branch: openbot-audit

## Scope and evidence
This pass inspected repository instructions, web routes, controller/model/migration inventories, and focused auth, claim, vehicle, OCR/feedback, policy, file-access, finance, and benchmark paths. php artisan route:list --except-vendor resolved 105 routes. This was source-level read-only recon; no tests, database mutations, or runtime workflow submissions were performed. Findings describe code observed, not full end-to-end behavior.

## Repository and instruction baseline
- AGENT.md now contains the supplied constitution. AGENTS.md remains present and was reviewed. No direct contradiction was found in stack, database safety, minimal-edit, or audit requirements. AGENTS.md requires php artisan test after feature work; this assignment is read-only recon, so no feature was changed and tests were not run. The constitution's Phase 0 gate freezes backend changes until this report is reviewed.
- The application is Laravel 10 / PHP with Blade. Feature controllers live under Staff, Manager, Finance, Admin, Procurement in addition to root controllers. Models and migrations exist for claims, vehicles, mileage rates, policies, audit logs, benchmarks, AI feedback, pending registrations, and cash advances.
- routes/web.php currently exposes 105 non-vendor routes. The route listing confirms public GET and POST /register, manager and finance groups, authenticated staff claim/vehicle/advance routes, and authenticated /files/{folder}/{filename}.
- Initial edits to AuthController.php and ChatbotController.php were preserved on openbot-audit and committed as baseline e0ab62e (Baseline existing controller edits). The stray untracked file t --count HEAD was removed.

## Phase 0 findings by acceptance area

### Authentication and registration
- AuthController::processLogin rejects inactive accounts, invalidates session and regenerates CSRF token; successful login regenerates the session. CheckUserActive is in the web middleware group and logs out/invalidate sessions for users later deactivated.
- Gap: public self-registration remains enabled at GET and POST /register. AuthController::processRegister writes pending registrations with a five-minute activation token and attempts email delivery, but this is self-registration, not a Manager-initiated staff/finance invitation. If delivery fails, it deletes the pending row and reports an error; no offline copy-link fallback was found. processSetupPassword creates role Staff.
- Manager user management/status routes exist, but no invitation route was found in the route listing.

### Expense claims, duplicate receipts, OCR, learning, and policy explanations
- FraudDetectionService::evaluateClaimRisk uses hash_file('sha256', ...) and checks claims for matching hashes. ClaimSubmissionController::store also hashes uploaded bytes and rejects duplicates with a claim reference. The check is application-level; no unique database constraint was verified in inspected migrations. No timing measurement was performed, so the under-30ms target is unverified. The inspected controller message is English-only.
- app/Services/ReceiptOcrService.php integrates Google Cloud Vision and stores temporary images on the private disk. A demo bypass exists. Provider behavior was not tested end to end.
- ClaimSubmissionController records category and amount discrepancies through AiFeedback::recordDiscrepancy; ActiveLearningService creates AiLearningFeedback records and can add merchant keywords to categories. Runtime persistence was not exercised.
- BudgetEnforcementService reads active ExpensePolicy limits and calculates single-claim and monthly cap violations; claim submission calls it. Risk analysis emits concrete fraud flags (duplicate, invoice match, OCR amount inflation, weekend, EXIF, mileage variance). Whether all policy findings are persisted/displayed to Finance was not established.

### Vehicle and mileage
- Staff vehicle submission writes approval_status = Pending; manager actions approve/reject. Claim creation filters the vehicle picker to approved vehicles with unexpired road tax, and store also checks owner, personal ownership, approval, expiry.
- Mileage payout is server-calculated using round($km * $ratePerKm, 2) and reads MileageRate, with fallback rates. However, mileage_km itself is accepted from request in initial submission and resubmission. No independent server-side route-distance derivation was verified, leaving client distance manipulation as a review item.

### Finance settlement, advances, and benchmarks
- Single settlement uses DB::transaction() and locks claim with lockForUpdate(). Batch settlement also uses a transaction and locks eligible claims. Audit log calls are present.
- Contra settlement deducts min(claim amount, remaining advance balance), updates balance/status, and requires bank proof/reference for a difference above the advance. The advance row is not visibly locked in the inspected code; concurrency safety for simultaneous contra payments needs focused review.
- ModelEvaluationController::runBenchmark iterates stored ModelBenchmark samples and recomputes extraction/classification and correctness from stored OCR payload/labels. This is dynamic per benchmark sample, but no connection from live OCR/feedback records into this computation was verified. Metrics API/dashboard were not exercised.

### Private file access and demo reset
- Receipt submission stores files on private disk. FileAccessController requires authentication, checks path traversal, authorizes claim/vehicle owners and allows manager/finance. It also has public-disk legacy fallbacks. Direct public URL exposure was not tested; fallback merits review against the no-direct-access requirement.
- No safe demo clean-state utility or seeder was identified in the inspected route/service/migration and top-level listing review. Preservation of accounts/policies and 5–10 historical claims while clearing hashes remains unverified and needs targeted search before implementation.

## Read-only checks run
- php artisan route:list --except-vendor succeeded and showed 105 routes.
- Unsupported options --columns and --compact were rejected by this Artisan version; the supported listing then succeeded.
- No test suite or database command was run.

## Phase 0 conclusion
Recon is complete with implementation evidence and gaps. Per the constitution, backend changes remain gated on review of this report. Highest-priority confirmed mismatches are public self-registration/no manager invite route, no offline activation-link fallback in the inspected registration flow, request-supplied mileage distance, and legacy public-disk serving fallback. Contra advance locking, live-source benchmark metrics, duplicate localization/performance guarantees, detailed policy-to-Finance explanation, and demo reset utility need targeted follow-up.

