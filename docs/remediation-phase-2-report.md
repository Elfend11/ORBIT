# Remediation Phase 2 Report — ORBIT

**Project:** ORBIT — Organization Management & Monitoring System  
**Scope:** Remediation Phase 2 against `docs/final-audit-report.md`  
**Date:** 21 December 2026  
**Repository state:** Uncommitted working tree over the pre-existing baseline (`e484d77` plus earlier uncommitted remediation work). No commit/push performed.  
**Overall status:** **NOT PRODUCTION-READY** — MySQL 8.0+ validation remains **BLOCKED**, `M12-03` remains **In Progress**, and requirement decisions `F-01`/`F-02` are **BLOCKED**.

---

## 1. Executive Summary

Phase 2 addressed the confirmed open findings from `docs/final-audit-report.md` within the authorized scope. The following application, test, and documentation changes were made:

- Public member statistics now respect publication consent (`F-03`).
- XLSX report export writes user-controlled text as explicit string cells to prevent formula evaluation (`F-04`).
- Old/error cleanup of private files now uses canonical containment validation via `PrivateFile::delete()` (`F-08`).
- Task verification locks the task row before checking status (`F-05`).
- Finance category/type validation and category usage checks are performed under row locks inside transactions, and domain exceptions are mapped to `422` (`F-06`).
- Schema foundation tests cover all 26 domain tables including `lpj_document_versions` (`F-09`).
- Documentation references, numbering, and status qualifiers were corrected where authorized (`F-10`, partially).
- Regression tests were added/expanded for every code change above.

Authorization boundaries were respected: no frontend files, `.env`, dependencies, `docs/design.md`, or user database state were modified; no migration, rollback, `DROP`, or `TRUNCATE` was executed; no package was installed; nothing was committed or pushed.

**Verification results (SQLite in-memory only):**

- Targeted Phase 2 tests: **78 passed, 843 assertions, 0 failed**, duration `11.56s`, exit code `0`.
- Full suite (`php artisan test --compact`, final rerun): **184 passed, 1 skipped, 1861 assertions, 0 failed**, duration `19.31s`, exit code `0`.
- The single skipped test is `MySqlSmokeTest`, which is opt-in and was not run against any user database.

These results validate application behavior on SQLite in-memory only. They do **not** constitute MySQL 8.0+ validation. See Section 9.

---

## 2. Initial Findings (from `docs/final-audit-report.md`)

| ID | Severity | Initial finding |
| :--- | :--- | :--- |
| F-01 | High (requirement decision) | Task rejection is undefined in requirements and unimplemented (no route, fields, state, or tests). |
| F-02 | Medium | LPJ `.doc` acceptance diverges from PDF/DOCX documentation while requirement wording ("PDF atau Word") is ambiguous; no `.doc` test. |
| F-03 | Medium (privacy) | `GET /public/members/statistics` counted all `active` members without checking `member_publications.is_published`. |
| F-04 | Medium (security) | XLSX export used `setCellValue()`; installed PhpSpreadsheet default value binder may classify user-controlled strings starting with `=` as formulas (plus `+`, `-`, `@` risks). |
| F-05 | Medium (concurrency) | `TaskService::verify()` used `findOrFail()` without `lockForUpdate()` before checking/updating status. |
| F-06 | Low-Medium | Finance category/type validation occurred before the transaction; a race could surface an uncaught `RuntimeException` as HTTP `500`. |
| F-07 | Low-Medium (architecture) | Controllers use inline validation/transactions/audit calls instead of Form Requests/thin controllers, deviating from `docs/architecture.md` and `docs/rules.md`. |
| F-08 | Low (hardening) | Old-file cleanup in `MediaService` and `OrganizationProfileService::publish()` used prefix checks (`str_starts_with`) without canonical containment. |
| F-09 | Low (test coverage) | `DatabaseFoundationTest` checked only 25 tables and omitted `lpj_document_versions`, while docs define 26 domain tables. |
| F-10 | Low (documentation) | `AGENTS.md:517` referenced `docs/task.md`; `docs/database.md` had duplicate numbering `5.`; `docs/tasks.md` marked M-02–M-05 as Done without MySQL caveats; `docs/requirement.md:9` remains Draft. |

Prior audit status for remediation findings `M-02` through `M-05` was **PARTIALLY VERIFIED** due to unexecuted MySQL 8.0+ behavior. `M12-03` remained **In Progress** because the available development database is MariaDB 10.4.32, not the required MySQL 8.0+ target.

