# NetSales Security Verification — Initial Evidence Log

**Phase:** NetSales Security Verification & Adversarial Testing  
**Baseline backend SHA:** 4312d4aba1932f330da74504f13f9ab4538da63f  
**Baseline Flutter SHA:** 82fd871e8d5954d6730766334adf420a18b86c1e  
**Status:** In progress — latest completed backend CI run `46515815924` executed against PR head `f6c7bcf7c5c3930c7b5ad7d9a6edd95e2ed178e3`. PHPUnit result: **511 passed, 1 failed**. Security-specific classes passed, including encryption adversarial checks, private file gateway authorization, unauthorized financial side-effect checks, financial replay, idempotency-before-auth/permission checks (including revoked and expired sessions), and cross-tenant POS IDOR. The sole PHPUnit failure remains the explicitly excluded `UserSeederTest` password assertion at line 36. The aggregate gate remains failed because full-repository PHPStan reports pre-existing findings, including unrelated BillingInvoiceService and enum/type/assertion diagnostics. Those unrelated files were not modified. New file-gateway namespace hardening and platform-admin orphan-record regression tests were committed after that run; CI for the current PR head is pending/in progress and must be checked before treating those changes as verified.

## Backend source-review observations

- Encryption middleware validates a client public key before calling downstream middleware/controller code for non-exempt routes.
- Query/body bypass values are not consulted by the middleware.
- Client bypass header is accepted only in active PHPUnit runtime or local + debug mode; production/staging do not meet those conditions.
- Embedded/header client public-key mismatch is rejected before downstream execution.
- File exemption currently matches GET/HEAD under `api/v1/files/*`. The API declares two matching routes: public media and signed file streaming. The file gateway service is responsible for public-media and signed-file access checks; route-level authorization still requires dedicated integration coverage.
- Existing automated tests cover missing/malformed keys, query bypass, production bypass headers, conflicting embedded/header keys, and file exemption behavior. The current adversarial test enumerates all seven canonical small-order Curve25519 u-coordinate encodings from libsodium's X25519 blocklist (orders 1, 2, 4, and 8), asserts each is rejected before downstream execution, and includes a libsodium-generated valid-key positive control. Body bypass, truthy header variants, and GET/HEAD file exemption boundaries are also exercised.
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
| Header bypass in production | Existing StrictAsymmetricCryptoTest + new variant test | PASS in run 46515025758 |
| Query/body bypass | Existing query test + new body/query test | PASS in run 46512243220 |
| Malformed/low-order key before controller | Existing malformed test + adversarial test for all seven libsodium small-order X25519 encodings plus valid-key positive control; all rejection assertions occur before downstream execution | New expanded matrix pending run 46527493292 |
| Conflicting header/envelope keys | Existing StrictAsymmetricCryptoTest | PASS in run 46512243220 |
| POS cross-tenant access | `SecurityTenantIsolationTest::test_changing_pos_id_cannot_read_another_tenants_pos` attacks `GET /api/v1/pos/{victimId}` using a different authenticated tenant; asserts 403, no victim name disclosure, and unchanged victim row | PASS in run 46512243220; update/delete/wallet/network nested-route matrix remains open |
| Unauthorized financial mutation | `SecurityFinancialAuthorizationTest::test_user_without_network_permission_cannot_create_expense_or_change_financial_state` attempts a real expense POST against another owner's network; asserts 403 and unchanged expense count, network wallet balance, and wallet-log count | PASS in run 46512243220 |
| Financial replay | `SecurityFinancialReplayTest` sends the real network-wallet deposit twice with the same idempotency key and asserts the second call is a replay hit with no second balance increase or ledger row. `SecurityIdempotencyAuthenticationOrderTest` also rejects replay before device and tenant permission checks. Middleware is now after session, scope, permission, binding, and policy authorization. | PASS in run 46512243220 |
| Device mismatch | Existing SessionSecurityHardeningTest plus `SecurityIdempotencyAuthenticationOrderTest` cache-replay attempt using the same session ID from an unbound device | PASS in run 46512243220 |
| Concurrent session invalidation | Existing device-binding test plus new completed-cache replay with mismatched device; true simultaneous expiry/revocation race still requires deterministic concurrent integration test | Partial |
| File exemption boundaries | `SecurityAdversarialVerificationTest` verifies GET/HEAD-only route/method boundaries. `SecurityFileGatewayAuthorizationTest` verifies signed `expenses/` and `billing/` paths without persisted attachment/proof ownership records are denied; `FileGatewayService` now fails closed on missing/orphaned records. | PASS in run 46512243220 |
| TLS invalid certificate | Production default source check and `app_environment_security_test.dart` | Flutter source-level test passed in CI; controlled endpoint test pending |
| Server public-key substitution | Trust-chain analysis only; controlled substitution test required | Manual evidence pending |
| APK reverse engineering | Separate Android PR adds a production-configured release APK build, pinned JADX DEX/Java decompilation, manifest/certificate inspection, DEX/libapp.so secret-pattern scan, and short-lived artifact upload | Workflow running on Android PR head `16e342216f6acbd87d8e46ee7ca2e229be08bca1`; artifact review pending |
| Integrity/tamper bypass | No rooted test device or instrumented APK available | Manual evidence pending |

## Additional adversarial hardening in the current PR head

- The signed-file gateway now rejects unknown private-storage namespaces instead of assuming that a valid signed URL makes an arbitrary path authorized.
- Expense attachment and billing proof records must exist before any privileged-user shortcut is considered. Platform administrators no longer bypass the requirement for a persisted attachment/proof ownership record.
- Regression tests cover an unknown signed-file namespace and a platform administrator attempting to fetch an orphaned expense attachment.
- These latest changes are not yet counted as passing; see the current PR-head CI run before closing the evidence item.

## Important interpretation

Existing baseline failures intentionally remain untouched: `UserSeederTest` (line 36) and unrelated BillingInvoiceService/global PHPStan findings. A source review or unit test does not establish that the live deployed host has the same configuration. The report must be updated with CI runs tied to the final tested SHAs, plus staging evidence for TLS, file authorization, financial side effects, and modified-client behavior. No overall security pass is claimed.
