<?php

namespace App\Actions\Watch;

use App\Mail\WatchDigestMail;
use App\Models\WatchItem;
use App\Models\WatchMail;
use App\Services\Watch\DigestBuilder;
use App\Support\Watch\Digest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Sends the day's mail, if there is one. The first of each week is the summary,
 * whatever day it ends up being: a Monday the server was down does not skip it, and
 * the very first mail ever is one, so the backlog arrives as numbers.
 */
class SendWatchDigest
{
    public function __construct(private readonly DigestBuilder $builder) {}

    public function handle(bool $weekly = false): ?Digest
    {
        $recipients = (array) config('watch.mail_to');

        if ($recipients === []) {
            return null;
        }

        $weekly = $weekly || ! WatchMail::query()->where('weekly', true)->where('sent_at', '>=', DigestBuilder::weekStart())->exists();
        $digest = $weekly ? $this->builder->weekly() : $this->builder->daily();

        if ($digest === null) {
            return null;
        }

        DB::transaction(function () use ($digest, $recipients) {
            foreach ($digest->alerts as $id => $step) {
                // Not `save()`: being mailed about is not a change of the item.
                WatchItem::query()->whereKey($id)->toBase()->update(['last_alert' => $step]);
            }

            WatchMail::query()->create([
                'weekly'  => $digest->weekly,
                'subject' => $digest->subject,
                'numbers' => array_map(fn (array $number): int => $number['count'], $digest->numbers),
                'sent_at' => now(),
            ]);

            // One message each, so nobody sees the others' addresses.
            foreach ($recipients as $to) {
                Mail::to($to)->queue((new WatchDigestMail($digest))->afterCommit());
            }
        });

        return $digest;
    }
}
