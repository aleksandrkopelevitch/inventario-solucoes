<?php

namespace App\Support\Watch;

use Illuminate\Support\Str;

/**
 * A page's words, fit to leave iSol. The reader already removed what looks like a
 * credential; a short password does not look like one, so in a mail whatever
 * follows "senha:" goes too (spec §10). It costs a few harmless words.
 */
final class MailQuote
{
    private const NAMED_VALUE = '/\b(senhas?|password|passwd|pwd|secret|token|chave|api[ _-]?key|credencia(?:l|is))\b([^|\n:=]{0,30})[:=][^|\n]*?(?=\s*(?:\||\n|$))/iu';

    public static function of(string $text, int $limit = 240): string
    {
        return Str::limit((string) preg_replace(self::NAMED_VALUE, '$1$2: (ver na página)', $text), $limit);
    }
}
