<?php

namespace App\Enums;

/** What happened to an item. The sentence itself is written when it happens. */
enum WatchEventType: string
{
    case Detected = 'detected';
    case Moved = 'moved';
    case Completed = 'completed';
    case Dismissed = 'dismissed';
    case Restored = 'restored';
    case Owners = 'owners';
    case Labels = 'labels';
    case Date = 'date';
    case Confirmed = 'confirmed';
    case Joined = 'joined';
    case Page = 'page';
    case Comment = 'comment';
}
