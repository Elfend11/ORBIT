# Remediation Phase 3 Report — ORBIT

**Project:** ORBIT — Organization Management & Monitoring System  
**Scope:** Remediation Phase 3 (`F-01`, `F-02`, `F-07`) with documentation sync and regression verification  
**Date:** 21 December 2026  
**Repository state:** Uncommitted working tree over baseline `e484d77` with earlier Phase 2 changes preserved. No commit or push performed.  
**Overall status:** **PARTIALLY VERIFIED** — implementation and automated tests for `F-01`, `F-02`, and `F-07` are **VERIFIED** on SQLite in-memory; validation on MySQL 8.0+ remains **BLOCKED**, `M12-03` remains In Progress, and ORBIT is **not production-ready**.

---

## 1. Executive Summary

Phase 3 implemented the approved decisions for three findings:

- **`F-01` — Task Rejection — VERIFIED:** The Secretary can reject a task currently in `Menunggu Verifikasi` with a mandatory reason. The task returns to `Sedang Dikerjakan`, verification metadata is cleared, progress is recalculated, and the rejection is recorded append-only in `audit_logs` with `rejection_reason`. The task can be corrected and resubmitted; it never becomes `Selesai` without verification. No schema change was required.
- **`F-02` — LPJ Format Support — VERIFIED:** Only formats that can actually be validated, stored, read, and extracted are accepted: **PDF** and **DOCX**. Extension and MIME must match the allowlist, the size limit is 10 MB, and `.doc`/Word 97-2003 and other formats are rejected with `422` before persistence. No storage-only format is exposed. Existing LPJ state machine, revision history, and append-only version rules are preserved.
- **`F-07` — Controller Architecture Refactor — VERIFIED:** Audit-affected and touched controllers were refactored toward thin Laravel controllers with Form Requests for validation, Services for business logic/transactions/audit, and existing Policies for authorization. Existing routes, response shapes, status codes, error messages, and role behavior were preserved.
- **Documentation:** `docs/requirement.md` (status remains Draft), `docs/architecture.md`, `docs/api.md`, `docs/rules.md`, `docs/database.md`, `docs/tasks.md`, and `README.md` were synchronized with the approved decisions.
- **Verification:** Final full suite executed on SQLite in-memory (`php artisan test --compact`): **205 passed, 1 skipped, 2052 assertions, 0 failed**, exit code `0`, duration `15.08s`. The skipped test is the opt-in `MySqlSmokeTest`, which is not run against the user/development database. Targeted tests: **45 passed, 432 assertions**, duration `4.30s`.
- **Unchanged boundaries:** `.env`, Laragon/user database, frontend, `docs/design.md`, dependencies, and migrations were not modified. No migration, rollback, `DROP`, or `TRUNCATE` was executed. No commit or push was performed.

### Status Summary

| Item | Status | Evidence / Limitation |
| :--- | :--- | :--- |
| `F-01` Task Rejection | **VERIFIED** | Implemented and covered by `TaskVerificationTest` (14 passed in full suite; 8 rejection scenarios added) |
| `F-02` LPJ Format Support | **VERIFIED** | Implemented and covered by `LpjFormatSupportTest` (7 passed) plus existing LPJ suites (18 passed) |
| `F-07` Controller Architecture Refactor | **VERIFIED** | Implemented and covered by `ControllerRefactoringTest` (6 passed) plus full regression suite |
| MySQL 8.0+ database validation (`M12-03`) | **BLOCKED** | Only MariaDB 10.4.32 is available; seven remediation migrations remain unrun on the development/user database; no isolated MySQL 8.0+ staging environment |
| Requirement document status finalization | **BLOCKED** | `docs/requirement.md` remains `Status Dokumen: Draft Kebutuhan Sistem`; changing it requires explicit authorization |

---

## 2. Requirement Decisions Implemented

### `F-01` — Task Rejection Decisions

