# NetSales Unified Scheduler & Queue Recovery Audit

## Scope and inventory (2026-12-01)

The backend has one scheduled entry point in `routes/console.php`:
`schedule:catchup` every minute in `Asia/Aden`. API activity invokes a deliberately
bounded fallback tick through `RunSchedulerCatchupOnActivity`.

The central registry is `ScheduledTaskType` (14 command-backed tasks):

| Type | Command | Recovery policy |
|---|---|---|
| OUTBOX_PROCESS | outbox:process | coalesce |
| BILLING_PROCESS_RENEWALS | billing:process-renewals | coalesce |
| BILLING_PROCESS_DUNNING | billing:process-dunning | coalesce |
| BILLING_RECOGNIZE_REVENUE | billing:recognize-revenue | coalesce |
| REPORTS_DAILY_SMS | reports:daily-summary-sms | replay |
| REPORTS_MONTHLY_SMS | reports:monthly-summary-sms | replay |
| ALERTS_LOW_BALANCE | alerts:low-balance | coalesce |
| BACKUP_AUTO | backup:auto | coalesce |
| CLEANUP_USER_SESSIONS | cleanup:user-sessions | coalesce |
| CLEANUP_EXPIRED_OTP | cleanup:expired-otp | coalesce |
| SECURITY_LIFT_BANS | security:lift-expired-bans | coalesce |
| SYSTEM_PRUNE_LOGS | system:prune-logs | coalesce |
| REPORTS_PURGE_EXPIRED_ARTIFACTS | reports:purge-expired-artifacts | coalesce |
| NETWORK_POS_EXPIRE_AGREEMENTS | network-pos:expire-agreements | coalesce |

Five asynchronous job classes are present:
`BuildReportRunJob`, `GenerateOperationalReportExport`,
`SendEmailNotificationJob`, `SendFcmNotificationJob`, and
`SendSmsNotificationJob`. Queue connections declared in `config/queue.php`:
sync, database, beanstalkd, sqs, redis, deferred, background, and failover.

## Changes in this phase

- The scheduler derives missed occurrences after the last durable successful
  slot and processes a bounded chronological batch (default 100, configurable
  up to 1000); later ticks continue from the last committed slot. A first-time
  task intentionally bootstraps at its latest due occurrence rather than
  manufacturing historical work before its ledger existed.
- Every task declares either `replay` (period-specific work) or `coalesce`
  (a state sweep whose command already scans overdue records).
- Scheduled occurrences use a database claim with a monotonically increasing
  fencing token. Competing workers cannot take a live lease, and an expired
  lease takeover invalidates the previous worker's ability to mark completion.
- API activity ticks remain small and do not start queue workers. The scheduled
  Artisan runner starts one bounded worker per configured durable connection
  and queue, capped at 60 seconds or 1,000 jobs. A job may finish its own
  configured timeout before the worker exits; the queue lease is sized for that
  bound. Catch-up invocations raise bounded batch sizes for outbox processing and
  billing renewal/dunning/revenue-recognition sweeps to 500 records per run
  (each command/service retains its own 500-item safety cap), preventing large
  backlogs from being limited to small interactive defaults. The selected
  default connection is always included; additional durable
  Redis/Beanstalkd/SQS connections can be explicitly enabled with
  `QUEUE_RECOVERY_CONNECTIONS`. SQS `SQS_VISIBILITY_TIMEOUT` must match the
  queue's actual AWS VisibilityTimeout setting. Failover aliases are not drained separately;
  their concrete durable child connections are considered instead.
- Durable queue connections now defer dispatch until the surrounding database
  transaction commits, preventing jobs from escaping a transaction that later
  rolls back. Queue recovery is a bounded fallback, not a substitute for
  supervised long-running workers. Backend-specific failed-job stores still
  require their own operational retry policy; terminal `failed_jobs` records
  are not silently replayed.
- Added `notification_deliveries`, a durable per-channel delivery ledger for
  queued SMS, Email, and FCM jobs. The job key is generated before dispatch (or
  derived from the in-app notification ID), so Laravel retries retain it.
  Pre-deployment queued payloads without this field derive a stable fallback key
  from their queue connection, queue name, and broker job ID.
  Successful deliveries and explicit policy skips are terminal. The 360-second
  delivery lease covers the maximum 300-second queue worker timeout plus margin.
  A worker lease that expires while sending becomes `uncertain`, never auto-replayed.
- Daily/monthly summary SMS and low-balance alerts now reserve their
  network/date/slot atomically before side effects. A provider rejection or
  transport exception after reservation is marked `uncertain` to avoid
  duplicate sends; `--force` intentionally does not bypass this protection.
  Backup retries also honor the persisted `next_run_at` backoff instead of
  retrying a failed daily slot on every scheduler minute.


## Queue job-by-job recovery contract

