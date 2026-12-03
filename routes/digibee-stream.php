<?php

use App\Http\Controllers\DigibeeStreamCaptureController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Digibee Data Streaming capture (proof of concept)
|--------------------------------------------------------------------------
|
| Digibee's Data Streaming, configured as "Splunk", posts to the Endpoint URL
| it is given, speaking Splunk's HTTP Event Collector protocol. The path is
| HEC's own (`/services/collector`, with whatever tail a sender appends, such as
| `/event` or `/raw`) because a sender may assume it, and so may a health
| check, which HEC answers without a token.
|
| Not in the `web` group, like `/mcp`: the caller is a program holding a token,
| with no session and no CSRF token to offer. See config('services.digibee.
| stream_capture') for why this exists and how it is switched off.
|
*/

Route::post('services/collector/{tail?}', [DigibeeStreamCaptureController::class, 'store'])
    ->where('tail', '.*')
    ->name('digibee-stream.capture');

Route::get('services/collector/{tail?}', [DigibeeStreamCaptureController::class, 'health'])
    ->where('tail', '.*')
    ->name('digibee-stream.health');