- Rejection requires a mandatory, non-blank reason (maximum 1,000 characters).
- A rejected task returns to `Sedang Dikerjakan`; it does not remain in a verification state.
- A rejected task can be corrected and submitted again to `Menunggu Verifikasi`.
- A task never becomes `Selesai` without Secretary verification.
- Only actors authorized by Policy may verify or reject; on the write route this means an active `sekretaris`; guest returns `401`, `ketua` returns `403`.
- Rejection history is traceable through the existing append-only `audit_logs` mechanism; no new table or column was added.
- The four task statuses remain exactly `Belum Dikerjakan`, `Sedang Dikerjakan`, `Menunggu Verifikasi`, `Selesai`.
- Rejection is part of the existing verification workflow, not a new workflow.

### `F-02` — LPJ Format Support Decisions

- Accepted formats are limited to those technically supported by validation, reading, and extraction: PDF and DOCX.
- Extension and MIME allowlists are both enforced and must match as a pair.
- Formats that cannot be processed when extraction is required are rejected, including `.doc`/`application/msword`.
- No format is claimed as supported merely because upload succeeds; there is no storage-only LPJ format.
- No new packages were added; PhpWord and Dompdf behavior was verified against actual file MIME detection.
- LPJ statuses remain exactly `uploaded`, `extracted`, `reviewed`, `verified`, `rejected`.
- Size validation (10 MB), corrupt/fake-MIME rejection, extraction failure handling, status consistency, stale-extraction prevention, and append-only version history are preserved or strengthened.

### `F-07` — Architecture Refactor Decisions

- Standardize on Laravel MVC with thin controllers, Form Requests for validation, Service Layer for business logic and database transactions, Policy authorization, and the existing REST API contract.
- Preserve existing API responses, behavior, routes, and status codes.
- Avoid duplicate logic/services/Form Requests and avoid unrelated mass refactoring.
- Prioritize audit-affected/touched controllers and run regression checks after each group.
- Form Request `authorize()` returns `true`; authorization remains enforced through role middleware and Policies in controllers, not hidden in the frontend.
- Do not move authorization to the frontend.

---

## 3. `F-01` Task Rejection Implementation

### Route and Authorization

- Added `POST /internal/tasks/{task}/reject` in the `role:sekretaris` group in `routes/web.php`.
- Controller calls `$this->authorize('update', $task)`, consistent with existing Policy-based authorization.
- Guests receive `401`; `ketua` receives `403`; only active `sekretaris` may execute the action.

### Validation

- Added `App\Http\Requests\Internal\RejectTaskRequest`.
- Rule: `reason` is `required`, `string`, `max:1000`.
- Service additionally trims the reason; a blank/whitespace-only value throws `RuntimeException('Alasan penolakan wajib diisi.')`, mapped to `422`.

### Business Logic and Transaction

- Added `TaskService::reject(Task $task, string $reason, Admin $admin): Task`.
- Inside `DB::transaction()`:
  1. Locks the task row with `lockForUpdate()` and re-reads a fresh task.
  2. Rejects any status other than `Menunggu Verifikasi` with `RuntimeException('Tugas hanya dapat ditolak dari status Menunggu Verifikasi.')`; this includes `Selesai`, `Belum Dikerjakan`, and `Sedang Dikerjakan`.
  3. Sets `status = 'Sedang Dikerjakan'`, `verified_at = null`, `verified_by = null`.
  4. Recalculates work-program progress using `ProgressService::recalculate()`.
  5. Records audit log: action `reject`, module `tasks`, `old_values` = previous task snapshot, `new_values` = fresh task snapshot plus `rejection_reason`.
  6. Returns the fresh task loaded with `members:id,full_name` and `verifier:id,name`.
- Controller catches domain `RuntimeException` and returns `422` with the message; success returns `200` with:
  - `message`: `Tugas berhasil ditolak dan dikembalikan ke status Sedang Dikerjakan.`
  - `data`: updated task.

### Behavior Verified

