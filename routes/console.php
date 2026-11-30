<?php

use App\Jobs\CleanupAbandonedPayments;
use App\Jobs\EvaluateDelinquency;
use App\Jobs\PollWeatherAlerts;
use App\Jobs\PostLateFees;
use App\Jobs\PostScheduledCharges;
use App\Jobs\PruneApplications;
use App\Jobs\ReconcilePayments;
use App\Jobs\SendSystemAlerts;
use App\Support\SystemHealth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled work
|--------------------------------------------------------------------------
|
| The host gives us exactly one cron entry:
|
|   * * * * * <abs-php> /home/user/hupm/artisan schedule:run >> /dev/null 2>&1
|
| Everything recurring hangs off that, including draining the queue — there is
| no daemon and no supervisor on shared hosting, so `queue:work` cannot be left
| running (TDD §8).
|
| Every job here must be idempotent and safe to re-run after a missed day
| (INVARIANT I-8), because a cron that did not fire is a normal event on this
| kind of host, not an exception.
|
*/

/*
 | Charges post before fees, and fees before delinquency evaluation (TDD §8),
 | so each job sees a settled state. A late fee calculated against a balance
 | that has not been charged yet is simply wrong, and the ordering is the only
 | thing preventing it.
 |
 | 01:00 in the COMPANY timezone, not UTC (D-07) — otherwise the job decides
 | "today" is the previous day in Georgia.
 */
Schedule::job(new PostScheduledCharges)
    ->dailyAt('01:00')
    ->timezone(config('app.business_timezone', 'America/New_York'))
    ->withoutOverlapping()
    ->name('post-scheduled-charges');

/*
 | Late fees (FR-FEE-01). 02:00, AFTER charge posting at 01:00 — a fee assessed
 | against a period whose rent has not been charged yet finds nothing
 | outstanding and skips a lease that is genuinely late (TDD §8).
 |
 | Ships doing nothing: `fees.automation_enabled` is false until the client
 | confirms attorney review of the fee language.
 */
Schedule::job(new PostLateFees)
    ->dailyAt('02:00')
    ->timezone(config('app.business_timezone', 'America/New_York'))
    ->withoutOverlapping()
    ->name('post-late-fees');

/*
 | Management Review (FR-DEL-01). 02:30, AFTER fees at 02:00 and charges at
 | 01:00 (TDD §8). An account evaluated before its rent has been charged looks
 | paid up; one evaluated before its late fee has posted is judged on the wrong
 | balance. That ordering is why these are three jobs rather than one.
 |
 | Only ever puts accounts IN. Release is a manual act with a recorded reason
 | (BR-14), including when the balance reaches zero.
 */
Schedule::job(new EvaluateDelinquency)
    ->dailyAt('02:30')
    ->timezone(config('app.business_timezone', 'America/New_York'))
    ->withoutOverlapping()
    ->name('evaluate-delinquency');

/*
 | Settlement reconciliation (FR-PAY-04). 06:00, after the overnight settlement
 | window, and independent of the charge job — a failure in one must not stop
 | the other. Re-reads ten days, so a missed run heals itself.
 */
Schedule::job(new ReconcilePayments)
    ->dailyAt('06:00')
    ->timezone(config('app.business_timezone', 'America/New_York'))
    ->withoutOverlapping()
    ->name('reconcile-payments');

/*
 | Payments a tenant started and never finished (FR-PAY-01 A1). Hourly rather
 | than daily so the portal does not show "processing" against money nobody
 | sent for most of a day. Only touches rows the gateway has never heard of.
 */
Schedule::job(new CleanupAbandonedPayments)
    ->hourly()
    ->withoutOverlapping()
    ->name('cleanup-abandoned-payments');

/*
 | Weather alerts (FR-NTF-03). Hourly, and deliberately the least important job
 | on this schedule: NWS being unreachable is logged and retried next hour, and
 | nothing else notices (AC-NTF-08).
 */
Schedule::job(new PollWeatherAlerts)
    ->hourly()
    ->withoutOverlapping()
    ->name('poll-weather-alerts');

/*
 | Operational alerts (TDD §10). Hourly, because the fastest-moving of the five
 | conditions — six failed jobs in an hour — is measured over an hour.
 |
 | Deliberately last in the file among the recurring jobs: it reports on the
 | others, and reporting on a run that has not happened yet is how you get an
 | alert about a job that succeeded four minutes later.
 */
Schedule::job(new SendSystemAlerts)
    ->hourly()
    ->withoutOverlapping()
    ->name('send-system-alerts');

/*
 | Rental applications (WP-58). 03:15, clear of the 01:00–02:30 money jobs it
 | has nothing to do with. Deletes abandoned drafts after 30 days, and decided
 | applications only if `applications.retention_days` is set — blank, the
 | client's choice, means it records a skip and keeps them.
 */
Schedule::job(new PruneApplications)
    ->dailyAt('03:15')
    ->timezone(config('app.business_timezone', 'America/New_York'))
    ->withoutOverlapping()
    ->name('prune-applications');

/*
 | Scheduler heartbeat (API-PUB-07). Proof the one cron entry is still firing.
 |
 | Without this /health has nothing to report for "last scheduler run", and the
 | obvious substitute — the newest `job_runs` row — is wrong: the earliest daily
 | job is at 05:00, so at 03:00 a perfectly healthy system would look twenty-two
 | hours stale and the check would be ignored within a week.
 |
 | This is what catches R-5, the single most common failure on this host: a cron
 | entry using bare `php` instead of the absolute CLI path. Nothing throws, no
 | page breaks — charges simply stop being posted. One row a minute in the cache
 | table is a small price for noticing that on the first morning.
 */
Schedule::call(fn () => Cache::forever(SystemHealth::HEARTBEAT_KEY, now()->toIso8601String()))
    ->everyMinute()
    ->name('scheduler-heartbeat');

// Drain the queue once a minute and exit. --max-time=50 keeps it comfortably
// inside the next minute's tick so two workers never overlap; --stop-when-empty
// means an idle minute costs almost nothing.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();

// Failed jobs are retained for inspection rather than pruned aggressively —
// a notification that failed three times is evidence someone needs to see.
Schedule::command('queue:prune-failed --hours=720')->weekly();