---

## 3. Remediation Performed

| ID | Action taken | Status |
| :--- | :--- | :--- |
| F-03 | `PublicWebsiteController::memberStatistics()` now requires `status = 'active'` **and** a related `member_publications` row with `is_published = true` (`whereHas`). Updated `docs/database.md` and `docs/api.md` to state the consent-gating rule. Existing test extended to cover published, unpublished, missing-publication, and inactive members. | **VERIFIED** (SQLite + code inspection) |
| F-04 | `ReportExportService` now writes user-controlled values through `writeCell()`, using `DataType::TYPE_STRING` for text and preserving numeric, boolean, and date behavior. JSON serialization failures throw a `RuntimeException` instead of silently degrading. Added an XLSX round-trip regression test that inspects cell data types and values after `IOFactory::load()`. Documented in `docs/api.md`, `docs/architecture.md`, and `README.md`. | **VERIFIED** (SQLite, PhpSpreadsheet read-back) |
| F-08 | Added `PrivateFile::delete(string $path, ?string $allowedDirectory = null): bool`. It rejects empty paths, NUL bytes, backslashes, colons, absolute paths, `.`/`..`/empty segments; resolves canonical `realpath` roots and targets; requires the target to be an existing regular file contained in both the private disk root and the optional allowed directory; returns `false` on any failure instead of throwing. Replaced all old/new/error cleanup callsites in `MediaService`, `OrganizationProfileService`, `ReportService`, `FinanceService`, and `LpjService` with this helper. Removed now-unused `Storage` imports at those callsites. Direct `storeUploadedFile()`/`putContents()` behavior was left unchanged so existing storage-failure mocks remain valid. | **VERIFIED** (SQLite + fake disk; conditional symlink case runs only where the OS permits symlink creation) |
| F-05 | `TaskService::verify()` now reloads the task with `Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail()` inside the transaction before checking `Menunggu Verifikasi`. The four-status workflow and verification metadata are unchanged. Added tests for stale-instance status conflict and second-verification rejection/idempotency. Documented locking in `docs/architecture.md`. | **PARTIALLY VERIFIED** — application logic and stale-instance conflicts tested on SQLite; InnoDB row-lock race behavior was not executed on MySQL 8.0+ (`lockForUpdate()` compiles away on SQLite). |
| F-06 | Moved category/type validation inside the transaction in `FinanceService::createTransaction()` and `updateTransaction()`; added `lockForUpdate()` on the transaction row and category row; added locking to `updateCategory()`/`deleteCategory()` usage checks. `FinanceController` maps expected `RuntimeException` to HTTP `422` with the exception message for store/update transaction endpoints. Added tests for unused category type change, used-category type-change rejection message, and simulated store/update category-type races returning `422` without creating/mutating transactions or audit logs. Documented in `docs/api.md` and `docs/architecture.md`. | **PARTIALLY VERIFIED** — race behavior simulated via Eloquent retrieval events on SQLite; InnoDB lock ordering and concurrent-request behavior were not executed on MySQL 8.0+. |
| F-09 | Renamed/expanded `DatabaseFoundationTest` to assert all 26 domain tables including `lpj_document_versions`, its expected columns, the unique index `lpj_doc_versions_doc_rev_unique` on `(lpj_document_id, revision_number)`, and both `restrict` foreign keys (`lpj_document_id → lpj_documents`, `uploaded_by → admins`). | **VERIFIED** (SQLite schema inspection) |
| F-10 | Fixed `AGENTS.md:517` reference to `docs/tasks.md`; corrected duplicate numbering in `docs/database.md` to items 1–9 and added consent/canonical-cleanup wording; qualified `docs/tasks.md` remediation statuses with SQLite/MySQL caveats and added the Phase 2 summary; aligned `docs/api.md`, `docs/architecture.md`, and `README.md` with implemented behavior and current test totals. Left `docs/requirement.md:9` Draft status untouched because changing an approved document status was not explicitly authorized. | **PARTIALLY VERIFIED** — references/numbering/status qualifiers corrected; `docs/requirement.md` Draft status remains open pending authorization. |
| F-01 | Not changed. Task rejection has no approved requirement, status, fields, route, or behavior. | **BLOCKED** — requirement clarification required |
| F-02 | Not changed. Format policy for `.doc` versus PDF/DOCX requires an explicit product decision; implementation and documentation were left as-is. | **BLOCKED** — requirement clarification required |
| F-07 | Not changed. Refactoring controllers to documented Form Request/thin-controller architecture was outside the authorized Phase 2 fix list and no architecture decision was provided. | **NOT FIXED** — pending architecture decision |
| M-02 – M-05 | Added dedicated `000007` partial-state recovery/idempotency test to `MigrationSafetyTest`; implementation behavior unchanged. See Section 10 for per-finding status. | **PARTIALLY VERIFIED** — SQLite tests extended; MySQL 8.0+ behavior unexecuted |
| H (M-05) | New test simulates one stale trigger (`lpj_documents_prevent_verified_update`), runs `up()` twice, verifies all four expected triggers exist, confirms verified documents remain immutable and draft documents remain updatable, then verifies `down()` removes all four triggers and `up()` restores them. | **VERIFIED** (SQLite) |