| Job | Runtime / retry contract | Recovery behavior |
|---|---|---|
| `BuildReportRunJob` | 300s timeout, 2 attempts, `WithoutOverlapping` lease 330s | Skips already `COMPLETED`/`EXPIRED` reports; a retry can resume a non-terminal `RUNNING` report; `failed()` records terminal failure. Artifact path is deterministic from report UUID. |
| `GenerateOperationalReportExport` | 180s timeout, 3 attempts | Claims the export row under transaction/row lock; releases while another lease is live; reclaims stale `PROCESSING` work after timeout; removes partial artifacts on failure; final attempt marks `FAILED`. |
| `SendSmsNotificationJob` | Queue retry uses stable serialized delivery key | Claims one SMS channel delivery before provider call. Success is terminal; policy disablement is skipped; false/exception/expired in-flight lease becomes `uncertain` and is not automatically replayed. |
| `SendEmailNotificationJob` | Queue retry uses stable serialized delivery key | Same durable channel claim. Disabled email is skipped; pre-provider configuration failures remain retryable; success is terminal; ambiguous provider outcome is uncertain. |
| `SendFcmNotificationJob` | 30s timeout, 3 configured attempts | Same durable channel claim. Full success is terminal; no active tokens is skipped; partial/failed batch is uncertain so devices already reached are not notified twice. |

The scheduler sweeps expired notification-delivery and network-scoped scheduled
delivery leases on each catch-up run. This closes abandoned `processing`/`running`
records as `uncertain`; it does not resend them. Manual reconciliation must
confirm provider state before any operator-triggered resend.

The scheduler/queue tests cover a 27-hour billing backlog, three days of daily
summary replay, 1,500 queued jobs, an expired reserved database job, duplicate
claims/fencing, a held queue-worker lock, and expired delivery leases. These include an actual two-process MySQL claim race, alongside database/worker-
contract integration tests. They do not constitute a distributed multi-host
chaos test against live Redis, Beanstalkd, and AWS SQS services.

## Important safety boundaries / remaining verification

- The central scheduler also sweeps expired network-scoped delivery leases and
  queued notification leases, transitioning abandoned side effects to
  `uncertain` so they are visible and cannot remain indefinitely `running`.
- The notification ledger provides at-most-once automatic dispatch per stable
  job/channel key, not exactly-once provider delivery. If a worker crashes after
  provider acceptance but before recording success, the row becomes `uncertain`
  and requires manual/provider-side reconciliation; it is deliberately not
  retried automatically. FCM partial success marks the whole job uncertain,
  preventing duplicates to accepted devices but leaving failed devices for
  reconciliation. Direct dispatches without a stable business notification ID
  are protected across retries of that serialized job, not across independently
  recreated duplicate dispatches.
- Billing renewal and dunning paths use database transactions, row locks, and
  durable invoice/attempt/outbox state. The scheduler recovery integration test
  replays renewal and dunning cycles and asserts one invoice, one renewal event,
  and one reminder outbox record. A dedicated multi-process billing transaction
  race remains a separate verification item; scheduler-slot and notification-
  delivery claims are tested with independent concurrent MySQL processes.
- Ambiguous external provider outcomes are deliberately terminal `uncertain`
  records. The current phase prevents automatic duplicates but does not yet
  provide an operator UI/API or automated provider reconciliation workflow.
- FCM currently records at the job/channel level, not individually per device
  token. A partial batch is therefore held for reconciliation rather than
  retrying only failed tokens.
- Billing outbox notification creation is deduplicated by `message_uuid` in
  `outbox_notification_deliveries`. On an outbox retry, the dispatcher re-enqueues
  the FCM job with the original notification-derived delivery key; the channel
  ledger makes this safe whether the first enqueue was lost, is still pending,
  or has already been delivered. The backup failure alert path was also corrected
  to pass Super Admin user IDs (not phone numbers) into `NotificationService`.
- The default `failover` connection can delegate to configured backends.
  Operators must supervise workers for the selected production backend; the
  bounded catch-up worker is only a fallback.
- UserSeeder and UserSeederTest are not changed.

## Deployment sequence

1. Deploy code and run `php artisan migrate --force` to add the delivery ledger and scheduler fencing columns.
2. Keep a supervised queue worker for the selected durable backend.
3. Keep the one-minute scheduler cron/daemon entry active. API activity fallback
   is not a substitute for a reliable process supervisor.
4. Monitor `scheduled_task_runs`, `failed_jobs`, queue depth per connection,
   and the `queue_recovery` result from `schedule:catchup`.
5. Do not declare this phase complete until the in-scope PHPUnit suite and
   adversarial backlog/concurrency tests pass on CI. PHPStan output remains
   diagnostic for the pre-existing repository-wide typing/model-inference baseline;
   unrelated baseline cleanup is outside this phase.
