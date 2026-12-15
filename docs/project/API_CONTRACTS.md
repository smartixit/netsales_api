# NetSales — Verified API Contracts & Serialization Standard

## 1. Verified API Serialization Standards
Laravel API endpoints use Eloquent API Resources (`app/Http/Resources/API/V1/`).
Responses provide typed raw values along with translated label fields (`*_label`).

### 1.1 Complete Verified 24-Enum Wire Catalog
The 24 backed PHP Enums (`app/Enums/`) have the following exact canonical wire values:

| # | Enum Class | Backed Type | Exact Wire Values (No Placeholders) | Wire Casing |
|---|---|---|---|---|
| 1 | `RoleKey` | `string` | `'SUPER_ADMIN'`, `'NETWORK_OWNER'`, `'NETWORK_USER'`, `'POS_AGENT'`, `'POS_USER'`, `'SUPPORT_AGENT'`, `'ACCOUNTANT'`, `'NETWORK_ACCOUNTANT'`, `'POS_ACCOUNTANT'` | UPPERCASE |
| 2 | `RoleScope` | `string` | `'PLATFORM'`, `'NETWORK'`, `'POS'` | UPPERCASE |
| 3 | `UserStatus` | `string` | `'ACTIVE'`, `'INACTIVE'`, `'PENDING'`, `'BANNED'` | UPPERCASE |
| 4 | `UserDeviceStatus` | `string` | `'ACTIVE'`, `'INACTIVE'`, `'PENDING'`, `'BANNED'` | UPPERCASE |
| 5 | `DeviceType` | `string` | `'ANDROID'`, `'IOS'`, `'WEB'`, `'WINDOWS'`, `'LINUX'`, `'MAC'`, `'UNKNOWN'` | UPPERCASE |
| 6 | `BanType` | `string` | `'TEMPORARY'`, `'PERMANENT'` | UPPERCASE |
| 7 | `OtpType` | `string` | `'RESET_PASSWORD'`, `'OTP_2FA'`, `'VERIFY_EMAIL'`, `'VERIFY_PHONE'` | UPPERCASE |
| 8 | `NetworkStatus` | `string` | `'ACTIVE'`, `'INACTIVE'`, `'PENDING'`, `'REJECTED'`, `'BANNED'` | UPPERCASE |
| 9 | `PosStatus` | `string` | `'ACTIVE'`, `'INACTIVE'`, `'PENDING'`, `'REJECTED'`, `'BANNED'` | UPPERCASE |
| 10 | `RequestStatus` | `string` | `'PENDING'`, `'APPROVED'`, `'REJECTED'`, `'CANCELLED'` | UPPERCASE |
| 11 | `SaleType` | `string` | `'CASH'`, `'CREDIT'` | UPPERCASE |
| 12 | `InvoicePaymentStatus` | `string` | `'PAID'`, `'PARTIALLY_PAID'`, `'UNPAID'` | UPPERCASE |
| 13 | `PaymentType` | `string` | `'CASH'`, `'BANK'`, `'WALLET'` | UPPERCASE |
| 14 | `WalletOperationType` | `string` | `'DEPOSIT'`, `'WITHDRAW'` | UPPERCASE |
| 15 | `BankAccountType` | `string` | `'CURRENT'`, `'SAVING'`, `'WALLET'` | UPPERCASE |
| 16 | `ProviderSubscriptionStatus`| `string` | `'ACTIVE'`, `'QUEUED'`, `'EXPIRED'`, `'CANCELLED'`, `'SUSPENDED'` | UPPERCASE |
| 17 | `NotificationType` | `string` | `'SALE_INVOICE_CREATED'`, `'SALE_INVOICE_COMPLETED'`, `'SALE_INVOICE_CANCELLED'`, `'VOUCHER_REQUEST_CREATED'`, `'VOUCHER_REQUEST_APPROVED'`, `'VOUCHER_REQUEST_REJECTED'`, `'VOUCHER_REQUEST_CANCELLED'`, `'WALLET_DEPOSIT'`, `'WALLET_WITHDRAWAL'`, `'WALLET_TRANSFER'`, `'SUPPORT_TICKET_CREATED'`, `'SUPPORT_TICKET_REPLIED'`, `'SUPPORT_TICKET_CLOSED'`, `'NETWORK_APPROVED'`, `'NETWORK_REJECTED'`, `'POS_APPROVED'`, `'POS_REJECTED'`, `'SECURITY_LOGIN_ALERT'`, `'SECURITY_DEVICE_BLOCKED'`, `'SECURITY_PASSWORD_CHANGED'`, `'SYSTEM_ANNOUNCEMENT'`, `'GENERAL_INFO'` | UPPERCASE |
| 18 | `SettingCategory` | `string` | `'GENERAL'`, `'FINANCIAL'`, `'SECURITY'`, `'NOTIFICATION'`, `'SUBSCRIPTION'`, `'SYSTEM'`, `'BACKUP'` | UPPERCASE |
| 19 | `ValueType` | `string` | `'TEXT'`, `'INTEGER'`, `'BOOLEAN'`, `'DECIMAL'`, `'JSON'`, `'DATETIME'` | UPPERCASE |
| 20 | `SmsMessageType` | `string` | `'receipt'`, `'payment'`, `'pos_withdraw'`, `'expense'`, `'sale_invoice'`, `'voucher_request'`, `'low_balance'`, `'daily_summary'`, `'monthly_summary'`, `'subscription_expiry'`, `'otp'`, `'admin_broadcast'` | lowercase |
| 21 | `BackupStatus` | `string` | `'QUEUED'`, `'RUNNING'`, `'SUCCESS'`, `'FAILED'` | UPPERCASE |
| 22 | `BackupType` | `string` | `'AUTO'`, `'MANUAL'` | UPPERCASE |
| 23 | `ScheduledTaskStatus` | `string` | `'sent'`, `'completed'`, `'failed'`, `'skipped'` | lowercase |
| 24 | `ScheduledTaskType` | `string` | `'subscriptions_expire_outdated'`, `'subscriptions_notify_expiring'`, `'reports_daily_sms'`, `'reports_monthly_sms'`, `'alerts_low_balance'`, `'backup_auto'`, `'cleanup_user_sessions'`, `'cleanup_expired_otp'`, `'security_lift_bans'`, `'system_prune_logs'` | snake_case |
| 25 | `LinkingChallengeStatus` | `string` | `'PENDING'`, `'CONSUMED'`, `'EXPIRED'`, `'REVOKED'` | UPPERCASE |

