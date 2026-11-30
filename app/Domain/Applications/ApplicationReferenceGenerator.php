<?php

namespace App\Domain\Applications;

use Illuminate\Support\Facades\DB;

/**
 * APP-1001, APP-1002, …  [WP-58]
 *
 * The TicketNumberGenerator pattern on its own counter row: SELECT … FOR UPDATE
 * on the `counters` table (D-09), never MAX()+1, which reads without locking and
 * hands two concurrent submissions the same number.
 *
 * Issued on submission, not when a draft starts. Most drafts are abandoned, and
 * a number that only real applications consume is a number the office can read
 * as "how many people have applied".
 */
class ApplicationReferenceGenerator
{
    private const COUNTER = 'rental_application';

    private const FIRST = 1001;

    private const PREFIX = 'APP-';

    public function next(): string
    {
        return DB::transaction(function () {
            $row = DB::table('counters')->where('name', self::COUNTER)->lockForUpdate()->first();

            if (! $row) {
                DB::table('counters')->insertOrIgnore([
                    'name' => self::COUNTER,
                    'value' => self::FIRST - 1,
                ]);

                $row = DB::table('counters')->where('name', self::COUNTER)->lockForUpdate()->first();
            }

            $next = max((int) $row->value + 1, self::FIRST);

            DB::table('counters')->where('name', self::COUNTER)->update(['value' => $next]);

            return self::PREFIX.$next;
        });
    }
}
