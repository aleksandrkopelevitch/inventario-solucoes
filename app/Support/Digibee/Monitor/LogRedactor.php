<?php

namespace App\Support\Digibee\Monitor;

/**
 * Masks what a production log line must not carry into a terminal or a model
 * prompt: credentials, always; personal data only where the text may leave
 * Leo.
 *
 * Measured, not hypothetical: on 2026-11-04 the Monitor showed three pipelines
 * (zfl-cli-analise-fin-detalhe, zfl-valida-credito-clie,
 * zfl-cliente-seleciona-penca) logging their whole inbound request — the
 * consumer's `Authorization: Basic` included. Over-redaction is the cheap side
 * of that trade: a masked credential costs a troubleshooting session nothing,
 * an unmasked one in a chat transcript costs a rotation.
 *
 * Personal data (CPF/CNPJ, e-mail, phone — evt-pedido-vtex-sap logs whole VTEX
 * orders) was masked too until 2026-12-16, when the owner lifted it: an order
 * is looked up by a customer's CPF, and a log that then reads `[cpf]` is
 * useless to the person or agent reading it. It is masked now only with
 * `maskPersonalData`, which the one surface served outside Leo turns on — a
 * board with a magic link (`ExecutionReading`). NAMES were never masked:
 * product names, pipeline names and SAP fields share the shape of a person's
 * name, and masking them would gut the logs this exists to read.
 */
final class LogRedactor
{
    /**
     * A key naming one of these WORDS holds a secret, whatever its value looks
     * like. Keys are read as words (`accessToken`, `access_token` and
     * `ACCESS-TOKEN` are all `access` + `token`), because an exact list of
     * spellings is what let `accessToken`, `clientSecret`, `api-key` and
     * `Ocp-Apim-Subscription-Key` through until 2026-12-05.
     */
    private const SECRET_WORDS = ['authorization', 'password', 'passwd', 'pwd', 'passphrase', 'senha', 'secret', 'token', 'apikey', 'credential', 'credentials', 'cookie'];

    /** ...or a word ENDING in one of these, for keys written as one word: `accesstoken`, `clientsecret`. */
    private const SECRET_SUFFIXES = ['token', 'secret', 'password', 'passwd', 'apikey', 'senha'];

    /**
     * ...or `key` right after one of these (`x-api-key`, `privateKey`,
     * `Ocp-Apim-Subscription-Key`). Deliberately NOT `access`: Split Fiscal's
     * `invoiceAccessKey` is the NF-e access key, a public fiscal number its
     * dashboard builds references from.
     */
    private const KEY_QUALIFIERS = ['api', 'subscription', 'private', 'secret', 'signing', 'client', 'encryption', 'master'];

    /**
     * Keys whose value identifies a person — matched anywhere in the key,
     * because the payloads name them freely: a real `"CpfCnpj":"…"` from
     * evt-insert-bq went through when only the bare `cpf`/`cnpj` were listed.
     */
    private const PERSONAL_KEYS = '/document|cpf|cnpj|email|e-mail|phone|telefone|celular|mobile/i';

    public function __construct(private readonly bool $maskPersonalData = false) {}