- Rejection succeeds only from `Menunggu Verifikasi` with a valid reason.
- Blank reason and reason over 1,000 characters fail validation (`422`).
- Guest and `ketua` cannot reject (`401`/`403`), and status remains unchanged.
- Invalid source statuses including `Selesai` are rejected (`422`).
- A rejected task cannot be verified until it is resubmitted to `Menunggu Verifikasi`; after resubmission it can be verified normally.
- Repeated rejections append separate audit records with consistent history.
- A stale task instance whose status changed concurrently is rejected safely (`422`).
- If audit recording fails, the transaction rolls back and the task status is not changed.

### Files

- Created: `app/Http/Requests/Internal/RejectTaskRequest.php`
- Updated: `app/Services/TaskService.php`, `app/Http/Controllers/Internal/TaskController.php`, `routes/web.php`, `tests/Feature/TaskVerificationTest.php`
- Documentation sync: `docs/requirement.md` (FR-25, FR-26, FR-26A, user flow 8.4, acceptance criteria, BR-08), `docs/architecture.md`, `docs/api.md`, `docs/database.md`, `docs/rules.md`, `docs/tasks.md`, `README.md`

---

## 4. `F-02` LPJ Format Support

### Actual Supported Formats

| Format | Extension | MIME Type | Capability / Result |
| :--- | :--- | :--- | :--- |
| PDF | `pdf` | `application/pdf` | **VERIFIED supported** — validated, stored privately, text extracted, existing extraction/review/verify flow |
| DOCX | `docx` | `application/vnd.openxmlformats-officedocument.wordprocessingml.document` | **VERIFIED supported** — validated, stored privately, XML text extracted, existing extraction/review/verify flow |
| Word 97-2003 `.doc` | `doc` | `application/msword` | Rejected with `422` at validation and at service boundary |
| Other formats | any other | any other | Rejected with `422` |
| Mismatched extension/MIME pair | e.g., PDF extension with DOCX MIME or vice versa | mismatch | Rejected with `422` |
| Corrupt/fake file | invalid content, e.g., corrupt DOCX with ZIP/DOCX extension/MIME | invalid MIME/content | Rejected with `422` without persisting data/file |
| Oversized file | any supported format >10 MB | — | Rejected with `422` |

No format is storage-only; every LPJ upload path requires extraction, so only extractable formats are accepted.

### Implementation

- Added `App\Support\LpjFileFormat` as the single source of truth for:
  - Supported pairs: `pdf => application/pdf`, `docx => application/vnd.openxmlformats-officedocument.wordprocessingml.document`.
  - `MAX_SIZE_KB = 10240` (10 MB).
  - Extension/MIME pair matching and `assertSupportedFile()` for the service boundary.
  - Shared Laravel validation rule closure used by LPJ upload, reupload, and revision Form Requests.
  - Validation failure message: `Format file LPJ tidak valid. Ekstensi dan tipe MIME harus sesuai (PDF atau DOCX).`
  - Service failure message: `Format file LPJ tidak didukung. Gunakan PDF atau DOCX dengan ekstensi dan tipe MIME yang sesuai.`
- Added LPJ Form Requests:
  - `LpjDocumentFilterRequest`
  - `StoreLpjDocumentRequest`
  - `LpjDocumentFileRequest`
  - `UpdateLpjExtractionRequest`
  - `RejectLpjDocumentRequest`
- Updated `LpjService`:
  - `store()`, `reupload()`, and `revise()` call `LpjFileFormat::assertSupportedFile()` before writing the file.
  - Extraction handles only `pdf` via `Smalot\PdfParser` and `docx` via zip/XML reading.
  - Removed the legacy `.doc` extraction heuristic branch/method.
  - Empty/unreadable extraction still raises `RuntimeException`; controller maps extraction failure to generic `422` message `Ekstraksi LPJ gagal.` without leaking internal detail.
  - Preserved LPJ status transitions and stale-extraction handling: reupload only from `rejected` resets to `uploaded`, clears old extraction/children, increments revision, preserves old files/versions; revise only from `verified` creates a new linked document with unique `(parent_document_id, revision_number)`.