---

## 2. Verified Resource Field Names & Discrepancies

| Resource Class | Field Name | Data Type | Backing PHP Enum | Label Provided? | Classification |
|---|---|---|---|---|---|
| `RequestResource` | `status` | `string` | `RequestStatus` | Yes (`status_label`) | True Status Badge |
| `RequestResource` | `sale_type` | `string` | `SaleType` | Yes (`sale_type_label`) | Contextual Chip |
| `SaleInvoiceResource` | `payment_status` | `string` | `InvoicePaymentStatus` | Yes (`payment_status_label`) | True Status Badge |
| `SaleInvoiceResource` | `sale_type` | `string` | `SaleType` | Yes (`sale_type_label`) | Contextual Chip |
| `NetworkResource` | `status` | `string` | `NetworkStatus` | Yes (`status_label`) | True Status Badge |
| `PosResource` | `status` | `string` | `PosStatus` | Yes (`status_label`) | True Status Badge |
| `RoleResource` | `role_key` | `string` | `RoleKey` | Yes (`role_key_label`) | Role Identifier (No scope field) |
| `NetworkWalletLogResource` | `log_operation` | `string` | `WalletOperationType` | Yes (`log_operation_label`) | Direction Indicator |
| `PosWalletLogResource` | `log_operation_type` | `string` | `WalletOperationType` | Yes (`log_operation_type_label`) | Direction Indicator |
| `PosWalletResource` | `accounting_status` | `string` | **None** (Model Method) | Yes (`accounting_status_label`) | Accounting Computed Status |
| `BankAccountResource` | `status` | `boolean` | **None** (Cast as `(bool) $this->status`) | **No** | Boolean Active Flag |
| `NetworkPosResource` | `status` | `boolean` | **None** (Cast as `(bool) $this->status`) | **No** | Boolean Link Status |
| `BackupJobResource` | `status` | `string` | `BackupStatus` | Yes (`status_label`) | Backup Status Badge |
| `BackupJobResource` | `backup_type` | `string` | `BackupType` | Yes (`backup_type_label`) | Contextual Chip |
| `NetworkPosLinkingChallengeResource` | `status` | `string` | `LinkingChallengeStatus` | Yes (`status_label`) | True Status Badge |

---

## 3. Procurement & Debt Routes Verification
- **Request Modification Preview:** `POST /api/v1/requests/{id}/preview-modification` exists. Validates item modifications and returns calculated order preview before approval.
- **POS Repayment routes:** Collection, reversal, repayment listing/detail, and FIFO allocation routes are removed. This does not remove POS CREDIT sales or invoice receivables.
- **POS credit-limit route:** `PUT /api/v1/pos-wallets/{id}/credit-limit` remains supported under the existing authorization policy.
- **Invoice payment contract:** POS invoice creation and procurement approval continue to accept `sale_type: CASH|CREDIT`. Where supported by the endpoint, `paid_amount` is an optional initial payment. Laravel returns authoritative `paid_amount`, `remaining_amount`, `payment_status`, `payment_status_label`, and `is_fully_paid`; clients must not calculate these values.

---

## 4. M4 POS–Network Linking Challenge API Contracts (Targeted QR Workflow)

A Network invitation is always bound to exactly one Network and one specific POS. Public POS directory enumeration and untargeted invitations are prohibited.

### 4.1 Endpoints

| Method | Endpoint | Authorization | Rate Limit | Purpose |
|---|---|---|---|---|
| `GET` | `/api/v1/network-pos/challenges/linkable-targets` | `permission:networks.edit` | `throttle:api-read` | Search cursor-paginated POS candidates eligible for a new invitation in the selected Network |
| `POST` | `/api/v1/network-pos/challenges/resolve-target` | `permission:networks.edit` | `throttle:api-write` | Resolve one exact POS business code in the selected Network; not a directory |
| `POST` | `/api/v1/network-pos/challenges` | `permission:networks.edit` | `throttle:api-write` | Create an encrypted invitation bound to that Network and POS |
| `GET` | `/api/v1/network-pos/challenges/{uuid}` | `permission:networks.view` | `throttle:api-read` | Read only the authorized challenge lifecycle state |
| `POST` | `/api/v1/network-pos/challenges/preview` | `permission:pos.view` | `throttle:api-write` | Validate a scanned payload for the authenticated POS |
| `POST` | `/api/v1/network-pos/challenges/confirm` | `permission:pos.edit` | `throttle:api-write` | Atomically establish the relationship and consume the challenge |
| `DELETE` | `/api/v1/network-pos/challenges/{uuid}` | `permission:networks.edit` | `throttle:api-write` | Revoke a challenge within the caller's authorized Network |

All routes are additionally inside the active `session.auth` boundary.

### 4.2 Search eligible POS targets

`GET /api/v1/network-pos/challenges/linkable-targets`

