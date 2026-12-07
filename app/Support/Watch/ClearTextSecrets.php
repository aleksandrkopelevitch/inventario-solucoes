<?php

namespace App\Support\Watch;

use App\Support\Digibee\Monitor\LogRedactor;
use App\Support\Documentation\LiteralVault;
use App\Support\Fold;

/**
 * Credentials somebody wrote on a page in clear text, outside `{% secret %}`.
 *
 * Two answers from one pass, and they are deliberately not the same size:
 *
 * - **what is redacted** before a model reads the line. Wide on purpose: this
 *   text is only read for dates and tasks, so a lost identifier costs nothing.
 * - **what is reported** as an exposed credential, for a person to protect.
 *   Narrow: a list full of pipeline names is a list nobody reads.
 *
 * LiteralVault alone is not enough. It is tuned to leave identifiers alone and
 * catches about a third of the keys shaped like the two found on a published
 * page on 2026-12-07 (base64 of a UUID). What it lacks is CONTEXT: the same
 * string under a column called "API Key" is not an identifier.
 */
final class ClearTextSecrets
{
    public const PLACEHOLDER = '[valor removido]';

    /** Folded. `chave` alone is left out: "chave estrangeira", "chave da NF-e". */
    private const LABEL = '(?:senhas?|passwords?|passwd|pwd|passphrase|segredos?|secrets?|tokens?|api[\s_-]?keys?|apikey|chaves? (?:de |da |do )?(?:api|acesso|integracao|producao|homologacao)|credencia(?:l|is)|authorization|bearer)';

    private const TOKEN = '/(?<![A-Za-z0-9+\/=_~-])[A-Za-z0-9+\/=_~-]{16,}/';

    private const DATE = '/^\(?\d{1,4}[\/.-]\d{1,2}([\/.-]\d{2,4})?/';

    /**
     * @param  string  $context  words around the text that may name it: a column header, the rest of the row
     * @return array{0: string, 1: list<string>} the text without credentials, and a hint for each that looks real: what names it and its length, never the value
     */
    public static function redact(string $text, string $context = ''): array
    {
        $exposed = [];

        // `senha: Abc@123`, `"x-api-key": "…"`, `Authorization: Bearer …`,
        // `client_secret=…`. Folding keeps character offsets, so the match is
        // made on the folded copy and cut out of the original.
        $folded = Fold::text($text);

        if (preg_match_all('/([a-z0-9_-]*' . self::LABEL . '[a-z0-9_-]*)["\'`*]*\s*[:=]\s*["\'`*]*(?:(?:bearer|basic)\s+)?([^\s"\'`*,;|<>{}\[\]]{6,})/u', $folded, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) > 0) {
            foreach (array_reverse($matches) as $match) {
                $start = mb_strlen(substr($folded, 0, $match[2][1]));
                $length = mb_strlen($match[2][0]);
                $value = mb_substr($text, $start, $length);

                if (! self::couldBeSecret($value)) {
                    continue;
                }

                // `AuthorizationCode` is a card payment's approval, not a key.
                if (self::looksReal($value) && preg_match('/authorization_?code/', $match[1][0]) !== 1) {
                    $exposed[] = self::hint(self::label($match[1][0]), $value);
                }

                $text = mb_substr($text, 0, $start) . self::PLACEHOLDER . mb_substr($text, $start + $length);
            }
        }

        // A cell holding nothing but a value, under or beside a label.
        if (preg_match('/^\S{6,}$/u', $text) === 1 && self::couldBeSecret($text) && ($label = self::label($context, $text)) !== null) {
            return [self::PLACEHOLDER, self::looksReal($text) && ! self::isName($text) ? [...$exposed, self::hint($label, $text)] : $exposed];
        }

        if (($label = self::label($context) ?? self::label($text)) !== null) {
            $line = $text;
            $text = (string) preg_replace_callback(self::TOKEN, function (array $match) use (&$exposed, $label, $line): string {
                [$token, $offset] = $match[0];

                if (! self::couldBeSecret($token) || preg_match('/[A-Za-z]/', $token) !== 1) {
                    return $token;
                }

                if (self::looksOpaque($token) && self::isNamed($token, substr($line, 0, $offset), substr($line, $offset + strlen($token), 3))) {
                    $exposed[] = self::hint($label, $token);
                }

                return self::PLACEHOLDER;
            }, $text, flags: PREG_OFFSET_CAPTURE);
        }

        // Opaque whatever is around it. Not reported: with nothing naming it, a
        // hash and a sample payload look the same as a key.
        $text = (string) preg_replace('/\[\[LIT-\d+\]\]/', self::PLACEHOLDER, LiteralVault::from([$text])->mask($text));

        return [$text, $exposed];
    }