- Updated `LpjDocumentController` to use the LPJ Form Requests and `LpjService::list()` while preserving existing response shape and messages.

### Tests

- Added `tests/Feature/LpjFormatSupportTest.php` with 7 tests (49 assertions):
  1. Real PDF is validated, stored, and extracted.
  2. Real DOCX is validated, stored, and extracted.
  3. Legacy `.doc` format is rejected without persisting data.
  4. Mismatched extension/MIME pair is rejected.
  5. Corrupt real DOCX is rejected as invalid MIME.
  6. Service validation rejects legacy `.doc` even when request validation is bypassed.
  7. Reupload and revise reject legacy `.doc`.
- Existing LPJ suites (`LpjManagementTest`, `LpjStateMachineTest`) remain green: 18 passed (202 assertions).

---

## 5. `F-07` Architecture Refactoring

### Services Added

- `App\Services\DivisionService` — list/create/update/delete divisions, transaction/audit, dependency checks, FK violation mapping.
- `App\Services\PositionService` — list/create/update/delete positions with member dependency check.
- `App\Services\ActivityService` — list/create/update/delete activities including schedules/responsibles and dependency checks.
- `App\Services\MemberService` — list/create/update/delete members including publication record handling and assignment dependency check.
- `App\Services\WorkProgramService` — list/create/update/delete work programs and manual progress adjustment delegation.
- `App\Services\PublicWebsiteService` — public organization/member/activity/content queries, statistic aggregation, and safe resolution of private media paths for public endpoints.

### Form Requests Added

- `Organization/*`: `StoreDivisionRequest`, `UpdateDivisionRequest`, `StorePositionRequest`, `UpdatePositionRequest`, `StoreActivityRequest`, `UpdateActivityRequest`, `StoreMemberRequest`, `UpdateMemberRequest`, `MemberFilterRequest`, `StoreWorkProgramRequest`, `UpdateWorkProgramRequest`, `AdjustProgressRequest`.
- `Internal/AdminFilterRequest`.
- `Evaluation/EvaluationFilterRequest`.
- `Finance/*`: `CategoryFilterRequest`, `TransactionFilterRequest`, `SummaryFilterRequest`.
- `Report/ReportFilterRequest`.
- `PublicContent/PublicContentFilterRequest`.
- `Public/*`: `PublicMemberFilterRequest`, `PublicPaginationFilterRequest`.

All Form Request `authorize()` methods return `true`; resource authorization remains in controllers via `$this->authorize()` and in route middleware, preserving the existing `401`/`403`/`422` contract.

### Controllers Refactored

- `Internal/DivisionController`, `Internal/PositionController`, `Internal/ActivityController`, `Internal/MemberController`, `Internal/WorkProgramController`.
- `Internal/AdminController`, `Internal/EvaluationController`, `Internal/FinanceController`, `Internal/ReportController`, `Internal/PublicContentController`.
- `Internal/LpjDocumentController` (also part of F-02).
- `Internal/TaskController` (also part of F-01).
- `Public/PublicWebsiteController`.

Controllers now validate via Form Requests, call Services for business/database/audit logic, delegate authorization to Policies, and preserve existing response structures and messages. `ActivityController::index` and `WorkProgramController::index` intentionally retain the existing `per_page` behavior (`$request->integer('per_page', 15)`) where no prior validation existed.

### Tests

- Added `tests/Feature/ControllerRefactoringTest.php` with 6 tests (77 assertions):
  1. Filter Form Requests validate and filter without changing contracts.
  2. Public website filters validate and paginate (`422` on invalid filter/pagination).
  3. Division delete respects member and work-program dependencies and preserves messages, with no audit on rejected deletion.
  4. Update Form Requests ignore the current record for unique validation.
  5. Position, member, activity, and work-program delete dependencies are enforced via Services and preserve messages; rejected deletions do not write audit logs.
  6. `Ketua` still cannot write through refactored controllers (`403`).

---

## 6. Files Changed

### Created (Implementation)

