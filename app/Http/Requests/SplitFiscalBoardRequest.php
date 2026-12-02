<?php

namespace App\Http\Requests;

use App\Services\SplitFiscal\SplitFiscalBoard;
use App\Support\SplitFiscal\SplitFiscalFlows;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The Split Fiscal board's filters — the page, its poll and its refresh, on
 * both surfaces. Every surface is open (any account, or the magic link's
 * token, resolved in the controller), so authorization is not decided here.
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
            'period'    => ['nullable', Rule::in(array_keys(SplitFiscalBoard::PERIODS))],
            'process'   => ['nullable', Rule::in(array_keys(SplitFiscalFlows::processes()))],
            'status'    => ['nullable', Rule::in(array_keys(SplitFiscalBoard::STATUSES))],
            'reference' => ['nullable', 'string', 'max:120'],
            // The poll: the newest read the screen already shows.
            'v' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function board(): SplitFiscalBoard
    {
        $reference = trim((string) $this->validated('reference'));

        return new SplitFiscalBoard(
            period: $this->validated('period') ?? '24h',
            process: $this->validated('process'),
            status: $this->validated('status') ?? 'all',
            reference: $reference === '' ? null : $reference,
        );
    }

    public function shownVersion(): int
    {
        return (int) $this->validated('v');
    }
}
