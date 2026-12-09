# SmartClaim Demo Readiness

**Status:** Live Render deployment verified; online QA and safe cleanup completed, with live mileage and some Finance/Cash Advance outcomes explicitly unverified
**Date:** 2026-12-09  
**Pipeline:** Phases 0–5 completed; Phase 2 QA passed after two bounded Architect fix loops, Phase 3 UI polish completed, live Phase 5 QA and post-test cleanup completed.

## Checkpoint commits

- `e0ab62e` — baseline existing controller edits
- `f67662c` — Phase 1 backend protections and demo reset tooling
- `42d6af9` — local MySQL TLS configuration fix
- `1ec0fce` — filter ineligible vehicles from mileage assistant payload
- `7b1e701` — Phase 3 Blade/Tailwind UX polish

## Final reset and verification

Ran `php artisan smartclaim:demo-reset --force` against the local Laragon `smartclaim` database using the testing environment configuration with the database name explicitly set to `smartclaim`.

- Removed: 1 QA account and its 3 claims
- Cleared: 3 receipt hashes matching the supplied test receipts
- Preserved: 10 historical claims
- Read-back counts: 3 core demo accounts; 0 QA accounts; 10 claims; 7 expense policies; 2 mileage rates; 8 vehicles
- `php artisan route:list --except-vendor`: 106 routes loaded
- `php artisan test`: 92 tests passed, 533 assertions
- Designer's `php artisan view:cache` check passed; views were cleared afterward

## QA outcome

Phase 2 passed the guest and role route sweeps; invitation and activation; mileage payout and tamper rejection; duplicate receipt detection and bilingual `CLM-{claim_id}` message; feedback logging; graceful OCR failure handling; private file authorization; manager approvals and audit logs; live AI telemetry; and the pending-vehicle exclusion regression.

The local QA environment did not return readable OCR text, but live Google Vision OCR extracted merchant, location, date, amount, and payment method from `resit 7.jpeg`. Finance batch settlement was reported successful by QA, but the pre-cleanup TiDB read-back showed both QA claims as `Approved`; the persisted reimbursement result and claim-linked audit evidence are therefore unverified. Cash Advance request persistence/approval is also unverified.

## UX polish and remaining scope

Designer addressed the pending-vehicle hint, OCR progress copy, active role badges, Finance projector layout and receipt/XAI cards, and branded 403/404/500 views. Architect later replaced push `alert()` calls with accessible inline status and added a reactive Google Maps distance spinner, without modifying the login view.

See [QA_TEST_REPORT.md](QA_TEST_REPORT.md) for detailed observed outcomes and [AGENT_WORKLOG.md](AGENT_WORKLOG.md) for the audit trail.

## Phase 5 live verification and cleanup

Committed Phase 5 JS feedback changes as `dca0a21`, merged `openbot-audit` into `main` as `f99ebf0`, and pushed `main` successfully. The Dockerfile already runs the additive migrations via `php artisan migrate --force` before starting PHP-FPM and Nginx. Local `view:cache` succeeded and the suite passed (92 tests, 533 assertions).

After manual deployment, `GET /register` returned `404`; both additive migrations were found in the live TiDB migration history. Live QA verified public and role routing, invitations, vehicle approval and tamper blocking, real Google Vision extraction, bilingual duplicate blocking, chatbot policy response, claim review pages, and AI health telemetry. Live mileage submission and travel-proof authorization could not be verified. QA reported batch disbursement as successful, but the pre-cleanup database read-back showed both QA claims as `Approved`, so the persisted settlement is unverified. No Cash Advance row existed for the QA user when checked before cleanup.

The safe live reset removed 1 QA account and 2 QA claims, trimmed 2 older claims to preserve 10, and cleared 6 hashes. Architect also removed the detached QA vehicle (`vehicle_id=90001`). Final live counts: 3 core accounts; 0 QA accounts; 10 claims; 7 policies; 2 mileage rates; 6 vehicles; 0 test-receipt hash matches. No schema reset was run. See [QA_TEST_REPORT.md](QA_TEST_REPORT.md) for the full live matrix and the reconciliation notes.
