<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One mail of the proactive watch, as it was handed to the queue. */
class WatchMail extends Model
{
    public $timestamps = false;

    protected $fillable = ['weekly', 'subject', 'numbers', 'sent_at'];

    protected function casts(): array
    {
        return ['weekly' => 'boolean', 'numbers' => 'array', 'sent_at' => 'immutable_datetime'];
    }
}
