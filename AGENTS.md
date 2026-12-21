ORBIT — PROJECT MASTER INSTRUCTIONS

1. PROJECT IDENTITY

Project Name: ORBIT
Full Name: Organization Management & Monitoring System
Tagline: Organize. Collaborate. Monitor.

ORBIT is a web-based organizational management and monitoring system designed to support administrative management, work program monitoring, task tracking, activity scheduling, LPJ documentation, financial recapitulation, evaluation, reporting, and public organizational information.

The system consists of two environments:

Public Website — provides organizational information accessible without authentication.

Internal Dashboard — provides administrative management and monitoring features accessible only to authorized Admin users.

ORBIT is designed for one organization per system installation.

2. PROJECT OBJECTIVES

The primary objectives are:

Centralize organizational administrative data.

Organize member and organizational information.

Manage work programs and task assignments.

Monitor task completion and program progress.

Manage activity schedules.

Digitize LPJ document storage and information extraction.

Manage financial records.

Document organizational evaluations.

Generate organizational reports.

Maintain activity traceability through audit logs.

Provide public access to approved organizational information.

3. ACTORS AND ACCESS CONTROL

ORBIT has exactly two system actors:

3.1 Visitor

Visitors:

Do not need authentication.

Cannot register.

Can access public pages only.

Cannot access internal dashboards.

Cannot access administrative information.

3.2 Admin

Admin has two roles:

Chairperson (Ketua)

The Chairperson has READ-ONLY access to operational data.

The Chairperson can:

View dashboard.

View member information.

View work programs.

View task assignments.

View activity schedules.

Monitor progress.

View LPJ documents and verified extraction results.

View financial recapitulation.

View evaluations.

View reports.

View audit logs.

The Chairperson cannot create, update, or delete operational data.

Secretary (Sekretaris)

The Secretary is the primary operational administrator.

The Secretary can:

Manage member data.

Manage work programs.

Manage task assignments.

Manage activity schedules.

Update task statuses.

Verify task completion.

Manage program progress.

Upload and process LPJ documents.

Review and verify extracted LPJ information.

Manage financial transactions.

Manage evaluations.

Generate reports.

Manage public website information.

View audit logs.

Access Control Principles

Only Chairperson and Secretary have Admin accounts.

Members do not have accounts.

Members cannot log in.

Public registration is not available.

No member dashboard exists.

No direct member progress submission feature exists.

Access restrictions must be enforced on the backend, not merely by hiding interface elements.

Implement role-based authorization consistently across all protected operations.

4. CORE SYSTEM MODULES

Public Website

Home

Organization Profile

Vision and Mission

Organization Structure

Member Directory

Member Statistics by Generation

Public Activity Information

Internal Dashboard

Dashboard

Member Management

Work Program Management

Task Management

Activity Schedule Management

Progress Monitoring

LPJ Management

LPJ Extraction and Verification

Financial Management

Evaluation Management

Reporting and Archives

Audit Log

Public Information Management

Admin Account Management

5. MANDATORY BUSINESS RULES

5.1 Member Management

Members do not have system accounts.

Member information includes:

Student ID (NIM)

Full name

Email

Phone number

Profile photo

Generation

Division

Position

Biography

Membership status

Publicly displayed member information must follow member consent.

NIM, phone number, and full biography must not be exposed publicly.

5.2 Work Programs and Tasks

Each work program may contain multiple tasks and activities.

Task statuses must use exactly these four stages:

Belum Dikerjakan

Sedang Dikerjakan

Menunggu Verifikasi

Selesai

Task status updates are performed by the Secretary based on information received from members outside ORBIT.

5.3 Progress Monitoring

Progress uses a hybrid calculation mechanism.

Automatic progress:

Progress = (Completed Tasks / Total Tasks) × 100%

The Secretary may manually adjust the final progress value.

Every adjustment must include:

Automatic progress value.

Adjusted progress value.

Mandatory adjustment reason.

Admin responsible.

Timestamp.

Change history.

Automatic progress must remain traceable and must never be silently overwritten by manual adjustments.

5.4 LPJ Management

Members submit LPJ documents to the Secretary outside ORBIT.

The Secretary uploads the documents into the system.

Supported document formats:

PDF

DOCX

The system must:

Validate uploaded documents.

Preserve the original document.

Extract structured information.

Display extraction results.

Allow Secretary review and correction.

Require Secretary confirmation before final verification.

Extracted information includes:

Activity identity.

Date and location.

Responsible person.

Implementation and results.

Committee members.

Obstacles.

Solutions.

Income and expenses.

Documentation.

Evaluation and recommendations.

Automated extraction must not be assumed to be perfectly accurate. Human verification is mandatory.

5.5 Financial Management

Financial transactions consist of:

Income.

Expenses.

Balance calculation:

Balance = Total Income - Total Expenses.

LPJ financial extraction must not automatically create organizational financial transactions. Separate confirmation and recording are required to prevent duplicate financial entries.

5.6 Evaluation

Evaluation records must support:

Results.

Obstacles.

Solutions.

Recommendations.

