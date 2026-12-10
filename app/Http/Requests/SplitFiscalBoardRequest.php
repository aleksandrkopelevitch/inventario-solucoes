<?php

namespace App\Http\Requests;

use App\Enums\DigibeeBoard;
use App\Services\SplitFiscal\SplitFiscalBoard;
use App\Support\SplitFiscal\SplitFiscalFlows;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A monitoring board's filters — the page, its poll and its refresh, on both
 * surfaces. Every surface is open (any account, or the magic link's token,
 * resolved in the controller), so authorization is not decided here.
 *
 * Which board is the route's `board` default (routes/web.php); the magic link,
 * whose routes carry none, is Split Fiscal's.
 */
class SplitFiscalBoardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'period'  => ['nullable', Rule::in(array_keys(SplitFiscalBoard::PERIODS))],
            'process' => ['nullable', Rule::in(array_keys(SplitFiscalFlows::processes($this->digibeeBoard())))],
            'status'  => ['nullable', Rule::in(array_keys(SplitFiscalBoard::STATUSES))],
            // Only on a board that routes its calls (SVL ⇄ ERP: SAP, Viasoft).
            'destination' => ['nullable', Rule::in(array_keys(SplitFiscalFlows::destinations($this->digibeeBoard())))],
            'reference'   => ['nullable', 'string', 'max:120'],
            // The poll: the newest read the screen already shows.
            'v' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function board(): SplitFiscalBoard
    {
        $reference = trim((string) $this->validated('reference'));

        return new SplitFiscalBoard(
            digibeeBoard: $this->digibeeBoard(),
            period: $this->validated('period') ?? '24h',
            process: $this->validated('process'),
            status: $this->validated('status') ?? 'all',
            destination: $this->validated('destination'),
            reference: $reference === '' ? null : $reference,
        );
    }

    public function digibeeBoard(): DigibeeBoard
    {
        return DigibeeBoard::current();
    }

    public function shownVersion(): int
    {
        return (int) $this->validated('v');
    }
}