- `app/Http/Requests/Internal/RejectTaskRequest.php`
- `app/Support/LpjFileFormat.php`
- `app/Http/Requests/Lpj/LpjDocumentFilterRequest.php`
- `app/Http/Requests/Lpj/StoreLpjDocumentRequest.php`
- `app/Http/Requests/Lpj/LpjDocumentFileRequest.php`
- `app/Http/Requests/Lpj/UpdateLpjExtractionRequest.php`
- `app/Http/Requests/Lpj/RejectLpjDocumentRequest.php`
- `app/Services/DivisionService.php`
- `app/Services/PositionService.php`
- `app/Services/ActivityService.php`
- `app/Services/MemberService.php`
- `app/Services/WorkProgramService.php`
- `app/Services/PublicWebsiteService.php`
- `app/Http/Requests/Organization/StoreDivisionRequest.php`
- `app/Http/Requests/Organization/UpdateDivisionRequest.php`
- `app/Http/Requests/Organization/StorePositionRequest.php`
- `app/Http/Requests/Organization/UpdatePositionRequest.php`
- `app/Http/Requests/Organization/StoreActivityRequest.php`
- `app/Http/Requests/Organization/UpdateActivityRequest.php`
- `app/Http/Requests/Organization/StoreMemberRequest.php`
- `app/Http/Requests/Organization/UpdateMemberRequest.php`
- `app/Http/Requests/Organization/MemberFilterRequest.php`
- `app/Http/Requests/Organization/StoreWorkProgramRequest.php`
- `app/Http/Requests/Organization/UpdateWorkProgramRequest.php`
- `app/Http/Requests/Organization/AdjustProgressRequest.php`
- `app/Http/Requests/Internal/AdminFilterRequest.php`
- `app/Http/Requests/Evaluation/EvaluationFilterRequest.php`
- `app/Http/Requests/Finance/CategoryFilterRequest.php`
- `app/Http/Requests/Finance/TransactionFilterRequest.php`
- `app/Http/Requests/Finance/SummaryFilterRequest.php`
- `app/Http/Requests/Report/ReportFilterRequest.php`
- `app/Http/Requests/PublicContent/PublicContentFilterRequest.php`
- `app/Http/Requests/Public/PublicMemberFilterRequest.php`
- `app/Http/Requests/Public/PublicPaginationFilterRequest.php`
- `tests/Feature/LpjFormatSupportTest.php`
- `tests/Feature/ControllerRefactoringTest.php`
- `docs/remediation-phase-3-report.md` (this file)

### Updated (Implementation and Tests)

- `app/Services/TaskService.php`
- `app/Http/Controllers/Internal/TaskController.php`
- `routes/web.php`
- `app/Services/LpjService.php`
- `app/Http/Controllers/Internal/LpjDocumentController.php`
- `tests/Feature/TaskVerificationTest.php`
- `app/Http/Controllers/Internal/DivisionController.php`
- `app/Http/Controllers/Internal/PositionController.php`
- `app/Http/Controllers/Internal/ActivityController.php`
- `app/Http/Controllers/Internal/MemberController.php`
- `app/Http/Controllers/Internal/WorkProgramController.php`
- `app/Http/Controllers/Internal/AdminController.php`
- `app/Http/Controllers/Internal/EvaluationController.php`
- `app/Http/Controllers/Internal/FinanceController.php`
- `app/Http/Controllers/Internal/ReportController.php`
- `app/Http/Controllers/Internal/PublicContentController.php`
- `app/Http/Controllers/Public/PublicWebsiteController.php`

### Updated (Documentation)

- `docs/requirement.md` — synchronized FR-25/FR-26/FR-26A, FR-35, FR-43, BR-08/BR-12, user flow 8.4/8.5, and acceptance criteria; `Status Dokumen: Draft Kebutuhan Sistem` preserved.
- `docs/architecture.md` — updated backend architecture, services/Form Requests/Policies, LPJ format capability matrix, task rejection audit behavior, storage failure rules.
- `docs/api.md` — documented task reject endpoint and behavior, LPJ format allowlist/size/error contract, and status transitions.
- `docs/rules.md` — updated validation/authorization/transaction rules, file upload security, and mandatory business rules.
- `docs/database.md` — documented task rejection history in append-only `audit_logs` without schema change.
- `docs/tasks.md` — added Phase 3 summary, implementation/test results, and remaining blocker.
- `README.md` — updated status, LPJ format support, rejection behavior, architecture summary, and final test totals.

