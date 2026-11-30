# NetSales Security Verification — Initial Evidence Log

**Phase:** NetSales Security Verification & Adversarial Testing  
**Baseline backend SHA:** 4312d4aba1932f330da74504f13f9ab4538da63f  
**Baseline Flutter SHA:** 82fd871e8d5954d6730766334adf420a18b86c1e  
**Status:** In progress — source review and adversarial tests added. Run 46505556853 (SHA `e276186dc99b3e77eb05e4a5874644b2cf576374`) executed the new encryption, file-gateway, and unauthorized-financial tests successfully; `SecurityTenantIsolationTest` failed only because its initial model snapshot omitted database-default columns, and that test fixture was corrected to compare complete persisted DB rows. The same run's aggregate gate also failed on the pre-existing `UserSeederTest` assertion and unrelated BillingInvoiceService/global PHPStan errors. Run 46506731835 was cancelled when later commits superseded it. Latest PR head is being verified by run 46507199659; no latest-SHA pass is claimed.

## Backend source-review observations

- Encryption middleware validates a client public key before calling downstream middleware/controller code for non-exempt routes.
- Query/body bypass values are not consulted by the middleware.
- Client bypass header is accepted only in active PHPUnit runtime or local + debug mode; production/staging do not meet those conditions.
- Embedded/header client public-key mismatch is rejected before downstream execution.
- File exemption currently matches GET/HEAD under `api/v1/files/*`. The API declares two matching routes: public media and signed file streaming. The file gateway service is responsible for public-media and signed-file access checks; route-level authorization still requires dedicated integration coverage.
- Existing automated tests already cover missing/malformed/low-order keys, query bypass, production bypass header, conflicting embedded/header keys, and some file exemption behavior. New tests extend body bypass, bypass truthy variants, low-order preflight, and method/path boundary checks.
- Existing session tests cover device mismatch and stable session rejection codes. Existing idempotency tests cover reservation/completion, replay, changed-payload key reuse, and stale-worker rejection.
- Cross-tenant POS read and unauthorized expense creation now have no-disclosure/no-side-effect assertions. POS update/delete/restore and wallet-specific IDOR matrices remain open. Private file gateway authorization now rejects orphaned expense/billing paths rather than allowing an unlinked object to pass the tenant check. A critical replay-ordering flaw was also found: global idempotency cache lookup could precede route authentication/authorization. It is now route middleware prioritized after authentication, scopes, permissions, model binding, and policies; two regression tests cover device mismatch and missing tenant permission.

## Mobile source-review observations

- `AppEnvironment` maps unknown APP_ENV values to production and permits bad certificates only in dev.
- `ApiService` installs a permissive bad-certificate callback only when `AppEnvironment.allowBadCertificates` is true. Default production configuration resolves to false.
- `android/app/build.gradle.kts` currently has no release minification/obfuscation configuration and the release signing config references the configured release keystore, with a repository comment indicating debug signing was previously used for local release runs. Actual APK signing and release artifact must be inspected.
- The app synchronizes server public keys over HTTPS using the platform TLS stack; the retrieved public keys are cached. The endpoint response itself does not currently demonstrate a separately pinned root of trust for key substitution. TLS trust validation is therefore a critical dependency. A controlled certificate/key-substitution test is still required.
- No APK artifact, Android emulator, rooted device, controlled TLS endpoint, or proxy capture was available through this repository-only execution. APK reverse-engineering, dynamic MITM, and runtime integrity tampering remain manual evidence items.

## Test status matrix

| Case | Automated test/evidence | Status |
|---|---|---|
| Header bypass in production | Existing StrictAsymmetricCryptoTest + new variant test | Added; execution pending |
| Query/body bypass | Existing query test + new body/query test | Added; execution pending |
| Malformed/low-order key before controller | Existing malformed test + new low-order middleware test | Added; execution pending |
| Conflicting header/envelope keys | Existing StrictAsymmetricCryptoTest | Existing coverage; rerun pending |
| POS cross-tenant access | `SecurityTenantIsolationTest::test_changing_pos_id_cannot_read_another_tenants_pos` attacks `GET /api/v1/pos/{victimId}` using a different authenticated tenant; asserts 403, no victim name disclosure, and unchanged victim row | Added; execution pending on latest PR SHA; update/delete/wallet/network nested-route matrix remains open |
| Unauthorized financial mutation | `SecurityFinancialAuthorizationTest::test_user_without_network_permission_cannot_create_expense_or_change_financial_state` attempts a real expense POST against another owner's network; asserts 403 and unchanged expense count, network wallet balance, and wallet-log count | Added; execution pending on latest PR SHA |
| Financial replay | New `SecurityIdempotencyAuthenticationOrderTest` seeds completed replay entries and requires denial for a session/device mismatch and for a valid device lacking tenant permission; IdempotencyMiddleware moved from global API stack to authenticated route middleware after session, scope, permission, binding, and policy authorization. Actual duplicate financial endpoint replay with wallet/invoice/ledger state-diff remains open | Added; latest-SHA execution pending |
| Device mismatch | Existing SessionSecurityHardeningTest plus `SecurityIdempotencyAuthenticationOrderTest` cache-replay attempt using the same session ID from an unbound device | Existing + new test; latest-SHA execution pending |
| Concurrent session invalidation | Existing device-binding test plus new completed-cache replay with mismatched device; true simultaneous expiry/revocation race still requires deterministic concurrent integration test | Partial |
| File exemption boundaries | `SecurityAdversarialVerificationTest` verifies GET/HEAD-only route/method boundaries. `SecurityFileGatewayAuthorizationTest` verifies signed `expenses/` and `billing/` paths without their persisted attachment/proof ownership records are denied; `FileGatewayService` now fails closed on missing/orphaned records. | Added; execution pending on latest PR SHA |
| TLS invalid certificate | Production default source check and `app_environment_security_test.dart` | Flutter source-level test passed in CI; controlled endpoint test pending |
| Server public-key substitution | Trust-chain analysis only; controlled substitution test required | Manual evidence pending |
| APK reverse engineering | Build configuration reviewed; no built release APK available | Manual evidence pending |
| Integrity/tamper bypass | No rooted test device or instrumented APK available | Manual evidence pending |

## Important interpretation

Existing baseline failures intentionally remain untouched: `UserSeederTest` (line 36) and unrelated BillingInvoiceService/global PHPStan findings. A source review or unit test does not establish that the live deployed host has the same configuration. The report must be updated with CI runs tied to the final tested SHAs, plus staging evidence for TLS, file authorization, financial side effects, and modified-client behavior. No overall security pass is claimed.
