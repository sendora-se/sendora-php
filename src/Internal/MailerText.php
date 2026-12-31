<?php

declare(strict_types=1);

namespace Sendora\Internal;

/**
 * An email's texts as SMTP submission keeps them. Nobody may be there to
 * mend an email, so it goes without what the API or JSON refuses.
 *
 * @internal
 */
final class MailerText
{
    /** Without NUL, which the API refuses in a subject, a name and a header. */
    public static function storable(#[\SensitiveParameter] string $text): string
    {
        return self::wellFormed(\str_replace("\0", '', $text));
    }

    /** Empty for nothing but blanks, which the API refuses as a name and as a tag. */
    public static function visible(#[\SensitiveParameter] string $text): string
    {
        $kept = self::storable($text);

        return \preg_match('/[^\s\x{FEFF}]/u', $kept) === 1 ? $kept : '';
    }

    /**
     * With U+FFFD for a broken character, such as the half emoji that
     * `substr()` leaves. `mb_scrub()` would write what the app has set for
     * the whole process, `?` by default, so `htmlspecialchars()` does it.
     */
    public static function wellFormed(#[\SensitiveParameter] string $text): string
    {
        return \preg_match('//u', $text) !== false ? $text : \htmlspecialchars_decode(\htmlspecialchars($text, \ENT_SUBSTITUTE, 'UTF-8'));
    }
}
