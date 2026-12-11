<?php

namespace App\Http\Requests;

use App\Support\SplitFiscal\BoardTable;

/**
 * A board's table (App\Support\SplitFiscal\BoardTable) and its CSV: the
 * board's own filters, plus the table named in the URL — a key the board does
 * not declare is a 404.
 */
class BoardTableRequest extends SplitFiscalBoardRequest
{
    public function table(): BoardTable
    {
        $table = BoardTable::find($this->digibeeBoard(), (string) $this->route('table'));

        abort_if($table === null, 404);

        return $table;
    }
}
