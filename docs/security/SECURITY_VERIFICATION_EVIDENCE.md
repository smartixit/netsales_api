# NetSales Security Verification — Initial Evidence Log

**Phase:** NetSales Security Verification & Adversarial Testing  
**Baseline backend SHA:** 4312d4aba1932f330da74504f13f9ab4538da63f  
**Baseline Flutter SHA:** 82fd871e8d5954d6730766334adf420a18b86c1e  
**Status:** In progress — source review and adversarial tests added. Laravel CI run 46502994640 completed against the earlier PR commit: the new `SecurityAdversarialVerificationTest` passed; full Laravel test command completed but the aggregate quality gate failed on the previously excluded `UserSeederTest` failure. The later POS IDOR test commit is not covered by that run.

## Backend source-review observations

- Encryption middleware validates a client public key before calling downstream middleware/controller code for non-exempt routes.
- Query/body bypass values are not consulted by the middleware.
- Client bypass header is accepted only in active PHPUnit runtime or local + debug mode; production/staging do not meet those conditions.
- Embedded/header client public-key mismatch is rejected before downstream execution.
- File exemption currently matches GET/HEAD under `api/v1/files/*`. The API declares two matching routes: public media and signed file streaming. The file gateway service is responsible for public-media and signed-file access checks; route-level authorization still requires dedicated integration coverage.
- Existing automated tests already cover missing/malformed/low-order keys, query bypass, production bypass header, conflicting embedded/header keys, and some file exemption behavior. New tests extend body bypass, bypass truthy variants, low-order preflight, and method/path boundary checks.
- Existing session tests cover device mismatch and stable session rejection codes. Existing idempotency tests cover reservation/completion, replay, changed-payload key reuse, and stale-worker rejection.
- Cross-tenant POS read, unauthorized expense creation, and their no-disclosure/no-side-effect assertions now have dedicated tests. POS update/delete/restore and wallet-specific IDOR matrices remain open.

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
| Financial replay | Existing IdempotencyAndOutboxIntegrityTest covers service lifecycle; route-level financial replay proof remains open | Partial |
| Device mismatch | Existing SessionSecurityHardeningTest | Existing coverage; rerun pending |
| Concurrent session invalidation | Not yet proven by deterministic concurrent integration test | Open |
| File exemption boundaries | New middleware boundary test; FileGateway authorization integration still open | Added; execution pending |
| TLS invalid certificate | Production default source check only; controlled endpoint test required | Manual evidence pending |
| Server public-key substitution | Trust-chain analysis only; controlled substitution test required | Manual evidence pending |
| APK reverse engineering | Build configuration reviewed; no built release APK available | Manual evidence pending |
| Integrity/tamper bypass | No rooted test device or instrumented APK available | Manual evidence pending |

## Important interpretation

A source review or unit test does not establish that the live deployed host has the same configuration. The report must be updated with CI runs tied to the final tested SHAs, plus staging evidence for TLS, file authorization, financial side effects, and modified-client behavior. No overall security pass is claimed.
