<?php

namespace App\Console\Commands;

use App\Actions\Watch\SendWatchDigest;
use Illuminate\Console\Command;

/** `watch:notify` mails what the watch has to say (docs-and-specs/proactive-watch.md §7.2). */
class WatchNotifyCommand extends Command
{
    protected $signature = 'watch:notify {--weekly : Send the weekly summary now, even if this week already had one}';

    protected $description = 'Mail what is due and what is new on the board, or the weekly summary';

    public function handle(SendWatchDigest $send): int
    {
        if ((array) config('watch.mail_to') === []) {
            $this->components->warn('WATCH_MAIL_TO is empty: nobody to write to.');

            return self::SUCCESS;
        }

        $digest = $send->handle((bool) $this->option('weekly'));

        $digest === null
            ? $this->components->info('Nothing new since the last mail: none sent.')
            : $this->components->info('Queued to ' . implode(', ', (array) config('watch.mail_to')) . ": {$digest->subject}");

        return self::SUCCESS;
    }
}
