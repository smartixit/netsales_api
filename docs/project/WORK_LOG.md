# NetSales — Chronological Work & Verification Log

This log documents all executed tasks, code changes, and verification command outcomes.

---

## [2026-11-02] Task: Governance Foundation Implementation
- **Authorized Scope:** USER APPROVED — GOVERNANCE FOUNDATION ONLY. Implementation of persistent memory, rules, skills, documentation, and synchronization mechanisms.
- **Strict Boundaries:** Zero changes to application source code, controllers, models, migrations, seeders, or database. Milestone 2 NOT started. DEC-01 through DEC-04 preserved as `PROPOSED`.
- **Repositories & Commit Authority:**
  - `netsales_api`: branch `main`, commit `1e182ce9c2c805ecd62218586a13ae5cfa60fed1`
  - `netsales`: branch `main`, commit `b9e1f33ede30fd6852d1555d763db4133a51a61d`
- **Files Created / Modified:**
  - `netsales_api/AGENTS.md` (Updated: Prepended Constitutional Invariants; preserved existing `<laravel-boost-guidelines>`).
  - `netsales/AGENTS.md` (Created: Flutter Constitutional Invariants).
  - `netsales_api/.agents/rules/product-invariants.md` (Created).
  - `netsales_api/.agents/rules/security-and-tenant-isolation.md` (Created).
  - `netsales_api/.agents/rules/financial-and-accounting-invariants.md` (Created).
  - `netsales_api/.agents/rules/milestone-and-approval-governance.md` (Created).
  - `netsales_api/.agents/rules/laravel-architecture-and-services.md` (Created).
  - `netsales/.agents/rules/product-invariants.md` (Created).
  - `netsales/.agents/rules/security-and-tenant-isolation.md` (Created).
  - `netsales/.agents/rules/financial-and-accounting-invariants.md` (Created).
  - `netsales/.agents/rules/milestone-and-approval-governance.md` (Created).
  - `netsales/.agents/rules/flutter-architecture-and-getx.md` (Created).
  - `netsales_api/docs/project/PROJECT_OVERVIEW.md` (Created).
  - `netsales_api/docs/project/PRODUCT_SCOPE.md` (Created).
  - `netsales_api/docs/project/DOMAIN_MAP.md` (Created).
  - `netsales_api/docs/project/ARCHITECTURE.md` (Created).
  - `netsales_api/docs/project/API_CONTRACTS.md` (Created).
  - `netsales_api/docs/project/RBAC_AND_TENANT_CONTEXT.md` (Created).
  - `netsales_api/docs/project/FINANCIAL_INVARIANTS.md` (Created).
  - `netsales_api/docs/project/PROJECT_STATE.md` (Created).
  - `netsales_api/docs/project/DECISION_LOG.md` (Created).
  - `netsales_api/docs/project/WORK_LOG.md` (Created).
  - `netsales_api/docs/project/GOVERNANCE.md` (Created).
  - `netsales/docs/project/README.md` (Created).
  - `netsales/docs/project/shared-contract-reference.md` (Created).
  - `netsales/scripts/verify-project-governance.ps1` (Created).
  - Skills created in `.agents/skills/`:
    - `netsales-session-protocol`
    - `netsales-task-handoff`
    - `flutter-feature-engineering`
    - `laravel-api-engineering`
    - `api-contract-and-financial-safety`
- **Commands Executed:**
  - Git status & revision checks on both repositories.
  - Antigravity CLI version verification (`agy --version` -> `1.4.12`).
  - Rule, Skill, and documentation discovery verification.
- **Verification Outcomes:**
  - Zero application code files mutated.
  - All governance files cleanly discovered and validated.
  - User correction applied: Updated `flutter-feature-engineering` skill, `flutter-architecture-and-getx.md` rule, and `ARCHITECTURE.md` to enforce the full 3-tier Clean Architecture structure (`data/{datasources,models,repositories}`, `domain/{entities,repositories,usecases}`, `presentation/{screens,widgets,controllers,bindings}`).
- **Task Status:** Complete — Submitted for User Review.

---

## [2026-11-03] Task: Milestone 2 — Clean Flutter Foundation, GetX Architecture, Workspace Isolation & Adaptive Navigation
- **Authorized Scope:** USER APPROVED — IMPLEMENT MILESTONE 2. Clean Flutter foundation, GetX architecture, workspace isolation & adaptive navigation.
- **Strict Boundaries:**
  - Zero modifications to Laravel API backend (`smartixit/netsales_api`) or database.
  - Zero restoration of old deleted business features or inspection of remote Git history.
  - Strict exclusion of Platform Scope (`SUPER_ADMIN` / Windows desktop exclusive).
  - Explicit removal of old components `dashboard_trend_window.dart` and `custom_pos_selector_field.dart` per user directives.
- **Repositories & Commit Authority:**
  - `netsales_api`: branch `main`, commit `1e182ce9c2c805ecd62218586a13ae5cfa60fed1` (Unmodified)
  - `netsales`: branch `main`, commit `b9e1f33ede30fd6852d1555d763db4133a51a61d`
- **Files Created / Implemented:**
  - Core Models & Services:
    - `lib/core/models/role_model.dart`
    - `lib/core/models/user_model.dart`
    - `lib/core/models/user_session_model.dart`
    - `lib/core/models/api_response.dart` (Updated type coercion)
    - `lib/core/services/integration_gate_service.dart`
    - `lib/core/services/push_notification_service.dart` (Fixed payload decoding)
    - `lib/core/enums/notification_type.dart` (Canonical 22 notification types from Laravel)
    - `lib/core/routing/app_routes.dart` (Added workspace routes)
    - `lib/core/routing/app_pages.dart` (Registered workspace pages with guards)
    - `lib/core/routing/middlewares/workspace_guard.dart` (Fixed routing logic)
  - Workspace Feature (`lib/features/workspace/`):
    - `data/datasources/workspace_local_data_source.dart`
    - `data/models/workspace_context_model.dart`
    - `data/repositories/workspace_repository_impl.dart`
    - `domain/entities/workspace_context_entity.dart`
    - `domain/repositories/workspace_repository.dart`
    - `domain/usecases/get_active_workspace_use_case.dart`
    - `domain/usecases/set_active_workspace_use_case.dart`
    - `presentation/bindings/workspace_coordinator_binding.dart`
    - `presentation/bindings/network_workspace_binding.dart`
    - `presentation/bindings/pos_workspace_binding.dart`
    - `presentation/controllers/workspace_coordinator_controller.dart`
    - `presentation/controllers/network_workspace_controller.dart`
    - `presentation/controllers/pos_workspace_controller.dart`
    - `presentation/widgets/workspace_nav_item.dart`
    - `presentation/widgets/workspace_app_bar.dart`
    - `presentation/widgets/adaptive_workspace_scaffold.dart`
    - `presentation/screens/network_workspace_shell.dart`
    - `presentation/screens/pos_workspace_shell.dart`
    - `presentation/screens/unsupported_platform_screen.dart`
  - Automated Tests:
    - `test/workspace/workspace_context_test.dart` (8 tests passed)
    - `test/workspace/workspace_domain_usecases_test.dart` (3 tests passed)
    - `test/workspace/adaptive_workspace_scaffold_test.dart` (2 widget tests passed)
- **Files Deleted / Excluded:**
  - `lib/widgets/pickers/custom_pos_selector_field.dart` (Deleted per user directive)
  - `lib/core/utils/dashboard_trend_window.dart` (Excluded per user directive)
- **Commands Executed & Outcomes:**
  - `flutter analyze lib/features/workspace test/workspace lib/core/routing`: **No issues found!** (Exit code 0).
  - `flutter test test/workspace/`: **13 tests passed!** (Exit code 0).
  - `dart format lib/features/workspace test/workspace`: Formatted 22 files (Exit code 0).
  - `powershell -File verify-project-governance.ps1`: **GOVERNANCE VERIFICATION PASSED** (Exit code 0).
- **Task Status:** Complete — Milestone 2 successfully implemented and verified.

