<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;

/**
 * One batch from Digibee's Data Streaming, posted as Splunk HEC.
 *
 * The body is not validated: learning its shape is the whole point of the
 * capture, so nothing here may refuse it for looking unexpected. Only the token
 * is checked — HEC sends it as `Authorization: Splunk <token>`, but the SCHEME
 * is accepted whatever it is and recorded with the batch, since which one
 * Digibee uses is one of the things being measured. A refusal is logged with
 * the scheme it carried (never the value), so a sender that authenticates some
 * other way shows up in the log instead of as silence.
 */
class CaptureDigibeeStreamRequest extends FormRequest
{
    public function authorize(): bool
    {
        $expected = (string) config('services.digibee.stream_capture.token');

        abort_if($expected === '', 404);

        return hash_equals($expected, $this->credential());
    }

    public function rules(): array
    {
        return [];
    }

    /** The scheme the Authorization header carried, if any (`Splunk`, `Bearer`…). */
    public function authScheme(): ?string
    {
        $header = trim((string) $this->header('Authorization'));

        return str_contains($header, ' ') ? strtok($header, ' ') : null;
    }

    private function credential(): string
    {
        $header = trim((string) $this->header('Authorization'));

        return str_contains($header, ' ') ? trim(substr($header, strpos($header, ' ') + 1)) : $header;
    }

    /** HEC's own answer to a bad token, so a sender reads it as one. */
    protected function failedAuthorization(): void
    {
        Log::warning('Digibee stream capture refused a request.', [
            'scheme'     => $this->authScheme(),
            'has_header' => $this->hasHeader('Authorization'),
            'path'       => '/' . $this->path(),
            'user_agent' => $this->userAgent(),
            'ip'         => $this->ip(),
        ]);

        throw new HttpResponseException(response()->json(['text' => 'Invalid token', 'code' => 4], 401));
    }
}