### Explicitly Unchanged

- `.env`, Laragon/user database, frontend files, `docs/design.md`, `composer.json`/`composer.lock`, `vendor/`, and all migration files.
- Earlier uncommitted Phase 2 changes were preserved; no commit/push was made.

---

## 7. Architecture Changes

- **Layering:** Thin controllers -> Form Request validation -> Service business logic/transactions/audit -> Eloquent models; Policies enforce resource authorization; middleware enforces authentication and role separation.
- **Shared format policy:** `App\Support\LpjFileFormat` eliminates duplicated extension/MIME/size rules across LPJ Form Requests and Service checks.
- **Task rejection:** part of `TaskService` with row locking and transaction; no new state or entity; audit `old_values`/`new_values` plus `rejection_reason` provides traceability.
- **Public website queries:** moved from controller closures to `PublicWebsiteService` while preserving `PublicMemberResource`, pagination, privacy filtering, and private media resolution.
- **Failure handling:** services throw `RuntimeException` for domain errors; controllers map them to `422` with preserved messages. Unexpected report generation failures remain generic `500` without internal detail.
- **No schema change:** no migration was added or executed in Phase 3.

---

## 8. API Compatibility

- **Preserved routes and methods:** all existing internal/public endpoints, response wrappers (`data`, pagination, resource collections), status codes, and error messages remain unchanged for existing flows.
- **New endpoint:** `POST /internal/tasks/{task}/reject` (`Sekretaris` only), documented in `docs/api.md`. Success `200` with message and updated task; validation/domain failures `422`; guest `401`; `ketua` `403`.
- **Task verification behavior:** existing `verify` semantics remain; rejected tasks can be resubmitted and then verified; `Selesai` remains verification-only.
- **LPJ formats:** approved behavior change — only PDF/DOCX accepted; `.doc` and other formats now consistently return `422` without persisting data/files. Existing LPJ status filters/status values and messages remain unchanged.
- **Filter validation:** Form Requests now validate filters on the refactored endpoints; malformed filter values return `422` while valid existing queries and pagination behavior remain unchanged. The endpoints intentionally left without prior filter validation (`ActivityController::index`, `WorkProgramController::index`) preserve their existing `per_page` behavior.
- **Public privacy:** public endpoints continue to exclude `nim`, `phone`, `email`, `full_bio`, `photo_path`, `logo_path`, and `draft_payload`; only published/eligible data is returned.

---

## 9. Security Review

- **Access control:** rejection route is protected by `role:sekretaris` and Policy `update`; guest/ketua/unauthorized actors are denied on the backend. All refactored controllers call `$this->authorize(...)`; Form Requests do not bypass Policy checks. `Ketua` remains read-only except existing admin-account deactivation authority handled by existing policy/routes.
- **Input validation:** Form Requests validate inputs and filters server-side; `RejectTaskRequest` enforces mandatory reason with maximum length; LPJ files require extension + MIME consistency, allowlisted pairs, and 10 MB limit.
- **Transaction safety:** task rejection locks the row and runs status change, progress recalculation, and audit in one transaction; failed audit rolls back status. Existing critical operations retain locks and `422` mapping for race/FK errors.
- **Audit integrity:** rejection reason and old/new task snapshots are stored in append-only `audit_logs`; no update/delete endpoint exists; application model and DB triggers reject updates/deletes on audit logs (SQLite verified; MySQL trigger behavior **BLOCKED** pending target validation).
- **File safety:** LPJ files remain on private disk; only supported formats that can be processed are accepted; corrupt/fake MIME files are rejected; private paths remain validated via `PrivateFile`; no private path is exposed publicly.
- **Data privacy:** public endpoints and resources retain filters hiding sensitive member and draft profile fields; `PublicWebsiteService` only selects published/active data and checks file existence before serving media.
- **Secrets/dependencies:** `.env` untouched, no credentials exposed, no new packages, no frontend authorization assumptions.

