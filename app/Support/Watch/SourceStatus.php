<?php

namespace App\Support\Watch;

use App\Support\Fold;

/** A status cell as the page writes it: "✅ Resolvido", "🟡 Em análise". */
final class SourceStatus
{
    private const CLOSED = '/\b(resolvid|concluid|finalizad|encerrad|entregue|feit[oa]\b|cancelad|descartad|done\b|ok\b)/';

    /** "Não concluído", "parcialmente resolvido", "a ser finalizado" are still open. */
    private const NOT_YET = '/\b(nao|parcial\w*|falta\w*|a ser|quase)\b/';

    public static function isClosed(?string $status): bool
    {
        if (blank($status)) {
            return false;
        }

        $text = Fold::text($status);

        if (preg_match(self::NOT_YET, $text) === 1) {
            return false;
        }

        return preg_match(self::CLOSED, $text) === 1 || preg_match('/^\s*(✅|✔|☑)/u', $status) === 1;
    }
}