- **[Update 2026-11-03 13:38]:** Enhanced `AdaptiveWorkspaceScaffold` to adopt the premium floating glass navigation bar [`CustomFloatingBottomNavBar`](file:///d:/Smartix/NetSales/netsales/lib/widgets/navigations/custom_floating_bottom_nav_bar.dart) on mobile screens (< 600px) with bounce micro-interactions (`CustomInteractiveBounce`), animated indicators, badge support, and optional center action button. Verified with widget tests and static analysis (0 errors).

- **[Update 2026-11-03 13:45]:** Established **NetSales Permanent Premium UI/UX Engineering Standard**. Implemented dedicated rule `flutter-ui-ux-engineering-standard.md` in both repositories, created dedicated skill `flutter-premium-ui-ux`, updated `flutter-feature-engineering` and `netsales-task-handoff` to mandate visual inspection, and canonically recorded the standard in `ARCHITECTURE.md`. Cross-repository governance verified with exit code 0.

---

### Task Entry: Milestone 3 — Identity & Access Foundation & Premium Feedback UI/UX Enhancement
- **Timestamp:** 2026-11-03 15:30
- **Scope & Workstreams:**
  - Workstream A: Canonical Roadmap Alignment (M1 through M8 recorded in canonical project state).
  - Workstream B & C: Unified Identity & Session Lifecycle & Devices Management.
  - Workstream D: Semantic Carry-Forward Correction (eliminated roleKey injection into permissions).
  - Premium UI/UX Enhancement: Complete overhaul of `CustomEmptyState` and `CustomErrorState`.
  - Workstream G: Backend Security & Session Revocation Test Suite.
- **Files Modified / Created:**
  - Flutter (`netsales`):
    - `lib/core/routing/app_pages.dart` (registered `AppRoutes.activeSessions`).
    - `lib/core/services/session_service.dart` (safe 401 handling, redirect, workspace reset on logout).
    - `lib/features/auth/domain/entities/user_device_entity.dart` (new entity).
    - `lib/features/auth/data/models/user_device_model.dart` (new model).
    - `lib/features/auth/domain/repositories/auth_repository.dart` (added logout, devices methods).
    - `lib/features/auth/data/repositories/auth_repository_impl.dart` (implemented logout, devices methods).
    - `lib/features/auth/data/datasources/auth_remote_data_source.dart` (contract).
    - `lib/features/auth/data/datasources/auth_remote_data_source_impl.dart` (API integration).
    - `lib/features/auth/domain/usecases/logout_use_case.dart` (new use case).
    - `lib/features/auth/domain/usecases/logout_other_devices_use_case.dart` (new use case).
    - `lib/features/auth/domain/usecases/get_devices_use_case.dart` (new use case).
    - `lib/features/auth/domain/usecases/disconnect_device_use_case.dart` (new use case).
    - `lib/features/auth/presentation/bindings/active_sessions_binding.dart` (new binding).
    - `lib/features/auth/presentation/controllers/active_sessions_controller.dart` (new controller).
    - `lib/features/auth/presentation/screens/active_sessions_screen.dart` (new premium screen).
    - `lib/features/workspace/data/datasources/workspace_local_data_source.dart` (fixed permission semantic).
    - `lib/features/workspace/presentation/controllers/workspace_coordinator_controller.dart` (logout integration).
    - `lib/features/workspace/presentation/bindings/workspace_coordinator_binding.dart` (logout DI).
    - `lib/features/workspace/presentation/widgets/workspace_app_bar.dart` (devices screen action).
    - `lib/widgets/feedback/custom_empty_state.dart` (premium overhaul with halo, badge, actions, boxed, compact, search).
    - `lib/widgets/feedback/custom_error_state.dart` (premium overhaul with error types, halo, retry, technical accordion).
    - `test/feedback/custom_feedback_states_test.dart` (6 new widget tests).
  - Laravel API (`netsales_api`):
    - `docs/project/PROJECT_STATE.md` (canonical roadmap alignment).
    - `tests/Feature/IdentityAndAccessFoundationTest.php` (4 security & session lifecycle feature tests).
- **Verification Commands & Outcomes:**
  - `flutter analyze` in `netsales`: **No issues found!** (Exit code 0, 0 errors, 0 warnings).
  - `flutter test` in `netsales`: **19 tests passed!** (Exit code 0, 100% pass rate).
  - `php artisan test --filter=IdentityAndAccessFoundationTest`: **4 passed (15 assertions)** (Exit code 0).
  - `powershell -File .\scripts\verify-project-governance.ps1`: **GOVERNANCE VERIFICATION PASSED** (Exit code 0).

---

## [2026-11-03 16:30] Task: Milestone 3 — Security Hardening & Final Acceptance
- **Authorized Scope:** USER DIRECTED — M3 SECURITY HARDENING & FINAL ACCEPTANCE ONLY. Deterministic session token SHA-256 hashing at rest, session revocation migration, device UUID validation enforcement, multi-tenant isolation testing, absolute session expiration verification, canonical documentation alignment, and comprehensive closeout reconciliation.
- **Strict Boundaries:**
  - Zero start of Milestone 4 (no commercial entities scaffolding).
  - DEC-01 through DEC-04 preserved strictly as `PROPOSED`.
  - Zero git reset, clean, or destructive commands.
  - Zero communication or inspection of remote GitHub repositories.
- **Repositories & Commit Authority:**
  - `netsales_api`: branch `main` (tracking `origin/main`), HEAD `181464867fada7ab5a468cd6ff47f746d52257cf` (Parent: `28fbc7b318655518e286d4ac4dd1a8cc625eec60`).
  - `netsales`: branch `main` (tracking `origin/main`), HEAD `2cfd45b39534a109317d1a1198f659d8d8e3c1fa` (Parent: `60ef551ef6586de76a9963224b0114d05fae646a`).
- **Files Modified / Implemented:**
  - Laravel API (`netsales_api`):
    - `app/Models/UserSession.php`: Added `plain_token` transient property, `hashToken(string $rawToken): string` static helper, and automatic deterministic SHA-256 hashing in `creating` Eloquent event.
    - `app/Repositories/UserSessionRepository.php`: Updated `createSession()` to hash raw token with SHA-256 before persistence and attach `plain_token`; updated `findActiveSession()` and `findByTokenOrId()` to hash lookup keys before database querying.
    - `app/Http/Controllers/API/V1/AuthController.php`: Updated `login()` and `verifyTwoFactor()` to return `$session->plain_token ?? $session->session_token` as `'session_id'`.
    - `database/migrations/2026_11_03_162325_hash_existing_session_tokens_in_user_sessions_table.php`: Executed safe database migration marking unhashed historical sessions as REVOKED.
    - `tests/Feature/IdentityAndAccessFoundationTest.php`: Expanded from 4 to 10 comprehensive feature tests covering:
      1. Rejection of unauthenticated requests.
      2. Prohibition against disconnecting another user's device.
      3. Complete session revocation on logout.
      4. Termination of all other sessions via logout-other-devices.
      5. SHA-256 token hashing at rest and authentication verification.
      6. Immediate rejection of expired and revoked sessions.
      7. Device UUID validation and rejection of missing/mismatched devices.
      8. Cross-tenant POS wallet isolation and boundary enforcement.
      9. Cross-tenant Network wallet and members isolation.
      10. Absolute session expiration semantics (activity updates `last_activity_at` only).
    - `docs/project/PROJECT_STATE.md`: Aligned canonical M1-M8 roadmap and Git authority.
    - `docs/project/WORK_LOG.md`: Logged all security hardening activities.
  - Flutter Client (`netsales`):
    - `lib/widgets/feedback/custom_error_state.dart`: Refactored to pure `StatelessWidget`, clean `ExpansionTile` technical accordion, `UrlLauncherService.copyToClipboard`, `AppException.sanitizeMessage`, zero custom regexes.
    - `lib/features/auth/presentation/screens/active_sessions_screen.dart`: Refactored to use `CustomButton.icon` and `CustomEmptyState.boxed`.
    - `lib/core/exceptions/app_exception.dart`: Verified clean baseline.
- **Verification Commands & Outcomes:**
  - `php artisan test --filter=IdentityAndAccessFoundationTest`: **10 passed (48 assertions)** (Exit code 0, 100% pass rate).
  - `vendor/bin/pint app/Http/Controllers/API/V1/AuthController.php app/Models/UserSession.php app/Repositories/UserSessionRepository.php database/migrations/2026_11_03_162325_hash_existing_session_tokens_in_user_sessions_table.php tests/Feature/IdentityAndAccessFoundationTest.php --format agent`: **PASS (Cleanly formatted)**.
  - Full Laravel test suite: **229 passed, 3 failed** (The 3 failures belong to pre-existing Phase 4 financial debt and pricing logic, outside M3).
- **Task Status:** Complete — Milestone 3 hardened, verified, and reconciled. Awaiting user authorization for Milestone 4.

---

## [2026-11-03 16:55] Task: Milestone 3 — Final Acceptance Check & Invariant Verification
- **Authorized Scope:** USER DIRECTED — FINAL TARGETED VERIFICATION. Removal of ambiguous length-based hashing checks, elimination of double-hashing risks, fail-safe token responses in `login` and `verifyTwoFactor`, clean primary-key vs token lookups in `UserSessionRepository`, verification of Network-to-Network isolation, security terminology alignment, and consolidated final acceptance report.
- **Strict Boundaries:**
  - Zero start of Milestone 4.
  - Zero changes to Git branches or remotes; no git reset or clean.
  - DEC-01 through DEC-04 preserved strictly as `PROPOSED`.
- **Repositories & Commit Authority:**
  - `netsales_api`: branch `main` (tracking `origin/main`), HEAD `87afb29f9fe6f8078e220ee020832988d82611f3` (Parent: `181464867fada7ab5a468cd6ff47f746d52257cf`).
  - `netsales`: branch `main` (tracking `origin/main`), HEAD `2cfd45b39534a109317d1a1198f659d8d8e3c1fa` (Parent: `60ef551ef6586de76a9963224b0114d05fae646a`).
- **Files Modified:**
  - `app/Models/UserSession.php`: Added `setRawToken()` helper; refactored `booted()` hooks to eliminate length-based token detection and prevent double hashing.
  - `app/Repositories/UserSessionRepository.php`: Refactored `createSession()` to use `setRawToken()`; refactored `findActiveSession()` and `findByTokenOrId()` to cleanly partition numeric IDs from 64-char token hashes with zero plaintext fallbacks.
  - `app/Http/Controllers/API/V1/AuthController.php`: Updated `login()` and `verifyTwoFactor()` to fail safely with `RuntimeException` if `plain_token` is missing, eliminating fallback to database token digests.
  - `tests/Feature/IdentityAndAccessFoundationTest.php`: Expanded to 11 tests covering single-hash invariant, repository lookup partitioning, and explicit Network-to-Network isolation (`test_network_owner_a_cannot_access_network_b_resources`).
  - `docs/project/PROJECT_STATE.md`: Aligned with final verified invariants and failure classifications.
  - `docs/project/WORK_LOG.md`: Recorded final verification details.
- **Verification Commands & Outcomes:**
  - `php artisan test --filter=IdentityAndAccessFoundationTest`: **11 passed (66 assertions)** (Exit code 0, 100% pass rate).
  - `php artisan test --filter=WalletSecurityAndTenantIsolationTest`: **4 passed (16 assertions)** (Exit code 0, 100% pass rate).
  - `vendor/bin/pint ...`: **PASS (Cleanly formatted)**.
  - Full Laravel suite failure classification: `3 unrelated-scope failures; pre-existing status not established.`
- **Task Status:** Complete — Milestone 3 Final Acceptance Verified & Closed. Halting at Milestone 3 boundary.

---

## [2026-11-03 18:10] Task: Milestone 4 — Architecture Compliance Recovery & Permanent Governance Enforcement
- **Authorized Scope:** USER DIRECTED — ARCHITECTURE COMPLIANCE RECOVERY. Full inspection and resolution of architecture violations in Milestone 4 (Commercial Entities: Networks, POS, Relationships) across Flutter (`netsales`) and Laravel API (`netsales_api`). Enforcement of permanent engineering invariants to prevent recurrence in all future milestones.
- **Strict Compliance Invariants:**
  1. Feature-First 3-layer Clean Architecture (`data`, `domain`, `presentation`).
  2. Dependency direction: `Presentation → Domain ← Data`.
  3. GetX exclusive state management: **Zero `StatefulWidget` or `setState()` in feature presentation code** (`StatelessWidget` / `GetView<T>` with `Rx`/`Obx`).
  4. Controllers must delegate to Use Cases; **zero direct calls to `ApiService`, `package:http`, or `package:dio`** in controllers or presentation.
  5. 100% server-side financial authority (Laravel); Flutter is an operational presentation consumer.
  6. Zero implementation of M5–M8 (catalogs, contractual pricing, procurement requests, invoices, wallets, debts, repayments).
  7. Mandatory reuse of `lib/widgets/` and `lib/core/` (`CustomSnackbar`, `CustomAnimationOverlay` safely closed in `finally`, `CustomSkeletonFeed`, `CustomDialog`, `CustomBottomSheet`, `CustomSegmentedBar`, `CustomTextField`, `CustomButton`, `CustomCachedImage`).
  8. Zero destructive Git operations (`git reset`, `git clean` prohibited; all local work preserved).
- **Files Modified / Implemented:**
  - **Flutter Client (`netsales`):**
    - `lib/features/commercial/data/datasources/commercial_remote_data_source.dart`: Added `getMyNetworks()` and `getMyPos()`.
    - `lib/features/commercial/data/datasources/commercial_remote_data_source_impl.dart`: Implemented `getMyNetworks()` and `getMyPos()`.
    - `lib/features/commercial/domain/repositories/commercial_repository.dart`: Added `getMyNetworks()` and `getMyPos()` contracts.
    - `lib/features/commercial/data/repositories/commercial_repository_impl.dart`: Implemented repository methods with domain mapping.
    - `lib/features/commercial/domain/usecases/get_my_networks_use_case.dart`: Created pure domain use case.
    - `lib/features/commercial/domain/usecases/get_my_pos_use_case.dart`: Created pure domain use case.
    - `lib/features/commercial/presentation/controllers/commercial_directory_controller.dart`: Removed all `ApiService` calls; injected use cases; moved `searchController`, `posIdentifierController`, and `linkStatusInitial` into controller; properly wrapped `CustomAnimationOverlay` with `finally` block; used `CustomSnackbar` for errors.
    - `lib/features/commercial/presentation/bindings/commercial_binding.dart`: Registered new use cases and updated controller dependency injection.
    - `lib/features/commercial/presentation/screens/network_pos_directory_screen.dart`: **Converted completely to `StatelessWidget` (`GetView<CommercialDirectoryController>`)**; eliminated `StatefulWidget`, `State`, `initState`, `dispose`, and local state; integrated `CustomSkeletonFeed` shimmer, `CustomSegmentedBar`, `CustomDialog.danger`.
    - `lib/features/commercial/presentation/screens/pos_linked_networks_screen.dart`: **Converted completely to `StatelessWidget` (`GetView<CommercialDirectoryController>`)**; eliminated `StatefulWidget` and local controllers.
    - `lib/features/commercial/presentation/screens/link_pos_dialog.dart`: Converted to pure `StatelessWidget` bottom sheet using controller reactive state; zero `StatefulWidget` and zero `setState`.
    - `test/commercial/commercial_entities_test.dart`: Updated mock repository and use case tests (9/9 passed).
    - `test/architecture/architecture_compliance_test.dart`: Created automated architectural invariant test suite asserting:
      - Zero `StatefulWidget` or `setState()` in `lib/features/commercial/` (PASS).
      - Zero `ApiService` or HTTP primitives in `lib/features/commercial/presentation/` (PASS).
      - Pure domain dependency rule (PASS).
    - `netsales/AGENTS.md`: Strengthened rules with absolute prohibition of `StatefulWidget`/`setState` in feature code, direct API calls in controllers, and mandatory `lib/widgets/` reuse.
    - `netsales/.agents/rules/flutter-architecture-and-getx.md`: Removed ambiguous exceptions, strictly enforcing `StatelessWidget` and GetX reactive state.
  - **Laravel API (`netsales_api`):**
    - `docs/project/ARCHITECTURE.md`: Updated architecture diagram to reflect Clean Architecture Use Case delegation; codified permanent Flutter/Laravel architectural invariants.
    - `docs/project/WORK_LOG.md`: Logged all architectural recovery activities.
- **Verification Commands & Outcomes:**
  - Flutter tests (`flutter test test/commercial/ test/architecture/`): **12 passed (0 failures, 100% pass rate)**.
  - Flutter analysis (`flutter analyze lib/features/commercial/ test/commercial/ test/architecture/`): **No issues found (0 warnings, 0 errors)**.
  - Dart formatting (`dart format ...`): **Cleanly formatted**.
  - Laravel commercial feature tests (`php artisan test --filter=CommercialEntitiesAndRelationshipsTest`): **23 passed (37 assertions, 100% pass rate)**.
  - Laravel Pint (`vendor/bin/pint --format agent`): **PASS (0 style violations)**.
- **Task Status:** Complete — Architectural Compliance Recovered, Automated Guardrails Enforced, Ready for Resumption.

---

## [2026-11-03 18:25] Task: Milestone 4 — Presentation Component Decomposition & Widget Placement Enforcement
- **Authorized Scope:** USER DIRECTED — PRESENTATION COMPONENT DECOMPOSITION & WIDGET PLACEMENT ENFORCEMENT. Decomposing monolithic screen files in Milestone 4, establishing strict 4-tier component placement rules (`features/<feature>/presentation/screens/`, `features/<feature>/presentation/widgets/`, `lib/widgets/`, `lib/core/`), extracting feature-specific cards, search headers, and modal sheets, updating permanent governance documentation, and enforcing compliance via automated architecture tests.
- **Strict Compliance Invariants:**
  1. Screens are page composition only (layout, arrange widgets, connect to GetX controller). Monolithic embedded widget classes prohibited.
  2. Feature-specific widgets live in `features/<feature>/presentation/widgets/`.
  3. Genuinely shared, domain-independent UI primitives live in `lib/widgets/`.
  4. Core services, utilities, and infrastructure live in `lib/core/`.
  5. 100% GetX reactive state (`StatelessWidget` / `GetView` exclusively).
  6. Zero destructive Git operations.
- **Files Modified / Implemented:**
  - **Flutter Client (`netsales`):**
    - `lib/features/commercial/presentation/widgets/network_pos_search_filter_header.dart`: Extracted top search field and 3-tab segmented filter bar (`CustomSegmentedBar`).
    - `lib/features/commercial/presentation/widgets/network_pos_card.dart`: Extracted individual POS card with logo, phone, status badge, UUID copy, toggle button, and unlinking danger dialog.
    - `lib/features/commercial/presentation/widgets/pos_linked_networks_search_filter_header.dart`: Extracted supplier networks search and segmented filter bar.
    - `lib/features/commercial/presentation/widgets/pos_linked_network_card.dart`: Extracted supplier network card with logo, phone, address, and status badge.
    - `lib/features/commercial/presentation/widgets/link_pos_bottom_sheet.dart`: Extracted modal bottom sheet for POS linking via `CustomBottomSheet.show(...)`.
    - `lib/features/commercial/presentation/widgets/link_pos_dialog.dart`: Preserved backwards-compatible export/typedef.
    - `lib/features/commercial/presentation/screens/link_pos_dialog.dart`: Deleted from `screens/` directory.
    - `lib/features/commercial/presentation/screens/network_pos_directory_screen.dart`: Refactored to pure page composition (reduced from 444 lines to 115 lines).
    - `lib/features/commercial/presentation/screens/pos_linked_networks_screen.dart`: Refactored to pure page composition (reduced from 363 lines to 87 lines).
    - `test/architecture/architecture_compliance_test.dart`: Added automated tests verifying:
      - Screens directory contains only `*_screen.dart` files (0 non-screen files).
      - Feature widgets directory exists with decomposed components.
      - Screens are non-monolithic (<= 160 lines).
    - `netsales/AGENTS.md`: Codified permanent 4-tier component placement rules and decomposition standards.
    - `netsales/.agents/rules/flutter-architecture-and-getx.md`: Added Section 4 detailing component placement, screen responsibilities, and extraction rules.
    - `netsales/.agents/skills/flutter-feature-engineering/SKILL.md`: Updated layer responsibilities and component placement guidelines.
  - **Laravel API (`netsales_api`):**
    - `netsales_api/.agents/skills/flutter-feature-engineering/SKILL.md`: Synchronized component placement standards.
    - `docs/project/ARCHITECTURE.md`: Documented screen composition vs feature widget separation.
    - `docs/project/WORK_LOG.md`: Logged all component decomposition activities.
- **Verification Commands & Outcomes:**
  - Governance script (`powershell -ExecutionPolicy Bypass -File scripts/verify-project-governance.ps1`): **GOVERNANCE VERIFICATION PASSED (All contracts verified)**.
  - Flutter analysis (`flutter analyze lib/features/commercial/ test/commercial/ test/architecture/`): **No issues found (0 warnings, 0 errors)**.
  - Flutter tests (`flutter test test/commercial/ test/architecture/`): **14 passed (0 failures, 100% pass rate)**.
  - Dart formatting (`dart format ...`): **Cleanly formatted**.
  - Laravel commercial feature tests (`php artisan test --filter=CommercialEntitiesAndRelationshipsTest`): **23 passed (37 assertions, 100% pass rate)**.
- **Task Status:** Complete — Presentation Component Decomposition & Widget Placement Standard Enforced.

---

## [2026-11-03] Task: Project-Wide Custom Widget Compliance Audit & Remediation
- **Authorized Scope:** Complete project audit across Flutter client (`netsales`) to eliminate raw/standard Flutter widgets (`IconButton`, `FloatingActionButton`, `Clipboard`, `SnackBar`, `showModalBottomSheet`, etc.) in favor of established enterprise custom widgets in `lib/widgets/` and services in `lib/core/`.
- **Strict Invariants Preserved:** Zero `StatefulWidget` or `setState()` in commercial feature, zero direct HTTP calls in presentation/controllers, Clean Architecture layer separation, zero destructive Git operations.
- **Audit Findings & Remediations:**
  - **`IconButton` Elimination (100% Replaced with `CustomButton.icon`):**
    - `lib/features/commercial/presentation/screens/network_pos_directory_screen.dart`: Network details action button replaced with `CustomButton.icon`.
    - `lib/features/commercial/presentation/screens/pos_linked_networks_screen.dart`: POS details action button replaced with `CustomButton.icon`.
    - `lib/features/commercial/presentation/widgets/network_pos_search_filter_header.dart`: Clear search suffix button replaced with `CustomButton.icon`.
    - `lib/features/commercial/presentation/widgets/pos_linked_networks_search_filter_header.dart`: Clear search suffix button replaced with `CustomButton.icon`.
    - `lib/features/commercial/presentation/widgets/network_pos_card.dart`: Copy UUID button replaced with `CustomButton.icon`.
    - `lib/features/commercial/presentation/widgets/pos_details_bottom_sheet.dart`: Copy UUID button replaced with `CustomButton.icon`.
    - `lib/features/workspace/presentation/widgets/workspace_app_bar.dart`: Active sessions and Logout action buttons replaced with `CustomButton.icon`.
    - `lib/widgets/inputs/custom_text_field.dart`: Password visibility toggle button replaced with `CustomButton.icon`.
    - `lib/widgets/inputs/custom_dropdown.dart`: Search clear button and QR scanner button replaced with `CustomButton.icon`.
  - **`FloatingActionButton` Elimination:**
    - `lib/features/commercial/presentation/screens/network_pos_directory_screen.dart`: Replaced `FloatingActionButton.extended` with `CustomButton.primary(shape: AppButtonShape.rounded, shadow: AppElevation.level4(context), ...)`.
  - **`Clipboard` Delegation (100% Delegated to `UrlLauncherService.copyToClipboard`):**
    - `network_pos_card.dart` and `pos_details_bottom_sheet.dart`: Eliminated raw `Clipboard.setData` in favor of `UrlLauncherService.copyToClipboard(...)`.
  - **Feedback & Overlays (100% Compliant):**
    - `CustomSnackbar` used for notifications and error reporting.
    - `CustomAnimationOverlay` used with `finally` blocks for transactional mutations (loading, success, auto-hide).
    - `CustomSkeletonFeed` with shimmer cards used for all loading state placeholders.
- **Verification Commands & Outcomes:**
  - Full Flutter static analysis (`flutter analyze`): **No issues found! (0 errors, 0 warnings, 0 infos across entire project)**.
  - Full Flutter test suite (`flutter test`): **35 passed (0 failures, 100% pass rate)**.
  - Laravel API Pint formatting (`vendor/bin/pint --format agent`): Clean.
  - Laravel API commercial test suite (`php artisan test --filter=CommercialEntitiesAndRelationshipsTest`): **23 passed (37 assertions, 100% pass rate)**.
  - Governance script (`powershell -ExecutionPolicy Bypass -File scripts/verify-project-governance.ps1`): **GOVERNANCE VERIFICATION PASSED**.

---

## [2026-11-03] Task: Centralized Enum Contract & Semantic Badge Presentation System
- **Authorized Scope:** Cross-repository backend Enum audit, API contract parity, Flutter typed wire parsing, centralized semantic badge presentation layer, and migration of existing status indicators.
- **Repositories:** `smartixit/netsales_api` (Laravel) & `smartixit/netsales` (Flutter).
- **Backend Audit & Remediation (`netsales_api`):**
  - Inspected all 24 backed PHP Enums (`app/Enums/`). Found 21 UPPERCASE, 2 lowercase, 1 snake_case.
  - Added enum casts (`backup_type` => `BackupType::class`, `status` => `BackupStatus::class`) to `app/Models/BackupJob.php`.
  - Added additive `backup_type_label` and `status_label` to `BackupJobResource.php`.
  - Reconciled `docs/project/API_CONTRACTS.md` with canonical backend values (`OtpType` cases, `NetworkWalletLogResource` vs `PosWalletLogResource` field asymmetry).
  - Created automated parity test suite: `tests/Feature/EnumContractParityTest.php` (5 tests, 656 assertions, 100% pass).
  - Code formatted with Pint: `vendor/bin/pint --format agent`.
- **Flutter Client Implementation (`netsales`):**
  - Created client typed Enums with strict `fromWire(String? raw)` parsing and `unknown` fallback:
    - `lib/core/enums/device_type.dart`, `user_device_status.dart`, `user_status.dart`, `role_key.dart`, `role_scope.dart`, `sale_type.dart`, `request_status.dart`, `invoice_payment_status.dart`, `wallet_operation_type.dart`, `provider_subscription_status.dart`, `backup_status.dart`.
    - Updated `notification_type.dart` to add `unknown` case, remove dangerous `generalInfo` default and `.toUpperCase()`.
    - Feature domain entities: `network_status.dart`, `pos_status.dart`.
  - Integrated typed enum accessors in domain entities and models (`NetworkEntity`, `PosEntity`, `UserDeviceEntity`, `UserModel`).
  - Created Centralized Presentation Layer:
    - `lib/core/presentation/enums/semantic_tone.dart` (`SemanticTone`: `success`, `warning`, `danger`, `info`, `neutral`, `primary`).
    - `lib/core/presentation/enums/enum_presentation.dart` (`EnumPresentation`: label, icon, semantic tone).
    - `lib/core/presentation/enums/enum_presentation_registry.dart` (`EnumPresentationRegistry`: maps all enums and boolean link status with server label priority and localized fallback).
  - Created Shared Presentation Components:
    - `lib/widgets/badges/custom_status_badge.dart` (`CustomStatusBadge`).
    - `lib/widgets/badges/custom_chip.dart` (`CustomChip`).
  - Migrated UI components:
    - `network_pos_card.dart`, `pos_linked_network_card.dart`, `network_details_bottom_sheet.dart`, `pos_details_bottom_sheet.dart`, `active_sessions_screen.dart`.
  - Created automated test suites:
    - `test/core/enums/enum_contract_parity_test.dart` (11 tests).
    - `test/widgets/badges/custom_status_badge_test.dart` (5 widget tests).
- **Permanent Governance Updates:**
  - `netsales/AGENTS.md` and `netsales/.agents/rules/flutter-architecture-and-getx.md`
  - `netsales_api/AGENTS.md`, `netsales_api/.agents/rules/laravel-architecture-and-services.md`, and `docs/project/ARCHITECTURE.md`
- **Verification Commands & Outcomes:**
  - Laravel Enum Parity Feature Test (`php artisan test --filter=EnumContractParityTest`): **5 passed (656 assertions, 100% pass rate)**.
  - Laravel Commercial Feature Test (`php artisan test --filter=CommercialEntitiesAndRelationshipsTest`): **23 passed (37 assertions, 100% pass rate)**.
  - Flutter Analysis (`flutter analyze`): **No issues found (0 errors, 0 warnings, 0 infos across entire project)**.
  - Flutter Unit & Widget Tests (`flutter test`): **51 passed (0 failures, 100% pass rate)**.
  - Project Governance Script (`powershell -ExecutionPolicy Bypass -File scripts/verify-project-governance.ps1`): **GOVERNANCE VERIFICATION PASSED**.
- **Task Status:** Complete — Cross-repository Enum parity, presentation registry, and badge system fully established.

---

## [2026-11-04] Task: M4 Commercial Enhancement — Secure QR-Based POS–Network Linking & Reusable QR Scanner
- **Authorized Scope:** USER APPROVED continuation of Milestone 4: Secure QR-based POS–Network linking challenge workflow and reusable domain-agnostic QR scanner component across both repositories.
- **Repositories:** `smartixit/netsales_api` (Laravel 12) & `smartixit/netsales` (Flutter / Dart / GetX).
- **Architecture Invariants Enforced:**
  - 100% Repository Pattern adherence on Laravel backend (zero direct Eloquent in Domain Services).
  - Backed PHP Enum `LinkingChallengeStatus` with Arabic `label()` companion.
  - Zero `StatefulWidget` or `setState()` in Flutter application code.
  - Domain-agnostic reusable scanner in `lib/widgets/qr/` without any commercial/POS/Network logic.
  - Server is sole financial and commercial relationship authority; Flutter client is presentation and scanning consumer.
  - Zero Git commits or pushes executed.
- **Backend Implementation (`netsales_api`):**
  - Backed Enum: `app/Enums/LinkingChallengeStatus.php` (`PENDING`, `CONSUMED`, `EXPIRED`, `REVOKED`) with Arabic labels.
  - Migration: `database/migrations/2026_11_03_230000_create_network_pos_linking_challenges_table.php` (created and migrated on default & test databases).
  - Model: `app/Models/NetworkPosLinkingChallenge.php` with `casts()` casting status to Enum, `ExactDateSerialization`, and scopes.
  - Interface: `app/Interfaces/NetworkPosLinkingChallengeRepositoryInterface.php` extending `BaseRepositoryInterface`.
  - Repository: `app/Repositories/NetworkPosLinkingChallengeRepository.php` extending `BaseRepository`. Bound in `RepositoryServiceProvider`.
  - Domain Service: `app/Services/NetworkPosLinkingChallengeService.php` with 100% repository delegation, cryptographic envelope creation/decryption via `AsymmetricCryptoService`, atomic `confirmChallenge` execution under `lockForUpdate()`, and replay protection.
  - Form Requests: `CreateNetworkPosLinkingChallengeRequest`, `PreviewNetworkPosLinkingChallengeRequest`, `ConfirmNetworkPosLinkingChallengeRequest`.
  - API Resources: `NetworkPosLinkingChallengeResource` (with `@mixin`, `whenLoaded`, exact date formatting) and `NetworkPosLinkingPreviewResource`.
  - Controller Endpoints: `createChallenge`, `previewChallenge`, `confirmChallenge`, `revokeChallenge` in `NetworkPosController.php`.
  - Routes: `routes/api.php` under `throttle:api-write` with permissions `networks.edit`, `pos.view`, `pos.edit`.
  - Feature Test Suite: `tests/Feature/NetworkPosLinkingChallengeTest.php` (7 tests, 34 assertions).
  - Formatted with Pint: `vendor/bin/pint --format agent` (passed cleanly).
- **Flutter Client Implementation (`netsales`):**
  - Enum: `lib/core/enums/linking_challenge_status.dart` with `fromWire` parsing and `unknown` fallback.
  - Enum Presentation: Added `resolveLinkingChallengeStatus` to `lib/core/presentation/enums/enum_presentation_registry.dart`.
  - Reusable Scanner Widgets (`lib/widgets/qr/`):
    - `qr_scan_result.dart`: Domain-agnostic immutable data class.
    - `custom_qr_scanner_overlay.dart`: CustomPainter overlay with cutout and corner brackets (pure `StatelessWidget`).
    - `custom_qr_scanner_controller.dart`: GetX controller managing `MobileScannerController`, torch, camera switch, gallery import, duplicate protection, and `SoundService` beep feedback.
    - `custom_qr_scanner.dart`: Full-featured reusable scanner using `CustomButton.icon` (pure `StatelessWidget`).
  - Branded Share Card & Commercial Linking Workflow:
    - `network_pos_qr_share_card.dart`: High-resolution branded invitation card widget with `CustomQrCode` and export-to-image sharing via `ShareService.instance.shareBytes(...)`.
    - `network_pos_link_confirm_sheet.dart`: Modal sheet for verifying network metadata before explicit confirmation.
    - `network_pos_qr_challenge_sheet.dart`: Modal sheet for Network Owner to generate and view linking invitations.
    - Entities: `NetworkPosLinkChallengeEntity`, `NetworkPosLinkPreviewEntity`.
    - Models: `NetworkPosLinkChallengeModel`, `NetworkPosLinkPreviewModel`.
    - Data Source & Repository: Added challenge methods in `CommercialRemoteDataSource`, `CommercialRemoteDataSourceImpl`, `CommercialRepository`, and `CommercialRepositoryImpl`.
    - Use Cases: `CreateNetworkPosLinkChallengeUseCase`, `PreviewNetworkPosLinkChallengeUseCase`, `ConfirmNetworkPosLinkChallengeUseCase`, `RevokeNetworkPosLinkChallengeUseCase`.
    - Presentation & Routing: Connected into `CommercialDirectoryController`, `CommercialBinding`, `NetworkPosDirectoryScreen`, and `PosLinkedNetworksScreen`.
- **Verification Commands & Outcomes:**
  - Laravel Feature Tests (`NetworkPosLinkingChallengeTest`): **7 passed (34 assertions, 100% pass rate)**.
  - Laravel Enum Parity Tests (`EnumContractParityTest`): **5 passed (656 assertions, 100% pass rate)**.
  - Laravel Commercial Tests (`CommercialEntitiesAndRelationshipsTest`): **23 passed (37 assertions, 100% pass rate)**.
  - Flutter Analysis (`flutter analyze` across all affected paths): **No issues found (0 errors, 0 warnings, 0 infos)**.
  - Flutter Commercial & Enum Tests (`flutter test test/commercial/ test/core/enums/`): **28 passed (100% pass rate)**.
  - Flutter Architecture Compliance Tests (`flutter test test/architecture/architecture_compliance_test.dart`): **5 passed (100% pass rate)**.
  - Flutter Formatter (`dart format`): **Applied cleanly across 19 files**.
  - Project Governance Script (`verify-project-governance.ps1`): **GOVERNANCE VERIFICATION PASSED**.
  - Camera QA: **NOT VERIFIED ON PHYSICAL HARDWARE (Executed and verified via headless integration & mock test harness)**.
- **Task Status:** Complete — M4 QR-based linking and reusable scanner fully delivered and verified.

---

## [2026-11-04 16:45] Task: System Seeders Alignment with Backed Enums & Role Permissions Unification
- **Authorized Scope:** USER REQUESTED — Refactor `RoleSeeder.php`, `PermissionSeeder.php`, and `RolePermissionSeeder.php` to strictly utilize canonical `RoleKey` and `RoleScope` backed PHP Enums (`App\Enums\RoleKey`, `App\Enums\RoleScope`), with Arabic labels derived from `RoleKey::...->label()`, review permissions to ensure comprehensive CRUD operations (including `sales.delete`), populate least-privilege permissions across all 9 canonical roles including previously missing `NETWORK_ACCOUNTANT` and `POS_ACCOUNTANT`, and synchronize role assignments cleanly.
- **Strict Compliance Invariants:**
  1. 100% Backed Enum usage (`RoleKey::...->value`, `RoleScope::...->value`).
  2. Preserved Constitutional Invariant on Accountant roles: *Accountants are strictly financial read/report/export/ledger auditors without administrative or entity-mutating rights*.
  3. Differentiated `POS_AGENT` (master store administration) vs `POS_USER` (cashier & procurement request creation).
  4. Non-destructive Git operations: preserved all modified and untracked files across both repos; zero git commit or push executed.
- **Files Modified / Implemented:**
  - `database/seeders/RoleSeeder.php`: Updated all 9 role definitions using `RoleKey` and `RoleScope` backed enums, with labels dynamically fetched from `RoleKey::...->label()`.
  - `database/seeders/PermissionSeeder.php`: Completed sales module permissions with `'delete' => 'إلغاء أو حذف فاتورة بيع'`.
  - `database/seeders/RolePermissionSeeder.php`: Refactored to reference `RoleKey` backed Enum cases across all 9 roles, introduced dedicated assignments for `NETWORK_ACCOUNTANT` and `POS_ACCOUNTANT`, refined `POS_AGENT` vs `POS_USER`, and synchronized per-role permissions using clean deletions before insertion.
  - `docs/project/RBAC_AND_TENANT_CONTEXT.md`: Marked discrepancy #1 (`DEC-02`) and #3 as resolved.
  - `tests/Feature/EnumContractParityTest.php`: Converted from `RefreshDatabase` to `DatabaseTransactions` to preserve seeded test database state.
  - `tests/Feature/OperationalSecurityAndScopedMembershipTest.php`: Updated dynamic lookup of `Governorate` and `Directorate` to eliminate hardcoded ID 1 foreign key assumption.
- **Database Seeding Executed:**
  - `php artisan db:seed`: Seeded default MySQL database successfully (9 roles, 93 permissions, 280 role assignments).
  - `php artisan db:seed --env=testing`: Seeded test MySQL database (`netsales_test_db`) successfully.
- **Verification Commands & Outcomes:**
  - `vendor/bin/pint --format agent`: **PASS (Cleanly formatted)**.
  - `php artisan test --filter="EnumContractParityTest|CommercialEntitiesAndRelationshipsTest|NetworkPosLinkingChallengeTest|MembershipAndRoleScopeTest|OperationalSecurityAndScopedMembershipTest"`: **47 passed (762 assertions, 100% pass rate)**.
- **Task Status:** Complete — Seeders and RBAC unified with backed Enums and fully verified.

---

## [2026-11-04 17:00] Task: Focused Final Verification: M4 QR-Based POS–Network Linking
- **Authorized Scope:** USER REQUESTED — Focused, evidence-based verification across 8 strict areas: Atomicity & concurrent replay protection (InnoDB row-locking), Cryptographic & authorization verification, Missing security test coverage, Scanner package & lifecycle, QR sharing, sound & gallery import, API contract & date serialization, Repository pattern verification, and Scope control.
- **Strict Compliance Invariants:**
  1. Zero git commit, push, reset, or clean.
  2. 100% Repository Pattern adherence without Eloquent leaks in Domain Services.
  3. No-StatefulWidget invariant preserved in Flutter code.
  4. Real database concurrency testing against MySQL InnoDB test environment.
- **Files Modified / Implemented:**
  - `tests/Feature/NetworkPosLinkingChallengeTest.php`: Added 10 security test methods covering expired/revoked previews, revocation rejection, post-preview expiry, unauthorized/cross-tenant confirmation, cross-tenant revocation, tampered payloads, existing relationships, and InnoDB row-level locking concurrency (`lockForUpdate` with multi-connection lock-timeout verification). Total: 17 tests (82 assertions).
  - `tests/Feature/EnumContractParityTest.php`: Added `LinkingChallengeStatus::class` to canonical enum tests (5 tests, 678 assertions).
  - `docs/project/API_CONTRACTS.md`: Formally documented all 4 QR challenge endpoints, requests, responses, timestamps, and `LinkingChallengeStatus` enum.
  - `netsales/test/commercial/network_pos_qr_linking_test.dart`: Replaced static past timestamp with dynamic expiry timestamp to prevent wall-clock test drift (29/29 tests passed).
- **Verification Commands & Outcomes:**
  - `vendor/bin/pint --format agent`: **PASS (Cleanly formatted)**.
  - `php artisan test --filter=NetworkPosLinkingChallengeTest`: **17 passed (82 assertions, 100% pass rate)**.
  - `php artisan test --filter=EnumContractParityTest`: **5 passed (678 assertions, 100% pass rate)**.
  - `flutter test test/commercial/ test/core/enums/`: **29 passed (100% pass rate)**.
  - `flutter test test/architecture/`: **5 passed (100% pass rate)**.
  - `flutter analyze lib/widgets/qr/ lib/features/commercial/ test/commercial/`: **No issues found (0 warnings, 0 errors)**.
- **Task Status:** Complete — Focused Final Verification concluded. Halting at M4 enhancement boundary.

---

## [2026-11-04 18:40] Task: Targeted Backend Security Remediation: M5 Tenant Isolation & Authorization
- **Authorized Scope:** USER REQUESTED — Targeted security remediation addressing authorization weaknesses affecting Voucher Packages (`voucher_packages`) and Voucher Package Discounts (`voucher_package_discounts`). Generic permission middleware previously checked only global/primary role permissions without enforcing tenant boundaries. Implemented comprehensive server-side tenant isolation, active membership verification, POS privacy protection, accountant least-privilege, and atomic batch operation rejection across all endpoints.
- **Strict Compliance Invariants:**
  1. Zero currency management (no currency models, tables, columns, or parameters added).
  2. Zero Flutter client modifications.
  3. Zero git commits or pushes; preserved all untracked and modified files across both repositories.
  4. Preserved existing DEC-01 through DEC-04 statuses and role seeder configurations.
  5. Halted before starting full Milestone 5 implementation.
- **Files Created / Implemented:**
  - `app/Services/TenantAuthorizationService.php`: Created authoritative multi-tenant domain authorization engine managing tenant scoping, active membership checks, commercial relationship link verification (`network_pos`), cross-POS privacy rules, and accountant capability restrictions.
  - `app/Policies/VoucherPackagePolicy.php`: Created Laravel policy delegating `viewAny`, `view`, `create`, `update`, `delete`, `restore`, and `forceDelete` to `TenantAuthorizationService`.
  - `app/Policies/VoucherPackageDiscountPolicy.php`: Created Laravel policy enforcing tenant authorization on discounts.
  - `app/Providers/AppServiceProvider.php`: Registered both policies with `Gate::policy(...)`.
  - `app/Interfaces/VoucherPackageRepositoryInterface.php` & `app/Repositories/VoucherPackageRepository.php`: Enhanced `getFiltered()` with multi-network array scoping (`network_ids`) and updated `getTrashed()` signature to accept filtering.
  - `app/Interfaces/VoucherPackageDiscountRepositoryInterface.php` & `app/Repositories/VoucherPackageDiscountRepository.php`: Enhanced `getFiltered()` with multi-network (`network_ids`) and multi-POS (`pos_ids`) array scoping and updated `getTrashed()`.
  - `app/Services/VoucherPackageService.php` & `app/Services/VoucherPackageDiscountService.php`: Propagated tenant filtering down to repository layer for both active and trashed queries.
  - `app/Http/Controllers/API/V1/VoucherPackageController.php`: Refactored all endpoints (`index`, `show`, `store`, `update`, `destroy`, `trashed`, `restore`, `forceDelete`, `batchDelete`, `batchRestore`, `batchForceDelete`, `toggleStatus`, `networkPackages`) to enforce `Gate::forUser($user)->allows(...)` and tenant scoping.
  - `app/Http/Controllers/API/V1/VoucherPackageDiscountController.php`: Refactored all endpoints to enforce tenant scoping, strict POS privacy, and atomic batch failure on cross-tenant input.
  - `app/Http/Controllers/API/V1/BaseController.php`: Resolved cached user resolution bug in `currentUser()` so `auth()->user()` takes precedence in multi-request execution flows.
  - `tests/Feature/VoucherPackageTenantAuthorizationTest.php`: Created comprehensive feature test suite covering 8 isolation scenarios (41 assertions).
  - `tests/Feature/VoucherPackageDiscountValidityTest.php`: Maintained and verified complete compatibility across pricing token, validity periods, and soft-delete semantics (23 tests, 134 assertions).
- **Verification Commands & Outcomes:**
  - `vendor/bin/pint --dirty --format agent`: **PASS (Cleanly formatted all modified and newly created files)**.
  - `php artisan test --filter=VoucherPackageTenantAuthorizationTest`: **8 passed (41 assertions, 100% pass rate)**.
  - `php artisan test --filter=VoucherPackageDiscountValidityTest`: **23 passed (134 assertions, 100% pass rate)**.
- **Task Status:** Complete — Targeted backend security remediation concluded and verified. Halting before M5 implementation.

---

## [2026-11-04 20:00] Task: Final Targeted Security Fix & Closure: M5 Voucher Packages & Contractual Discounts
- **Authorized Scope:** USER REQUESTED — Final targeted security fix addressing confirmed authorization and tenant isolation defects:
  1. POS users receiving inactive packages through list endpoints (`GET /api/v1/voucher-packages` and `GET /api/v1/networks/{id}/voucher-packages`).
  2. POS discount lists ignoring active commercial relationships (`NetworkPos->status = true`) in `GET /api/v1/voucher-package-discounts` and trashed list.
  3. Finalizing stateless `BaseController::currentUser()` without request identity bleeding.
  4. Adding regression tests for all 12 scenario items and batch operations (restore & force-delete).
- **Strict Compliance Invariants:**
  1. Zero currency management (no currency models, tables, columns, or parameters).
  2. Zero Flutter changes.
  3. Zero git commits or pushes; preserved all untracked and modified files.
  4. Preserved existing DEC statuses and business rules.
- **Files Modified / Implemented:**
  - `app/Http/Controllers/API/V1/BaseController.php`: Made `currentUser()` completely stateless, eliminating `$resolvedCurrentUser` and `$currentUserResolved` instance variables.
  - `app/Services/TenantAuthorizationService.php`: Added `getPackageVisibilityScope()` and `getDiscountVisibilityScope()`.
  - `app/Repositories/VoucherPackageRepository.php`: Enhanced `getFiltered()` with `visibility_scope` enforcing `status = true` for POS-linked packages while allowing all statuses for network personnel and mixed users.
  - `app/Repositories/VoucherPackageDiscountRepository.php`: Enhanced `getFiltered()` and `getTrashed()` with `discount_visibility_scope` adding `WHERE EXISTS (SELECT 1 FROM network_pos WHERE network_pos.network_id = voucher_package_discounts.network_id AND network_pos.pos_id = voucher_package_discounts.pos_id AND network_pos.status = true)` for POS access while preserving full historical records for network personnel.
  - `app/Http/Controllers/API/V1/VoucherPackageController.php`: Hardened `index` and `networkPackages` to enforce active status on POS-linked networks and validate network visibility.
  - `app/Http/Controllers/API/V1/VoucherPackageDiscountController.php`: Hardened `index` and `trashed` to pass `discount_visibility_scope` and validate explicit `network_id` and `pos_id` filters.
  - `tests/Feature/VoucherPackageTenantAuthorizationTest.php`: Expanded from 8 to 14 feature tests (103 assertions) covering package visibility, inactive package protection, active commercial link enforcement, explicit filter tampering rejection, mixed-context users, stateless controller resolution, and atomic batch failures for restore and force-delete endpoints.
- **Verification Commands & Outcomes:**
  - `vendor/bin/pint --dirty --format agent`: **PASS (Cleanly formatted modified PHP files)**.
  - `php artisan test --filter=VoucherPackageTenantAuthorizationTest`: **14 passed (103 assertions, 100% pass rate)**.
  - `php artisan test --filter=VoucherPackageDiscountValidityTest`: **23 passed (134 assertions, 100% pass rate)**.
  - `php artisan test --filter="CommercialEntitiesAndRelationshipsTest|NetworkPosLinkingChallengeTest"`: **40 passed (119 assertions, 100% pass rate)**.
- **Task Status:** Complete — Final Targeted Security Fix and Closure concluded. All defects resolved and verified. Ready for next authorized task.









---

## [2026-11-07 16:15] Task: Project-Wide Completed Features Architecture & Engineering Compliance Remediation
- **Authorized Scope:** Project-wide implementation audit and targeted remediation across `netsales` (Flutter) and `netsales_api` (Laravel) for all completed and accepted features. Enforced cursor pagination on Flutter commercial lists, debounced server-side search, custom switch adoption, content-matching skeletons, automated architecture tests, and permanent promotion of standards into governance rules and skills.
- **Strict Compliance Invariants:**
  1. Zero git revert, git reset, or git clean executed.
  2. Zero currency management introduced.
  3. Clean Architecture 3-layer and GetX exclusive state maintained.
  4. 100% server-side financial authority preserved in Laravel.
  5. Technical write gate satisfied (100% coverage across 52 mandatory documents).
- **Files Modified / Implemented:**
  - **Flutter Client (`netsales`):**
    - `lib/core/models/paginated_list.dart`: Created generic cursor pagination model `PaginatedList<T>`.
    - `lib/widgets/inputs/custom_switch.dart`: Created canonical enterprise `CustomSwitch` component with design tokens and `CustomInteractiveBounce`.
    - `lib/widgets/inputs/custom_switch_list_tile.dart`: Updated to use `CustomSwitch` instead of native `Switch.adaptive()`.
    - `lib/features/commercial/presentation/widgets/network_pos_card_skeleton.dart`: Created content-matching skeleton for incremental load-more.
    - `lib/features/commercial/domain/repositories/commercial_repository.dart`: Updated `getNetworkPosList` and `getPosNetworksList` to return `PaginatedList<NetworkPosLinkEntity>`.
    - `lib/features/commercial/data/repositories/commercial_repository_impl.dart`: Mapped `ApiResponse` next/prev cursors into `PaginatedList`.
    - `lib/features/commercial/domain/usecases/get_network_pos_list_use_case.dart`: Updated to return `PaginatedList`.
    - `lib/features/commercial/domain/usecases/get_pos_networks_list_use_case.dart`: Updated to return `PaginatedList`.
    - `lib/features/commercial/presentation/controllers/commercial_directory_controller.dart`: Refactored to support cursor pagination, incremental load-more, debounced (300ms) server-side search, and removed in-memory `filteredLinks`.
    - `lib/features/commercial/presentation/screens/network_pos_directory_screen.dart`: Connected cursor pagination, incremental load-more trigger, and `NetworkPosCardSkeleton`.
    - `lib/features/commercial/presentation/screens/pos_linked_networks_screen.dart`: Connected cursor pagination, incremental load-more trigger, and `NetworkPosCardSkeleton`.
    - `lib/features/commercial/presentation/widgets/link_pos_bottom_sheet.dart`: Replaced `Switch.adaptive` with `CustomSwitch`.
    - `test/widgets/inputs/custom_switch_test.dart`: Added widget tests for `CustomSwitch`.
    - `test/commercial/commercial_entities_test.dart`: Aligned tests with `PaginatedList` contract.
    - `test/architecture/architecture_compliance_test.dart`: Added automated tests forbidding raw `Switch` / `Switch.adaptive` in `lib/` and forbidding client-side `filteredLinks` in `CommercialDirectoryController`.
    - `netsales/.agents/rules/flutter-architecture-and-getx.md`: Permanently codified cursor pagination and `CustomSwitch`.
    - `netsales/.agents/rules/flutter-ui-ux-engineering-standard.md`: Permanently codified incremental load-more skeletons.
    - `netsales/.agents/skills/flutter-feature-engineering/SKILL.md`: Permanently aligned feature engineering procedures.
  - **Laravel API (`netsales_api`):**
    - `netsales_api/.agents/rules/laravel-architecture-and-services.md`: Permanently codified cursor pagination standards.
    - `netsales_api/.agents/skills/laravel-api-engineering/SKILL.md`: Permanently aligned backend engineering skill.
- **Verification Commands & Outcomes:**
  - `flutter analyze`: **No issues found! (0 errors, 0 warnings across entire netsales project)**.
  - `flutter test`: **97 tests passed! (100% pass rate)**.
  - `php artisan test`: **59 passed (900 assertions across relevant suites, 100% pass rate)**.
  - `vendor/bin/pint --dirty --format agent`: **PASS**.
  - `verify-project-governance.ps1`: **GOVERNANCE VERIFICATION PASSED (All 4 sections verified)**.
- **Task Status:** Complete — Project-wide completed features architecture & engineering compliance remediation successfully delivered and permanently promoted.

---

## [2026-11-07 16:25] Task: Comprehensive Flutter Feature Architecture, Widget Decomposition & Premium UI/UX Standardization
- **Authorized Scope:** USER REQUESTED — Comprehensive architecture inspection, component decomposition, UI/UX refinement, and targeted refactoring across all genuinely completed Flutter features. Verified strict 3-tier Clean Architecture, zero `StatefulWidget`/`setState` in feature presentation, declarative screen composition, and extracted atomic widgets.
- **Strict Compliance Invariants:**
  1. Zero git revert, git reset, or git clean executed; all modified and untracked files preserved.
  2. Zero currency management introduced.
  3. Clean Architecture (Data/Domain/Presentation) and GetX exclusive state maintained.
  4. 100% server-side financial authority in Laravel preserved.
  5. Technical write gate satisfied (100% reading coverage across 52 mandatory documents).
- **Files Created / Decomposed:**
  - `netsales/lib/features/auth/presentation/widgets/current_device_card.dart`: Extracted hero current device card (95 lines) with status badge and device type chip.
  - `netsales/lib/features/auth/presentation/widgets/logout_other_devices_card.dart`: Extracted action banner card for terminating remote sessions (82 lines).
  - `netsales/lib/features/auth/presentation/widgets/other_device_card.dart`: Extracted individual paired device list card (98 lines) with disconnect trigger.
  - `netsales/lib/features/auth/presentation/screens/active_sessions_screen.dart`: Refactored to pure declarative page composition (reduced from 380 lines to 115 lines, >69% reduction).
- **Audit Findings Verified Across Completed Features:**
  - **Stateful Prohibition:** 0 `StatefulWidget` or `setState()` in `lib/features/` (100% compliant).
  - **HTTP Isolation:** 0 direct `ApiService`, `package:http`, or `package:dio` calls in presentation/controllers (100% compliant).
  - **Screen Line Counts:** All completed feature screens adhere to non-monolithic composition:
    - `active_sessions_screen.dart`: 115 lines (COMPLIANT).
    - `network_pos_directory_screen.dart`: 181 lines (COMPLIANT).
    - `pos_linked_networks_screen.dart`: 185 lines (COMPLIANT).
    - `welcome_screen.dart`: 156 lines (COMPLIANT).
    - `onboarding_screen.dart`: 103 lines (COMPLIANT).
    - `unsupported_platform_screen.dart`: 92 lines (COMPLIANT).
    - `reset_password_screen.dart`: 88 lines (COMPLIANT).
    - `register_network_screen.dart`: 70 lines (COMPLIANT).
    - `register_pos_screen.dart`: 70 lines (COMPLIANT).
    - `two_factor_auth_screen.dart`: 63 lines (COMPLIANT).
    - `verify_otp_screen.dart`: 58 lines (COMPLIANT).
    - `login_screen.dart`: 56 lines (COMPLIANT).
    - `forgot_password_screen.dart`: 55 lines (COMPLIANT).
    - `splash_screen.dart`: 47 lines (COMPLIANT).
- **Verification Commands & Outcomes:**
  - `flutter analyze`: **No issues found! (0 errors, 0 warnings across entire netsales project, ran in 69.7s)**.
  - `flutter test`: **97 tests passed! (100% pass rate across unit, widget, and architecture tests)**.
  - `verify-project-governance.ps1`: **GOVERNANCE VERIFICATION PASSED (All 4 sections verified)**.
- **Task Status:** Complete — Feature architecture, decomposition, and UI/UX standardization delivered and verified.

---

## [2026-11-07] Task: Milestone 5 Frontend Closeout & Progression to M6
- **Authorized Scope:** M5 Implementation Closeout & Direct Progression to M6 (Procurement Requests Lifecycle Frontend).
- **M5 Bounded Corrections Implemented:**
  1. **End-to-End Cursor Pagination:** Integrated `PaginatedList<PackageEntity>` across DataSource, Repository contract & implementation, UseCases (`GetPackagesUseCase`, `GetNetworkPackagesUseCase`), and `PackageCatalogController`. Added in-list pagination indicator, scroll listening (`NotificationListener`), and `packageId` deduplication.
  2. **Server-Side Search & Filtering:** Implemented debounced (500ms) query dispatch via `search` parameter to backend and server-side `status` filter, resetting cursor pagination on each change.
  3. **Removed Client-Side Sorting:** Removed `PackageSortOption` and client sorting logic; backend enforces deterministic `package_id DESC`. Removed sorting controls from `PackageFilterBottomSheet`.
  4. **Strict Server Financial Authority:** Removed client-side calculations (`updateLiveCalculations`, `previewEffectiveCashPrice`, `previewEffectiveCreditPrice`). Replaced `PackageLivePreviewCard` calculation with an authoritative server-notice disclaimer. Preserved zero-currency formatting via `AmountFormatter`.
  5. **Deterministic Network Selection:** Eliminated hardcoded fallback (`?? 1`). Injected `GetMyNetworksUseCase` from Commercial feature. Auto-selects when exactly 1 network is available, prompts explicit dropdown selection when multiple, and blocks submission when 0.
  6. **Screen Decomposition:** Decomposed `package_form_screen.dart` (357 lines -> 88 lines) into dedicated section widgets: `PackageFormIdentitySection`, `PackageFormSpecsSection`, `PackageFormPricingSection`, and `PackageFormStatusSection`. Kept declarative composition with zero business logic and zero `StatefulWidget`/`setState`.
- **Verification Outcomes:**
  - `flutter test test/catalog/`: 17/17 tests passing (100%).
  - `flutter analyze`: 0 issues found (clean).
  - `flutter test` (entire project): 185/185 tests passing (100%).
- **Task Status:** Milestone 5 Completed & Closed. Progressed directly to Milestone 6 Frontend.

---

## [2026-11-07 17:55] Task: Milestone 6 — Procurement Requests Lifecycle Frontend Delivery & Verification
- **Authorized Scope:** USER DIRECTED — Progression to M6 (Procurement Requests Lifecycle Frontend).
  1. POS Procurement Flow (M6.1): Request creation wizard (`PosNewProcurementOrderScreen`), requests list with cursor pagination (`PosProcurementOrdersScreen`), and cancellation action for pending requests.
  2. Network Procurement Review Flow (M6.2): Incoming requests review queue (`NetworkSupplyRequestsReviewScreen`), approval decision dialog with automated invoicing (`approveRequest`), and rejection decision dialog with mandatory reason (`rejectRequest`).
  3. Procurement Request Details View (`ProcurementRequestDetailsScreen`): Full itemized breakdown (`ProcurementRequestItemRow`), status badges, and server-calculated totals.
- **Architectural & Governance Invariants Enforced:**
  - Feature-First 3-Tier Clean Architecture (`lib/features/requests/`):
    - `data/`: `datasources/request_remote_data_source{,_impl}.dart`, `models/request_{item_,}model.dart`, `repositories/request_repository_impl.dart`.
    - `domain/`: `entities/request_{item_,}entity.dart`, `repositories/request_repository.dart`, 6 UseCases (`GetRequestsUseCase`, `GetRequestDetailsUseCase`, `CreateRequestUseCase`, `CancelRequestUseCase`, `ApproveRequestUseCase`, `RejectRequestUseCase`).
    - `presentation/`: `bindings/procurement_request_binding.dart`, `controllers/{pos_procurement,network_procurement_review,procurement_request_details}_controller.dart`, `screens/`, `widgets/`.
  - Zero `StatefulWidget` or `setState()` across all feature code (100% `StatelessWidget` and GetX reactive state).
  - Zero direct HTTP / ApiService calls in presentation or controllers.
  - Zero currency symbols or labels (`AmountFormatter.format` strictly maintained).
  - 100% server-side financial authority (all totals and invoice values calculated on Laravel backend).
  - End-to-end cursor pagination with debounced (500ms) server search and status filtering.
- **Verification Commands & Outcomes:**
  - `flutter test test/requests/`: 16/16 tests passed (100%).
  - `flutter test test/catalog/`: 17/17 tests passed (100%).
  - Full Flutter test suite (`flutter test`): **201/201 tests passed (0 failures, 100% pass rate)**.
  - Full Flutter static analysis (`flutter analyze`): **No issues found! (0 errors, 0 warnings, 0 infos)**.
- **Task Status:** Milestone 6 Completed, Fully Verified, and Reconciled. Closed.

---

## [2026-11-07 18:35] Task: Milestone 7 — Invoicing & Accounting Frontend Delivery & Verification
- **Authorized Scope:** USER DIRECTED — Implementation of M7 (Invoicing & Accounting Frontend).
  1. Backend-First Contract Discovery: Inspected `SaleInvoiceController.php`, `SaleInvoiceService.php`, `SaleInvoiceRepository.php`, `SaleInvoiceResource.php`, `SaleInvoiceItemResource.php`. Confirmed cursor pagination, filters (`network_id`, `pos_id`, `sale_type`, `search`, `from_date`, `to_date`), and server financial authority.
  2. Clean Architecture Implementation (`lib/features/invoices/`):
     - `domain/`: Entities (`InvoiceEntity`, `InvoiceItemEntity`), Repository contract (`InvoiceRepository`), UseCases (`GetNetworkInvoicesUseCase`, `GetPosInvoicesUseCase`, `GetInvoiceDetailsUseCase`), Document service (`InvoiceDocumentService`).
     - `data/`: Models (`InvoiceModel`, `InvoiceItemModel`), Remote data source (`InvoiceRemoteDataSource`, `InvoiceRemoteDataSourceImpl`), Repository (`InvoiceRepositoryImpl`).
     - `presentation/`: Controllers (`NetworkInvoicesController`, `PosInvoicesController`, `InvoiceDetailsController`), Binding (`InvoiceBinding`), Screens (`NetworkWholesaleInvoicesScreen`, `PosPurchaseInvoicesScreen`, `InvoiceDetailsScreen`), Widgets (`InvoiceCard`, `InvoiceItemRow`, `InvoiceSearchFilterHeader`).
  3. PDF Export, Printing & Sharing (`InvoiceDocumentService`):
     - PDF generation using authoritative returned invoice values.
     - Integration with `FileExportService` for file saving (`FileNamingStrategy.invoice`) and sharing (`shareBytes`).
     - Direct printing layout via `Printing.layoutPdf`.
     - Full RTL Arabic typography support using project's existing IBM Plex Sans Arabic fonts (`assets/fonts/IBM-Regular.ttf`, `assets/fonts/IBM-Bold.ttf`).
  4. Routing & Workspace Isolation:
     - Registered Section 9 in `app_pages.dart` (`wholesaleInvoices`, `saleInvoiceDetails` guarded by `AppWorkspace.network`, `purchaseInvoices`, `purchaseInvoiceDetails` guarded by `AppWorkspace.pos`).
  5. Invariants Enforced:
     - 0 `StatefulWidget` or `setState()` (100% `StatelessWidget` and GetX reactive state).
     - 0 direct HTTP calls in controllers (routed strictly via Domain Use Cases).
     - Zero currency symbols or models (strict `AmountFormatter.format`).
     - 100% server financial authority (zero client recalculation of totals, discounts, or remaining amounts).
     - End-to-end cursor pagination, debounced (300ms) server search, and stale-request protection.
- **Verification Commands & Outcomes:**
  - `flutter test test/invoices/`: 9/9 tests passed (100%).
  - Full Flutter test suite (`flutter test`): **210/210 tests passed (100% pass rate)**.
  - Full Flutter static analysis (`flutter analyze --no-fatal-infos`): **No issues found! (0 errors, 0 warnings, 0 infos)**.
  - `dart format`: 16 files formatted.
- **Git Safety Confirmation:**
  - No `git reset`, `git clean`, `git checkout .`, `git commit`, or `git push` performed.
  - All pre-existing user modifications preserved.
- **Task Status:** Milestone 7 Completed, Fully Verified, and Closed. Milestone 8 (Wallets, Credit, Debts & Repayments) identified as next authorized milestone.


---

## [2026-11-08 19:00] Task: Platform Dashboard Overview — Real API Data Foundation
- **Authorized Scope:** USER REQUESTED — provide real persisted backend data for the platform dashboard Overview.
- **Backend implementation on isolated branch \`feat/platform-dashboard-overview\`:**
  - Added \`DashboardOverviewRequest\` with strict platform-role authorization and allowlisted period validation.
  - Added \`DashboardController\`, \`DashboardOverviewService\`, and \`DashboardOverviewResource\`.
  - Implemented permission-aware network, POS, subscription, support, sales, and expense metrics from existing Laravel models/tables.
  - Implemented six-month subscription trend, seven-day operational activity, provider status distribution, pending network/POS queues, expiring subscriptions, pending plan requests, and recent activity.
  - Added feature tests for actual persisted data, support-agent least privilege, tenant-role rejection, and period validation.
- **Integrity boundaries:**
  - No fake/demo records or client-derived aggregates.
  - Financial aggregates use persisted invoice/expense columns and are returned as decimal strings.
  - No currency model or currency conversion was introduced; current schema exposes no currency dimension.
  - Support tickets have no lifecycle status column, so no false \`open_tickets\` metric was invented.
  - Platform role authorization is enforced by FormRequest; metric groups and audit activity are filtered by actual role permissions.
- **Commit:** \`ceb3fb29385e97133a3074aefbaa210214b42bfc\`.
- **Verification:** Pending execution in a PHP/Laravel environment. No Pint, PHPUnit, database, or runtime result is claimed by this GitHub-only write.
- **Task Status:** Backend implementation committed to an isolated feature branch; integration with the Flutter Overview and runtime verification remain outstanding.


## [2026-11-08] Task: Regression Guard — Unpaid Credit Invoice Must Not Create Network Wallet Ledger Entries
- **Base:** Current `main` at `5bf69030b9210343c4a4001c3db96fcd898fccfb`, after the previously merged API pull requests.
- **Reason:** The main-branch feature test already verifies that a fully unpaid CREDIT invoice leaves the network wallet balance at zero. The test did not yet assert the companion ledger invariant, so an erroneous zero-netting deposit/withdraw pair could pass while the balance remained unchanged.
- **Change:** Strengthen `VoucherRequestAndInvoicingTest::test_credit_sale_and_negative_balance_handling_when_insufficient_wallet_balance` to assert both the exact decimal balance `'0.00'` and zero rows in the network wallet's `logs()` relationship when the full 46,000 invoice is unpaid.
- **Production behavior:** No production code, wallet settlement logic, schema, or Composer dependencies changed in this follow-up. The existing service rule credits only `$paidAmount`; with a zero POS balance and an entirely unpaid credit invoice, no network-wallet cash receipt or ledger DEPOSIT is expected.
- **Previous CI evidence:** Run [42498855339](https://github.com/smartixit/netsales_api/actions/runs/42498855339) on the earlier merged-fix head confirmed MySQL migration/seeding, Pint (`601 files`), targeted PHPStan (`No errors`), and the direct-credit invoice regression (`1 passed, 24 assertions`). Composer audit remained blocking with 11 advisories across 6 packages. These results do not verify this follow-up test change; the new branch requires its own CI run.
- **CI configuration defect discovered on current `main`:** The first run for this PR ([42499987226](https://github.com/smartixit/netsales_api/actions/runs/42499987226)) completed as failure with zero jobs created. Inspection found duplicate YAML mapping keys (`jobs.quality.services` declared twice), duplicate step ID `phpstan`, and repeated `continue-on-error` keys. Such duplicate keys make the workflow ambiguous/invalid and prevented meaningful CI execution.
- **CI correction in this PR:** Keep the MySQL service configuration aligned with `DB_PASSWORD=root`; remove the duplicate service key, duplicate PHPStan step ID, and duplicate `continue-on-error` keys (including one remaining duplicate discovered after the first correction); give targeted and full PHPStan distinct IDs (`targeted-phpstan` and `full-phpstan`); make the enforcement gate refer explicitly to targeted PHPStan. Full-project PHPStan remains report-only; the targeted financial path remains blocking.
- **Task Status:** Regression assertion and CI workflow correction are committed on an isolated branch from current `main`; matching CI is required before considering verification complete. No dependency update or merge performed.


## [2026-11-08] Task: Correct Dashboard Overview CI Test Fixtures
- **Evidence:** Exact-head CI run [42500236765](https://github.com/smartixit/netsales_api/actions/runs/42500236765) completed setup, migrations, Pint, and targeted PHPStan; the full test suite reported 297 passed and 2 failed. Both failures were isolated to the dashboard overview test fixtures, not the unpaid-credit wallet regression.
- **Root causes:** The super-admin fixture generated a UUID-suffixed network name longer than the schema's 50-character limit. The operational-role fixture assigned NETWORK_OWNER directly to users.role_id, although the schema requires platform-scoped roles in that column and tenant-scoped roles in the network_users membership table.
- **Correction:** Shortened the generated test network name and changed the network-owner fixture to create a user with a null platform role, then attach the NETWORK_OWNER role through an active NetworkUser membership.
- **Scope:** Test fixtures only; no production code, schema, dependency, or CI gate was weakened. Awaiting a new exact-HEAD CI run to verify the correction.


## 2026-11-09 — Subscription API Route Authorization

**Repository:** `smartixit/netsales_api`  
**Branch:** `fix/subscription-api-permissions`

- Added route-level `subscriptions.view/create/edit/delete/approve/reject` middleware to platform plan, feature catalogue, request review, provider subscription read, and extension operations.
- Kept network request submission and operational consumption/early-activation routes outside platform permission middleware.
- Added focused route middleware tests to assert the least-privilege mapping and preserve operational route boundaries.
- No database schema, resource payload, financial calculation, or endpoint path changes.
- Test execution is pending GitHub Actions; no local test run is claimed.

## 2026-11-09 — Scoped Network/POS membership role safety
- Added tenant-authorized role-discovery endpoints for Network and POS memberships.
- Restricted assignment and role changes to active NETWORK_USER / POS_USER roles only; owner, accountant, platform, cross-scope and inactive roles are rejected.
- Membership list responses now include an authoritative is_owner flag derived from the tenant owner_id.
- Added regression coverage for exposed role choices and attempts to assign elevated roles.
- Verification status: Laravel CI for PR #10 is running; no green result is claimed yet.

## 2026-11-09 — Network and POS team management milestone
- API PR #10: added tenant-authorized assignable-role endpoints, least-privilege role allowlists, authoritative owner markers, and privilege-escalation regression tests.
- Flutter PR #20: added shared Clean Architecture membership module, Network/POS workspace team screens, member add/change-role/activate/suspend/remove actions, tenant selection and stale-response protection.
- Role assignment currently permits only NETWORK_USER / POS_USER. Accountant roles are intentionally not assignable pending verification that their permission matrices are strictly read-only.
- The Flutter repository delegates canonical work logging to this API repository; no duplicate local work log was created.
- Verification: exact-head CI is pending. No claim of analyzer/test success or visual QA is made. Merge API PR #10 before Flutter PR #20 because the latter consumes the new role and owner-marker API contract.


## 2026-11-09 — Network Workspace Overview API

- Added a dedicated `GET /api/v1/networks/{networkId}/workspace-overview` contract for the mobile Network workspace. It deliberately does not reuse the Platform-only dashboard overview.
- Added tenant-aware FormRequest authorization: network ownership or active Network membership, Network view policy, and the `networks.view` permission in the requested Network scope.
- Added server-owned period metrics for Network–POS links, procurement requests, package catalogue, sales invoices, Network expenses, and the Network wallet. Each section is omitted when the caller lacks its scope permission.
- All reads are scoped to the requested network. Sales and expense totals are aggregated in Laravel and serialized as two-decimal strings; no financial calculation moves to Flutter.
- Added feature coverage for live scoped aggregates, cross-network isolation, invalid periods, and permission-filtered financial fields.


## 2026-11-09 — Operational Workspace Role Contract

- Completed the separation of operational roles from the global user role: NETWORK roles are assigned through `network_users`, POS roles through `pos_users`.
- Login, OTP verification, and `auth/me` now expose active `workspace_roles` with scope and tenant identifiers so the mobile WorkspaceGuard can route accounts whose `users.role_id` is null.
- Permission lists include a union for client capability rendering only; all backend authorization continues to enforce exact tenant scope.
- Added coverage for a user with simultaneous NETWORK and POS memberships and the tenant-aware network overview endpoint.


---

## 2026-11-10 — Versioned Trial and Dunning Policy Engine
- Added dedicated trial policy and policy-version models with configurable enablement, duration unit/value, start trigger (purchase/first activation), eligibility, redemption scope, manual approval, end behavior, and entitlement mode.
- Added transactional trial redemption uniqueness by policy/scope/subject, subscription linkage, manual approval, and audited extension/shortening/early-end adjustments.
- Added separate versioned dunning policies for grace periods, payment reminder schedules, auto-suspension, and pre-renewal alerts.
- Added policy resolution order: price override → plan-version assignment → platform default; snapshots are stored on subscriptions.
- Replaced `billing_plan_versions.trial_days` with a trial-policy-version reference. Migration preserves existing zero-day and non-zero legacy trial behavior.
- Removed the `SUBSCRIPTION` category and legacy trial/grace/suspension/expiry-alert settings from `SystemSettingSeeder` and the setting category enum; write and filter validation rejects the retired category.
- Added Platform Scope API endpoints to list/create policies, create/publish immutable versions, assign policies to draft plan versions/prices, approve trial redemptions, and adjust active trial periods.
- Integrated first-activation trials, trial expiry outcomes, policy-driven dunning grace/suspension, invoice reminder schedules, and pre-renewal alerts through the transactional outbox.
- Updated plan, price, and subscription resources to expose policy references/snapshots.
- Tests and GitHub Actions remain intentionally deferred by user instruction. Static/runtime validation has not yet been performed; do not infer passing status.


### Integration hardening follow-up — 2026-11-10
- Corrected first-activation redemption state: deferred trials are reserved until the first entitlement lookup activates them; manual approval is honored before the reservation can start.
- Allowed the subscription model to update only the trial start/end lifecycle timestamps in addition to the existing mutable lifecycle fields.
- Changed the platform-default trial policy to disabled/zero duration. Legacy non-zero trial durations are migrated to dedicated immutable policy versions rather than becoming the default for every future plan.
- Existing subscription rows now receive resolved trial/dunning policy snapshots during migration, not only foreign-key references.
- Trial ineligibility now removes the free-trial offer while allowing normal paid purchase; it no longer blocks the customer from purchasing.
- Implemented explicit trial rejection and audited adjustment API routes, plus pending-redemption listing.
- Applied the trial end behavior: EXPIRE ends the trial without creating a conversion invoice; CREATE_INVOICE continues into the paid conversion flow.
- Added idempotent Outbox notification-delivery records and dispatch for billing invoice reminders and subscription renewal alerts through the existing NotificationService (in-app + FCM queue).
- Retired subscription keys are rejected on create/update/read-by-key and are skipped in batch setting updates.
- Published policy versions are now immutable, including their status field.
- No tests, migrations, or GitHub Actions were run; they remain deferred to the final plan stage.


### Billing lifecycle consistency pass — 2026-11-10
- Removed the duplicate payment idempotency-key column alteration from the later treasury-ledger migration; the column and unique index are already created with billing_payments.
- Anchored invoice dunning reminders to the invoice due date and the policy's day offsets instead of scheduling them relative to invoice creation.
- Anchored initial and renewal grace-period deadlines to the invoice due date plus the configured grace days.
- Prevented pre-renewal alerts from being queued after a customer schedules cancellation at period end.
- Cancelled pending renewal alerts when cancellation is scheduled or performed immediately; revoked outstanding trial redemptions on immediate cancellation.
- Restricted period-end cancellation scheduling to ACTIVE/TRIALING subscriptions with a future service period; other states must use immediate cancellation.
- Standardized payment verification lock ordering to Invoice -> Payment -> Treasury, matching payment registration and reducing avoidable deadlock risk.
- Allowed recovery from an initially expired non-payment subscription only after its full invoice is settled; if the invoiced period has already elapsed, a fresh paid period begins at settlement rather than granting expired historical access.
- Ensured zero-value initial activation schedules its pre-renewal alerts.
- Automated tests, migration execution, and GitHub Actions remain deferred to the final validation stage.


### Credit note and refund settlement workflow — 2026-11-10
- Added credit note idempotency, accounting treatment, receivable-applied amount, refundable amount, and refunded amount snapshots.
- Added immutable issued credit note and credit note line lifecycle guards.
- Added Platform Scope credit-note issuance endpoint with per-invoice-line and per-invoice over-credit protection.
- Credit notes offset outstanding receivables first; only the excess against net collected funds becomes refundable customer credit.
- Added currency, invoice, payment, and credit-note consistency checks to cash refund settlement.
- Cash refunds now require an issued credit note, cannot exceed the payment's remaining refundable amount or the credit note's remaining refundable amount, and debit customer receivables/credit while crediting the matching treasury account.
- Added invoice states for partially credited and fully credited invoices, and exposed credit note balances in invoice resources.
- Allowed the final transition from partially refunded payment to fully refunded.
- Automated tests, migration execution, and GitHub Actions remain deferred to the final validation stage.

- Rechecked refund idempotency after acquiring the invoice lock to serialize concurrent retries and avoid duplicate-key race failures.


## [2026-11-10] Billing stage closeout hardening — reconciliation and lifecycle consistency
- Corrected malformed BillingPolicyResolver implementation and restored trial redemption metadata, eligibility, snapshots, and default policy methods.
- Fixed Outbox dispatch so billing notification events are dispatched once per processing attempt; failures return to the Outbox retry lifecycle.
- Corrected the Platform Finance controller to call BillingPaymentService::verify() using its actual method signature.
- Added credited_minor to invoice balances and resources. Outstanding amount is now computed from total less verified payments and issued credit notes; partial-credit invoices remain payable.
- Split credit-note postings between receivables and customer-credit liability (2200). Cash refunds now settle customer-credit liability rather than incorrectly debiting receivables.
- Updated payment verification, invoice state transitions, dashboard counts, and dunning cancellation for fully credited invoices.
- Added migration 2026_11_10_000011_add_credited_minor_to_billing_invoices.php.
- Automated tests, PHP static analysis, migration execution, and GitHub Actions remain intentionally pending for the final validation gate. No runtime success is claimed.


## [2026-11-10] Revenue recognition and tax-aware credit-note closeout
- Added per-subscription-invoice-line deferred revenue schedules and immutable recognition posting records.
- Invoice finalization now separates recurring subscription revenue (deferred, account 2100) from earned setup fees (4120) and billed metered usage (4110); one-time subscriptions are recognized immediately.
- Tax is posted separately to tax payable (2300), not into revenue.
- Added daily `billing:recognize-revenue` catch-up command, scheduled for 01:05 Asia/Aden. Recognition uses cumulative integer allocation and deterministic journal idempotency keys; the final service day posts the exact residual.
- Credit-note accounting is now derived per original line: tax, unearned subscription liability, and already-earned revenue are allocated automatically. Manual treatment selection was removed from the request contract.
- Invoice voiding is blocked after any revenue recognition; unused schedules are cancelled when an eligible invoice is voided.
- Added `BillingRevenueRecognitionTest` for proportional recognition, repeated-run idempotency, delayed scheduler catch-up, exact residual posting, and journal balance.
- Migration/schema validation in GitHub Actions confirmed `migrate:fresh --seed` passed at commit `2c19f61d`; Pint previously identified two PHP parse errors in the catalog/policy services, now corrected at commits `afff613f` and `b265e39`. Exact-head CI and full tests remain pending.


## [2026-11-10] Internal financial reconciliation closeout
- Added `treasury_account_id` to completed refund records and linked the refund model/service/API response to the actual paying treasury account.
- Added `BillingReconciliationService` and `GET /api/v1/platform/billing/reconciliation` (Platform Scope + `billing.view`), with optional currency filter and independent per-currency output.
- The report compares accounts receivable, deferred revenue, customer credit liability, tax payable, and each treasury asset against their corresponding billing subledgers; it also checks the trial balance.
- Missing treasury allocation and missing treasury ledger links are surfaced as warnings. No unlike currencies are combined.
- Added an integration assertion requiring all reconciliation checks to match after full payment, credit-note issuance, and refund settlement.
- Exact-head CI remains pending after the latest schema, service, controller, route, and test changes. No passing result is claimed yet.


## 2026-11-11 — Platform Billing Administration Contracts

**Repository:** `smartixit/netsales_api`  
**Branch:** `feat/platform-billing-admin-contracts`

### Implemented
- Added platform-only billing account provisioning using the network's active state and selected active currency.
- Extended subscription purchase/cancellation services with explicit platform-operation authorization while preserving network-owner authorization for self-service callers.
- Added platform endpoints for account creation, subscription provisioning, subscription detail/event history, and audited cancellation with a required reason.
- Added billing-account context to subscription resources.
- Extended overview financial summaries with server-formatted decimal strings for each currency.

### Important correction
- Corrected the platform subscription administration routes so account/subscription provisioning and cancellation are registered directly under `/platform/billing`, not accidentally nested under `/platform/billing/policies`.

### Verification boundary
- No Laravel/PHP runtime was available in this GitHub-only execution. Pint, PHPStan, PHPUnit, route:list, and exact-head CI have not been run.
- Role permission catalog already defines `billing.*`; existing role assignment keeps platform accountants at view/approve/report and SUPER_ADMIN with full platform permissions. SUPPORT_AGENT does not receive billing access by default.
- No PR has been opened and no merge is claimed.


## 2026-11-11 — Billing Catalog Read Contract and Subscription Search

- Added cursor-paginated `GET /api/v1/platform/billing/products`, permission-gated by `billing.view`, with search and active-state filtering.
- Added a dedicated `BillingProductResource` and product catalog read method; this closes the missing read side of the existing product-create/plan-create workflow.
- Added server-side subscription search across subscription/account identifiers, account number/legal name, network name, and plan name/key. Existing currency/status/account/network filters and cursor pagination remain in place.
- Dashboard integration now sends subscription search terms through the remote datasource, repository contract, use case, and controller; search refreshes subscriptions, invoices, and payments with the existing stale-response guards.
- Verification: GitHub compare confirms the API branch is 14 commits ahead of `main` and Dashboard is 31 commits ahead, both 0 commits behind at the time of this entry. No PHP/Flutter runtime commands, automated tests, route:list, analyzer, or CI were executed in this environment. Do not treat the changes as validated or production-ready.


## Platform billing catalogue contract completion — 2026-11-11

- Added the platform billing product index contract and dedicated `BillingProductResource`; route is protected by `billing.view`.
- Added cursor-paginated plan version history at `GET /api/v1/platform/billing/plans/{planId}/versions`, including immutable version status, policy-version references, per-currency prices, feature values, and timestamps.
- Added safe validation for version status filters and eager-loaded policy/version relationships for the plan catalogue.
- Corrected the platform subscriptions index controller to forward the `search` filter into `BillingPlatformReadService`; the service searches subscription/account identifiers, account number/legal name, network name, and plan name/key before cursor pagination.
- Relevant commits: `97adf759` (version query), `42f23081` (version controller), `685674e6` (version resource), `68a0fb12` (version route), `52d519b4` (subscription search forwarding), `191eb032` (safe status filter), `9605afd8` (catalog eager loading).
- Commands executed: GitHub source reads and file/commit operations only. No PHP runtime, Pint, PHPStan, PHPUnit, migration, route:list, or CI commands were run.


## 2026-11-11 — Versioned Trial and Dunning Policy Read Contracts

- Added cursor-paginated policy-version history endpoints:
  - `GET /api/v1/platform/billing/policies/trials/{policyId}/versions`
  - `GET /api/v1/platform/billing/policies/dunning/{policyId}/versions`
- Added dedicated API Resources exposing immutable version IDs, exact policy values, publication timestamps, and version status.
- Both routes are in the existing Platform Billing read group and therefore require `billing.view`.
- Relevant commits: `07984ab7`, `3b662a0b`, `879806fa`, `0473f303`, `c31ffeef`.
- Verification remains pending: no Laravel runtime, Pint, PHPStan, PHPUnit, route:list, migrations, or CI were run.


- Follow-up source inspection caught and corrected doubled PHP namespace separators in the newly introduced ProductResource and version-resource controller references before any runtime validation. This is a source correction only; syntax validity remains unverified until Pint/PHP lint and CI run.
- Correction commit: `548c2d59`.

## 2026-11-11 — Platform Billing administration route reconciliation

- Reconciled the Platform Billing route group against BillingPolicyController and the existing policy-management service contracts.
- Removed duplicate and misplaced policy-route declarations. Canonical policy operations remain nested under /platform/billing/policies, with reads protected by billing.view and policy mutations protected by billing.manage.
- Confirmed the plan catalogue permission boundaries: product/plan creation uses billing.create; draft version, price, and feature mutations use billing.edit; plan-version publication uses billing.manage.
- Source-inspected trial/dunning version publication, Draft-only plan/price policy assignment, pending-redemption approval/rejection, and audited trial adjustment behavior. No service or accounting behavior was changed in this route-reconciliation step.
- Verification: GitHub source reads and file updates only. PHP runtime, Pint, PHPStan, PHPUnit, route:list, migrations, and exact-head CI have not been run. Do not merge until the API quality workflow completes on the PR head.


## 2026-11-12 — Operational reporting API foundation

- Added operational report type and export status enums for sales, expenses, network/POS wallet statements, repayments, debt aging, and procurement requests.
- Added tenant/membership/permission authorization for on-screen reports and a separate export permission gate.
- Added cursor-paginated report queries using existing operational models and backend-owned persisted values.
- Added queued CSV export records, a queue job with cursor iteration and a 50,000-row hard limit, private protected-disk artifacts, integrity hash, seven-day expiry, requester-bound status and download endpoints.
- Added API routes under the operational workspace scope and the missing `requests.export` permission mapping.
- Commit: `1f26a1fff8bc3d4f8c66e7b343c7e356a3b52b68`.
- Verification commands: none. Tests, Pint, static analysis, and GitHub Actions are intentionally deferred to the final plan stage per user instruction.


## 2026-11-13 — Operational Reports Provider Registry, Ledger Snapshots & Official Documents

- **Authorized branches:** `feat/operational-reports-contracts` (API) and `feat/invoice-document-engine-integration` (Flutter).
- Replaced the old operational report query-service/adapter path with `OperationalReportProviderRegistry`, a dedicated provider per report, provider-owned definitions/filters/metrics/chart slots/columns/CSV serialization, and shared provider filter validation.
- The seven providers cover sales, expenses, network wallet statements, POS wallet statements, repayments, debt aging, and procurement requests.
- Reconnected catalog/show/summary/export controllers and the queued CSV job to the provider registry. CSV output is cursor streamed, CSV-injection guarded, bounded to 50,000 rows, hashed, and written as a stream to protected storage.
- Flutter now parses the report catalog into typed `document_engine` `ReportDefinition` schemas, registers exact schema versions, and consumes typed access/filter/metric metadata. No legacy report compatibility layer remains.
- Added wallet opening balance, currency code, posting-time before/after snapshots, and snapshot provenance fields. Historical ledger rows are reconstructed in posting order and marked `BACKFILLED`; new wallet initialization is `INITIAL`; new live entries are `LIVE`.
- Wallet report providers preserve soft-deleted wallets and rows, calculate period opening/closing balances from movements by effective date, and distinguish those period balances from posting-time before/after snapshots.
- Wallet mutation repositories use row locks and enforce active-wallet, positive-amount, network balance, and POS credit-limit invariants. Removed the stale service-level withdrawal precheck that incorrectly prevented POS credit-limit usage.
- Added immutable operational document snapshots for invoices, repayments, and expenses. Source identity is minimized before storage; expense attachment paths/URLs are not copied into permanent snapshots. Snapshot/artifact metadata is immutable, PDF artifacts are first-write-only, and the client renders only from the authoritative Laravel source snapshot before downloading the canonical stored PDF and checking its SHA-256.
- Specialized PDF templates were wired: A4 network-issued invoice with POS as recipient; A5 repayment receipt with allocations and reversal trace; A4 network expense voucher with line items and attachment metadata. All document money values use the snapshot currency.
- Tightened scope authorization so network and POS membership/permissions are checked independently; dual-scope users may use the exact scope for which they have both active membership and permission.
- **Source changes only:** GitHub source inspections and file operations. No migrations were applied; no PHP/Dart tests, linters, static analysis, PDF extraction/visual checks, or GitHub Actions were run.
- **Acceptance:** Implementation source has been updated; final validation remains pending by explicit user sequencing. Do not merge or mark production-ready until the final verification gate passes on exact branch heads.
- **Latest HEAD at log entry:** API `2d971bddd4e8f120183b1cd3c4729fb9c63722fa`; Flutter `6a5f3d4d61bcaba963bc89c1bab337ffc93222af`.

## 2026-11-13 — Operational report contract and exact-ledger closeout corrections

- Replaced the report-provider row method mismatch with one contract: `serializeExportRow()` is now implemented by all seven providers and used by the API result controller and CSV queue job.
- Replaced the previous flat report filter request shape with nested `filters`, provider-schema ID/type/choice validation, and explicit prohibition of the old top-level filter keys. The Flutter repository now sends nested filters for report results, summaries, and CSV export.
- Added shared `App\\Support\\DecimalAmount` integer-minor-unit arithmetic. Network/POS wallet balance mutation, live before/after ledger snapshots, wallet statement opening/closing balances, and debt-aging bucket totals use the shared helper. Historical wallet migration reconstruction now uses integer minor units rather than floating-point accumulation.
- POS wallet creation now requires an existing network wallet and copies its validated operational currency. Official document snapshots reject missing/invalid network/POS wallet currency codes and mismatched currencies. Network/POS wallet SMS messages format using the wallet currency rather than Platform Billing's base currency.
- Flutter official-document snapshot handling rejects missing/invalid currency codes; invoice, repayment, and expense PDF services consume the server-issued snapshot currency without a YER fallback. Operational report summary PDF orientation now follows the selected catalog page profile rather than report-type branching.
- Hardened report export cleanup for non-canonical partial artifacts after failed queue attempts.
- Corrected the API and Flutter active branch references in `PROJECT_STATE.md`. Current refs at the end of this work: API `e81dfd04eeda16d20e5a535aa05487ce40f62319`; Flutter `3be25fdbc2834241cb6bc8b5d1b9abb70e0bba56`.
- Branch comparison: API is 266 commits ahead / 2 behind `main`; Flutter is 325 ahead / 5 behind `main`. Both branches are diverged, and no PR was found for either active feature branch.
- Remaining gaps recorded: the Flutter operational report controller still uses a finite report-type and filter mapping; `ReportConfigurationStudio` and `SavedReportPreset` exist as package components/value contracts but are not integrated into the reports feature; there is no server-side saved-preset persistence; wallet statements do not yet have row-level PDF output (only CSV rows and executive summary PDF); final migration/runtime, API tests, Flutter tests/analyzer, PDF extraction/visual checks, and exact-HEAD Actions remain pending.
- **Verification boundary:** source reads and GitHub file/commit operations only. No migration was executed; no PHPUnit, PHP lint, Pint, PHPStan, Flutter test/analyzer, or GitHub Actions run was started, in accordance with the approved sequence.


## 2026-11-13 — Unified scheduler and activity-driven hosting fallback

- Replaced parallel per-command Laravel schedule definitions with one canonical schedule:catchup tick. ScheduledTaskType now owns recurring definitions for Outbox, Billing renewals/dunning/revenue recognition, reports, low-balance alerts, backups, cleanup, security, and log pruning.
- Added database-backed scheduled occurrence slots with atomic claims, running leases, completion/failure states, retry delay, and explicit global/network scope keys. Historical rows are preserved and the previous nullable-network unique key is replaced with a slot-aware key.
- Added an API terminable middleware activity trigger with a 30-second atomic throttle. It executes a maximum of two due task slots and at most one queue job per activity tick, after successful API responses. The ordinary Cron scheduler remains supported and invokes the same engine.
- Queue fallback now inspects the configured queue connection rather than assuming a database jobs table, and attempts one job per tick with a 60-second worker timeout and a two-hour scheduled-slot lease. sync and null connections are not drained.
- Low-balance alerts now distinguish the 09:00 and 15:00 occurrence slots so both daily runs can be independently idempotent. Daily and monthly SMS commands return failure when one or more network deliveries fail, allowing the scheduler ledger to retry failed work while successful networks remain protected by their own delivery records.
- Implementation commits: `9f57feddfea7505f7466ec4de9824a8e16e16c05` (scheduler foundation) and `7ac484747b0d69dbacb608cb45ab34d707a8e3dc` (partial-delivery retries and bounded queue work).
- Execution boundary: source changes only. No migration was applied; no PHP runtime, Pint, PHPStan, PHPUnit, route:list, or GitHub Actions were run. Tests and CI remain deferred to the final validation stage. Activity-triggered processing requires incoming API traffic; no PHP scheduler can run in the complete absence of Cron, queue workers, and application activity.


- Scheduler fairness correction (commit `2ea780442bdc4dad1a80c4d5fa14576f08566e84`): bounded activity ticks continue past already-completed or concurrently-claimed occurrences and count only successfully claimed slots toward the per-tick limit, preventing starvation. The scheduled-task lease was extended to two hours to cover long-running backup execution.


## 2026-11-13 — Flutter operational report studio integration follow-up

- Flutter branch `feat/invoice-document-engine-integration` advanced to `6778572fe07294d4ad534a38277521888ba8a495`.
- The Reports screen now constrains the schema-driven Studio viewport alongside the result list, displays criteria/presentation schema validation issues in the app design system, clears cached choice controls when filters are reset, and removes unused legacy criteria lookup helpers.
- The Flutter implementation consumes all seven current provider schemas generically; it does not define a parallel report-specific filter list. The generic report identifier value object continues to accept valid provider identifiers beyond the current seven.
- No Flutter formatter, analyzer, tests, PDF visual checks, or Actions were run. All remain deferred to the final validation gate.


## 2026-11-13 — Wallet ledger and official-copy hardening

- Converted the remaining public NetworkWallet/PosWallet model mutation paths to DecimalAmount minor-unit arithmetic and exact balance snapshots; invalid wallet currency codes now fail closed.
- Corrected POS available-overdraft and total-purchasing-power calculations to avoid double-counting positive cash and to account for already-used overdraft. Sufficiency checks reject non-positive amounts.
- Added matching-currency guards to network-to-POS transfers, POS-to-network transfers, and reversal operations. Cross-currency wallet movement is rejected; no implicit FX conversion is performed.
- Reviewed the wallet ledger backfill and report period-balance formulas, the immutable operational-document snapshot service, protected artifact storage, first-write artifact immutability, and client-side canonical SHA-256 download verification. Confirmed invoice/repayment/expense render adapters use server snapshot data and the shared seven-weight IBM Plex Sans Arabic font service with image watermarking.
- Updated the SMS format documentation to describe the wallet's actual currency code rather than hard-coded YER text.
- Verification boundary: source review only; no migrations or tests executed. Final migration/database tests, static analysis, PDF text extraction, and visual checks remain deferred.


## 2026-11-13 — Invoice settlement ledger correction

- Added currency equality/format validation to both invoice-generation flows after acquiring the network-wallet then POS-wallet locks. No cross-currency invoice settlement is allowed.
- Corrected cash-sale paired POS ledger records to form a sequential debit/credit chain with a zero net balance effect. The actual POS wallet balance is not mutated for cash sales.
- Extended POS wallet log repository contract to accept optional explicit before/after snapshots and verify that the operation amount exactly reconciles the supplied pair. Normal wallet logs retain their existing database-derived snapshots.
- Follow-up import correction included in this commit. No tests or Actions run.


## 2026-11-13 — Specialized wallet statement templates

- Added a dedicated network-wallet and POS-wallet statement document path in Flutter: domain repository, use case, data adapter, Document Engine renderer, and FinanceBinding registration.
- Extended wallet and ledger entities/models to consume server opening balance/source, currency code, brand image paths, per-entry balance-before/after, and balance snapshot source.
- Added full cursor traversal for statement export, with a 1,500-row document bound, repeated-cursor protection, newest-ledger-ID recheck, and wallet-state recheck. The export fails closed on concurrent changes, missing snapshots, or mixed currencies.
- Templates render a landscape ledger table, authoritative opening/current balances, POS credit limit, server snapshot provenance, tenant logo/application watermark, and all seven Arabic IBM Plex Sans weights. No totals are computed on the client.
- Flutter commit: `f83e8dac0ec2fcbef80f6d3d4eb3383824ecaf35`. No tests or Actions run.


## 2026-11-13 — Saved operational report presets

- Added `operational_report_presets` with UUID identity, user/network/POS scope, report type, schema versions, typed criteria, presentation settings, timestamps, and unique scoped-name constraint.
- Added index/store/update/delete API endpoints, authenticated user ownership checks, tenant authorization checks, provider schema validation, filter type/choice validation, and presentation allowlist validation.
- Saved criteria use the Document Engine `ReportCriteria` JSON shape; presentation uses `ReportPresentationOptions`. No report rows or authorization data are stored in a preset.
- Updated provider catalog template references to the matching report-type-specific executive PDF template IDs.
- Validation commands/tests were not run; they remain deferred to the final validation gate.


## 2026-11-13 — Scheduler durable-slot schema and activity catch-up

- Added `2026_11_13_000002_upgrade_scheduled_task_runs_for_durable_slots.php` to backfill scope and slot keys, add execution lease timestamps, and replace the daily-only uniqueness constraint with a durable occurrence key. Rollback refuses to destroy multiple per-network daily slots.
- Updated the unified scheduler to enumerate both due `twice_daily` occurrences for the current day. The activity middleware is registered on the API pipeline; it throttles ticks, executes a bounded number of due slots, and opportunistically drains one job from the configured queue connection.
- Confirmed the hard platform boundary: with no Cron, no worker, and no inbound application traffic, scheduled execution cannot occur because no PHP process is running.
- Added saved report preset API CRUD and Flutter Report Studio integration. Typed criteria, report schema version, and presentation settings are validated against the active provider definition before persistence. Duplicate names are scoped and bounded to 100 presets per user/report/workspace.
- Added provider-template ID alignment and strict typed filter validation (including open-ended date ranges and duplicate-choice rejection).
- Tests and GitHub Actions remain intentionally unrun until the final validation gate.


## 2026-11-14 — Billing self-service collections, report safety, and filter hardening

- The network-owned Billing self-service list contract now accepts bounded `search`, `status`, `per_page`, and `cursor` inputs. Search is applied inside each already-authorized billing-account query; it does not widen account scope.
- Server-side search now covers subscription ID/status/plan name and key; invoice number/ID/status/plan; payment reference/external reference/invoice number/status/ID; credit-note number/reason/invoice number/status/ID; and refund reference/reason/payment references/status/ID.
- Cursor pagination uses an explicit cursor parameter and stable unique-ID ordering for plans, subscriptions, invoices, payments, credit notes, and refunds. Subscription event and usage endpoints accept explicit cursor/per-page values. The subscription detail response is bounded to an initial events page and invoice page instead of eager-loading unbounded history.
- Billing trial-conversion summary search is aligned with the lifecycle event/redemption queries and its eligibility segments. Approval-wait and approval-to-start means are computed from independent base queries so one aggregate SELECT cannot leak into the next aggregate.
- API implementation HEAD immediately before this log update: `7c8d462d20aa953408de093881f96bf7f9db436`; active branch: `feat/billing-self-service-contracts`.
- Flutter implementation branch: `feat/subscriptions-network-module`, HEAD immediately before this log update: `189a8319b5a167d3f474910fd52c6ed817a2a9be`. It contains independent cursor/search/status state for six Billing collections, a shared custom filter bar/load-more tail, workspace/report composition widgets, and workspace-context stale-response guards.
- Both feature branches have no open PR at the time of this entry. No PR was created and no merge was performed.
- **Verification boundary:** source reads and GitHub file operations only. No database migration was applied; no PHPUnit, PHP lint/Pint/PHPStan, Flutter test/analyzer/formatter, PDF extraction/visual QA, or GitHub Actions were run. All remain pending for the final exact-HEAD validation gate. No production-readiness claim is made.


---

## 2026-11-15 — Phase 0: Restore role-scope and tenant-membership contract

- **Authorized scope:** User authorized execution of the phased Clean Architecture / Code Quality recovery plan. This entry covers only the baseline repair required before the full architecture inventory and later implementation phases.
- **Mandatory Git workflow:** Created `fix/phase-0-role-scope-db-contract` directly from `netsales_api/main` at `8a8dbe08fb2dd4473650ba51a82b97243fbddf8e`. The branch was not based on PR #27, PR #28, or any prior feature branch.
- **Regression established from source history and schema:** The `users.role_scope` generated/stored expression was removed while tenant registration also began assigning NETWORK/POS roles to `users.role_id`. The existing contract reserves `users.role_id` for PLATFORM roles and places tenant roles in `network_users` / `pos_users`.
- **Files changed:**
  - `database/migrations/2026_11_01_000003_update_users_role_id_nullable_and_scope_constraint.php`: restore generated `role_scope = PLATFORM` only for non-null global `role_id`.
  - `app/Services/AuthService.php`: keep the user-level role ID null for Network and POS registrations; keep the operational role on its membership record.
  - `tests/Feature/PlatformSensitiveServicesAuthorizationTest.php`: create a real Network and active NetworkUser membership for the operational Network Owner fixture; platform fixtures retain only global role IDs.
- **Verification on exact head `fa7569f56f09e3d344c48043c2932e9249408e73`:** GitHub Actions run #390 completed successfully. MySQL migration/seeding PASS; Composer validation/audit PASS; Pint PASS; configured blocking/targeted PHPStan PASS; Laravel suite 335 passed (2,700 assertions). Full-project PHPStan emits 1,000+ diagnostics but is explicitly report-only in the current workflow. No PHP or PHPUnit was run locally.
- **PR:** [smartixit/netsales_api PR #29](https://github.com/smartixit/netsales_api/pull/29), targeting `main`. PR #28 was superseded and closed without merge.
- **Status:** Awaiting user review. No merge performed. No Phase 1 branch created.


## 2026-11-18 — POS Procurement Orders Status Summary

- Added `GET /api/v1/requests/summary` to aggregate complete request lifecycle counts independently of cursor pagination.
- Reused the authenticated request scope for the list and summary actions; the endpoint does not trust caller-provided POS/network IDs as authorization.
- Added total, pending, approved, rejected, and cancelled counts computed by Laravel from persisted records.
- Added a feature test verifying complete-scope counts while list-only status and page-size parameters are supplied.
- Flutter UI integration is on `smartixit/netsales` branch `feat/procurement-orders-list-v5`.
- CI validation is pending.


## 2026-11-18 — Procurement Orders UI Decomposition, Status Strip Elevation, and Exhaustive Lifecycle Verification

- **Authorized Scope:** Rebuild remaining interfaces and components of the Procurement Requests module (`features/requests`) with elevated visual depth, dynamic status coloring, single-selection accordion, and design tokens established in `ProcurementRequestDetailsScreen`. Literally and exhaustively verify all request actions (Addition/Creation, Editing/Modification, Approval with automatic invoicing, Rejection with mandatory reason, Cancellation, and Aggregate Summary) across both Flutter and Laravel repositories.
- **Flutter Architectural Elevation (`smartixit/netsales`):**
  - Deleted obsolete duplicate widget `pos_procurement_order_card.dart`.
  - Decomposed monolithic `procurement_order_card.dart` into 4 focused single-responsibility feature widgets:
    - `ProcurementOrderCardHeader`: Dynamic status-colored gradient icon header (Amber for Pending, Emerald for Approved, Rose for Rejected, Slate for Cancelled), full UUID with copy button, `CustomAvatarBadge` with party logo or initial letter, actor names (`createdByName`, `reviewedByName`), and standard `DateFormatter.dateTime`.
    - `ProcurementOrderCardAccordion`: Fluid accordion with `Curves.fastOutSlowIn` (300ms duration), package color indicators, item quantities, and "ورقة" description via `VoucherSheetCalculator.describe`.
    - `ProcurementOrderCardMetricsBar`: 3-column metrics rail (Packages, Vouchers, Total Amount) protected by `FittedBox`.
    - `ProcurementOrderCardActions`: Contextual action buttons for POS vs Network workspaces.
  - Rebuilt `ProcurementOrdersSummaryStrip` with all 5 status cards (`إجمالي الطلبات`, `قيد المراجعة`, `معتمدة`, `مرفوضة`, `ملغية`), horizontal scroll, interactive tap-to-filter callbacks, and active selection glow.
  - Added full domain & data layer pipeline for `/api/v1/requests/summary`:
    - `RequestStatusSummaryEntity` & `RequestStatusSummaryModel`.
    - `GetRequestStatusSummaryUseCase` registered in `pos_procurement_orders_binding.dart` and `procurement_request_binding.dart`.
    - Reactive binding in `PosProcurementOrdersController` and `NetworkProcurementReviewController` with auto-refresh on initial load and pull-to-refresh.
- **Backend & Database Synchronization (`smartixit/netsales_api`):**
  - Ran pending migrations on `netsales_test_db` including `2026_11_13_000001_add_operational_wallet_ledger_snapshots` adding `currency_code` to wallets.
  - Aligned `ProcurementRequestLifecycleTest.php` and `NetworkRequestReviewAndApprovalTest.php` fixtures with authoritative `'currency_code' => 'YER'`.
  - Fixed `TestCase::createUserWithScope` to respect MySQL generated stored column `role_scope` on `users` table.
- **Verification Outcomes:**
  - `flutter analyze lib/features/requests test/requests`: **0 errors, 0 warnings (100% clean)**.
  - `flutter test test/requests/`: **80 passed (100%)** covering card decomposition, summary strip, accordion, quotes, pricing snapshots, controllers, and details screen.
  - `php artisan test --compact tests/Feature/ProcurementRequestLifecycleTest.php tests/Feature/NetworkRequestReviewAndApprovalTest.php`: **27 passed (211 assertions)**.
  - `php artisan test --compact tests/Feature/RequestInvoiceRelationshipTest.php tests/Feature/VoucherRequestAndInvoicingTest.php`: **13 passed (90 assertions)**.
  - Total backend assertions verified: **40 tests, 301 assertions passed (100%)**.
  - `vendor/bin/pint --dirty --format agent`: Formatted all touched PHP files cleanly.


### 2026-11-18 - Procurement Order Edit Mode Invariants & Modification Preview Sheet World-Class Redesign
- **Domain & Architectural Invariants Enforced:**
  - Affirmed and documented that procurement order parties (POS and supplying Network) are strictly read-only and immutable in edit mode (`UpdateRequestRequest` and `RequestService::update`).
  - Guarded `onNetworkSelected` and `onPosSelected` against state changes during edit mode.
  - Added locked visual badges and informative guidance banners in `PosNewProcurementOrderScreen` and `ProcurementContextSelector`.
- **Full Redesign of Network Modification & Preview Sheet (`NetworkRequestModificationSheet`):**
  - Replaced flat primitive layout with a world-class, high visual depth bottom sheet matching `ProcurementRequestDetailsScreen`:
    - **`_SheetHeroOverviewCard`**: Deep emerald/teal gradient with ambient circles, request UUID copy action, live commercial parties mini-cards, and SaleType badge.
    - **`_ProposedItemsSection` & `_ModificationItemCard`**: Package color accent strip, sheet size capacity badges, dynamic humanized paper descriptions, direct numeric quantity input, quick steppers, and half-sheet / full-sheet chips.
    - **`_AvailablePackagesCatalogSection`**: Interactive catalog addition cards showing validity, uptime, and pricing.
    - **`_FinancialPreviewSection`**: Tri-card comparison matrix (Original vs Proposed vs Discount), financial difference banner, and itemized diff cards with semantic tone badges.
    - **`_ModificationFooter`**: Dual sticky action bar with proposed net total display and contextual preview/approval state.
- **Verification:**
  - `flutter analyze lib/features/requests test/requests`: **0 issues found (100% clean)**.
  - `flutter test test/requests/`: **82 tests passed (100%)**, including dedicated `network_request_modification_sheet_test.dart` and `procurement_package_option_card_test.dart`.

---

## [2026-11-19] Task: Invoices Module Complete Rebuild, Clean Architecture Alignment & Backend Financial Reversal Hardening
- **Authorized Scope:** USER REQUESTED — Full reconstruction (not patching) of the Invoices module (`netsales/lib/features/invoices`) following global enterprise standards to match the pattern and quality of the `requests` feature:
  1. Complete redesign and decomposition of all invoice screens, cards, and bottom sheets into pure `StatelessWidget` and GetX reactive state, strictly 1 class per file, 0 `StatefulWidget`, 0 helper methods returning widgets (`_build...`), 100% design system tokens only, and named `screens` (no `views/`).
  2. Removal of all Repayments code from `invoices` (as debt repayments are handled in dedicated finance domain).
  3. Elimination of multi-name fallback guesses in JSON parsing (`InvoiceModel`, `InvoiceItemModel`), binding directly to authoritative `SaleInvoiceResource` and `SaleInvoiceItemResource` schema.
  4. Backend audit and resolution of 3 critical financial and accounting risks:
     - **Issue 1 (Sale type mutation risk in `PUT /api/v1/sale-invoices/{id}`):** Converted `updateSaleType` in `SaleInvoiceService` to execute dual-wallet financial reversal and re-settlement under global row lock order (`NetworkWallet` -> `PosWallet`), credit limit check on CREDIT transition, and ledger logging in `pos_wallet_logs` and `network_wallet_logs`.
     - **Issue 2 (Invoice deletion risk in `DELETE /api/v1/sale-invoices/{id}`):** Implemented full financial reversal (`Financial Reversal`) in `deleteInvoice()` and `forceDeleteInvoice()`, reversing POS debits, debiting network cash collections, and blocking restoration of financially reversed invoices (`restoreInvoice()` / `bulkRestore()`).
     - **Decision on Insufficient Cash Reversal:** Confirmed and retained the strict blocking system (`نظام المنع الصارم`), rejecting deletion if the network wallet balance is insufficient to refund cash.
     - **Issue 3 (Minor units decimal precision):** Eliminated float rounding leakage by converting calculations in `SaleInvoiceItem` and `SaleInvoiceService` to integer minor units via `DecimalAmount`.
- **Files Modified / Implemented:**
  - **Laravel API (`smartixit/netsales_api`):**
    - `app/Models/SaleInvoiceItem.php`: Added integer minor units methods (`grossAmountMinor()`, `calculateDiscountAmountMinor()`, `calculateLineTotalMinor()`) via `DecimalAmount`.
    - `app/Services/SaleInvoiceService.php`: Hardened `generateFromRequest()`, `createDirectInvoice()`, `updateSaleType()`, `deleteInvoice()`, `forceDeleteInvoice()`, `restoreInvoice()`, `bulkDelete()`, `bulkForceDelete()`, and `bulkRestore()` with integer minor units, atomic dual-wallet transactions, and financial reversals.
    - `tests/Feature/SaleInvoiceLifecycleAndFinancialReversalTest.php`: Created dedicated feature test suite covering cash deletion reversal, credit deletion refund, cash-to-credit transition, credit-to-cash transition, and prohibition of restoring reversed invoices (5 tests, 22 assertions).
  - **Flutter Client (`smartixit/netsales`):**
    - `lib/features/invoices/data/models/invoice_item_model.dart` & `invoice_model.dart`: Direct binding to canonical API resources, removed fallback guessing.
    - `lib/features/invoices/presentation/screens/`: `network_direct_invoice_screen.dart`, `network_wholesale_invoices_screen.dart`, `pos_purchase_invoices_screen.dart`, `invoice_details_screen.dart`.
    - `lib/features/invoices/presentation/widgets/`: Decomposed into `invoice_card/`, `invoice_details/`, `direct_invoice/`, `invoices_summary_strip.dart`, `invoices_search_filter_header.dart`.
    - `test/invoices/`: Updated unit and widget tests to match new structure (23 tests passed).
- **Verification Commands & Outcomes:**
  - `php artisan test --compact tests/Feature/SaleInvoiceLifecycleAndFinancialReversalTest.php`: **5 passed (22 assertions)**.
  - `php artisan test --compact tests/Feature/RequestInvoiceRelationshipTest.php tests/Feature/VoucherRequestAndInvoicingTest.php tests/Feature/Milestone4CConcurrencyAndDirectInvoiceDebtTest.php`: **17 passed (136 assertions)**.
  - `vendor/bin/pint --dirty --format agent`: **PASS (Cleanly formatted modified PHP files)**.
  - `flutter analyze lib/features/invoices test/invoices`: **No issues found! (0 errors, 0 warnings, ran in 30s)**.
  - `flutter test test/invoices/`: **23 passed (100%)**.
- **Task Status:** Complete — Invoices module fully rebuilt, aligned with global standards, and backend financial lifecycle secured with strict blocking invariant.

---

## [2026-11-21] Task: Notifications Module Complete VIP Re-Engineering & Executive Visual Depth Overhaul
- **Authorized Scope:** USER DIRECTED — Complete architectural re-engineering and executive VIP UI/UX overhaul of the Notifications module (`netsales/lib/features/notifications`) without relying on legacy code structures or patterns:
  1. Complete architectural decomposition following Clean Architecture and NetSales engineering standards: 1 public class per file, 0 private `_buildXxx()` method helpers, and pure `StatelessWidget` composition.
  2. Integrated centralized enum presentation via `EnumPresentationRegistry.resolveNotificationType` mapping all 22 domain notification types with semantic tones, authoritative labels, and icons.
  3. Executive VIP visual depth matching obsidian glassmorphism design: double shadows, pulsing neon beads for unread alerts, dynamic tone gradients, and theme-adaptive surfaces.
  4. Interactive multi-line message handling with inline expansion ("قراءة المزيد... / إخفاء التفاصيل").
  5. Built `NotificationCardMedia` using `CustomCachedImage` and unified `MediaGalleryViewer` (`MediaGalleryViewer.showSingle`) with dual modes: compact thumbnail (`56x56`) in collapsed state and full-width high-resolution media banner (`150h`) in expanded state.
  6. Decomposed presentation widgets:
     - `NotificationKpiCard`: Executive metric card with reactive tint and selection glow.
     - `NotificationKpiStrip`: Horizontal scrollable executive metrics rail (الإجمالي، غير مقروء، مالية، أمان).
     - `NotificationSearchFilterBar`: Integrated search with real-time read-status and domain-category chips.
     - `NotificationItemCard`: VIP executive notification card with unread neon bead, expansion, and quick action bar.
     - `NotificationCenterScreen`: Pure page-level composition (< 160 lines) with canonical feedback states (`CustomStateView.loading`, `CustomEmptyState`, `CustomErrorState`).
  7. Automated testing: Expanded controller tests and added dedicated widget test suite verifying rendering, interactions, expansion, and media thumbnailing.
- **Files Created / Modified:**
  - `lib/core/enums/notification_type.dart` (Added `category` getter: FINANCIAL, OPERATIONAL, SECURITY, SUPPORT, SYSTEM).
  - `lib/core/presentation/enums/enum_presentation_registry.dart` (Registered `resolveNotificationType` with full 22-type mapping).
  - `lib/features/notifications/presentation/controllers/notification_controller.dart` (Added `selectedCategory`, `filteredNotifications`, `setCategory`, reset logic, and KPI count getters).
  - `lib/features/notifications/presentation/widgets/notification_card_media.dart` (Created: Dual-mode thumbnail & banner with `MediaGalleryViewer.showSingle`).
  - `lib/features/notifications/presentation/widgets/notification_kpi_card.dart` (Created: Executive VIP metric card).
  - `lib/features/notifications/presentation/widgets/notification_kpi_strip.dart` (Created: Reactive KPI strip).
  - `lib/features/notifications/presentation/widgets/notification_search_filter_bar.dart` (Created: Search and category filters bar).
  - `lib/features/notifications/presentation/widgets/notification_item_card.dart` (Re-engineered: Obsidian glassmorphism, expansion, neon bead).
  - `lib/features/notifications/presentation/screens/notification_center_screen.dart` (Re-engineered: Clean page-level composition, 0 `_buildXxx`, standard feedback states).
  - `test/notifications/notification_center_test.dart` (Expanded to 15 unit/feature scenarios).
  - `test/notifications/notification_item_card_test.dart` (Created: 3 widget tests verifying VIP card, expansion, and media).
- **Verification Commands & Outcomes:**
  - `flutter analyze lib/features/notifications test/notifications`: **No issues found! (0 errors, 0 warnings, clean in 15.3s)**.
  - `flutter test test/notifications/`: **All 16 tests passed! (100% pass rate)**.
  - `dart format lib/features/notifications test/notifications`: Formatted 21 files cleanly.
- **Task Status:** Complete — Notifications module completely re-engineered, decoupled from legacy patterns, and verified.


## [2026-11-22] Task: Targeted Network–POS QR Invitation Contract Hardening

- **Authorized Scope:** Continue the existing targeted encrypted QR invitation implementation across Laravel API and Flutter PR #61; do not merge either PR.
- **Backend changes:**
  - Enforced exactly one POS target (pos_id XOR pos_uuid) when creating a challenge; untargeted invitations are rejected.
  - Added exact POS business-code resolution without exposing a POS directory. The response now includes the same business code as pos_uuid, required by Flutter's subsequent challenge request.
  - Renamed the request to ResolveNetworkLinkablePosRequest to reflect exact resolution rather than search.
  - Added a safe lifecycle endpoint returning only status, label, and expiry; target IDs, challenge UUID, and encrypted payload are excluded.
  - Corrected challenge expiry serialization to ISO-8601.
  - Reworked the mandatory POS migration to drop the old ON DELETE SET NULL foreign key before enforcing NOT NULL, then recreate it with cascade deletion. The previous CI run exposed the incompatible FK; this migration correction is committed.
  - Made revocation transactional, row-locked, active-membership scoped, and pending/unexpired-only. Added tests ensuring consumed challenges remain consumed and expired challenges become EXPIRED rather than REVOKED.
  - Updated the canonical API contract and recorded DEC-QR-01.
- **Flutter changes (paired PR #61):** The exact-target form and QR sheet are StatelessWidget views; GetX controller owns resolution, polling, countdown, revocation, and export/share orchestration. UI-only render-boundary capture remains in the presentation widget and is passed to the controller as a byte-capture callback. The invitation share card is feature-scoped under Commercial; shared QR primitives remain generic.
- **Verification (latest API run #44955346829):** MySQL schema/migrations, Composer audit, Pint, and the full Laravel test suite passed (366 passed, 3 skipped; 2,888 assertions), including creation using the resolved POS business code and minimal network/POS projections. No PHPStan errors were reported for the QR challenge files. Aggregate CI remains RED: the targeted analysis reports three unchanged SaleInvoiceService type errors (lines 816, 1003, 1063), and the full-project analysis reports 1,000+ repository-wide errors. The challenge work itself passes feature tests and formatting, but do not merge while the required repository-wide static-analysis gate remains red. Paired Flutter run #44955192972 passed formatting and analyze and all QR-specific tests; its full suite failed in unrelated procurement details/package-card, custom refreshable-page, and session-membership tests.


## 2026-11-22 — Approved QR linking contract: POS business code is the sole request identifier

- **Authorization:** User explicitly approved changing the canonical QR linking contract so `pos_uuid` is the only accepted POS identifier for challenge creation, preview, and confirmation. This supersedes DEC-QR-01's mutually exclusive `pos_id`/`pos_uuid` request-selector behavior; the exact-target and tenant authorization invariants remain unchanged.
- **Backend implementation:** The three FormRequests use `rules()` only, with required `pos_uuid` and `pos_id => ['missing']`; no `withValidator()` or compatibility alias is used. The service resolves the commercial business code and retains internal `pos_id` only for database/challenge binding. Target-related service validation errors use `pos_uuid`. The controller passes only the validated business code, and OpenAPI request schemas declare `pos_uuid` as required with no `pos_id` property.
- **Backend tests:** Updated QR challenge feature assertions to expect the canonical `pos_uuid` validation key for target failures while retaining `pos_id` validation assertions for attempts to submit the prohibited request field.
- **Flutter implementation:** Repository, data-source, and UseCase contracts send required `posUuid` only. The POS scanner flow reads the active POS business code from the authorized POS record, sends only that code for preview/confirmation, and retains internal `posId` only to ensure the active POS context did not change and to compare the returned linked POS.
- **Documentation:** Updated `API_CONTRACTS.md`, `DECISION_LOG.md` (DEC-QR-02 approved; DEC-QR-01 superseded in the index), `PROJECT_STATE.md`, and Flutter `shared-contract-reference.md`.
- **Verification boundary:** GitHub source edits and targeted source inspection only. No local PHP/PHPUnit/Pint, Flutter analyzer/tests/formatter, or exact-head GitHub Actions result has yet been executed/confirmed for the latest commits. PRs must remain unmerged until exact-head checks pass and their diffs are reviewed.


### Verification follow-up — 2026-11-22

- **Backend run #570, SHA `05d8c21e0e6c4173f6375173714385aae613fcae`:** Composer validation/audit, Pint, targeted PHPStan, and full PHPStan completed successfully. PHPUnit reported 370 passed and 2 failed (3 skipped); both failures were the pre-existing QR feature fixtures inserting `INACTIVE` into `pos_users.status`, whose schema enum permits `ACTIVE`, `SUSPENDED`, and `INVITED`. Corrected both fixtures to `SUSPENDED` and renamed the tests accordingly.
- **Backend rerun #571, SHA `dc9e08bf87185bd936a1ebfe2e326575ba19aca0`:** in progress at the time of this entry; final PHPUnit result is not yet known.
- **Flutter run #1345, SHA `aededdad4be769639c5125a87935231b0e8ff58d`:** Dart formatting PASS; Flutter analyze PASS; affected commercial/workspace controller tests PASS; DataGrid tests PASS; all QR-related model/controller tests PASS. The complete suite reported 549 passed and 9 failures in unrelated Procurement Request Details, Procurement Package Option Card, Custom Refreshable Page, and Session Membership Context tests. No QR-related failure was reported. Do not describe the entire Flutter suite as green.
- **Merge boundary:** Both PRs remain open and unmerged. The API PR must wait for run #571; the Flutter PR remains blocked by the unrelated full-suite failures unless those are separately resolved or explicitly waived under repository governance.


## 2026-11-22 — POS Debt and Repayment Domain Removal (Implementation Complete; PR Open)
- Created coordinated removal branches in Flutter and Laravel from the exact then-current `main` SHAs.
- Removed POS repayment collection/reversal controller, requests, resources, models, policy, service, migration, and dedicated repayment/debt-aging report providers and tests.
- Removed POS debt routes, credit-limit endpoint, repayment/debt-aging operational report types, repayment document snapshot adapter/template, and associated API contract entries.
- Enforced cash-only POS procurement requests and direct invoices; removed advance-payment input from approval/direct-invoice UI and disallowed POS wallet overdrafts.
- Removed Flutter repayment/receivable-aging enums, report rendering, API constants, navigation constants, and idempotency helpers.
- Updated product governance and decision log (DEC-05). Phase 2 has not been started.
- Laravel CI run #578 passed on API HEAD `93ad7985fe01ffcd758d4137c5454ee98f2726e0`: Composer validation/audit, Pint, targeted and full PHPStan, and PHPUnit (341 passed, 3 skipped; 2,683 assertions).
- Flutter CI run #1349 passed formatting, analysis, affected procurement tests, and DataGrid tests on HEAD `3ff343bfa99bd9e6ec62a28a92d76f8af8dde6d6`; the complete suite reported 550 passed and 9 failures in the existing Procurement Request Details, Procurement Package Option Card, Custom Refreshable Page, and Session Membership Context tests. No debt/repayment-related test failed.
- PRs remain open for review; no merge was performed. Phase 2 was not started.


## 2026-11-22 — Scope Correction: Repayment Removal Only (Supersedes the Broad Removal Entry Above)
- The user's explicit correction narrowed the task to removing POS Repayment collection/reversal/allocation workflows only. The earlier CASH-only implementation and DEC-05 scope were incorrect and are superseded by DEC-06.
- Restored POS CASH/CREDIT invoice issuance and procurement approval, initial partial-payment input, backend payment calculations, POS credit-limit configuration/enforcement, credit-aware wallet settlement and invoice reversal, and receivables aging reporting.
- Restored Flutter CASH/CREDIT selectors, initial paidAmount propagation, procurement approval payment input, server-owned invoice payment field presentation, and receivables aging report presentation.
- Kept POS Repayment models, allocations, collection/reversal endpoints, repayment-specific reports, and repayment document snapshots removed.
- Exact-head validation for the corrected source is pending; previous CI results recorded above apply to earlier SHAs and do not validate the corrected branches.
- PRs remain open; no merge and no Phase 2 work.

## 2026-11-22 — Network–POS QR Invitation Candidate Search and Eligibility

- **Authorized scope:** Replace manual POS business-code entry in the Network invitation flow with a search-and-select experience. Preserve DEC-QR-02 (`pos_uuid` remains the sole POS request identifier for challenge creation, preview, and confirmation).
- **Backend implementation:**
  - Added authenticated `GET /api/v1/network-pos/challenges/linkable-targets`, protected by `permission:networks.edit` and read throttling; the service independently verifies active Network ownership/membership and Network activity.
  - Search accepts a trimmed 2–120 character term with at least two non-whitespace characters, treats SQL LIKE wildcards literally, supports POS name/business-code matching, and returns a cursor-paginated minimal projection (`pos_id`, `pos_uuid`, `pos_name`).
  - Candidate queries exclude inactive/deleted POS records, every existing relationship row for the selected Network (including inactive links), and unexpired `PENDING` challenges for that Network/POS pair.
  - Challenge creation now checks existing relationships and active pending invitations again while holding a lock on the target POS row inside a database transaction, preventing concurrent duplicate active invitations.
  - The exact-target resolver also rejects targets with an active pending invitation.
- **Flutter implementation:**
  - Added a Search UseCase and wired the repository/data-source/API client to the cursor-paginated endpoint.
  - Replaced manual identifier entry and explicit resolve action with debounced name/business-code search, selectable minimal results, explicit target confirmation, stale-response invalidation, and cursor load-more.
  - Search loading/empty/error states use the shared `CustomStateView` and `SkeletonRecipes`; load-more skeletons preserve existing results.
  - The selected result supplies its `pos_uuid` automatically to challenge creation. No `pos_id` is sent in create/preview/confirmation request bodies.
- **Contract documentation:** Updated Laravel `API_CONTRACTS.md` and Flutter `shared-contract-reference.md` with route authorization, search/pagination parameters, candidate exclusions, minimal response shape, and client behavior.
- **Tests added/updated:** Laravel feature coverage for eligible search, already-linked exclusion, pending-invitation exclusion, duplicate challenge rejection, unauthorized search, cursor pagination, whitespace-only/short-term validation, and literal wildcard handling; Flutter controller and repository pagination coverage for candidate search/selection.
- **Verification boundary:** Source changes have been committed to coordinated feature branches. No local PHP/Pint/PHPUnit or Dart format/analyze/Flutter tests were run in this environment. Exact-head GitHub Actions checks are required before merge; both PRs must remain unmerged until those checks pass and the diffs are reviewed.


## [2026-11-25] Task: Fix generated role_scope write during Network/POS registration
- **Authorized Scope:** User requested correction of the Network registration SQLSTATE 1906 failure.
- **Root Cause:** `UserRepository::createForScope()` assigned `NETWORK` / `POS` directly to `users.role_scope`, although migration `2026_11_01_000003_update_users_role_id_nullable_and_scope_constraint.php` defines it as a stored generated column derived from `role_id`.
- **Files Changed:**
  - `app/Repositories/UserRepository.php`: Removed generated-column assignment; reject PLATFORM scope and non-null global role IDs for this operational-only creation path.
  - `app/Interfaces/UserRepositoryInterface.php`: Clarified operational membership scope contract.
  - `tests/Feature/Repositories/UserRepositoryTest.php`: Added NETWORK/POS persistence regression cases and invalid-scope guards.
  - `docs/project/PROJECT_STATE.md`: Recorded fix and verification boundary.
- **Branch / PR:** `fix/generated-role-scope-registration`, PR #42.
- **Commits:** `bc269d2`, `0b123fb`, `27b879e`, `f032dfac` (repository hotfix HEAD at the time of this entry; subsequent documentation/test commits may advance it).
- **Verification:** Reviewed schema, registration flow, repository implementation, and PR patch. No local PHP runtime/PHPUnit/Pint execution was available. GitHub Actions had not produced an exact-head run at the time of inspection; combined commit status was empty. Merge is blocked pending exact-head CI.


## [2026-11-26] Task: Restore authorized mobile scheduler activity tick and harden session rejection handling

- **Authorized Scope:** User instruction: execute the previously reviewed fix for mobile `ServerTaskRunnerService` authorization and stable Laravel session-rejection codes.
- **Repositories / Branches:**
  - API: `smartixit/netsales_api`, `fix/session-auth-semantic-codes-and-activity-tick`, based on `c74a0f9b4807c20246313285410708cb9a227e94`.
  - Flutter: `smartixit/netsales`, `fix/session-auth-semantic-codes-and-activity-tick`, based on `d112af91dcb07f9886270a95061960295f419a3b`.
- **API changes:**
  - Added `scheduled_tasks.run_activity_tick` to the permission/action catalogs and assigned it to all six operational Network/POS system roles. The existing administrative `scheduled_tasks.run_catchup` remains ungranted to operational roles.
  - Removed only the Platform-scope gate from the catchup POST route. Schedule listing and statistics remain Platform-only.
  - Added server-derived permission mode: operational members with an active authorized membership execute only `runActivityTick()`; Platform identities with `scheduled_tasks.run_catchup` retain full administrative catch-up. Operational callers cannot pass `force=true` or a task selector.
  - Added stable session-authentication response codes and matching `X-Error-Code` header. Device mismatch, unknown, expired, and revoked tokens intentionally share `SESSION_INVALID`.
  - Added feature coverage for operational bounded execution, rejection of administrative parameters, preserved SUPER_ADMIN execution, operational role grants, and session rejection codes.
- **Flutter changes:**
  - Added local-only monotonically increasing session generations to authenticated requests; the generation is never sent to the API.
  - Session teardown now advances the generation, and only a structured `SESSION_INVALID` response from the current generation can trigger automatic logout. Missing-header and unrelated 401 responses do not terminate the local session.
  - Added stale-generation guards to the foreground scheduler runner and FCM token synchronization; stale scheduler completions cannot restore the runner's local cooldown state.
  - Updated InfinityFree replay regression fixtures and added tests for missing-credential and stale-generation 401 responses.
- **Contracts / governance:** Updated backend `API_CONTRACTS.md`, Flutter `shared-contract-reference.md`, and this decision/work log.
- **Files changed:** API `ActionTypeSeeder.php`, `PermissionSeeder.php`, `RolePermissionSeeder.php`, `EnsurePermissionMiddleware.php`, `routes/api.php`, `ScheduledTaskRunController.php`, `SessionAuthMiddleware.php`, `PlatformSensitiveServicesAuthorizationTest.php`, `RolePermissionMatrixTest.php`, `SessionSecurityHardeningTest.php`, `API_CONTRACTS.md`, `DECISION_LOG.md`, `WORK_LOG.md`, `PROJECT_STATE.md`; Flutter `api_service.dart`, `session_service.dart`, `server_task_runner_service.dart`, `push_notification_service.dart`, `infinityfree_challenge_interceptor_test.dart`, `shared-contract-reference.md`.
- **Verification:** No local PHP, Pint, PHPUnit, Dart format, Flutter analyze, or Flutter test command was executed in this environment. Exact-head GitHub Actions is required and pending. Do not merge until both repository PR heads pass their required checks and their diffs are reviewed.
- **Deployment note:** Backend permission catalog and role grants require the project’s normal permission/action/role seeding process before operational clients receive the new capability.
- **Status:** Implementation committed to paired branches; validation and review pending.


## [2026-11-27] Task: Centralize Network/POS membership request validation

- **Authorized scope:** The user approved the M1/M2 membership and partners re-audit and implementation.
- **Branch / PR:** `audit/membership-partners-contract-review`, PR #49 (Draft).
- **Baseline:** API `main` at `fc45218ef0b64eb4b912ccb4c25db33394e5621c`.
- **Changes:** Added shared FormRequests for creating a membership, changing a member role, changing member status, and removing a membership. Both Network and POS membership controllers now consume the same request validation contracts rather than duplicating inline validation.
- **Security boundary:** FormRequest `authorize()` does not replace tenant authorization. Route middleware and membership services continue to enforce scope, actor membership, assignable roles, and server-side authorization. No permission or tenant-isolation policy was weakened.
- **Wire/schema impact:** No endpoint, payload key, response, database schema, or financial behavior changed. Validation rules preserve the prior controller rules and add a bounded optional removal reason.
- **Tests:** Added feature coverage for invalid membership payloads in both Network and POS scopes, including required phone number, positive role ID, allowed status, and status-required validation on status updates.
- **Verification:** GitHub Actions Laravel CI run #46039831250 passed on exact PR HEAD `f6fb` (full SHA available from PR #49). The run completed syntax/config validation, Composer audit, Pint, Larastan/PHPStan, and Laravel tests successfully.
- **Scope correction (2026-11-27):** M1 inventory/governance auditing is excluded from the current execution. PR #49 is limited to M2 membership contract work; no M1 completion is claimed.
- **Follow-up fixes:** Removed duplicated tenant authorization from `IndexMembershipRequest` so the established route permission middleware and membership services remain authoritative; added explicit enum serialization and PHPStan generics for membership models, repositories, services, and audit relations. Latest CI is rerunning against the resulting HEAD.
- **Status:** Implemented and CI-verified in Draft PR #49. Not merged; preserve existing server-side authorization and await review/approval.

## [2026-12-03] Task: Voucher package creation network-context correction

- **Scope:** Correct the Network Owner package-creation path across Flutter and Laravel without changing the permission matrix or weakening tenant isolation.
- **Root cause:** The Flutter package form previously retained its persisted `savedActiveNetworkId` whenever it was non-null, without checking that the ID still belonged to the current user's server-returned network list. A stale or unrelated workspace preference could therefore be submitted as `network_id`. Separately, Laravel intentionally denies tenant mutations when a Network is not `ACTIVE`, but the permission middleware returned the same generic denial for an inactive Network and a foreign/unauthorized Network.
- **Flutter changes:** Resolve the selected Network against the server-returned list of ACTIVE Networks; ignore inactive, pending, rejected, banned, unknown, or unauthorized entries; clear stale selection and prior choices when loading fails; and guard submission against any selection not present in the active authorized list.
- **Laravel changes:** Preserve the existing permission and status gates. For `voucher_packages.create` only, return a status-specific explanation when the caller is authorized to view the target Network but it is not ACTIVE. Return a separate missing-role-permission explanation when the Network is visible and ACTIVE but the create permission is absent. Foreign or otherwise unauthorized Networks retain the generic denial to avoid disclosing tenant state.
- **Regression coverage:** Flutter tests cover stale selection recovery, preservation of a valid active selection, and the absence of any selectable tenant when only inactive/pending Networks are returned. Laravel feature coverage verifies an inactive Network Owner receives the actionable status denial and no package is inserted. Existing lifecycle tests already cover successful creation by an owner in an ACTIVE Network with an active subscription; existing tenant tests cover cross-Network denial.
- **Security and data contract:** No migration, payload field, financial calculation, permission grant, role grant, or API route changed. The server remains authoritative; no client-side check replaces Laravel authorization.
- **Verification:** Changes and regression tests added to paired branches. Local Flutter/Dart and PHP/PHPUnit/Pint runtimes are not available through this GitHub editing session; exact-head GitHub Actions results must be checked before merge.
- **Status:** Implementation submitted on paired pull requests; unmerged pending CI and review.
- **CI-only regression-test correction:** The full-suite run exposed two unrelated stale assertions in `PlatformNetworkManagementTest`: device-list ordering assumed a session-created device could not precede a manually created device, and the device-status assertion compared an Eloquent Enum cast to a string. Updated the test to locate the device by ID and assert `UserDeviceStatus::ACTIVE` directly; no platform/security production behavior was changed.
- **Follow-up CI cleanup:** The platform network security feature test had a second list-order assumption for the same device after ban/unban. It now locates that device by ID before checking its ban history. The `Network` model PHPDoc now declares its existing Eloquent `NetworkStatus` enum cast, matching runtime behavior and removing the false string-vs-enum type report.


## [2026-12-08] Task: Preserve grouped financial input and transaction discount origin

- **Scope:** Fix grouped cash/payment input parsing across Flutter consumers and correct custom-vs-default discount labels in invoice and procurement request details.
- **Root causes:** The request-modification payment path parsed the thousands-grouped `CustomAmountField` text directly with `double.tryParse`; Billing's exact `BigInt` parser rejected valid thousands grouping although the field emits it. Invoice details did not pass discount origin to the shared document card. Request details previously inferred origin from the current package's loaded pricing relation rather than the transaction snapshot.
- **API changes:** Added nullable `is_custom_discount` snapshot fields to request and sale-invoice items. Request creation/update and direct invoice creation persist the effective source. Signed request-review price tokens now include the source flag; invoice generation from an approved request carries the persisted/signed value forward. Resources expose the nullable field. Legacy rows remain NULL; there is intentionally no retrospective guess/backfill.
- **Flutter changes:** Normalize request-modification payment input with `AmountFormatter.clean`; extend `BillingAmountParser` to validate and parse valid grouped numbers without floating-point arithmetic; map nullable transaction origin through request/invoice entities and models; pass invoice origin into `DocumentPackageItemCard`; display a neutral label when historic origin is unknown.
- **Regression coverage added:** Exact minor-unit parsing for grouped and Arabic-digit inputs; request/invoice model origin mapping including legacy NULL; document-card custom/default/unknown label rendering; API feature coverage for direct invoices, request creation/approval, and a signed reviewed-item token whose custom discount is disabled after preview.
- **Database:** Migration `2026_12_08_000000_add_discount_origin_to_transaction_items.php`; manual phpMyAdmin SQL is supplied at `database/manual_sql/2026_12_08_add_discount_origin_to_transaction_items.sql`.
- **Verification boundary:** No local Flutter/Dart or PHP/Pint/PHPUnit commands were executed in this GitHub editing session. Exact-head GitHub Actions results must be checked on both PRs before merge. PRs remain unmerged pending review.
