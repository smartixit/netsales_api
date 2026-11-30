# NetSales Security Verification — Initial Evidence Log

**Phase:** NetSales Security Verification & Adversarial Testing  
**Baseline backend SHA:** 4312d4aba1932f330da74504f13f9ab4538da63f  
**Baseline Flutter SHA:** 82fd871e8d5954d6730766334adf420a18b86c1e  
**Status:** In progress — source review and first automated regression tests added; tests have not yet been executed in a local runtime.

## Backend source-review observations

- Encryption middleware validates a client public key before calling downstream middleware/controller code for non-exempt routes.
- Query/body bypass values are not consulted by the middleware.
- Client bypass header is accepted only in active PHPUnit runtime or local + debug mode; production/staging do not meet those conditions.
- Embedded/header client public-key mismatch is rejected before downstream execution.
- File exemption currently matches GET/HEAD under `api/v1/files/*`. The API declares two matching routes: public media and signed file streaming. The file gateway service is responsible for public-media and signed-file access checks; route-level authorization still requires dedicated integration coverage.
- Existing automated tests already cover missing/malformed/low-order keys, query bypass, production bypass header, conflicting embedded/header keys, and some file exemption behavior. New tests extend body bypass, bypass truthy variants, low-order preflight, and method/path boundary checks.
- Existing session tests cover device mismatch and stable session rejection codes. Existing idempotency tests cover reservation/completion, replay, changed-payload key reuse, and stale-worker rejection.
- Cross-tenant POS read/update/delete matrix and unauthorized financial-mutation side-effect assertions have not yet been demonstrated by this phase's new tests.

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
| POS cross-tenant access | Existing ownership coverage reviewed; complete hostile-ID matrix not yet established | Open |
| Unauthorized financial mutation | No complete state-diff proof established yet | Open |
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