    public function redact(string $text): string
    {
        // "Authorization":"Basic …", "token":"…" — the key decides, so an
        // opaque value of any shape is caught, a number included.
        //
        // The quotes may be escaped: execution payloads are JSON held in a
        // JSON string, so a key reads `\"document\":\"…\"`. Missing that let a
        // real CNPJ and phone through on 2026-11-04. The two levels are two
        // patterns because they end a value differently: at the first `"`
        // that is not escaped, or at the first `\"`.
        $text = $this->pairs('/(?<!\\\\)"([^"\\\\]{1,100})"(\s*:\s*)(?:"((?:[^"\\\\]|\\\\.)*+)"|(-?\d[\d.eE+-]*))/', '"', $text);
        $text = $this->pairs('/\\\\"([^"\\\\]{1,100})\\\\"(\s*:\s*)(?:\\\\"((?:[^"\\\\]|\\\\[^"])*+)\\\\"|(-?\d[\d.eE+-]*))/', '\\"', $text);

        // XML elements, a namespace prefix and attributes allowed.
        $text = (string) preg_replace_callback(
            '/<((?:[\w.-]+:)?([\w.-]+))(\s[^>]*)?>([^<]+)<\/\1>/',
            fn (array $m) => self::isSecretKey($m[2]) ? "<{$m[1]}{$m[3]}>[redacted]</{$m[1]}>" : $m[0],
            $text,
        );

        $rules = [
            // Free text: a scheme followed by a credential, and bare JWTs.
            // Before the `key: value` rule below, which would otherwise take
            // the scheme for the value and leave the credential behind it.
            '/\b(Basic|Bearer)\s+[A-Za-z0-9._~+\/=-]{8,}/'                     => '$1 [redacted]',
            '/\beyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{5,}/' => '[redacted-jwt]',
        ];

        $text = (string) preg_replace(array_keys($rules), array_values($rules), $text);

        // `key=value` outside JSON: a URL's query string (a pipeline's caller
        // may authenticate with `?apikey=…`, and the platform echoes the whole
        // `absoluteURI` back — found in the Data Streaming capture of
        // 2026-12-03), a form body (`client_secret=…&grant_type=…`) and a
        // Java map printed into a log (`{apikey=…, Content-Type=…}`). A value
        // stops at `{`, `(`, `[` and `=`, or `headers={apikey=…}` would be read
        // as one `headers` pair and the key inside it never reached; a
        // base64 value only leaves its `==` padding behind.
        $text = (string) preg_replace_callback(
            '/(?<=^|[?&\s{,;(\["\']|\\\\[nrt])([A-Za-z][\w.-]{0,60})=([^&#"\'\\\\\s,;}{(\[=]+)/m',
            fn (array $m) => self::isSecretKey($m[1]) ? "{$m[1]}=[redacted]" : $m[0],
            $text,
        );

        // `key: value` outside JSON: a header block (`apikey: …`) or an object
        // literal. Two words at most, so `Authorization: Basic x1` loses both.
        //
        // Both rules also start a key after a quote or a literal `\n`: a
        // header block or a form body is often the VALUE of a JSON string
        // (`"text":"apikey: …\nAccept: …"`), where that is what precedes it.
        $text = (string) preg_replace_callback(
            '/(?<=^|[\s{,;"\']|\\\\[nrt])([A-Za-z][\w-]{0,60})(\s*:[ \t]*)([^\s,;"}{\\\\]+(?:[ \t][^\s,;"}{\\\\]+)?)/m',
            fn (array $m) => self::isSecretKey($m[1]) ? "{$m[1]}{$m[2]}[redacted]" : $m[0],
            $text,
        );

        if (! $this->maskPersonalData) {
            return $text;
        }

        $rules = [
            // Possessive and anchored to the START of a run, so a long blob
            // with no `@` is scanned once per run. An earlier note blamed the
            // unanchored form for a 200-execution listing that took minutes;
            // that was never measured against it (the retry failed on DNS),
            // and PCRE2's start-of-match optimizations keep that form linear
            // too — it only goes quadratic under (*NO_START_OPT). The growth
            // test in DigibeeMonitorLogsTest is what holds this now.
            '/(?<![A-Za-z0-9._%+-])[A-Za-z0-9._%+-]++@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/' => '[email]',
            '/\b\d{3}\.\d{3}\.\d{3}-\d{2}\b/'                                        => '[cpf]',
            '/\b\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}\b/'                                 => '[cnpj]',
            '/\+55\s?\(?\d{2}\)?\s?\d{4,5}-?\d{4}\b/'                                => '[phone]',
        ];

        return (string) preg_replace(array_keys($rules), array_values($rules), $text);
    }

    /**
     * Any structure as redacted JSON — twice on purpose. Each string first, at
     * its own level of escaping: a payload is JSON in a string, and its body
     * is often JSON in a string again, which encoding once more would push one
     * escape deeper than the key rules reach. Then the encoded whole, for
     * anything the structure itself carries.
     */
    public function json(mixed $data, int $flags = JSON_PRETTY_PRINT): string
    {
        if (is_array($data)) {
            array_walk_recursive($data, function (mixed &$value) {
                if (is_string($value)) {
                    $value = $this->redact($value);
                }
            });
        } elseif (is_string($data)) {
            $data = $this->redact($data);
        }

        return $this->redact((string) json_encode($data, $flags | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Whether a key names a secret, read as words: `clientSecret` and
     * `client_secret` are `client` + `secret`, `XApiKey` is `x` + `api` +
     * `key`. `secretaria` is one word, and not a secret.
     */
    public static function isSecretKey(string $key): bool
    {
        $spaced = (string) preg_replace(['/([a-z0-9])([A-Z])/', '/([A-Z])([A-Z][a-z])/'], '$1 $2', $key);
        $words = preg_split('/[^a-z0-9]+/', strtolower($spaced), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($words as $i => $word) {
            if (in_array($word, self::SECRET_WORDS, true)) {
                return true;
            }

            foreach (self::SECRET_SUFFIXES as $suffix) {
                if (str_ends_with($word, $suffix)) {
                    return true;
                }
            }

            if ($word === 'key' && in_array($words[$i - 1] ?? null, self::KEY_QUALIFIERS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Masks the value of every `"key": value` pair whose key names a secret
     * (any value) or, with `maskPersonalData`, a person (a string, or a number
     * of six digits or more).
     * The mask stays a JSON string, so a redacted document still parses.
     */
    private function pairs(string $pattern, string $quote, string $text): string
    {
        return (string) preg_replace_callback($pattern, function (array $m) use ($quote): string {
            [$whole, $key, $colon] = $m;
            $string = $m[3] ?? '';
            $number = $m[4] ?? '';
            $isNumber = $number !== '';
            $mask = "{$quote}{$key}{$quote}{$colon}{$quote}[redacted]{$quote}";

            if (self::isSecretKey($key)) {
                return $isNumber || $string !== '' ? $mask : $whole;
            }

            if ($this->maskPersonalData && preg_match(self::PERSONAL_KEYS, $key) === 1) {
                return ($isNumber ? preg_match('/^\d{6,}$/', $number) === 1 : $string !== '') ? $mask : $whole;
            }

            return $whole;
        }, $text);
    }
}