### Summary of test evidence added

- **Public statistics:** `PublicWebsiteTest` now asserts totals across published, unpublished (`is_published = false`), missing-publication, and inactive members, plus invalid query parameter `422`.
- **XLSX formula safety:** `EvaluationReportingTest` exports malicious strings (`=HYPERLINK(...)`, `=SUM(1,1)`, `+1+1`, `-1+1`, `@SUM(1,1)`, `+Dibuat`) plus normal text, numeric, boolean, and date values, reads the file back with `IOFactory::load()`, and asserts explicit `TYPE_STRING` for all user text and preserved types for numeric/boolean/date.
- **Canonical containment:** `QualityAssuranceTest` exercises valid deletion, prefix-collision sibling directory rejection, traversal (`..`), dot/empty segments, absolute path, backslash, NUL, colon, missing target, directory target, wrong allowed directory, missing allowed directory, root containment without allowed directory, and conditional symlink escape. `StorageFailureHandlingTest` adds a media-replacement case ensuring old paths in a prefix-colliding sibling directory or traversing into `finance/` are not deleted.
- **Task verification:** `TaskVerificationTest` adds stale-instance conflict rejection and double-verification/idempotency assertions (status, verification metadata, audit log count).
- **Finance race/422:** `FinancialManagementTest` adds unused-category type change success, used-category type-change rejection with exact message, and simulated store/update category-type race tests returning `422` with no transaction mutation or audit log.
- **Schema foundation:** `DatabaseFoundationTest` covers 26 tables, `lpj_document_versions` columns, unique index, and foreign keys.
- **Migration partial recovery:** `MigrationSafetyTest` adds `000007` partial-state recovery/idempotency test in addition to the existing `000006` test.

---

## 4. Files Changed

### Application code
- `app/Http/Controllers/Public/PublicWebsiteController.php` — publication-gated public member statistics (`F-03`).
- `app/Services/ReportExportService.php` — explicit string cells for user text; JSON encoding failure handling (`F-04`).
- `app/Support/PrivateFile.php` — added canonical `delete()` with path validation and containment (`F-08`).
- `app/Services/MediaService.php` — uses `PrivateFile::delete()`; removed prefix-only helper and unused import (`F-08`).
- `app/Services/OrganizationProfileService.php` — uses `PrivateFile::delete()`; removed unused import (`F-08`).
- `app/Services/ReportService.php` — uses `PrivateFile::delete()`; removed unused import (`F-08`).
- `app/Services/FinanceService.php` — locked category/transaction validation and category usage checks; uses `PrivateFile::delete()`; removed unused import (`F-06`, `F-08`).
- `app/Http/Controllers/Internal/FinanceController.php` — maps expected `RuntimeException` to `422` for transaction store/update (`F-06`).
- `app/Services/LpjService.php` — uses `PrivateFile::delete()` at cleanup callsites; removed unused import (`F-08`).
- `app/Services/TaskService.php` — `lockForUpdate()` task reload in `verify()` (`F-05`).

### Tests
- `tests/Feature/PublicWebsiteTest.php`
- `tests/Feature/EvaluationReportingTest.php`
- `tests/Feature/QualityAssuranceTest.php`
- `tests/Feature/StorageFailureHandlingTest.php`
- `tests/Feature/TaskVerificationTest.php`
- `tests/Feature/FinancialManagementTest.php`
- `tests/Feature/DatabaseFoundationTest.php`
- `tests/Feature/MigrationSafetyTest.php`

