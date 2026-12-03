<?php

namespace App\Http\Controllers;

use App\Actions\Digibee\CaptureDigibeeStreamBatch;
use App\Http\Requests\CaptureDigibeeStreamRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The Data Streaming capture (proof of concept): Digibee, configured as
 * "Splunk", posts here. Answers are HEC's own, so the sender reads them as a
 * Splunk would answer — a batch past the capture's size cap is acknowledged
 * all the same, since refusing it would only make the sender retry it.
 */
class DigibeeStreamCaptureController extends Controller
{
    public function store(CaptureDigibeeStreamRequest $request, CaptureDigibeeStreamBatch $capture): JsonResponse
    {
        $capture->handle($request, $request->authScheme());

        return response()->json(['text' => 'Success', 'code' => 0]);
    }

    /**
     * HEC's health check, which takes no token. Logged, because whether
     * Digibee checks health at all is one of the things the capture is for.
     */
    public function health(Request $request): JsonResponse
    {
        abort_if((string) config('services.digibee.stream_capture.token') === '', 404);

        Log::info('Digibee stream capture answered a GET.', [
            'path'       => '/' . $request->path(),
            'user_agent' => $request->userAgent(),
            'ip'         => $request->ip(),
        ]);

        return response()->json(['text' => 'HEC is healthy', 'code' => 17]);
    }
}
