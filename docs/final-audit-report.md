# Final Backend Audit Report — ORBIT

**Project:** ORBIT — Organization Management & Monitoring System  
**Audit type:** Read-only backend final audit  
**Repository baseline:** commit `e484d77` (`Complete ORBIT backend remediation`) plus pre-existing uncommitted remediation work  
**Audit date:** 21 December 2026  
**Overall status:** **NOT PRODUCTION-READY** — `M12-03` remains **In Progress**; MySQL 8.0+ validation is **BLOCKED**

> This audit did not modify application code, existing documentation, `.env`, dependencies, migrations, database state, or frontend assets. The only file added by the audit is this report. Automated tests were executed only with the default isolated SQLite in-memory configuration.

---

## 1. Executive Summary

- The backend remediation is substantially implemented and exercised by the default automated suite. The latest run of `php artisan test --compact` completed with **1 skipped, 175 passed (1750 assertions)**, exit code `0`, and duration `40.64s`.
- The skipped test is `MySqlSmokeTest`. It is opt-in and does not constitute MySQL 8.0+ validation.
- Remediation findings `H-01`, `M-01`, `M-06` (with MySQL execution caveat), `M-07`, and `L-01` through `L-03` are **VERIFIED** within the SQLite-tested/static-inspection scope.
- Remediation findings `M-02` through `M-05` are **PARTIALLY VERIFIED**: the application/trigger/rollback logic and SQLite tests exist, but the MySQL 8.0+ InnoDB locking, unique/FK behavior, enum DDL, and `SIGNAL` trigger behavior were not executed.
- Open issues remain, including an undefined task-rejection requirement/feature gap, LPJ `.doc` format divergence, public member statistics not respecting publication consent, XLSX formula injection risk, task verification locking, finance category/type race handling, prefix-only old-file cleanup, controller/Form Request architectural deviation, and test/documentation consistency gaps.
- No migration was executed during this audit. The available development database is MariaDB 10.4.32, not the required MySQL 8.0+ target. Seven remediation migrations remain unvalidated on the target database.
- **Conclusion:** ORBIT is not ready for production. Backend code is ready for further remediation and authorized staging validation, but not for a production release or for marking `M12-03` complete.

---

## 2. Audit Scope

### 2.1 In Scope