Query parameters:
- `network_id` (`integer`, required): the Network issuing the invitation.
- `search` (`string`, required): trimmed POS name or commercial business code; 2–120 characters with at least two non-whitespace characters. SQL LIKE wildcard characters are treated literally.
- `per_page` (`integer`, optional): 1–30, default 15.
- `cursor` (`string`, optional): opaque Laravel cursor, maximum 2,048 characters.

The endpoint is protected by the active session and `permission:networks.edit`; the service independently verifies active Network ownership or active membership and Network status. It is not an unrestricted POS listing endpoint.

Only active, non-deleted POS records are candidates. A POS is excluded when any relationship row already exists between it and the selected Network, regardless of whether that relationship is currently active or suspended. A POS is also excluded while that same Network has an unexpired `PENDING` QR challenge targeting it. Search is performed server-side against `pos_name` and `pos_uuid`, and results use cursor pagination.

The response is a cursor-paginated collection of `NetworkLinkablePosResource`; each candidate exposes only:
- `pos_id` (`integer`): internal response-only consistency value.
- `pos_uuid` (`string`): commercial business code used by the create-challenge request.
- `pos_name` (`string`).

No POS phone, owner identity, email, address, credentials, or administrative metadata is exposed. Flutter must debounce search, discard stale responses when the query or selected Network changes, and load additional results without replacing already loaded results.

### 4.3 Resolve one exact POS target

`POST /api/v1/network-pos/challenges/resolve-target`

Request (`ResolveNetworkLinkablePosRequest`):
- `network_id` (`integer`, required): the Network issuing the invitation.
- `pos_uuid` (`string`, required): the POS commercial business code, format `POS-YYMM-00001-AB12`. It is not a generic RFC UUID.

The service verifies the caller's active Network ownership/membership, Network activity, exact POS identity, POS activity, and absence of an existing relationship or active pending challenge for that Network.

Response (`NetworkLinkablePosResource`) exposes only the same minimal fields described in §4.2. It must not expose POS phone, owner identity, credentials, or a directory of other POS records.

### 4.4 Create a targeted challenge

`POST /api/v1/network-pos/challenges`

Request (`CreateNetworkPosLinkingChallengeRequest`):
- `network_id` (`integer`, required).
- `pos_uuid` (`string`, required): the POS commercial business code in the exact format above.
- `pos_id` is not an accepted request field. Supplying it is invalid, whether alone or together with `pos_uuid`.
- `duration_minutes` (`integer`, optional, default 15, range 5–60).

**Canonical identifier decision (DEC-QR-02):** `pos_uuid` is the only POS identifier accepted by the create, preview, and confirmation request contracts. It is the formatted POS commercial business code, not an RFC UUID. Internal `pos_id` remains an implementation/database identifier and may appear in narrowly scoped response projections where required for consistency checks; it must never be sent as a request selector for this workflow.

The server resolves `pos_uuid` to the internal POS record, then independently revalidates Network authorization, active POS status, and that the POS is not already linked to the Network. The encrypted payload binds version, operation, challenge UUID, Network ID, internal POS ID, nonce, and exact expiry epoch. The challenge row must always have a non-null `pos_id`; deleting the target POS cascades to its challenges.

Response (201, `NetworkPosLinkingChallengeResource`):
- `challenge_uuid`: challenge reference.
- `payload`: asymmetrically sealed envelope prefixed with `NTS_LINK_V1_`.
- `network_id` and `pos_id`: server-side binding values; `pos_id` is response-only and is not a request selector.
- `status`: `PENDING`; `status_label`: localized label.
- `expires_at`: ISO-8601 timestamp with timezone offset.
- Nested `network` projection contains only `network_id` and `network_name`.
- Nested `pos` projection contains only `pos_id`, `pos_uuid`, and `pos_name`.
- Do not embed the general NetworkResource or PosResource here; those expose owner identity, phone, email, address, logos, and administrative metadata unrelated to challenge creation.

### 4.5 POS preview and confirmation

- Preview request accepts `payload` and required `pos_uuid` (the authenticated POS commercial business code). `pos_id` is rejected as an unknown/forbidden request selector, even if `pos_uuid` is also supplied.
- Confirmation request accepts `challenge_uuid` and required `pos_uuid`. `pos_id` is rejected in the same way.
- The server decrypts and verifies all bound values, expiry, nonce, Network, and target POS. It checks POS activity, active POS ownership/membership, and absence of an existing relationship.
- `is_targeted` is always `true`; an invitation for another POS must be rejected.
- Confirmation rechecks the same target binding and active POS ownership/membership inside the transaction, then consumes the challenge under row lock. Replays, missing/invalid business codes, inactive memberships, and cross-POS confirmations are rejected.
- Service-layer validation errors that identify the target POS use the `pos_uuid` field key. The `pos_id` validation error is reserved for attempts to submit the prohibited request field.
- The POS preview resource may contain the verified Network and POS details needed for the user confirmation screen; the Network-side status resource must never return the encrypted payload or target identifiers.

### 4.6 Safe challenge status and revocation

`GET /api/v1/network-pos/challenges/{uuid}` returns only:
- `status`: one of `PENDING`, `CONSUMED`, `EXPIRED`, `REVOKED`.
- `status_label`.
- `expires_at`: ISO-8601 timestamp with timezone offset, or `null`.

The response must omit `payload`, `challenge_uuid`, `network_id`, `pos_id`, nonce, and all encrypted/internal fields. Only the owning Network or an active member with the Network view permission can read it. A pending challenge whose expiry has elapsed is marked `EXPIRED` before serialization.

Revocation is limited to the challenge's Network owner or an active Network member authorized by the Network edit permission. The service must not accept cross-Network challenge references.

