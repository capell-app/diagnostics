<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\CommandPalette;

use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Takes secrets out of text before it is stored or shown: the answer of a command, and the error of a failed job.
 *
 * @method static string run(string $output, ?int $limit = null)
 */
final class RedactCommandPaletteOutputAction
{
    use AsFake;
    use AsObject;

    public const int OUTPUT_LIMIT = 4000;

    private const string REDACTION = '[redacted]';

    /** What the name of a secret contains. Names of exceptions, such as TokenMismatchException, are left alone. */
    private const string SECRET_NAME = '[A-Za-z0-9_.-]*(?:secret(?: key)?|token|password|passwd|pwd|passphrase|credential|(?:private|api|access|app|signing|encryption)[ _-]?key)(?![A-Za-z0-9_.-]*(?:Exception|Error)\b)[A-Za-z0-9_.-]*';

    /** Not a secret: already hidden, or a plain yes or no as in "using password: YES". */
    private const string HARMLESS = '(?!\[redacted\]|(?:yes|no|true|false|null|none)(?:[\s,;&\]})]|$))';

    /** Secrets that are recognised by their own form, wherever they stand. */
    private const array KNOWN_FORMS = [
        '/-----BEGIN [A-Z0-9 ]*PRIVATE KEY-----.*?(?:-----END [A-Z0-9 ]*PRIVATE KEY-----|\z)/s',
        '/\b(?:sk|pk|rk|whsec)[-_][A-Za-z0-9_-]{16,}/',
        '/\b(?:gh[pousr]_\w{20,}|github_pat_\w{20,}|glpat-[\w-]{16,}|xox[a-z]-[\w-]{10,}|(?:AKIA|ASIA)[0-9A-Z]{16}|AIza[\w-]{30,})/',
        '/\beyJ[\w-]+\.[\w-]+(?:\.[\w-]*)?/',
        '/\bbase64:[A-Za-z0-9+\/=]{20,}/',
    ];

    /**
     * Redacts the whole output first and only then truncates it, so a secret that straddles the
     * limit is never cut into a fragment the patterns no longer recognise.
     */
    public function handle(string $output, ?int $limit = null): string
    {
        $redacted = $this->replace([
            '/\b(Bearer)\s+[A-Za-z0-9._~+\/=-]{8,}/i',
            '/(Authorization[\'"]?\s*[:=]\s*[\'"]?\w+)\s+(?!\[redacted\])[^\s\'"]+/i',
        ], '$1 ' . self::REDACTION, $output);
        $redacted = $this->redactUrls($redacted);
        $redacted = $this->replace(self::KNOWN_FORMS, self::REDACTION, $redacted);
        $redacted = $this->redactNamedValues($redacted);

        return $limit === null ? $redacted : Str::limit($redacted, $limit, '');
    }

    /** User names stay, so one can still tell which account an address used. */
    private function redactUrls(string $output): string
    {
        // Up to the last @ before a space or a quote, because a password may itself hold an @ or a slash.
        $output = $this->replace('/\b([a-z][a-z0-9+.-]*:\/\/)([^:\s\/@\'"]*):(?!\d{1,5}(?:[\/?#]|$))([^\s\'"<>]+)@/im', '$1$2:' . self::REDACTION . '@', $output);
        // A key alone in front of the @, as in the address of a private repository.
        $output = $this->replace('/\b([a-z][a-z0-9+.-]*:\/\/)[\w~-]{16,}@/i', '$1' . self::REDACTION . '@', $output);

        return $this->replace('/([?&](?:[\w.-]*(?:key|token|secret|password|passwd|pwd|signature)|sig|auth|code)=)[^&\s\'"<>#]+/i', '$1' . self::REDACTION, $output);
    }

    private function redactNamedValues(string $output): string
    {
        // Only from the beginning of a word, so a long line of text is read once and not again from each letter.
        $name = '(?<![A-Za-z0-9_.-])' . self::SECRET_NAME;

        return $this->replace([
            // password => 'value', "token": "value", secret='value'
            '/([\'"]?' . $name . '[\'"]?\s*(?:=>|:|=(?!>))\s*)(?:"(?:\\\\.|[^"\\\\])*(?:"|\z)|\'(?:\\\\.|[^\'\\\\])*(?:\'|\z))/i',
            // A line of its own: everything behind the name belongs to the value.
            '/^(\s*' . $name . '[ \t]*(?:=>|:|=(?!>))[ \t]*)' . self::HARMLESS . '\S.*$/im',
            // In the middle of a line, up to the next space or separator.
            '/([\'"]?' . $name . '[\'"]?[ \t]*(?:=>|:|=(?!>))[ \t]*)' . self::HARMLESS . '(?![\'"])[^\s,;&\]})]+/i',
            // --password value
            '/(--' . self::SECRET_NAME . '[ \t]+)(?!\[redacted\]|-)\S+/i',
            // | API key | value |
            '/((?:\||│)[^|\n]*?\b(?:secret|token|password|credentials?|(?:private|api|access|app|signing|encryption)[ _-]?key)[ \t]*(?:\||│)[ \t]*)(?!\[redacted\])(?:(?!\||│)\S)(?:(?!\||│)[^\n])*/i',
        ], '$1' . self::REDACTION, $output);
    }

    /** @param string|list<string> $pattern */
    private function replace(string|array $pattern, string $replacement, string $output): string
    {
        // A pattern gives nothing back when a text is too much for it. Then nothing of the text is kept.
        return preg_replace($pattern, $replacement, $output) ?? self::REDACTION;
    }
}