    private static function hint(?string $label, string $value): string
    {
        return ($label ?? 'credencial') . ', ' . mb_strlen($value) . ' caracteres';
    }

    /**
     * The word in `$words` that names a credential, not counting `$except`
     * itself. Always one of our own words: it is printed in a report, and a word
     * taken from the page could be the value.
     */
    private static function label(string $words, string $except = ''): ?string
    {
        $words = $except === '' ? $words : str_replace($except, ' ', $words);

        if (preg_match('/(?<![a-z])' . self::LABEL . '(?![a-z])/u', Fold::text($words), $match) === 1) {
            return $match[0];
        }

        // Identifiers spelled as one word: `clientSecret`, `x-api-key`.
        foreach (preg_split('/[^\w-]+/u', $words, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (LogRedactor::isSecretKey($word)) {
                return 'credencial';
            }
        }

        return null;
    }

    /** Has a digit, and is not a date, an address, a file or a placeholder. */
    private static function couldBeSecret(string $value): bool
    {
        return preg_match('/\d/', $value) === 1
            && preg_match(self::DATE, $value) !== 1
            && preg_match('~^(https?://|www\.|/|\$|x{4,}|\*{3,})~i', $value) !== 1
            // `k8s/README.md:40-42`, `server/app.ts:248`: where, not what.
            && preg_match('~\.(ya?ml|[jt]sx?|php|py|md|json|xml|env|sql|java|cs|sh|txt|pdf|xlsx?|docx?)(\W|$)~i', $value) !== 1
            && ! str_contains($value, self::PLACEHOLDER);
    }

    /** Right after its label, a value needs little else to be taken for real. */
    private static function looksReal(string $value): bool
    {
        return mb_strlen($value) >= 8
            && preg_match('/\p{L}/u', $value) === 1
            && preg_match('/x{4,}|exemplo|example|seu_|your|obrigatori|caracteres|base64\(|^abc123|^token[_-]?\d+$/i', $value) !== 1
            && ! self::isCut($value);
    }

    /** "eyJhbGciOi...": a sample shortened by whoever wrote it. */
    private static function isCut(string $value): bool
    {
        return preg_match('/(\.{3}|…)\W*$/u', $value) === 1;
    }

    /** `zfl_consulta_token_v2`: words, and no digit but a version. */
    private static function isName(string $value): bool
    {
        return preg_match('/^[a-z]+([_-]([a-z]+|v\d+)){2,}$/', $value) === 1;
    }

    /**
     * Whether a label on the same line is really about this token, when the two
     * do not touch. The first complete run (2026-12-07) reported the path of a
     * URL, the id of a Digibee execution and the transaction id of a payload
     * whose `Authorization:` header was empty.
     */
    private static function isNamed(string $token, string $before, string $after): bool
    {
        if (self::isCut($token . $after) || preg_match('~https?://[^\s?]*$~i', $before) === 1) {
            return false;
        }

        // A bare UUID is an id far more often than a key: it needs its label
        // just before it. One alone in its cell was already taken above.
        return preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $token) !== 1
            || self::label(mb_substr(mb_scrub($before), -40)) !== null;
    }

    /** With the label further away, it also has to look random rather than named. */
    private static function looksOpaque(string $token): bool
    {
        if (preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $token) === 1 || preg_match('/^[0-9a-f]{24,}$/i', $token) === 1) {
            return true;
        }

        return strlen($token) >= 20
            && preg_match('/[a-z]/', $token) === 1
            && preg_match('/[A-Z]/', $token) === 1
            // A name is made of words, and a word is a long run of one case.
            && preg_match('/[a-z]{7,}|[A-Z]{7,}/', $token) !== 1;
    }
}
