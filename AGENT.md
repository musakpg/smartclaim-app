# SMARTCLAIM — MASTER PROJECT CONSTITUTION (`AGENT.md`)

## 1. Project Identity & Environment
- **System:** SmartClaim: An Automated Expense Claim Management System (Case Study: Aero Art Sdn Bhd)
- **Local Environment:** Laragon (Windows), PHP 8.x, Laravel 10 (MVC), MySQL (`smartclaim` database)
- **Production Parity:** Render (Docker web service) + TiDB Cloud Serverless (`utf8mb4_unicode_ci`)
- **Frontend Stack:** Blade Templates, Tailwind CSS, Alpine.js
- **Cloud APIs:** Google Cloud Vision API (OCR), Google Maps Platform (Places Autocomplete & Distance Matrix API)

---

## 2. Strict Multi-Agent Role Matrix & Boundaries
All agents operating in this repository MUST obey their assigned domain boundaries. Crossing role boundaries is strictly prohibited.

| Agent Name | Model Tier | Permitted Domain & Skills | Strictly Forbidden Actions |
| :--- | :--- | :--- | :--- |
| **`Architect`** | `GPT-6-Luna (Medium)` | Backend logic, Controllers, Models, SQL/TiDB queries, Security (`SHA-256`, `lockForUpdate()`, `private` disk IDOR), OCR/XAI/Benchmarking math, Email activation (`pending_registrations`), and surgical bug fixes. | Do NOT redesign frontend aesthetics unless required to wire a functional backend control. Do NOT run `migrate:fresh` or `db:wipe`. |
| **`Tester`** | `Gemini 4 Neon Low` | Read-only route sweeps (`route:list`), end-to-end flow QA across Staff/Manager/Finance, edge-case testing with real receipts, and logging findings in `QA_TEST_REPORT.md`. | **ZERO CODE EDITS.** Forbidden from creating, modifying, or deleting any `.php`, `.blade.php`, `.js`, `.css`, or `.sql` application files. |
| **`Designer`** | `Gemini 4 Neon Medium` | Presentation UI/UX polish in `.blade.php` & Tailwind CSS, active navbar Role Badge, async API loading spinners, modal/table responsiveness, and clean error views (`403`/`404`/`500`). | Forbidden from touching Controllers, Models, Routes, SQL queries, validation logic, `@csrf`, `readonly` flags, or Alpine.js/JS DOM hooks. |

---

## 3. Zero-Hole Safety Buffers (Mandatory for All Agents)
1. **Recon Before Edit (`CODEBASE_REALITY.md`):** Never assume a controller, route, or method exists based on database table names. All backend modifications are frozen until Phase 0 (`CODEBASE_REALITY.md`) is completed and reviewed.
2. **Git Branch Protection:** All changes must happen strictly inside the `openbot-audit` branch—never directly on `main` until user approval.
3. **Strict Sequential Pipeline:** Execute strictly in order: **`Architect` (Recon & Fixes) -> `Tester` (Verification) -> `Designer` (UI Polish)**. Never run multiple agents concurrently on the same codebase.
4. **Surgical Edits Only:** Never rewrite working files from scratch or delete existing migrations/files. Modify only targeted methods or Blade blocks.
5. **Mandatory Audit Trail (`AGENT_WORKLOG.md`):** Every agent that inspects, tests, or edits files MUST append a concise entry to `AGENT_WORKLOG.md` containing: `[Timestamp] | [Agent Name] | [Action/Files Touched] | [Summary]`.
6. **Token & RAM Discipline:** Read only files relevant to the current task. Never run heavy builds or test suites concurrently with other local projects.

---

## 4. Core Functional & Demo Acceptance Standards
1. **Manager-Only Registration:** Public `/register` must be disabled. Manager invites Staff/Finance via email (`pending_registrations`) with an activation link AND a fallback "Copy Activation Link" UI button for offline/delayed-SMTP demos.
2. **Flow 1 (Expense Claim & Fraud):** Binary `hash_file('sha256')` blocks duplicate receipts in <30ms referencing `CLM-{claim_id}` (BM/EN); Google Vision OCR pre-fills fields and logs user edits to `ai_feedback`; Explainable AI (`claim_audit_reasons` + `expense_policies`) generates real human-readable policy reasons.
3. **Flow 2 (Vehicle & Mileage):** Staff registers vehicle (`Pending`) -> Manager approves -> Only approved, valid-roadtax vehicles appear in Mileage Claims; server-side `round($km * $ratePerKm, 2)` enforces `readonly` distance from Google Distance Matrix.
4. **Flow 3 (Finance & AI Health Check):** Partial and full `cash_advances` contra-deduction math is exact; bulk payout uses `DB::transaction()` + `lockForUpdate()` and writes to `audit_logs`; AI Health Check (`model_benchmarks`) reflects real dynamic metrics rather than hardcoded numbers.
5. **Presentation & Security Readiness:** Private disk (`receipts`) files render properly for authorized roles without IDOR leaks; active Role Badge is visible on the top navbar; demo reset preserves 5–10 realistic historical claims while clearing test receipt hashes.