Related work programs or activities.

5.7 Reporting

Reports may cover:

Work programs.

Activities.

Task assignments.

Progress.

LPJ.

Financial records.

Evaluations.

Members.

The Secretary generates and archives reports. The Chairperson may view and download available reports.

5.8 Audit Log

Important administrative actions must be recorded.

Audit records should include:

Admin identity.

Role.

Timestamp.

Action.

Affected module.

Related data.

Before and after values where applicable.

Audit logs must be append-only from the application perspective.

Neither Chairperson nor Secretary may edit or delete audit records through the application interface.

5.9 Public Information

Only published content may be visible to visitors.

The Secretary manages:

Organization profile.

Vision and mission.

Organization structure.

Member directory.

Public activity information.

Content may be stored as draft or published.

6. DOCUMENTATION STRUCTURE

The project documentation must use the following six core documents:

docs/requirement.md

Contains:

Project scope.

Actors.

Functional requirements.

Non-functional requirements.

Business requirements.

Use cases.

Acceptance criteria.

System constraints.

docs/database.md

Contains:

Entity Relationship Diagram.

Data dictionary.

Table structures.

Primary keys.

Foreign keys.

Relationships.

Constraints.

Normalization.

Indexing strategy.

docs/architecture.md

Contains:

System architecture.

Technology stack.

Application components.

Data flow.

Authentication.

Authorization.

Integrations.

Deployment architecture.

docs/design.md

Contains:

Design system.

Color palette.

Typography.

UI components.

Layout.

Page structures.

Responsive design.

Interface consistency.

docs/rules.md

Contains:

Business rules.

Coding standards.

Naming conventions.

Security rules.

Git conventions.

Development constraints.

Implementation requirements.

docs/tasks.md

Contains:

Development milestones.

Task breakdown.

Dependencies.

Priorities.

Task statuses.

Definition of Done.

README.md must provide project overview and setup instructions.

7. DOCUMENTATION AUTHORITY

The documentation must be treated as the primary reference for implementation.

Authority and dependency:

requirement.md defines WHAT the system must do.

database.md defines HOW information is structured and related.

architecture.md defines HOW the system components are organized.

design.md defines HOW the system interface is presented.

rules.md defines WHICH RULES implementation must follow.

task.md defines WHAT WORK must be completed and in what order.

All documents must remain consistent.

If conflicting requirements are discovered:

Do not silently choose one.

Identify the conflicting statements.

Explain their impact.

Record unresolved decisions.

Ask for clarification when necessary.

Do not change previously approved decisions without explicit authorization.

8. DEVELOPMENT WORKFLOW

Follow a structured and incremental workflow:

PHASE 1 — Requirements Analysis
PHASE 2 — Database Design
PHASE 3 — System Architecture
PHASE 4 — UI/UX Design
PHASE 5 — Development Rules
PHASE 6 — Task Planning
PHASE 7 — Implementation
PHASE 8 — Testing
PHASE 9 — Deployment

Do not skip phases without authorization.

Do not start implementation before the relevant documentation is sufficiently finalized.

9. AI AGENT WORKING RULES

Every AI agent working on ORBIT must:

Inspect existing project files before making changes.

Read relevant documentation before implementing features.

Follow approved requirements.

Preserve existing working functionality.

Avoid unnecessary refactoring.

Avoid introducing unapproved features.

Never invent missing requirements.

Identify assumptions explicitly.

Maintain consistency between code and documentation.

Validate changes before declaring completion.

Report modified and created files.

Report unresolved issues.

Never claim tests passed without executing them.

Never claim a feature is implemented if it is only documented or partially implemented.

For documentation tasks:

Only modify the requested documentation file.

Do not modify application source code.

Do not generate unrelated documents.

Preserve existing approved information.

For implementation tasks:

Follow the approved architecture and database design.

Respect all access control rules.

Validate user input.

Protect private information.

Use transactions where data consistency requires them.

Record relevant actions in audit logs.

10. CURRENT PROJECT STATUS

The project is currently in the analysis and design stage.

Existing conceptual work:

System concept and objectives.

Actor identification.

Role and permission definitions.

Public and internal feature identification.

Business rules.

Fourteen conceptual Activity Diagrams.

Initial database entity identification.

Initial entity relationship design.

Documentation roadmap.

The following are not yet considered finalized:

Complete requirements.

Final database schema.

Final system architecture.

Final technology stack.

Final UI/UX design.

Development rules.

Implementation task breakdown.

Do not assume that ORBIT has already been implemented, tested, or deployed.

11. CURRENT WORKING INSTRUCTION

At the beginning of every new task:

Read this AGENTS.md file.

Read the relevant documentation.

Inspect the current project state.

Identify the task scope.

Identify dependencies.

Execute only the authorized task.

Verify the result.

Provide a clear completion report.

When a task is ambiguous or conflicts with approved documentation, stop and request clarification instead of making unsupported assumptions.

PROJECT PRINCIPLE:

Build ORBIT based on verified requirements, consistent architecture, secure access control, maintainable implementation, and traceable development decisions.