### 4.7 Timestamp and security notes
- The challenge `expires_at` fields use ISO-8601 serialization so the Flutter client can preserve the exact timezone instant when parsing with `DateTime.tryParse()`.
- The encrypted payload `exp` is an integer Unix epoch timestamp; server verification compares it to the persisted challenge expiry.
- A QR image contains only the encrypted payload. Internal challenge/network/POS IDs, nonce, and secret material must not be printed in the invitation card.
- A challenge is never a general Network invitation: both Network and POS are mandatory at creation and persist as a single-target binding.

---

## 5. Platform Dashboard Overview — Verified API Contract

### Endpoint
- **Method:** \`GET\`
- **Path:** \`/api/v1/dashboard/overview\`
- **Authentication:** Active session (\`session.auth\`) and registered device.
- **Platform roles:** \`SUPER_ADMIN\`, \`SUPPORT_AGENT\`, \`ACCOUNTANT\` only.
- **Period query:** Optional \`period\`: \`7d\`, \`30d\` (default), \`90d\`, or \`12m\`.
- **Invalid period:** HTTP 422.
- **Operational tenant roles:** HTTP 403. This endpoint must not expose cross-tenant platform aggregates to tenant roles.

### Response envelope
The standard API envelope contains \`success\`, \`message\`, \`data\`, and \`errors\`.

\`data\` contains:
- \`generated_at\`: ISO-8601 timestamp.
- \`timezone\`: \`Asia/Aden\`.
- \`period\`: \`key\`, \`days\`, \`from\`, \`to\`.
- \`metrics\`: only metric groups authorized by the caller's permissions.
- \`charts\`: \`subscription_trend\`, \`provider_distribution\`, \`operational_activity\`.
- \`attention\`: only queues allowed by the caller's permissions.
- \`recent_activity\`: audit events for \`system_logs.view\`; support-ticket creation activity for support-only users.

### Permission-aware metric groups
| Permission | Metric group | Source |
|---|---|---|
| \`networks.view\` | \`metrics.networks\` | Non-soft-deleted \`networks\`, grouped by actual status |
| \`pos.view\` | \`metrics.pos\` | Non-soft-deleted \`pos\`, grouped by actual status |
| \`subscriptions.view\` | \`metrics.subscriptions\` | \`provider_subscriptions\` and actual date/status fields |
| \`support.view\` | \`metrics.support\` | \`support_tickets\` and unread \`support_ticket_messages\` |
| \`sales.view\` | \`metrics.sales\` | Authoritative \`sale_invoices\` amounts within selected period |
| \`expenses.view\` | \`metrics.expenses\` | Authoritative \`expenses\` amounts within selected period |
| \`system_logs.view\` | Activity chart and recent audit activity | \`system_logs\` |

Financial amount fields are serialized as decimal strings from SQL aggregates. The current schema has no currency dimension; no currency conversion or client-side financial calculation is performed.

### Attention queues
- \`pending_networks\`: records with \`networks.status = PENDING\`.
- \`pending_pos\`: records with \`pos.status = PENDING\`.
- \`expiring_subscriptions\`: \`ACTIVE\` provider subscriptions ending within the next seven days.
- \`pending_subscription_requests\`: \`PENDING\` subscription-plan requests.

Each queue returns an authoritative total \`count\` and at most five preview \`items\`. Each preview item contains \`id\`, \`title\`, \`subtitle\`, \`route_key\`, \`occurred_at\`, and \`due_at\`.

### Semantic constraints
- The support-ticket schema currently has no ticket lifecycle/status column. The API therefore exposes \`total_tickets\` and \`unread_messages\`; it does **not** label all tickets as open.
- The API returns only existing persisted data. Empty chart series and empty queues are valid real results, not synthetic samples.
- Recent audit events are returned only when \`system_logs.view\` is granted. Support agents without that permission receive only recent support-ticket creation activity.

## Network and POS membership role discovery (2026-11-09)
- `GET /api/v1/networks/{networkId}/members/assignable-roles` returns active `NETWORK_USER` only after Network owner authorization.
- `GET /api/v1/pos/{posId}/members/assignable-roles` returns active `POS_USER` only after POS owner/agent authorization.
- Member list records include `is_owner`, computed from the authoritative tenant `owner_id`.
- Membership create and role-change operations accept only the matching operational user role. Owner, accountant, platform, cross-scope, inactive and unknown roles are rejected.
- The global `GET /api/v1/roles` remains platform role reference data and must not be used for mobile tenant membership role selection.


## Network Workspace Overview — Operational Mobile Contract

- Method/path: `GET /api/v1/networks/{networkId}/workspace-overview`.
- Authentication: active `session.auth` session and an operational workspace account.
- Authorization: the caller must own the target Network or hold an `ACTIVE` `network_users` membership, pass the Network view policy, and hold `networks.view` in that exact network scope. Platform Dashboard overview is not reused by mobile.
- Optional `period`: `7d`, `30d` (default), `90d`, `12m`; invalid values return HTTP 422.
- Response includes `generated_at`, `timezone` (`Asia/Aden`), `period`, the selected `network`, permission-filtered `metrics`, and up to five `recent_pending_requests`.
- Metric groups are omitted when the caller lacks the corresponding permission:
  - `points_of_sale`: `pos.view`; counts active/inactive Network–POS links for the selected network.
  - `requests` and `recent_pending_requests`: `requests.view`; status counts and a small pending queue including the server-calculated `request_total_amount` and request date.
  - `packages`: `voucher_packages.view`; active/inactive package counts.
  - `sales`: `sales.view`; server aggregates of invoice count, invoice total, paid and outstanding amounts for the selected date range.
  - `expenses`: `expenses.view`; network-only expense count and total for the selected date range.
  - `wallet`: `network_wallets.view`; current server wallet balance and active status, or `null` if no wallet is allocated.
- Every query is scoped by the route's `networkId`. Financial values are aggregated only in Laravel and serialized as two-decimal strings. Flutter must not derive or aggregate these values.


## Authentication — Operational Workspace Roles

Successful login, successful two-factor verification, and `GET /api/v1/auth/me` include a top-level `workspace_roles` array. Each item contains:

- `scope`: `NETWORK` or `POS`.
- `tenant_id`: the network_id or pos_id to which the role applies.
- `role_key` and `role_name`: the operational role assigned through the scoped membership.

The global `user.role` remains reserved for global/platform-scoped roles. Network and POS roles are stored only in `network_users` and `pos_users`, respectively; registration must not place a tenant role in `users.role_id`.

The top-level `permissions` list is a union of active scoped-role permissions for client-side capability display. It is not an authorization decision. Every protected endpoint must continue to verify the permission against the exact requested tenant using server-side scoped authorization. A user may have more than one workspace role, including roles in both scopes; the client chooses the workspace while the server validates each tenant independently.


## Platform Billing — Trial and Dunning Policies
All endpoints below are nested under `/api/v1/platform/billing` and protected by Platform Scope authorization:
- `GET policies/trials`, `GET policies/dunning`: list policies and their current versions.
- `POST policies/trials`, `POST policies/dunning`: create a policy with its first draft version.
- `POST policies/trials/{policyId}/versions`, `POST policies/dunning/{policyId}/versions`: create a new draft version.
- `POST policies/trial-versions/{versionId}/publish`, `POST policies/dunning-versions/{versionId}/publish`: publish a draft as the current immutable version.
- `PUT policies/plan-versions/{versionId}`, `PUT policies/prices/{priceId}`: assign published policy versions to a draft plan version or draft price.
- `GET policies/trial-redemptions/pending`: cursor-paginated list of trial requests awaiting Platform Scope review.
- `POST policies/trial-redemptions/{redemptionId}/approve`: approve a trial awaiting manual approval.
- `POST policies/trial-redemptions/{redemptionId}/reject`: reject a pending trial request with a mandatory reason.
- `POST policies/subscriptions/{subscriptionId}/trial-adjustments`: extend, shorten, or end an active trial with mandatory reason and audit actor.
- `POST policies/subscriptions/{subscriptionId}/trial-adjustments`: extend, shorten, or end an active trial with mandatory reason and audit actor.


## Credit Notes and Refund Settlement
All endpoints are under `/api/v1/platform/billing` and require Platform Scope plus `billing.approve`:
- `POST invoices/{invoiceId}/credit-notes`: issue an immutable credit note against one or more original invoice lines. Requires an idempotency key, reason, and positive line amounts; accounting treatment is derived automatically per invoice line from revenue recognition state and proportional tax allocation. The service prevents line-level and invoice-level over-crediting, offsets open receivables first, and reserves only the overpaid portion as refundable customer credit.
- `POST payments/{paymentId}/refunds`: settle an issued credit note against a verified payment. Requires `credit_note_id`, `treasury_account_id`, `amount_minor`, `reason`, and `idempotency_key`. The amount must fit both the payment's remaining refundable amount and the credit note's remaining refundable amount. The refund persists the treasury account used, debits customer-credit liability (2200), and credits that same-currency treasury account.
- Invoice resources expose issued credit notes when loaded, including receivable-applied, refundable, and refunded amounts.


## Subscription Billing — Invoice Settlement and Currency Contract
- Every invoice and all its invoice lines use exactly one currency. Payments, credit notes, refunds, treasury accounts, and journal entries must match that invoice currency; cross-currency settlement requires an explicit recorded currency conversion.
- Monetary API amounts are returned as integer minor units plus formatted decimal strings derived from the currency decimal-place definition. Clients must not use binary floating-point arithmetic for financial decisions.
- Invoice balances are maintained independently as `total_minor`, `paid_minor`, `credited_minor`, and `remaining_minor`. `credited_minor` is the total issued credit-note value; `remaining_minor = max(0, total_minor - paid_minor - credited_minor)`.
- Credit-note issuance first allocates against open receivables. Any amount exceeding the remaining receivable is recorded as a customer-credit liability in ledger account `2200`; cash refunds debit that liability and credit the same-currency treasury account.
- `PARTIALLY_CREDITED` invoices may still accept payment for their remaining balance. `CREDITED` means the invoice obligation was fully offset by credit notes. A paid invoice can also have a subsequent credit note, creating a refundable customer credit.
- This contract is implementation documentation only until the final automated validation and migration gate passes.


## Deferred Revenue Recognition Contract
- Invoice finalization classifies `SUBSCRIPTION` recurring lines as deferred revenue (2100), `SETUP_FEE` lines as immediately earned setup/service revenue (4120), and `METERED_USAGE` lines as earned usage revenue (4110). One-time subscription prices are recognized immediately. Unsupported invoice line types are rejected rather than guessed.
- Invoice line tax is posted separately to tax payable (2300); it is not recognized as subscription revenue. Every invoice journal balances in the invoice currency.
- Each recurring subscription invoice line creates one immutable-identity recognition schedule (`billing_revenue_recognition_schedules`) with service dates, currency, revenue account, total amount, recognized amount, and status. Daily catch-up uses cumulative integer allocation; the final service day recognizes the exact residual, eliminating rounding loss.
- `billing:recognize-revenue` runs daily in `Asia/Aden` and is safe to rerun. It debits deferred revenue (2100) and credits subscription revenue (4100), with a deterministic ledger idempotency key and an auditable recognition entry.
- Credit notes allocate the original line value proportionally between tax, unearned subscription revenue, and already-recognized revenue. They reduce the recognition schedule's remaining service obligation and post the appropriate debit to deferred revenue (2100), subscription revenue (4100), setup revenue (4120), usage revenue (4110), and tax payable (2300), as applicable. Clients and reviewers cannot choose a manual accounting treatment.
- An invoice with any recognized revenue cannot be voided. Corrections after service delivery must use the credit-note workflow so revenue history is not erased.


## Financial Reconciliation Contract
- `GET /api/v1/platform/billing/reconciliation` is Platform Scope only and requires `billing.view`. Optional `currency_id` limits the result to one currency; omitting it returns separate currency groups and never combines unlike currencies.
- Each currency group contains per-control-account ledger/subledger balances and `difference_minor` for Accounts Receivable (1100), Deferred Revenue (2100), Customer Credit Liability (2200), and Tax Payable (2300), plus trial balance totals.
- Treasury accounts are reconciled individually by comparing their general-ledger asset balance with verified payments assigned to that treasury less completed refunds paid from that same treasury. Every refund stores `treasury_account_id`.
- Any verified payment or completed refund missing a treasury link is exposed in warnings and makes the currency group require attention. Treasury accounts missing their ledger link are also exposed.
- `MATCH` means all internal ledger/subledger checks balance exactly in minor units. It is not a substitute for matching external bank statements; no bank-statement import is currently represented by this endpoint.


## Operational Reports Provider Contract — 2026-11-13 (Implementation Pending Final Validation)

### Catalog and provider ownership
- `GET /api/v1/reports/catalog?network_id={id}[&pos_id={id}]` returns `schema_version` and a `reports[]` catalog.
- Every report definition includes a stable `id`, `schema_version`, `title_key`, localized `label`/`description`, view/export permission keys, `supported_scopes`, `pos_selection`, filter definitions, result columns, metric slots, chart slots, template references, execution policy, client row limit, chart availability, and export formats.
- Catalog entries add `available` and, when unavailable, `unavailable_reason` for the requested workspace context. This is display guidance only; every execution/export request is independently authorized on the server.
- Each report has one registered `OperationalReportProvider`. It owns its query, full-result summary, filter options, export columns, and `serializeExportRow()` contract. The provider registry rejects duplicate providers and missing report types.
- The previous central query-service/adapter path is removed; providers are the only report execution owners. No compatibility adapter or flat-filter fallback remains.
- Supported report IDs: `sales`, `expenses`, `network_wallet_statement`, `pos_wallet_statement`, and `requests`.

### Execution and export routes
- `GET /api/v1/reports` returns a cursor-paginated result page with Laravel cursor metadata. `per_page` and `cursor` are transport pagination parameters. Provider filters are sent only inside a nested `filters` object and validated against the selected provider's filter IDs and declared kinds/choices. The previous flat `from_date`, `to_date`, `search`, `status`, and `sale_type` request shape is prohibited.
- `GET /api/v1/reports/summary` returns provider-owned aggregates and chart series computed over the complete filtered result set, not merely the current page.
- `POST /api/v1/reports/exports` queues a CSV export. Status and download are available through `GET /api/v1/reports/exports/{exportUuid}` and `GET /api/v1/reports/exports/{exportUuid}/download`.
- CSV column identifiers, order, and row serialization are owned by the provider. API result rows and CSV export rows both use `serializeExportRow()`, preventing shape drift. Exports use cursor iteration, formula-injection protection, a 50,000-row limit, private protected storage, SHA-256, and seven-day expiry. Failed/partial artifacts are cleaned up where their persistence state confirms they are not canonical.
- Access checks use the exact network or POS membership role scope and the provider's permission key. A user with both memberships is authorized through whichever supported scope has both active membership and the required permission. Platform Scope roles are not a substitute for Network/POS workspace permissions.

### Wallet statement ledger fields
- `network_wallets` and `pos_wallets` expose `opening_balance`, `opening_balance_source`, and `currency_code`.
- `network_wallet_logs` and `pos_wallet_logs` expose `balance_before`, `balance_after`, `balance_snapshot_source`, and `currency_code`.
- Snapshot provenance values used by the implementation: `BACKFILLED` for reconstructed legacy rows, `INITIAL` for a newly initialized wallet opening balance, and `LIVE` for new posting-time movement snapshots.
- `balance_before`/`balance_after` mean the balance immediately before/after the posting operation; they are not an effective-date running balance for backdated transactions. Period opening/closing balances are derived from ledger movements filtered by `log_date`.
- Wallet statements include soft-deleted ledger entries and soft-deleted wallets for audit continuity. They include effective transaction date and posting timestamp as separate fields.
- Wallet balance mutation, posting snapshots, and report period balance calculations share exact decimal arithmetic through integer minor units. These paths do not use floating-point arithmetic for monetary addition/subtraction.
- Operational currency is independent of Platform Billing currencies. POS wallet creation copies the existing network wallet currency. Report/PDF currency must come from the persisted operational wallet code; missing or invalid codes are rejected rather than silently defaulted to `YER`. Documents spanning a network and POS wallet reject differing currency codes rather than combining unlike currencies.

### Immutable operational document snapshots
- `POST /api/v1/documents/snapshots` accepts `document_type`, `document_id`, `network_id`, optional `pos_id`, `template_id`, and `template_version`.
- Supported document types/template versions:
  - `sale_invoice` → `netsales.invoice.executive@1.0.0`
   - `expense` → `netsales.expense.voucher.executive@1.0.0`
  - `request` → `netsales.request.procurement.executive@1.0.0`
- `RequestResource` also exposes `review_date` and a computed `rejection_reason` for `REJECTED` requests. The rejection reason is derived from the existing request note written by the rejection workflow; no additional persisted field is introduced.
- The response contains the immutable source payload, snapshot UUID/version, schema/template versions, currency, source SHA-256, issue timestamp, and artifact-ready state.
- `POST /api/v1/documents/snapshots/{snapshotUuid}/artifact` accepts a PDF artifact. The server validates the PDF signature, stores it on the protected disk, and records SHA-256 and size. First successful artifact wins; a retry cannot replace it.
- `GET /api/v1/documents/snapshots/{snapshotUuid}/download` rechecks current tenant membership and permission before streaming the canonical PDF with private/no-store headers.
- Snapshot source and issuance metadata cannot be updated or deleted through the Eloquent model. Creator/reviewer identities are minimized to user ID and display name; expense attachment paths and URLs are omitted from permanent source snapshots. Request snapshots preserve the original request lines and include the linked approved invoice payload when one exists, so approval changes remain visible without mutating the request.
- Flutter renders official PDFs only from the immutable server snapshot, validates its required currency code, and downloads the canonical first-write PDF after artifact storage. Operational report PDF orientation comes from the selected catalog entry's `page_profile_ids`, not a client-side report-type switch.

**Validation status:** This contract describes the current source implementation on `feat/operational-reports-contracts`. It has not yet passed the final migration/runtime, Pint, PHPStan, PHPUnit, PDF extraction/visual, or exact-HEAD GitHub Actions gate. Do not treat it as a verified production contract until that gate passes.


## Network Billing Self-Service Collections — 2026-11-14

All paths below are under `/api/v1`. They use the `operational.scope` session/workspace boundary. The `networks/{networkId}/billing/accounts` index/create routes are Network-owner only. Account-scoped reads and mutations authorize ownership of the requested Billing Account against its Network before accessing account data. A caller must not use a Billing Account ID to cross Network scope.

### Account and collection routes

| Method | Path | Purpose |
|---|---|---|
| `GET` | `/networks/{networkId}/billing/accounts` | List the current Network's Billing Accounts |
| `POST` | `/networks/{networkId}/billing/accounts` | Create a Billing Account for the Network |
| `GET` | `/billing/currencies` | List active currencies available for Billing Accounts |
| `GET` | `/billing/accounts/{billingAccountId}` | Read account details and contacts |
| `GET` | `/billing/accounts/{billingAccountId}/entitlements` | Read current subscription entitlements and trial state |
| `GET` | `/billing/accounts/{billingAccountId}/plans` | List public plans/prices available in the account currency |
| `GET` | `/billing/accounts/{billingAccountId}/subscriptions` | List subscriptions |
| `GET` | `/billing/accounts/{billingAccountId}/invoices` | List invoices |
| `GET` | `/billing/accounts/{billingAccountId}/payments` | List payments |
| `GET` | `/billing/accounts/{billingAccountId}/credit-notes` | List credit notes |
| `GET` | `/billing/accounts/{billingAccountId}/refunds` | List refunds |
| `GET` | `/billing/accounts/{billingAccountId}/payment-methods` | List payment methods for the account currency |
| `GET` | `/billing/subscriptions/{subscriptionId}` | Read subscription details, its first event page, and invoice page |
| `GET` | `/billing/subscriptions/{subscriptionId}/events` | Read subscription lifecycle events |
| `GET` | `/billing/subscriptions/{subscriptionId}/usage` | Read usage aggregates |
| `GET` | `/billing/invoices/{invoiceId}` | Read one invoice |
| `POST` | `/billing/accounts/{billingAccountId}/subscriptions` | Purchase a plan price |
| `POST` | `/billing/subscriptions/{subscriptionId}/cancel` | Cancel now or at period end |
| `POST` | `/billing/invoices/{invoiceId}/payments` | Register a payment request and optional proof |

Account update and contact CRUD routes are:
- `PUT /billing/accounts/{billingAccountId}`
- `POST /billing/accounts/{billingAccountId}/contacts`
- `PUT /billing/accounts/{billingAccountId}/contacts/{contactId}`
- `DELETE /billing/accounts/{billingAccountId}/contacts/{contactId}`

### Cursor and search query contract

The six growing account collections — plans, subscriptions, invoices, payments, credit notes, and refunds — are server-filtered and cursor-paginated. The accepted transport parameters are:
- `per_page`: optional integer, 1–50 (default is service-defined).
- `cursor`: optional opaque Laravel cursor string, maximum 2,048 characters.
- `search`: optional trimmed search text, maximum 120 characters.
- `status`: optional status string, maximum 40 characters, accepted only by subscriptions, invoices, payments, credit notes, and refunds.

Clients must repeat the exact same search/status criteria when requesting each next cursor page. Changing a criterion starts a new first-page query and must discard the previous cursor. Filtering is performed by Laravel within the already-authorized Billing Account query; clients must not download a full collection and filter it locally.

Searchable values:
- Plans: plan name and plan key.
- Subscriptions: subscription identifier, status, plan name, and plan key.
- Invoices: invoice number/identifier, status, and related plan name/key.
- Payments: payment reference, external reference, status, payment identifier, and invoice number.
- Credit notes: credit-note number/identifier, reason, status, and invoice number.
- Refunds: refund reference/identifier, reason, status, and related payment reference/external reference.

The exact collection status values are:
- Subscription: `INCOMPLETE`, `TRIALING`, `ACTIVE`, `PAST_DUE`, `PAUSED`, `SUSPENDED`, `CANCELED`, `EXPIRED`.
- Invoice: `DRAFT`, `OPEN`, `PARTIALLY_PAID`, `PARTIALLY_CREDITED`, `PAID`, `CREDITED`, `UNCOLLECTIBLE`, `VOID`.
- Payment: `PENDING_REVIEW`, `VERIFIED`, `FAILED`, `REJECTED`, `REFUNDED`, `PARTIALLY_REFUNDED`.
- Credit note: `ISSUED`, `PARTIALLY_REFUNDED`, `REFUNDED`. A credit note may transition from `ISSUED` to `PARTIALLY_REFUNDED` or `REFUNDED`, and from `PARTIALLY_REFUNDED` to `REFUNDED`.
- Refund: `PENDING`, `COMPLETED`. The only permitted state transition is `PENDING` to `COMPLETED`.

Subscription events accept `per_page` (1–50; default 30) and `cursor`. Usage accepts `from_date`, `to_date`, `per_page` (1–50; default 25), and `cursor`. Subscription detail embeds only its first 30 events and first 25 invoices; consumers that need full history must use the dedicated cursor endpoints/collection routes.

### Money and currency resource contract

Billing Account financial resources expose:
- integer minor-unit fields such as `total_minor`, `remaining_minor`, and `amount_minor` for exact accounting and payment eligibility;
- decimal-string display fields such as invoice `total` / `remaining`, payment `amount`, credit-note `total`, and refund `amount`;
- a nested `currency` resource with `code` and `decimal_places`.

UI presentation must use the decimal string and nested currency metadata with the shared amount widget. Minor-unit fields remain for exact comparisons and command inputs; they must not be rendered as if they were already major-unit decimal currency. Financial totals, balances, currency conversion, eligibility and trial decisions remain exclusively server-authoritative.


## POS Procurement Orders — Status Summary

- Method/path: `GET /api/v1/requests/summary`.
- Authorization: the same active session and `requests.view` permission as the request list.
- Optional query: `pos_id`, `network_id`. The server overrides or constrains client values using the authenticated user's operational membership; caller-supplied IDs do not grant scope.
- The response aggregates all non-trashed requests in the authorized scope independently of cursor pagination.
- `data` contains integer counts: `total`, `pending`, `approved`, `rejected`, `cancelled`.
- List-only `status`, `search`, `cursor`, and `per_page` parameters are ignored by this summary endpoint.
- The lifecycle has no `COMPLETED` status; `APPROVED` is displayed as `معتمدة`.


## Scheduler Activity Tick and Session Rejection Codes

### `POST /api/v1/scheduled-tasks/catchup`

- The endpoint is protected by `session.auth`, write throttling, and a server-derived permission mode.
- Operational Network/POS memberships with `scheduled_tasks.run_activity_tick` may invoke only the bounded `SmartSchedulerCatchupService::runActivityTick()` operation. It processes at most two due schedule slots and one queue item; the caller cannot select a task or force execution.
- Operational requests that set `force=true` or provide a non-empty `task` are rejected with HTTP 422. The request body is never used to elevate an operational caller into administrative execution.
- Platform callers retain full `runAllCatchupTasks(force, task)` behavior only when the authenticated Platform identity has `scheduled_tasks.run_catchup`. The Platform-only scope remains on the schedule listing and statistics routes; operational identities cannot access those administrative resources.
- The operational permission is assigned to the six Network/POS system roles. It is not a substitute for `scheduled_tasks.run_catchup`, and does not grant schedule listing or statistics access.

### Stable session-authentication error codes

The `session.auth` middleware returns a stable top-level `code` and matching `X-Error-Code` header for credential failures:

| HTTP | Code | Meaning | Client action |
|---|---|---|---|
| 401 | `SESSION_CREDENTIAL_MISSING` | No session credential was supplied | Treat as request/header configuration failure; do not destroy a locally active session automatically |
| 401 | `SESSION_DEVICE_ID_MISSING` | Session credential supplied without a device identity | Treat as request/header configuration failure; do not destroy a locally active session automatically |
| 401 | `SESSION_INVALID` | Supplied session is expired, revoked, unknown, or bound to a different device | Terminal for the matching local session generation |

Unknown, expired, revoked, and device-mismatched tokens deliberately share `SESSION_INVALID` so the API does not disclose whether a presented token exists in persistent storage. Account, tenant, and device policy denials remain HTTP 403 and are not session-expiration signals.


## Transaction discount-origin contract

Request-item and sale-invoice-item resources expose the nullable boolean `is_custom_discount`:

- `true`: the line's discount was supplied by an effective POS-specific discount record at the time the line was priced.
- `false`: the line used the package's default discount.
- `null`: the transaction predates origin tracking, or its source cannot be established reliably. Clients must display a neutral “discount recorded / source unavailable” label and must not infer a contractual/default source from the current package configuration.

Laravel persists this value on `request_items` and `sale_invoice_items` when creating or replacing lines. Direct invoices capture it from the effective-discount result. Request-review preview tokens sign the origin together with the frozen price and rate; approving a reviewed request uses the signed origin and must not re-query the current discount source. Invoice lines generated from requests inherit the origin persisted on the request line.

The field is descriptive metadata only. It does not change the discount rate, line total, invoice total, paid/remaining amounts, wallet settlement, or authorization rules. Existing rows remain `NULL`; no retrospective backfill from current package/discount configuration is permitted because the configuration may have changed since the document was created.


## 5. Wallet ledger source classification and voucher eligibility

Both `NetworkWalletLogResource` and `PosWalletLogResource` expose:
- `transfer_id` (`integer|null`): the existing wallet-transfer reference; no new transfer or ledger record is created by this field.
- `source_type` (`string`): one of `MANUAL`, `TRANSFER`, `OPENING_BALANCE`, `SALE_SETTLEMENT`, or `SYSTEM`.

The source is derived from the existing `transfer_id` and server-generated ledger statement prefixes. `MANUAL` is reserved for ordinary deposit/withdrawal records created through the wallet deposit and withdrawal operations. Opening balance records, transfer-linked records, sale invoice settlement/reversal records, and credit-limit system records are not manual movements.

A wallet-movement receipt/payment document may be offered only for a positive-amount `MANUAL` `DEPOSIT` or `WITHDRAW`. The document is a rendering of the existing `log_id`; generating, previewing, saving, sharing, or printing it must not create a new financial transaction or change any wallet balance.