---

## 10. Automated Tests

### Commands and Results

1. Targeted regression suite (SQLite in-memory):
   ```powershell
   php artisan test tests/Feature/TaskVerificationTest.php tests/Feature/LpjManagementTest.php tests/Feature/LpjStateMachineTest.php tests/Feature/LpjFormatSupportTest.php tests/Feature/ControllerRefactoringTest.php --compact
   ```
   - Result: **45 passed, 0 failed, 432 assertions**
   - Duration: `4.30s`
   - Breakdown: `TaskVerificationTest` 14, `LpjManagementTest` 11, `LpjStateMachineTest` 7, `LpjFormatSupportTest` 7, `ControllerRefactoringTest` 6.

2. Full suite (SQLite in-memory via `phpunit.xml`):
   ```powershell
   php artisan test --compact
   ```
   - Result: **205 passed, 1 skipped, 2052 assertions, 0 failed**
   - Exit code: `0`
   - Duration: `15.08s`
   - Skipped test: `MySqlSmokeTest` (opt-in `ORBIT_MYSQL_SMOKE=1`; intentionally not run against the user/development database).

3. Repository checks:
   - `git diff --check` → exit code `0` after fixing trailing whitespace introduced in documentation; remaining CRLF conversion warnings are informational and pre-existing for `AGENTS.md`/`docs/requirement.md`.
   - `git status --short` reviewed; no `.env`, frontend, migration, dependency, or `docs/design.md` modifications appeared.

### New / Updated Tests

- **New:** `tests/Feature/LpjFormatSupportTest.php` — 7 tests / 49 assertions.
- **New:** `tests/Feature/ControllerRefactoringTest.php` — 6 tests / 77 assertions.
- **Updated:** `tests/Feature/TaskVerificationTest.php` — added 8 rejection tests (total file 14 tests; full targeted assertions included above).

No tests were claimed as passing without execution. No MySQL 8.0+ validation is claimed from SQLite results.

---

## 11. Regression Test Results

- **Phase 2 baseline (recorded in `docs/remediation-phase-2-report.md`):** 184 passed, 1 skipped, 1861 assertions, 0 failed (SQLite in-memory).
- **Phase 3 final full suite:** **205 passed, 1 skipped, 2052 assertions, 0 failed**, exit code `0`, duration `15.08s`.
- **Delta:** +21 passing tests (+8 F-01 rejection tests, +7 F-02 format tests, +6 F-07 controller/refactor tests) and +191 assertions; skipped count unchanged (1 opt-in MySQL smoke test).
- **Targeted files:** all 45 tests in the five directly affected suites passed with 0 failures.
- **API/authorization regressions:** `ControllerRefactoringTest` confirms refactored controllers preserve filter behavior, delete dependency messages, unique-ignore-self validation, audit non-creation on rejected deletes, and Ketua write denial; existing auth/RBAC, admin, media, finance, evaluation/reporting, organization, and public website suites all passed within the 205-test full suite.

---

## 12. Remaining Findings

- **No unresolved functional defects within `F-01`, `F-02`, or `F-07` scope on SQLite in-memory.** All approved decisions are implemented and covered by executed tests.
- **Environment validation gap:** the full suite and smoke test have not been executed against MySQL 8.0+; database-specific behavior (row locks, unique constraints, enum changes, JSON handling, `SIGNAL` triggers, rollback/backfill procedures, and InnoDB FK/race behavior) remains **BLOCKED** pending a target environment.
- **Documentation status:** `docs/requirement.md` intentionally remains marked `Status Dokumen: Draft Kebutuhan Sistem`; final approval/status change requires explicit authorization.
- **Test nuance (not a defect):** existing `LpjManagementTest` corrupt-DOCX case uses a simulated upload where Laravel test MIME handling allows the row and extraction fails `422`; real corrupt DOCX rejection at validation is explicitly covered by `LpjFormatSupportTest`. Both behaviors are intentional and tested within their respective scenarios.
- **Scope note:** F-07 prioritized touched/audit-affected controllers as authorized; no unrelated mass refactor was performed, and `ActivityController::index`/`WorkProgramController::index` keep legacy `per_page` handling to avoid changing existing contracts.