### Documentation
- `docs/database.md`
- `docs/api.md`
- `docs/architecture.md`
- `docs/tasks.md`
- `README.md`
- `AGENTS.md`
- `docs/remediation-phase-2-report.md` (this file)

### Pre-existing uncommitted files not modified by Phase 2
The working tree already contained uncommitted edits from earlier remediation work (including `app/Http/Controllers/Internal/DivisionController.php`, `app/Http/Controllers/Internal/LpjDocumentController.php`, `app/Http/Controllers/Internal/MemberController.php`, `database/migrations/2026_12_19_000002...`, `000006...`, `000007...`, `phpunit.xml`, `docs/deployment.md`, `docs/final-audit-report.md`, and existing test files). Those were preserved as-is and not reverted.

---

## 5. Rationale

- **Consent-gated statistics (`F-03`):** `docs/database.md` already states public member information must follow `member_publications` consent and that directory/photo access is gated. Aggregate statistics derived from unpublished members could leak member counts and generation distribution, so gating on `is_published = true` plus `active` is consistent with the existing privacy model and is now documented explicitly.
- **Explicit XLSX string cells (`F-04`):** The installed PhpSpreadsheet value binder auto-detects formula-like strings. Forcing user-controlled text to `DataType::TYPE_STRING` prevents formula interpretation regardless of leading character while keeping numeric, boolean, and date semantics for typed data. JSON encoding failures now throw instead of producing malformed reports.
- **Canonical containment (`F-08`):** Prefix checks are insufficient for sibling-directory collisions and traversal (`members/photos-other/...` starts with `members/photos`). Validating relative path segments and resolving `realpath` against both the disk root and optional allowed directory prevents deleting files outside the intended directory, including via symlinks where supported. Returning `false` rather than throwing keeps cleanup best-effort without masking the original transaction/storage error.
- **Task verification locking (`F-05`):** Without a row lock, concurrent verification requests or a stale model could both observe `Menunggu Verifikasi` and perform duplicate transitions/audits. Reloading under `lockForUpdate()` inside the transaction serializes competing transitions on InnoDB and makes stale instances fail with the existing domain message. Tests cover the observable stale-instance behavior on SQLite.
- **Finance locking and `422` mapping (`F-06`):** Category/type consistency could be invalidated between Form Request validation and persistence, and category usage checks could race with transaction creation. Performing validation and usage checks under row locks inside the transaction narrows these races, and mapping expected domain `RuntimeException` to `422` prevents unhandled `500` responses while preserving transaction integrity and audit behavior.
- **Schema test alignment (`F-09`):** `docs/database.md` defines 26 domain tables; the foundation test was updated to assert the full inventory plus key constraints for `lpj_document_versions` rather than changing documentation to match an incomplete test.
- **Documentation corrections (`F-10`):** Reference/numbering errors and status overstatement are objective inconsistencies. Changing the `docs/requirement.md` Draft status or resolving `F-01`/`F-02`/`F-07` would change approved requirements/architecture without authorization, so those were left open and reported.

---

## 6. Tests Added / Updated

| Test file | Change |
| :--- | :--- |
| `tests/Feature/PublicWebsiteTest.php` | Extended statistics test with published/unpublished/missing/inactive member cases and assertions. |
| `tests/Feature/EvaluationReportingTest.php` | Added XLSX formula-injection and normal value-type round-trip test. |
| `tests/Feature/QualityAssuranceTest.php` | Added `PrivateFile::delete()` canonical containment cases (traversal, sibling prefix collision, unsafe segments, allowed-directory boundaries, conditional symlink escape). |
| `tests/Feature/StorageFailureHandlingTest.php` | Added media-replacement test verifying old files outside `members/photos` containment are not deleted. |
| `tests/Feature/TaskVerificationTest.php` | Added stale-instance conflict test and second-verification idempotency/rejection test. |
| `tests/Feature/FinancialManagementTest.php` | Added unused category type change, used category type-change rejection, and store/update category-type race `422` tests. |
| `tests/Feature/DatabaseFoundationTest.php` | Expanded to all 26 tables and `lpj_document_versions` columns/index/foreign keys. |
| `tests/Feature/MigrationSafetyTest.php` | Added `000007` partial-state recovery and idempotency test. |

No pre-existing test was deleted or weakened.

---

## 7. Test Results

All commands were executed from the repository root using the default SQLite in-memory test configuration (`phpunit.xml`). No test touched the Laragon/user database.

### Targeted Phase 2 run

Command:

