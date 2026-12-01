# NetSales Unified Scheduler & Queue Recovery Audit

## Scope and inventory (2026-12-01)

The backend has one scheduled entry point in `routes/console.php`:
`schedule:catchup` every minute in `Asia/Aden`. API activity invokes a deliberately
bounded fallback tick through `RunSchedulerCatchupOnActivity`.

The central registry is `ScheduledTaskType` (14 command-backed tasks):

| Type | Command | Recovery policy |
|---|---|---|
| OUTBOX_PROCESS | outbox:process | replay |
| BILLING_PROCESS_RENEWALS | billing:process-renewals | replay |
| BILLING_PROCESS_DUNNING | billing:process-dunning | replay |
| BILLING_RECOGNIZE_REVENUE | billing:recognize-revenue | replay |
| REPORTS_DAILY_SMS | reports:daily-summary-sms | replay |
| REPORTS_MONTHLY_SMS | reports:monthly-summary-sms | replay |
| ALERTS_LOW_BALANCE | alerts:low-balance | replay |
| BACKUP_AUTO | backup:auto | replay |
| CLEANUP_USER_SESSIONS | cleanup:user-sessions | coalesce |
| CLEANUP_EXPIRED_OTP | cleanup:expired-otp | coalesce |
| SECURITY_LIFT_BANS | security:lift-expired-bans | coalesce |
| SYSTEM_PRUNE_LOGS | system:prune-logs | coalesce |
| REPORTS_PURGE_EXPIRED_ARTIFACTS | reports:purge-expired-artifacts | coalesce |
| NETWORK_POS_EXPIRE_AGREEMENTS | network-pos:expire-agreements | replay |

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
  Artisan runner may drain at most one item per configured durable connection
  and configured queue per tick. Non-durable drivers are explicitly skipped.
- Queue recovery is a bounded fallback, not a substitute for supervised
  long-running workers. Backend-specific failed-job stores still require their
  own operational retry policy; this phase does not silently replay terminal
  `failed_jobs` records.

## Important safety boundaries / remaining verification

- At-least-once queue delivery means external providers must support idempotency
  or the application must persist a delivery key before sending. A worker crash
  after provider acceptance but before Laravel acknowledges the job can produce
  a duplicate. This phase does not claim universal exactly-once SMS, email, or
  FCM delivery.
- Billing renewal and dunning paths use database transactions, row locks, and
  durable invoice/attempt/outbox state. Their recovery correctness still needs
  integration tests for duplicate and concurrent execution.
- The global scheduler ledger records command slots. Per-network notification
  commands maintain their own `scheduled_task_runs` keys. They need combined
  tests before asserting exactly-once multi-tenant notification delivery.
- The default `failover` connection can delegate to configured backends.
  Operators must supervise workers for the selected production backend; the
  bounded catch-up worker is only a fallback.
- UserSeeder and UserSeederTest are not changed.

## Deployment sequence

1. Deploy code and run `php artisan migrate --force` to add the fencing token.
2. Keep a supervised queue worker for the selected durable backend.
3. Keep the one-minute scheduler cron/daemon entry active. API activity fallback
   is not a substitute for a reliable process supervisor.
4. Monitor `scheduled_task_runs`, `failed_jobs`, queue depth per connection,
   and the `queue_recovery` result from `schedule:catchup`.
5. Do not declare this phase complete until full PHPUnit, PHPStan/Larastan, and
   adversarial backlog/multi-worker tests pass on CI.