---

## 13. Blocked Requirements

| Requirement / Item | Status | Reason / Required Unblock |
| :--- | :--- | :--- |
| MySQL 8.0+ validation for all seven remediation migrations (`2026_12_19_000001`–`000007`), including enum changes, `SIGNAL` triggers, locks, unique constraints, backfill/rollback | **BLOCKED** | Available development server is MariaDB 10.4.32, not MySQL 8.0+; migrations are unrun on the development/user database per instruction; no isolated MySQL 8.0+ staging instance is available. Unblock by provisioning an isolated MySQL 8.0+ environment, taking backups, and executing documented rollout/smoke/rollback validation. |
| `M12-03` Deployment Preparation | **BLOCKED** | Depends on successful MySQL 8.0+ target validation and staging smoke tests; remains In Progress. |
| Finalization of `docs/requirement.md` status (Draft → approved/final) | **BLOCKED** | Per instruction, requirement document status must not be changed without explicit authorization. |

---

## 14. Database Validation Limitations

- Development environment reports MariaDB 10.4.32 (Laragon/XAMPP), not the required MySQL 8.0+ target.
- All automated Phase 3 tests ran against SQLite in-memory configured by `phpunit.xml`; this validates application logic, transactions, and request contracts, but does not prove MySQL 8.0+ DDL/trigger/lock/query compatibility.
- The seven prior remediation migrations remain pending/unrun on the development/user database; no `migrate`, `migrate:rollback`, `DROP`, or `TRUNCATE` was executed in Phase 3. Phase 3 itself added no migration and no schema change.
- `.env` and database credentials/configuration were not modified. No read/write validation was performed against the user's existing database during Phase 3 beyond read-only file/code inspection; the opt-in `MySqlSmokeTest` remained skipped.
- MySQL-specific guarantees (trigger `SIGNAL` behavior, `lockForUpdate()` under InnoDB race conditions, unique constraint enforcement under concurrency, `DECIMAL`/`JSON` behavior, and rollback/backfill safety) remain unverified until a MySQL 8.0+ staging environment is available.

---

## 15. Recommendations

1. **Provision isolated MySQL 8.0+ staging** with backup/restore and least-privilege credentials, follow `docs/deployment.md`, run the seven pending migrations, execute `MySqlSmokeTest` (`ORBIT_MYSQL_SMOKE=1` only on that isolated staging target), and validate rollback/backfill and concurrency behavior to unblock `M12-03`.
2. **Add a MySQL 8.0+ CI/staging test lane** (when environment/authorization permits) so row locks, unique constraints, enum changes, and triggers are continuously verified beyond SQLite; do not run it against the user database.
3. **Frontend integration:** consume `POST /internal/tasks/{task}/reject` with required reason input, surface the returned message/reason and refreshed task status, restrict LPJ upload inputs to PDF/DOCX with 10 MB limit, and rely on backend validation/authorization as the source of truth.
4. **Preserve test coverage:** retain `TaskVerificationTest`, `LpjFormatSupportTest`, and `ControllerRefactoringTest` in the regression suite; keep real PDF/DOCX fixture/generation tests to guard format support claims.
5. **Request explicit authorization** before changing `docs/requirement.md` status from Draft, and only after product/requirement review confirms Phase 3 decisions are accepted.
6. **Before production:** complete HTTPS/secret management/monitoring setup, verify audit-log append-only guarantees on the target database, review storage permissions/private-file serving, and re-run the full verification checklist in `README.md` and `docs/deployment.md`.