```text
php artisan test tests/Feature/PublicWebsiteTest.php tests/Feature/EvaluationReportingTest.php tests/Feature/QualityAssuranceTest.php tests/Feature/StorageFailureHandlingTest.php tests/Feature/TaskVerificationTest.php tests/Feature/FinancialManagementTest.php tests/Feature/DatabaseFoundationTest.php tests/Feature/MigrationSafetyTest.php
```

Result: **78 passed (843 assertions), 0 failed**, duration `11.56s`, exit code `0`.

### Full suite

Command:

```text
php artisan test --compact
```

Result: **184 passed, 1 skipped (1861 assertions), 0 failed**, duration `19.31s`, exit code `0` (final rerun after the report was added; the earlier run during development was `21.02s`).

The skipped test is `MySqlSmokeTest` (opt-in via `ORBIT_MYSQL_SMOKE=1`; not run).

### Repository hygiene

`git diff --check` exited `0` (with a benign pre-existing CRLF-to-LF warning for `AGENTS.md`). No migration, rollback, `DROP`, or `TRUNCATE` was executed. No dependency was installed. No commit or push was performed.

---

## 8. Unresolved Findings

| ID | Status | Reason / next requirement |
| :--- | :--- | :--- |
| F-01 | **BLOCKED** | Task rejection is undefined in `docs/requirement.md`: no approved rejection status, fields, route, service behavior, or audit expectation. Must not be invented. Product decision required before implementation. |
| F-02 | **BLOCKED** | LPJ format policy conflict: requirement says "PDF atau Word", implementation accepts `.pdf`/`.doc`/`.docx` with legacy `.doc` fallback, while API/architecture/tasks/rules/database docs specify PDF/DOCX. Product/documentation decision required; no `.doc` test exists yet. |
| F-07 | **NOT FIXED** | Controller/Form Request architecture deviation remains in `MemberController`, `DivisionController`, `ActivityController`, `FinanceController`, `LpjDocumentController`, and others. Requires either an approved incremental refactor plan or an explicit architecture/rules revision. |
| F-10 (remainder) | **PARTIALLY VERIFIED** | `docs/requirement.md:9` still says Draft; changing its status needs explicit authorization. |
| M-02 | **PARTIALLY VERIFIED** | Application/unique constraint logic and test pass on SQLite; InnoDB locking/unique behavior on MySQL 8.0+ unexecuted. |
| M-03 | **PARTIALLY VERIFIED** | Transaction/lock/FK mapping logic and test pass on SQLite; InnoDB row lock/concurrent race/MySQL FK error behavior unexecuted. |
| M-04 | **PARTIALLY VERIFIED** | Model guards and SQLite triggers pass; MySQL trigger creation and `SIGNAL SQLSTATE '45000'` unexecuted. |
| M-05 | **PARTIALLY VERIFIED** | `000006` and new `000007` partial-recovery/idempotency tests pass on SQLite; MySQL trigger privileges/DDL failure behavior unexecuted. |
| M12-03 | **In Progress** | Seven remediation migrations (`000001`–`000007`), backfills, triggers, enum DDL, locks, FKs, backup/restore, and opt-in smoke test have not been executed on an isolated MySQL 8.0+ environment. Only MariaDB 10.4.32 is available in the development environment and migration execution against the user database is prohibited. |

No `VERIFIED` status in this report is derived solely from SQLite tests where MySQL 8 behavior is required.

---

## 9. Requirement Clarifications Needed

1. **Task rejection (`F-01`):** Is task rejection in scope? If yes, define the rejected status name, allowed transitions, fields (reason, actor, timestamp), API route/method, audit action, and UI-facing semantics in `docs/requirement.md`, then update architecture/API/tests. If no, explicitly document that tasks are not rejected and only verification applies.
2. **LPJ `.doc` support (`F-02`):** Should `.doc` remain accepted with legacy text fallback, or should only PDF/DOCX be accepted? Align `docs/requirement.md`, `docs/api.md`, `docs/architecture.md`, `docs/rules.md`, `docs/database.md`, `docs/tasks.md`, controller validation, service extraction, and tests to the approved set.
3. **Controller/Form Request architecture (`F-07`):** Approve either incremental migration of inline controller validation/transactions/audit calls to Form Requests/thin controllers, or update `docs/architecture.md` and `docs/rules.md` to permit the current pattern.
4. **`docs/requirement.md` status (`F-10`):** Confirm whether the document should move from Draft to Final/Approved given remaining blocked clarifications.

