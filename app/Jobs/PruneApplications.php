<?php

namespace App\Jobs;

use App\Concerns\RecordsJobRun;
use App\Domain\Applications\ApplicationService;
use App\Models\RentalApplication;
use App\Support\AuditLogger;
use App\Support\Settings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Deletes what applicants left behind.  [WP-58, I-8]
 *
 * Two different things, on two different authorities:
 *
 *   1. **Abandoned drafts, after 30 days. Always.** A draft is a form somebody
 *      started and never sent: the office has never seen it and has no use
 *      for it, yet it can already hold a Social Security number and a photo of
 *      an ID. "Keep applications indefinitely" was a decision about decisions
 *      the office made; it does not stretch to keeping a stranger's
 *      half-finished form forever. A week is the resume window, so thirty days
 *      leaves comfortable margin.
 *
 *   2. **Declined and withdrawn applications, after `applications.retention_days`.**
 *      Blank means never — the client's decision on 2026-11-30 — and then this
 *      half records that it skipped, so "switched off" and "the job is broken"
 *      never look the same (the PostLateFees pattern). Approved applications
 *      are never touched: they are the paper trail behind a tenancy.
 *
 * Idempotent and safe to re-run after a missed night (I-8): each pass deletes
 * whatever is past its cutoff today, and a row already gone is not there to
 * delete twice.
 */
class PruneApplications implements ShouldQueue
{
    use Queueable;
    use RecordsJobRun;

    public const DRAFT_EXPIRY_DAYS = 30;

    public function handle(ApplicationService $applications, Settings $settings, AuditLogger $audit): int
    {
        return $this->trackJobRun(function () use ($applications, $settings, $audit) {
            $deleted = 0;

            RentalApplication::query()
                ->where('status', RentalApplication::STATUS_DRAFT)
                ->where('updated_at', '<', now()->subDays(self::DRAFT_EXPIRY_DAYS))
                ->orderBy('id')
                ->chunkById(100, function ($drafts) use ($applications, &$deleted) {
                    foreach ($drafts as $draft) {
                        $applications->destroy($draft, null, 'abandoned draft');
                        $deleted++;
                    }
                });

            $days = trim($settings->string('applications.retention_days'));

            if ($days === '' || ! ctype_digit($days)) {
                $audit->record('applications.prune.skipped', null, [
                    'reason' => 'applications.retention_days is blank: decided applications are kept indefinitely',
                    'drafts_deleted' => $deleted,
                ]);

                return $deleted;
            }

            RentalApplication::query()
                ->whereIn('status', [RentalApplication::STATUS_DECLINED, RentalApplication::STATUS_WITHDRAWN])
                ->whereNotNull('decided_at')
                ->where('decided_at', '<', now()->subDays((int) $days))
                ->orderBy('id')
                ->chunkById(100, function ($expired) use ($applications, &$deleted, $days) {
                    foreach ($expired as $application) {
                        $applications->destroy($application, null, "retention period of {$days} days");
                        $deleted++;
                    }
                });

            return $deleted;
        });
    }
}