- Backend source under `app/`, route definitions under `routes/`, policies, services, models, controllers, requests, and private-storage helpers.
- Migrations under `database/migrations/`, including the seven remediation migrations dated `2026_12_19_*`.
- Automated tests under `tests/`, the PHPUnit database configuration in `phpunit.xml`, and the opt-in MySQL smoke test.
- Project documentation relevant to business rules, schema, architecture, API, deployment, and task status: `AGENTS.md`, `README.md`, `docs/requirement.md`, `docs/database.md`, `docs/architecture.md`, `docs/api.md`, `docs/rules.md`, `docs/tasks.md`, `docs/design.md`, and `docs/deployment.md`.
- Static inspection of installed dependency behavior where relevant (for example, PhpSpreadsheet's default value binder).

### 2.2 Out of Scope / Not Performed

- No MySQL 8.0+ migration execution, schema alteration, trigger creation, backfill, backup/restore, or staging smoke test.
- No production database access, production deployment validation, load/performance testing, or full penetration testing.
- No frontend/UI implementation audit; backend API and documentation references only were inspected.
- No `.env` review or modification, no dependency installation/update, and no commit or push.
- No rollback, seeding, truncation, drop, or other database-mutating operation was run.

### 2.3 Baseline Working Tree

The audit preserved pre-existing uncommitted work: 16 modified tracked files and two untracked files (`docs/deployment.md` and `tests/Feature/StorageFailureHandlingTest.php`). This report is the only file intentionally added.

### 2.4 Verification Methods

- Static source and migration inspection with file/line references.
- Route inventory via `php artisan route:list --except-vendor --json` (93 routes).
- Default test execution: `php artisan test --compact`.
- Git working-tree verification before and after report creation.

---

## 3. Architecture Audit

### 3.1 Technology Stack and Components

- **Runtime/framework:** PHP `8.5.5` and Laravel `^12.0` (per installed runtime and `composer.json`).
- **Application layers present:** routes and role middleware, controllers, Form Requests (partially adopted), service classes, Eloquent models, policies, and private-file support.
- **Document/report dependencies:** `dompdf/dompdf` (PDF), `phpoffice/phpspreadsheet` (XLSX), `phpoffice/phpword` (DOCX), and `smalot/pdfparser` (PDF text extraction).
- **Pattern:** Controllers authorize requests, call services, and return JSON/file responses. Services coordinate transactions, domain checks, storage, progress recalculation, and audit logging.
- **Deviation:** Controllers are not consistently thin, and validation is not consistently centralized in Form Requests. See Section 11, finding F-07.

### 3.2 Route and Access-Control Structure

- `routes/web.php` defines public endpoints under `public`, authentication endpoints under `auth`, and internal endpoints under `internal`.
- All `/internal/*` routes require `auth` and `role:ketua,sekretaris` middleware (`routes/web.php:44-46`).
- Operational write routes are grouped under `role:sekretaris` (`routes/web.php:86-152`). The admin deactivation route is available to both roles at route level and is constrained by `AdminPolicy` (for example, the Ketua may deactivate a Sekretaris, not self or arbitrary admins).
- No public registration route, member account route, or member dashboard route exists.
- Route inventory contains 93 routes excluding vendor routes. There is a task verification route (`POST /internal/tasks/{task}/verify`, `routes/web.php:112`) and no task rejection route.
- LPJ routes include upload, extract, extraction correction, verify, reject, reupload, and post-verification revise (`routes/web.php:119-125`).

### 3.3 Critical Data Flows

- **LPJ flow:** upload to private disk -> persist document metadata and version history -> extract structured data -> Secretary review/correction -> verify or reject -> optional reupload/revision. Verified documents and version rows are protected by model guards and migration `000007` triggers.
- **Finance flow:** manual category and transaction management with `balance = total income - total expense` (`FinanceService.php:265-317`). LPJ extraction does not automatically create `financial_transactions`.
- **Progress flow:** automatic percentage from completed/total tasks (`ProgressService.php:16-32`); manual adjustments preserve automatic value, adjusted value, reason, admin, timestamp, and adjustment history (`ProgressService.php:34-64`).
- **Audit flow:** administrative actions are recorded by `AuditLogService`; `AuditLog` rejects model-level update/delete, no write endpoint exists, and database triggers reject direct update/delete on SQLite and MySQL/MariaDB.

### 3.4 Architecture Conformance Notes

- Role enforcement is applied at both route middleware and policy/service layers for key operations.
- Document extraction is synchronous in the upload/extract request path; no queue/worker architecture was observed for extraction. This was not identified as a requirement violation, but it remains an operational consideration for large files.
- The documented Form Request/thin-controller architecture is only partially followed. This is a maintainability/conformance finding rather than evidence that server-side validation is entirely absent.

---

## 4. Business Rules Verification

| Business Rule Area | Result | Evidence / Caveat |
| --- | --- | --- |
| Exactly two actors; no member accounts/registration | **VERIFIED** | Public endpoints only; internal routes behind `auth` and role middleware (`routes/web.php:26-152`); no member login/account route. |
| Chairperson read-only; Secretary operational writes | **VERIFIED** | Write routes under `role:sekretaris` (`routes/web.php:86-152`); policies and tests (`AdminAccountManagementTest`, authorization tests). Chairperson can deactivate Sekretaris subject to policy. |
| Member privacy in directory/resource | **PARTIALLY VERIFIED** | Public resource omits `nim`, phone, email, and full biography (`PublicMemberResource.php:12-20`); directory and photo require `is_published=true` and active status (`PublicWebsiteController.php:62-85,95-98`). **Gap:** statistics endpoint counts all active members without publication consent (`PublicWebsiteController.php:113-125`). |
| Exactly four task statuses; direct `Selesai` forbidden; verification required | **VERIFIED** | `TaskService::create/update` reject final status (`TaskService.php:19-22,45-49`); `verify` requires `Menunggu Verifikasi` and sets `Selesai` (`TaskService.php:73-93`); tests `TaskVerificationTest.php:54,79,140,166`. |
| Task rejection flow | **UNRESOLVED REQUIREMENT GAP** | `docs/requirement.md` defines four statuses and verification to `Selesai` but does not define task rejection. No fields, route, service, or test support exists. Do not invent a rejection rule without approval. |
| Progress hybrid calculation and traceable manual adjustment | **VERIFIED** | `ProgressService.php:16-32` calculates automatic progress; `:34-64` stores automatic value, adjusted value, reason, admin, timestamp, and audit history. |
| LPJ upload, extraction, human review, verification, rejection, reupload, revision chain | **IMPLEMENTED / PARTIALLY VERIFIED** | State machine and cleanup logic exist in `LpjService`; tests `LpjManagementTest` and `LpjStateMachineTest` pass on SQLite. Open format divergence: `.doc` accepted despite PDF/DOCX documentation and ambiguous requirement wording. MySQL trigger behavior remains unverified. |
| LPJ extraction does not auto-create finance transactions | **VERIFIED** | `FinanceService` separates manual transaction creation; tests `LpjManagementTest.php:277` and `FinancialManagementTest.php:427`. |
| Finance balance and category/type consistency | **VERIFIED WITH RACE FINDING** | Balance calculation in `FinanceService.php:265-317`; category/type checks in `TransactionRequest.php:33-59` and `FinanceService.php:329-339`. A race after request validation can surface an uncaught `RuntimeException` as a 500. |
| Evaluation fields and relations | **VERIFIED** | `Evaluation` supports results, obstacles, solutions, recommendations, and work-program/activity links; tests in `EvaluationReportingTest.php:67-176`. |
| Reports and archives | **VERIFIED WITH SECURITY FINDING** | JSON/PDF/XLSX/DOCX export tested (`EvaluationReportingTest.php:356,440`); download authorization present. XLSX user-controlled text is written with `setCellValue()` and has formula-injection risk. |
| Audit log append-only behavior | **VERIFIED WITH DOCUMENTED LIMITS** | Model guards (`AuditLog.php:33-42`), no write endpoints, database triggers (`000006`), tests `AuditLogImmutabilityTest.php:36,84` and `AuditLogPublicContentTest.php:165,188`. Direct `INSERT` and privileged DBA/`TRUNCATE` limits are documented. |
| Public content and organization profile draft/publish separation | **VERIFIED** | Draft data is not returned publicly; publish promotes draft; tests `OrganizationProfileTest.php:49,73,110,119,170,327` and public tests. |

### 4.1 Task Status Enforcement

- The four statuses are `Belum Dikerjakan`, `Sedang Dikerjakan`, `Menunggu Verifikasi`, and `Selesai` (`docs/requirement.md:528-534`).
- Direct creation/update to `Selesai` is rejected by `TaskService::assertStatusIsNotFinal`; only `verify` may transition from `Menunggu Verifikasi` to `Selesai` and store verification metadata.
- `docs/requirement.md` does not specify a task rejection state or flow. The absence of task rejection is therefore reported as an unresolved requirement gap, not as a failure to implement an explicitly approved requirement.

### 4.2 LPJ Format Rule Divergence

- `docs/requirement.md:612,1060,1120` says "PDF atau Word", which is ambiguous.
- `docs/api.md:212,220`, `docs/architecture.md:61,110`, `docs/tasks.md:67`, `docs/rules.md:40`, and `docs/database.md:40` describe PDF/DOCX.
- The implementation accepts `.pdf`, `.doc`, and `.docx` with `mimes:pdf,doc,docx` and MIME types for PDF/Word (`LpjDocumentController.php:45,180,200`), and `LpjService` has a legacy `.doc` extraction fallback (`LpjService.php:467-471,516-532`).
- No test exercises a `.doc` upload or extraction. This divergence requires an explicit product/documentation decision; it must not be silently resolved.

### 4.3 Public Member Statistics Privacy Gap

- The directory and photo endpoints correctly require an active member with a published publication row (`PublicWebsiteController.php:62-85,95-98`).
- `memberStatistics()` instead aggregates every active member by generation without joining `member_publications` (`PublicWebsiteController.php:113-125`). This exposes counts for non-consenting members and conflicts with the publication-gating principle documented in `docs/database.md:69`. Whether aggregate statistics require consent is a policy decision, but current behavior is an open privacy gap.

---

## 5. Database & Migration Audit

### 5.1 Migration Inventory

- The repository contains 17 migrations: 10 legacy migrations (`2026_01_01_*` and `0001_01_01_*`) and seven remediation migrations `2026_12_19_000001` through `2026_12_19_000007`.
- **No migration was executed during this audit.** The database state was not queried or mutated.
- Static review and SQLite tests cover the remediation migrations as follows:
  - `000001_add_fr19_fields_to_work_programs_table`: adds nullable `objective`, `target`, and nullable `division_id` with restrict FK for legacy compatibility.
  - `000002_enhance_lpj_state_machine_and_revisions`: adds revision fields, unique `(parent_document_id, revision_number)`, expanded enum statuses, and destructive rollback guards for reviewed/rejected/revision data.
  - `000003_create_lpj_document_versions_table`: creates append-only version history and validated, idempotent, resumable backfill.
  - `000004_add_draft_and_publish_to_organization_profiles_table`: adds draft/publish columns and validated legacy backfill.
  - `000005_add_export_format_to_reports_table`: adds `format` (default `json`) to `reports` for report export formats.
  - `000006_add_audit_log_append_only_triggers`: creates audit-log update/delete triggers with partial-state cleanup and verification.
  - `000007_add_lpj_immutability_triggers`: creates LPJ verified/version immutability triggers with cleanup/verification.

### 5.2 MySQL 8.0+ Compatibility Status: BLOCKED

- `phpunit.xml:25-27` forces the default test database to SQLite `:memory:`. All reported passing tests are SQLite tests.
- Development environment documentation identifies only MariaDB `10.4.32`, which is not the MySQL 8.0+ target. The seven remediation migrations are not validated on the target database.
- The following MySQL 8.0+ behaviors remain **NOT TESTED / BLOCKED**:
  - `ALTER` operations changing `ENUM` values in `000002`.
  - Trigger creation using `SIGNAL SQLSTATE '45000'` in `000006`/`000007`.
  - Trigger privileges under binary logging and MySQL trigger restrictions.
  - InnoDB row locking (`lockForUpdate`) and concurrent unique/FK race behavior for `M-02` and `M-03`.
  - Partial DDL failure/recovery behavior on MySQL, including implicit DDL commits.
  - Backup/restore, rollback procedures, backfill verification, and opt-in smoke test on an isolated MySQL 8.0+ staging server.

### 5.3 Schema/Documentation/Test Consistency Findings

- `docs/database.md:15` states there are 26 domain tables, including `lpj_document_versions`. `DatabaseFoundationTest.php:19-33` checks only 25 legacy table names and omits `lpj_document_versions`.
- `docs/database.md:71-74` repeats item number `5.` for both "Imutabilitas LPJ" and "Draft Profil Organisasi".
- The schema's stated MySQL 8.0+/InnoDB target remains unexecuted in this audit; SQLite results must not be represented as MySQL schema validation.

---

## 6. Security Audit

### 6.1 Verified Controls

- **Authentication:** login is rate-limited and uses non-remembering session authentication; inactive admins are rejected (`AuthController.php`, `LoginRequest.php`). No member accounts or public registration exist.
- **Authorization:** internal routes require authentication and approved roles; policies restrict operational mutations to active Sekretaris accounts and protect admin-account edge cases such as self-deactivation, self-role changes, and removal of the last active Sekretaris (`AdminPolicy.php`, `AdminService.php`).
- **Role and account policy tests:** `AdminAccountManagementTest.php` covers guest access, role restrictions, password non-exposure, last-secretary protection, and audit recording.
- **Private files:** downloads are behind authenticated internal routes and policies; public member photos and organization logos are served only through publication- and existence-gated endpoints. `PrivateFile::path()` performs real-path containment validation (`PrivateFile.php:56-70`).
- **Append-only audit log:** model guards and database triggers protect against application/direct `UPDATE`/`DELETE`; limitations (direct inserts, `TRUNCATE`, privileged DBA) are documented.
- **Sensitive public fields:** public member resources do not expose NIM, phone, email, or full biography.

### 6.2 Open Security / Privacy Findings

1. **Public statistics consent exposure** — `PublicWebsiteController::memberStatistics()` (`:113-125`) counts all active members without publication gating.
2. **XLSX formula injection risk** — `ReportExportService` writes user-controlled values using `setCellValue()` (`ReportExportService.php:58-105`). PhpSpreadsheet's installed default value binder classifies strings beginning with `=` as formulas; no regression test protects against malicious report text.
3. **Task verification concurrency locking gap** — `TaskService::verify()` uses `findOrFail()` without `lockForUpdate()` (`TaskService.php:73-94`), allowing concurrent verification transactions to observe the same `Menunggu Verifikasi` state and potentially create duplicate verification/audit effects.
4. **Finance category/type race handling** — `TransactionRequest::after()` validates category/type before service execution (`TransactionRequest.php:33-59`), while `FinanceService::assertCategoryMatchesType()` throws `RuntimeException` (`FinanceService.php:329-339`). `FinanceController::storeTransaction()` and `updateTransaction()` do not catch it (`FinanceController.php:101-136`), so a concurrent deletion/type change can surface as a 500 instead of a controlled 422 response.
5. **Prefix-only old-file cleanup** — `MediaService::deleteSafeFile()` (`MediaService.php:114-121`) and `OrganizationProfileService::publish()` (`OrganizationProfileService.php:137-139`) check only `str_starts_with()` on the stored path before deleting, without canonical containment resolution.
6. **Controller validation/transaction conformance** — Several controllers use inline `$request->validate()`, transactions, and audit calls instead of Form Requests/thin controllers (`MemberController.php:27,46,60,70,89,103,119`, `DivisionController.php:30,35,49,54`, `ActivityController.php:33,83`, `FinanceController.php:29,88,189`, `LpjDocumentController.php:23,43,109,159,179,199`). Server-side validation exists, but it deviates from `docs/architecture.md:61-62` and `docs/rules.md:30`.
7. **MySQL trigger privilege and bypass limits** — Trigger behavior, binary-log privileges, and `SIGNAL` execution remain unverified on MySQL 8.0+. Documented database-control limits (no `BEFORE INSERT`, `TRUNCATE` not blocked, privileged DBA can disable triggers) are not cryptographic/WORM guarantees.

No full security penetration test or dependency CVE scan was performed; this report does not claim absence of vulnerabilities beyond the inspected scope.

---

## 7. Storage & File Handling Audit

### 7.1 Implemented Controls

- Private files are stored on the `local` disk under controlled UUID-based paths; `PrivateFile::storeUploadedFile()` and `putContents()` verify that storage succeeded and delete the new file when writes fail (`PrivateFile.php:12-54`).
- `PrivateFile::path()` resolves real paths and rejects paths outside the private disk root (`PrivateFile.php:56-70`).
- LPJ upload validates format, MIME type, and maximum size (10 MB) in `LpjDocumentController.php:45,180,200`.
- `LpjService` handles extraction failures and rejected-document reupload by clearing stale extraction children and cleaning up the newly stored file on transaction failure (`LpjService.php:126-166,303-373`).
- Report downloads use a service-resolved download path; tests cover title sanitization and rejection of paths outside private storage (`EvaluationReportingTest.php:440`).
- Storage/error-handling tests (`StorageFailureHandlingTest.php:55,77,110,137,162,183`) cover failed LPJ, photo, attachment, and report storage operations and rollback/cleanup behavior.

### 7.2 Storage Findings

- **Prefix-only cleanup:** old-file deletion in `MediaService.php:114-121` and `OrganizationProfileService.php:137-139` does not use canonical containment before `Storage::delete()`. Current paths are application-derived, but this is a security-hardening gap.
- **LPJ `.doc` handling:** legacy `.doc` is accepted and processed through a heuristic text-extraction fallback (`LpjService.php:516-532`), while most documentation specifies PDF/DOCX and the requirement wording is ambiguous. There is no `.doc` automated test.
- **MySQL/storage integration:** file metadata/cleanup behavior is tested on SQLite with `Storage::fake('local')`; real filesystem permissions, disk-full behavior in production, and storage cleanup on MySQL rollback/failure remain production-validation items.

---

## 8. Automated Testing Results

### 8.1 Command and Environment

- Command: `php artisan test --compact`
- Database configuration: SQLite in-memory via `phpunit.xml:25-27` (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`).
- No `.env` modification and no MySQL/MariaDB connection was required for the default suite.

### 8.2 Latest Result

```text
Tests:    1 skipped, 175 passed (1750 assertions)
Duration: 40.64s
Exit code: 0
```

- Test composition: **20 Unit tests** and **156 Feature tests** (155 Feature passed, 1 Feature skipped).
- The single skipped test is `MySqlSmokeTest`, skipped unless `ORBIT_MYSQL_SMOKE=1` (`tests/Feature/MySqlSmokeTest.php:34-36`).
- Even when enabled, `MySqlSmokeTest` targets the configured `mysql` connection and `orbit` database (`MySqlSmokeTest.php:38-42`), not an authorized isolated MySQL 8.0+ staging server. It cannot substitute for the blocked MySQL 8 validation.
- No failed tests and no exception were reported by the suite.

### 8.3 Coverage Interpretation

- Passing SQLite tests provide evidence for application logic, route/policy behavior, validation, storage-failure cleanup, and SQLite trigger behavior.
- They do **not** validate MySQL 8.0+ enum `ALTER`, `SIGNAL` triggers, InnoDB locking/race behavior, binary-log trigger privileges, backup/restore, or production deployment.

---

## 9. Remediation Verification

### 9.1 Status Matrix

| ID | Status | Primary Proving Tests |
| --- | --- | --- |
| H-01 | **VERIFIED** | `MigrationSafetyTest.php:63,86,113,139` |
| M-01 | **VERIFIED** | `LpjStateMachineTest.php:149,238,291,338` |
| M-02 | **PARTIALLY VERIFIED** | `LpjStateMachineTest.php:373` (SQLite only; MySQL lock/unique execution pending) |
| M-03 | **PARTIALLY VERIFIED** | `WorkProgramFr19Test.php:179` (SQLite only; MySQL InnoDB lock/FK race execution pending) |
| M-04 | **PARTIALLY VERIFIED** | `LpjStateMachineTest.php:425`, `MigrationSafetyTest.php:352` (SQLite triggers only; MySQL `SIGNAL` execution pending) |
| M-05 | **PARTIALLY VERIFIED** | `MigrationSafetyTest.php:291` for `000006`; no dedicated partial-recovery test for `000007`; MySQL trigger privileges untested |
| M-06 | **VERIFIED** (MySQL execution caveat) | `MigrationSafetyTest.php:163,203,231,267`, `OrganizationProfileTest.php:327` |
| M-07 | **VERIFIED** (SQLite; MySQL concurrency pending) | `AdminAccountManagementTest.php` (17 tests; deactivation guard added 22 Dec 2026) |
| L-01 | **VERIFIED** | `WorkProgramFr19Test.php:44,71,121` |
| L-02 | **VERIFIED** | `StorageFailureHandlingTest.php:55,77,110,137,162,183` |
| L-03 | **VERIFIED** | `AuditLogImmutabilityTest.php:36,84`, `AuditLogPublicContentTest.php:165,188` |

### 9.2 Detailed Verification

#### H-01 — Destructive rollback of migration `000002`

- **Initial issue:** rolling back `2026_12_19_000002` could drop LPJ revision/review/rejection columns while reviewed/rejected metadata or revision relations still existed, causing data loss.
- **Implementation location:** `database/migrations/2026_12_19_000002_enhance_lpj_state_machine_and_revisions.php:31-94`.
- **Evidence:** `down()` counts reviewed metadata, rejected metadata, and `parent_document_id` relations and throws a `RuntimeException` before dropping columns; only an empty-safe state proceeds to remove schema.
- **Proving tests:** `tests/Feature/MigrationSafetyTest.php:63` (reviewed LPJ), `:86` (reviewed metadata on verified LPJ), `:113` (revision-chain rows), `:139` (safe rollback and re-`up`).
- **Status:** **VERIFIED** (SQLite test evidence; MySQL execution remains part of the M12-03 gate).

#### M-01 — LPJ reupload/extraction cleanup

- **Initial issue:** failed extraction or reupload could leave stale extraction/children, inconsistent status, or orphan newly uploaded files.
- **Implementation location:** `app/Services/LpjService.php:126-166` (extraction failure cleanup and rejected status) and `:303-373` (reupload lock, extraction cleanup, replacement file, failure cleanup).
- **Evidence:** extraction failure deletes previous extraction children, records an error extraction, and marks the document rejected while keeping the original file; reupload deletes stale extraction children and removes the new file if the transaction fails.
- **Proving tests:** `tests/Feature/LpjStateMachineTest.php:149` (rejection/reupload/extraction failure preserves original), `:238` (reupload clears children and keeps version history), `:291` (reupload then extraction failure), `:338` (extraction failure clears previous children).
- **Status:** **VERIFIED**.

#### M-02 — Duplicate LPJ revision prevention

- **Initial issue:** concurrent or repeated revision requests could create duplicate revision numbers or orphan files.
- **Implementation location:** `database/migrations/2026_12_19_000002_enhance_lpj_state_machine_and_revisions.php:18-19` (unique `(parent_document_id, revision_number)`), `app/Services/LpjService.php:386-443` (row lock, duplicate check, unique handling, file cleanup).
- **Evidence:** the transaction locks the parent document, computes the next revision number, checks for an existing child, maps race/duplicate failure to a controlled error, and cleans the new file on failure.
- **Proving test:** `tests/Feature/LpjStateMachineTest.php:373`.
- **Status:** **PARTIALLY VERIFIED** — application behavior and constraint are proven on SQLite; InnoDB concurrent-lock and unique-constraint behavior on MySQL 8.0+ was not executed.

#### M-03 — Division deletion race/FK safety

- **Initial issue:** deleting a division could race with work-program creation or fail on FK constraints without a controlled response.
- **Implementation location:** `app/Http/Controllers/Internal/DivisionController.php:65-108`.
- **Evidence:** `destroy()` uses a database transaction, locks the division with `lockForUpdate()` at `:71`, checks related members/work programs, and maps `QueryException` FK violations to `422`.
- **Proving test:** `tests/Feature/WorkProgramFr19Test.php:179`.
- **Status:** **PARTIALLY VERIFIED** — SQLite test passes; real InnoDB row lock, concurrent race, and MySQL FK error behavior were not executed.

#### M-04 — LPJ immutability at application and database layers

- **Initial issue:** verified LPJ documents or version-history rows could be modified/deleted without adequate application/database protection.
- **Implementation location:** `app/Models/LpjDocument.php:40-57`, `app/Models/LpjDocumentVersion.php:34-43`, `database/migrations/2026_12_19_000007_add_lpj_immutability_triggers.php:17-45`.
- **Evidence:** model `updating`/`deleting` guards reject mutation of verified documents and version rows; migration creates SQLite `RAISE(ABORT)` and MySQL/MariaDB `SIGNAL SQLSTATE '45000'` triggers for update/delete.
- **Proving tests:** `tests/Feature/LpjStateMachineTest.php:425`, `tests/Feature/MigrationSafetyTest.php:352`.
- **Status:** **PARTIALLY VERIFIED** — SQLite model and trigger tests pass; MySQL trigger creation and `SIGNAL` behavior were not executed.

#### M-05 — Trigger migration partial-state recovery

- **Initial issue:** a failed trigger migration could leave partial triggers behind or be non-idempotent on retry.
- **Implementation location:** `database/migrations/2026_12_19_000006_add_audit_log_append_only_triggers.php:37-88`; `database/migrations/2026_12_19_000007_add_lpj_immutability_triggers.php:51-116`.
- **Evidence:** migration cleanup drops triggers before/after failure, verifies trigger presence, and reports actionable errors.
- **Proving test:** `tests/Feature/MigrationSafetyTest.php:291` simulates partial audit-trigger state and verifies recovery/idempotency. There is no dedicated LPJ partial-state recovery test for `000007`.
- **Status:** **PARTIALLY VERIFIED** — audit migration recovery is tested on SQLite; `000007` partial recovery and MySQL trigger privileges are unverified.

#### M-06 — Validated, idempotent, resumable backfills

- **Initial issue:** LPJ version and organization-profile backfills could be partial, non-idempotent, or resume incorrectly after DDL-only failure.
- **Implementation location:** `database/migrations/2026_12_19_000003_create_lpj_document_versions_table.php:29-102` and `2026_12_19_000004_add_draft_and_publish_to_organization_profiles_table.php:45-114`.
- **Evidence:** backfills process rows idempotently, validate counts/completeness, avoid `INSERT IGNORE`, and initialize legacy profile publication state without dropping data; rollback guards reject unsafe deletion.
- **Proving tests:** `tests/Feature/MigrationSafetyTest.php:163,203,231,267`; `tests/Feature/OrganizationProfileTest.php:327`.
- **Status:** **VERIFIED** (MySQL execution caveat; target migration run remains blocked).

#### M-07 — Admin account rules and audit

- **Initial issue:** admin management lacked consistent constraints for roles, self-deactivation/self-role changes, last active Sekretaris, and password-safe audit output.
- **Implementation location:** `app/Services/AdminService.php:69-174`, `app/Policies/AdminPolicy.php:19-49`.
- **Evidence:** locked updates/deactivations, role/self checks, last-active-secretary protection for both role changes and deactivation, policy enforcement, and audit payload redaction (password changes recorded without exposing plaintext password). The 22 December 2026 follow-up added the missing deactivation guard: `AdminService::deactivate()` locks the shared Secretary role row, counts other active Secretaries under `lockForUpdate()`, and rejects deactivation when none remain.
- **Proving tests:** 17 tests in `tests/Feature/AdminAccountManagementTest.php`, including guest access, role permissions, validation, self/last-secretary constraints, last-active-Secretary deactivation rejection, successful deactivation when another Secretary remains, non-Secretary deactivation, inactive-Secretary exclusion, sequential deactivation invariant, activation authorization, and audit behavior.
- **Status:** **VERIFIED** (SQLite application behavior; MySQL InnoDB concurrency validation remains under `M12-03`).

#### L-01 — Legacy `work_programs.division_id`

- **Initial issue:** making `division_id` mandatory would lose compatibility with legacy work-program rows.
- **Implementation location:** `database/migrations/2026_12_19_000001_add_fr19_fields_to_work_programs_table.php:14` (nullable FK); `app/Http/Controllers/Internal/WorkProgramController.php:42` (create requires `division_id`).
- **Evidence:** legacy rows with `division_id = null` remain readable without inventing a division; new create requests require a valid division; manual backfill procedure is documented.
- **Proving tests:** `tests/Feature/WorkProgramFr19Test.php:44,71,121`.
- **Status:** **VERIFIED**.

#### L-02 — Storage failure cleanup

- **Initial issue:** failed file/database operations could leave orphan files or hide storage failures.
- **Implementation location:** `app/Support/PrivateFile.php:12-54`, plus cleanup paths in `MediaService`, `FinanceService`, `LpjService`, and `ReportService`.
- **Evidence:** write results are verified; new files are deleted on failure; service-level catch/transaction cleanup prevents metadata pointing at failed writes.
- **Proving tests:** all six tests in `tests/Feature/StorageFailureHandlingTest.php:55,77,110,137,162,183`.
- **Status:** **VERIFIED**.

#### L-03 — Append-only audit log limits

- **Initial issue:** append-only behavior and its database-level limits were not clearly documented/verified.
- **Implementation location:** `app/Models/AuditLog.php:33-42`, migration `000006`, `docs/database.md:71`, `docs/deployment.md` (limits and staging checks).
- **Evidence:** model guards and database triggers reject update/delete; no write endpoint exists; documentation states direct inserts, `TRUNCATE`, and privileged DBA actions remain outside application guarantees.
- **Proving tests:** `tests/Feature/AuditLogImmutabilityTest.php:36,84`, `tests/Feature/AuditLogPublicContentTest.php:165,188`.
- **Status:** **VERIFIED**.

---

## 10. Documentation Audit

### 10.1 Positive Findings

- `docs/deployment.md` provides a detailed backup, migration review, rollout, rollback, backfill-recovery, privilege, and MySQL 8 staging checklist. It explicitly warns that SQLite tests are not MySQL validation and that ORBIT is not production-ready.
- `docs/database.md`, `docs/architecture.md`, and `docs/tasks.md` document the seven remediation migrations and their rollback/backfill limitations.
- `README.md` documents project setup, the SQLite default test configuration, and production caveats.
- `docs/api.md` documents the main internal/public endpoints, formats, and LPJ/scoping behavior.

### 10.2 Documentation Gaps and Inconsistencies

- **LPJ format conflict:** `docs/requirement.md` says "PDF atau Word" (lines 612, 1060, 1120), while API/architecture/tasks/rules/database docs generally say PDF/DOCX; implementation also accepts `.doc`.
- **Controller architecture conflict:** `docs/architecture.md:61-62` describes Form Requests and thin controllers, and `docs/rules.md:30` mandates FormRequest validation, but many controllers validate and manage transactions inline.
- **Task status overstatement:** `docs/tasks.md:179-191` labels remediation findings Done (including M-02 through M-05), while MySQL 8.0+ locking/trigger/DDL behavior remains unexecuted. Those statuses should be read with the MySQL caveat; line 172 and line 202 correctly keep `M12-03` In Progress and production not ready.
- **Schema test/document mismatch:** `docs/database.md:15` states 26 domain tables, while `DatabaseFoundationTest.php:19-33` checks only 25 and omits `lpj_document_versions`.
- **Numbering error:** `docs/database.md:71-74` numbers both "Imutabilitas LPJ" and "Draft Profil Organisasi" as item `5.`.
- **Filename mismatch:** `AGENTS.md:517` references `docs/task.md`, but the repository contains `docs/tasks.md` and no singular `docs/task.md`.
- **Requirement status:** `docs/requirement.md:9` still labels the document `Draft Kebutuhan Sistem`; this should be reconciled with the implemented/audited feature set and approval status.
- **Deployment runbook is untracked:** `docs/deployment.md` exists in the working tree but is not committed; it must be included in an approved commit for release traceability.

---

## 11. Remaining Issues

| ID | Severity | Issue | Evidence | Recommended Disposition |
| --- | --- | --- | --- | --- |
| F-01 | High (requirement decision) | Task rejection is undefined and unimplemented. | `docs/requirement.md:528-534,542,874` defines four statuses/verify to `Selesai` but no task rejection; no route in `routes/web.php`; no fields in `Task.php`; no test. | Clarify product requirement first. If rejection is required, design fields/state/route/audit/tests through approved documentation; otherwise explicitly confirm it is out of scope. |
| F-02 | Medium | LPJ `.doc` acceptance diverges from PDF/DOCX documentation and ambiguous "Word" wording. | `LpjDocumentController.php:45,180,200`; `LpjService.php:467-471,516-532`; conflicting docs; no `.doc` test. | Obtain explicit format decision, align docs and code, and add tests for the approved format set. |
| F-03 | Medium (privacy) | Public member statistics count all active members without publication consent. | `PublicWebsiteController.php:113-125`; publication gating exists for directory/photo at `:62-85,95-98`; `docs/database.md:69`. | Decide whether aggregate stats require consent; if gated, filter by published member publications and add tests. |
| F-04 | Medium (security) | XLSX export may evaluate user-controlled strings starting with `=` as formulas. | `ReportExportService.php:58-105` uses `setCellValue()`; installed PhpSpreadsheet default value binder classifies `=` strings; no regression test. | Force user text to explicit string cells / neutralize formula prefixes and add malicious-input export test. |
| F-05 | Medium (concurrency) | Task verification does not row-lock before status check/update. | `TaskService.php:73-94` uses `findOrFail()` at `:76` without `lockForUpdate()`. | Add row locking and concurrency/idempotency guard tests; validate on MySQL 8.0+. |
| F-06 | Low–Medium | Finance category/type race can produce uncaught `RuntimeException`/500. | `TransactionRequest.php:33-59` checks before service; `FinanceService.php:329-339` throws; `FinanceController.php:101-136` does not catch. | Map expected domain exceptions to 422 or handle within service/controller consistently and test race/error path. |
| F-07 | Low–Medium (architecture) | Controllers use inline validation, transactions, and audit calls instead of Form Requests/thin controllers. | Examples: `MemberController.php:27,46,60,70,89,103,119`; `DivisionController.php:30,35,49,54`; `ActivityController.php:33,83`; `FinanceController.php:29,88,189`; `LpjDocumentController.php:23,43,109,159,179,199`; docs at `architecture.md:61-62`, `rules.md:30`. | Either refactor incrementally to documented architecture or explicitly revise the architecture/rules if the current pattern is approved. Do not silently diverge. |
| F-08 | Low (hardening) | Old-file cleanup uses prefix checks instead of canonical containment. | `MediaService.php:114-121`; `OrganizationProfileService.php:137-139`. | Reuse `PrivateFile::path()`/canonical containment or equivalent safe path validation before deletion and add traversal-path tests. |
| F-09 | Low (test coverage) | Schema foundation test omits `lpj_document_versions` and is named for 25 tables while docs define 26. | `DatabaseFoundationTest.php:19-33`; `docs/database.md:15,51`. | Update the test inventory/name to cover all 26 domain tables (or document intentional scope), keeping other tests as additional evidence. |
| F-10 | Low (documentation) | Documentation status/reference inconsistencies. | `AGENTS.md:517` says `docs/task.md`; actual is `docs/tasks.md`; duplicate item `5.` at `docs/database.md:72-73`; `docs/requirement.md:9` says Draft; `docs/tasks.md:179-191` says Done while MySQL validation is pending. | Correct references/numbering and qualify "Done" statuses as SQLite-verified/pending MySQL validation where applicable. |

---

## 12. Project Completion Status

- **Backend implementation:** Substantially present for all documented modules and remediation items, with the exceptions/ambiguities listed in Section 11.
- **SQLite-verified behavior:** 175 tests passing, 1 opt-in MySQL test skipped, 1750 assertions, exit code `0`.
- **MySQL 8.0+ validation:** **BLOCKED / NOT TESTED**. There is no authorized isolated MySQL 8.0+ server; only MariaDB 10.4.32 is available and must not be treated as the target. Seven remediation migrations have not been executed or validated against MySQL 8.0+.
- **Milestone `M12-03`:** Remains **In Progress**. It cannot be marked done until MySQL 8.0+ migrations, enum alterations, trigger creation/cleanup and privileges, InnoDB locking/FK/unique behavior, backfill/idempotency, backup/restore, rollback guards, and staging smoke validation are executed in an authorized isolated staging environment.
- **Production readiness:** **NOT READY**. Remaining requirements/security/test/documentation gaps must be resolved and target-database validation must pass before any production deployment decision.

---

## 13. Final Recommendation

1. **Do not deploy to production and do not mark `M12-03` complete** based on the current SQLite test result.
2. **Resolve requirement decisions first:** task rejection scope (F-01) and LPJ `.doc` versus PDF/DOCX format (F-02), updating approved documentation before code changes where required.
3. **Address privacy/security and reliability findings:** public statistics consent (F-03), XLSX formula injection (F-04), task verification locking (F-05), finance race error handling (F-06), and canonical old-file containment (F-08), each with regression tests.
4. **Align implementation and documentation:** controller/Form Request architecture decision (F-07), schema test coverage (F-09), and documentation references/status qualifiers (F-10). Track and commit `docs/deployment.md` through the approved workflow.
5. **Provision an authorized, isolated MySQL 8.0+ staging environment**, take and verify backups, run the seven remediation migrations and backfills there, verify triggers/enum DDL/InnoDB locks/FKs/rollback guards, execute the opt-in smoke test against that isolated target, and complete the staging checklist in `docs/deployment.md`.
6. Re-audit the MySQL 8 staging results and remaining findings before any production-readiness decision.

---

**Audit completion note:** This report was originally the sole file added by the audit. No application code, existing documentation, migrations, database state, `.env`, dependencies, or tests were modified by that original audit.

---

## Follow-Up Addendum (22 December 2026)

- The original audit's `M-07` claim that removal of the last active Secretary was protected was inaccurate for deactivation: `AdminService::deactivate()` lacked the guard. This was confirmed in the final consolidation (`C-01`).
- The follow-up added `AdminService::assertAnotherActiveSecretaryExists()` and invoked it from `deactivate()` and `update()` inside the existing transaction/locking pattern. `AdminPolicy` and route authorization were unchanged.
- `tests/Feature/AdminAccountManagementTest.php` was extended from 11 to 17 tests (151 assertions) covering last-active-Secretary deactivation rejection, successful Ketua deactivation when another active Secretary remains, non-Secretary deactivation, inactive-Secretary exclusion, sequential deactivation invariant, and activation authorization.
- The `M-07` matrix row and detail above were updated to **VERIFIED** on SQLite with the MySQL InnoDB concurrency caveat retained under `M12-03`. Full suite result: **211 passed, 1 skipped, 2076 assertions, 0 failed**, exit code `0`, duration `47.33s` on SQLite in-memory.
- MySQL 8.0+ validation remains **BLOCKED**; `docs/requirement.md` remains **Draft** and unmodified. Full details are in `docs/orbit-remediation-followup-report.md`.