---

## 10. `M-02`–`M-05` Status Detail

| Finding | Implementation evidence | Test evidence | Status |
| :--- | :--- | :--- | :--- |
| M-02 — Duplicate LPJ revision prevention | `LpjDocumentController`/`LpjService` transaction locks parent document, computes next revision, guards existing child; unique `(parent_document_id, revision_number)` in migration `000002`. | `LpjStateMachineTest` revision tests (SQLite). | **PARTIALLY VERIFIED** — MySQL InnoDB lock/unique execution pending. |
| M-03 — Division deletion race/FK safety | `DivisionController::destroy` uses transaction, `lockForUpdate()`, related member/work-program checks, and `QueryException` → `422` mapping. | `WorkProgramFr19Test` deletion safety test (SQLite). | **PARTIALLY VERIFIED** — MySQL InnoDB lock/FK race execution pending. |
| M-04 — LPJ immutability (application + database) | Model `updating`/`deleting` guards on `LpjDocument`/`LpjDocumentVersion`; migration `000007` creates SQLite `RAISE(ABORT)` and MySQL/MariaDB `SIGNAL` triggers for update/delete. | `LpjStateMachineTest` immutability tests, `MigrationSafetyTest` trigger tests (SQLite). | **PARTIALLY VERIFIED** — MySQL trigger creation and `SIGNAL` execution pending. |
| M-05 — Trigger migration partial-state recovery | Migrations `000006` and `000007` drop/cleanup triggers before and after failure, verify all triggers exist, and raise actionable errors. | `MigrationSafetyTest` partial-state recovery/idempotency tests for `000006` (existing) and `000007` (added this phase) on SQLite. | **PARTIALLY VERIFIED** — MySQL trigger privileges and partial DDL failure behavior pending. |

---

## 11. Database Validation Limits

- **Executed environment:** All automated tests ran with SQLite in-memory via `phpunit.xml`. Tests used `Storage::fake('local')` where filesystem behavior was relevant. No migration, backfill, rollback, `DROP`, or `TRUNCATE` was executed.
- **MySQL 8.0+ not validated:** The development environment provides MariaDB 10.4.32, not MySQL 8.0+. The following remain unexecuted and therefore unverified:
  - Applying migrations `2026_12_19_000001` through `000007` (DDL, enum definitions, unique/foreign-key constraints) on MySQL 8.0+.
  - `lockForUpdate()` InnoDB row-lock semantics and concurrent race outcomes (task verification, division deletion, finance category/type, LPJ revisions).
  - MySQL/MariaDB trigger creation, trigger privileges (including binary logging interactions), and `SIGNAL SQLSTATE '45000'` behavior.
  - Backfill execution, validation, resumption, and rollback guards on MySQL 8.0+.
  - Backup/restore, rollback procedures, and the opt-in `MySqlSmokeTest` against an isolated target.
  - Real filesystem permissions, disk-full behavior, and storage cleanup under production failure modes.
- **SQLite-specific caveats:** `lockForUpdate()` has no effect on SQLite. Trigger syntax differs between SQLite and MySQL/MariaDB. Foreign-key enforcement and DDL transactional behavior differ from InnoDB. Passing SQLite tests is necessary but not sufficient evidence for MySQL 8.0+ correctness.
- **Scope limits:** Frontend UI, deployment automation, and production readiness were out of scope. `.env` and user database state were not modified.

---

## 12. Next-Step Recommendations

1. **Obtain product decisions** for `F-01` (task rejection scope), `F-02` (`.doc` vs PDF/DOCX), `F-07` (controller/Form Request architecture), and `docs/requirement.md` status before any related code changes.
2. **Provision an authorized, isolated MySQL 8.0+ staging environment** with verified backups. Run the seven remediation migrations and backfills there, verify enum DDL, unique/FK constraints, InnoDB locks, `SIGNAL` triggers, rollback guards, and trigger privileges, then run the opt-in smoke test (`ORBIT_MYSQL_SMOKE=1`) against that isolated target.
3. **Complete the staging checklist in `docs/deployment.md`** and record results before considering `M-02`–`M-05` verified or `M12-03` complete. Do not mark ORBIT production-ready based on SQLite results.
4. **Review and commit** the Phase 2 changes and pre-existing uncommitted work through the approved Git workflow once accepted.
5. **Re-audit** after MySQL 8 staging validation and any requirement/architecture decisions to confirm remaining findings are closed.
