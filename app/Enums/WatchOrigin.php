<?php

namespace App\Enums;

/** Who put an item on the board: a page, iSol's own sums, or a person. */
enum WatchOrigin: string
{
    case Extracted = 'extracted';
    case Computed = 'computed';
    case Manual = 'manual';
}
