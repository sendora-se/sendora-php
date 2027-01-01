<?php

declare(strict_types=1);

namespace Sendora\Internal;

use Sendora\Attachment;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Header\Headers;
use Symfony\Component\Mime\Header\ParameterizedHeader;
use Symfony\Component\Mime\Header\UnstructuredHeader;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\Part\AbstractMultipartPart;
use Symfony\Component\Mime\Part\AbstractPart;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\TextPart;

/**
 * An email's text, HTML and files. A body that the app built itself is
 * read as Sendora's SMTP submission reads a message, from the headers that
 * Symfony writes each part with.
 *
 * @internal
 *
 * @phpstan-type Part array{content: string, headers: Headers, isAlternative: bool}
 * @phpstan-type File array{content: string, name: string, type: string, contentId: null|string}
 */
final class MailerContent
{
    /** A parameter of a header, its value a quoted string or whatever stands before the next semicolon. */
    private const PARAMETER = '/;\s*([^\s=;]+)\s*=\s*("(?:[^"\\\\]|\\\\.)*"|[^;]*)/';
    /**
     * SMTP submission reads each of these as the wider charset that holds
     * it. A text with a € or a curly quote often says ISO-8859-1.
     */
    private const WIDER_CHARSETS = [
        'iso-8859-1' => 'Windows-1252',
        'iso8859-1' => 'Windows-1252',
        'latin1' => 'Windows-1252',
        'iso-8859-9' => 'Windows-1254',
        'iso8859-9' => 'Windows-1254',
        'latin5' => 'Windows-1254',
        'us-ascii' => 'UTF-8',
        'ascii' => 'UTF-8',
    ];
    private const IN_HTML = ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', "\r\n" => "<br/>\n", "\r" => "<br/>\n", "\n" => "<br/>\n"];
    private const FILE_ENDINGS = [
        'application/json' => '.json',
        'application/msword' => '.doc',
        'application/pdf' => '.pdf',
        'application/vnd.ms-excel' => '.xls',
        'application/vnd.ms-powerpoint' => '.ppt',
        'application/vnd.oasis.opendocument.presentation' => '.odp',
        'application/vnd.oasis.opendocument.spreadsheet' => '.ods',
        'application/vnd.oasis.opendocument.text' => '.odt',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => '.pptx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => '.xlsx',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => '.docx',
        'application/xml' => '.xml',
        'application/zip' => '.zip',
        'image/gif' => '.gif',
        'image/jpeg' => '.jpg',
        'image/jpg' => '.jpg',
        'image/png' => '.png',
        'image/webp' => '.webp',
        'message/rfc822' => '.eml',
        'text/csv' => '.csv',
        'text/html' => '.html',
        'text/plain' => '.txt',
        'text/xml' => '.xml',
    ];
    /** RFC 2045's token, within the 40 characters that RFC 2978 gives a charset's name. */
    private const CHARSET = '/\A[A-Za-z0-9!#$%&\'*+.^_`{|}~-]{1,40}\z/';

    /**
     * Symfony sends the app's own body alone. Here what `text()` and
     * `html()` set goes where that body has neither, and so does each file
     * that `attach()` added and that body lacks, so that nothing is lost.
     *
     * @return array{text: null|string, html: null|string, attachments: list<Attachment>}
     *
     * @throws TransportException the app's body has a part that is neither text nor a file, or a text is in a charset PHP cannot convert
     */
    public static function of(#[\SensitiveParameter] Email $email): array
    {
        $body = self::ownBody($email);
        $parts = $body === null ? [] : self::parts($body);
        [$text, $html] = self::shown($parts);
        if ($text === null && $html === null) {
            $text = self::utf8($email->getTextBody(), $email->getTextCharset() ?? 'utf-8');
            $html = self::utf8($email->getHtmlBody(), $email->getHtmlCharset() ?? 'utf-8');
        }
        $images = new MailerImages($html ?? '');
        $files = [];
        $contents = [];
        foreach ($parts as $part) {
            if (self::kind($part['headers']) === null) {
                $files[] = self::ownFile($part, $images);
                $contents[] = $part['content'];
            }
        }
        $contentIds = $images->contentIds($email->getAttachments());
        foreach ($email->getAttachments() as $place => $part) {
            $file = self::attachedFile($part, $contentIds[$place]);
            if (!\in_array($file['content'], $contents, true)) {
                $files[] = $file;
            }
        }

        return ['text' => $text, 'html' => $html === null ? null : $images->html(), 'attachments' => self::attachments($files)];
    }

    /**
     * The body that the app set, `null` if it set none. An `Email` without
     * one answers `getBody()` with one that it builds, so its parent's
     * getter is asked, unless the app's own class has another.
     */
    private static function ownBody(#[\SensitiveParameter] Email $email): ?AbstractPart
    {
        $getter = new \ReflectionMethod($email, 'getBody');
        if ($getter->class === Email::class) {
            $getter = new \ReflectionMethod(Message::class, 'getBody');
        }
        $body = $getter->invoke($email);

        return $body instanceof AbstractPart ? $body : null;
    }

    /**
     * Each part that is no multipart, its content read once, since a stream
     * may not rewind.
     *
     * @return list<Part>
     *
     * @throws TransportException
     */
    private static function parts(#[\SensitiveParameter] AbstractPart $part, bool $isAlternative = false): array
    {
        if ($part instanceof AbstractMultipartPart) {
            $isAlternative = $isAlternative || $part->getMediaSubtype() === 'alternative';
            $parts = [];
            foreach ($part->getParts() as $child) {
                $parts = [...$parts, ...self::parts($child, $isAlternative)];
            }

            return $parts;
        }
        if (!$part instanceof TextPart) {
            throw new TransportException("Sendora writes each email itself, from text, HTML and files, and cannot send this message's {$part->getMediaType()}/{$part->getMediaSubtype()} part. Build the body from TextPart, DataPart and multipart parts alone, without S/MIME or PGP.");
        }

        return [['content' => $part->getBody(), 'headers' => $part->getPreparedHeaders(), 'isAlternative' => $isAlternative]];
    }

    /**
     * The text and the HTML that a mail client shows. As over SMTP, the
     * parts of a kind are joined. A text outside an alternative stands in
     * the HTML too, and an HTML part there leaves an empty line in the text.
     *
     * @param list<Part> $parts
     *
     * @return array{null|string, null|string}
     *
     * @throws TransportException
     */
    private static function shown(#[\SensitiveParameter] array $parts): array
    {
        $shown = ['text' => [], 'html' => []];
        $has = ['text' => false, 'html' => false];
        foreach ($parts as ['content' => $content, 'headers' => $headers, 'isAlternative' => $isAlternative]) {
            $kind = self::kind($headers);
            if ($kind === null || $content === '') {
                continue;
            }
            $written = self::converted($content, self::parameter($headers, 'Content-Type', 'charset') ?? 'utf-8');
            $has[$kind] = true;
            $shown[$kind][] = $written;
            if ($isAlternative) {
                continue;
            }
            if ($kind === 'text') {
                $shown['html'][] = self::asHtml($written);
            } else {
                $shown['text'][] = '';
            }
        }

        return [
            $has['text'] ? \implode("\n", $shown['text']) : null,
            $has['html'] ? \implode("<br/>\n", $shown['html']) : null,
        ];
    }

    private static function asHtml(#[\SensitiveParameter] string $text): string
    {
        return \trim($text) === '' ? '' : \strtr($text, self::IN_HTML);
    }

    /**
     * Whether a mail client shows the part as text or as HTML; `null` for a
     * file. A text file sent inline is shown too.
     *
     * @return null|'html'|'text'
     */
    private static function kind(#[\SensitiveParameter] Headers $headers): ?string
    {
        if (!\in_array(self::value($headers, 'Content-Disposition'), ['', 'inline'], true)) {
            return null;
        }

        return match (self::value($headers, 'Content-Type')) {
            'text/plain' => 'text',
            'text/html' => 'html',
            default => null,
        };
    }

    /**
     * A file of the app's own body. Quoted-printable writes a text's line
     * ends as CRLF, which a calendar must have.
     *
     * @param Part $part
     *
     * @return File
     */
    private static function ownFile(#[\SensitiveParameter] array $part, #[\SensitiveParameter] MailerImages $images): array
    {
        ['content' => $content, 'headers' => $headers] = $part;
        if (\str_starts_with(self::value($headers, 'Content-Type'), 'text/') && self::value($headers, 'Content-Transfer-Encoding') === 'quoted-printable') {
            $content = (string) \preg_replace('/\r\n?|\n/', "\r\n", $content);
        }
        $name = self::parameter($headers, 'Content-Disposition', 'filename') ?? self::parameter($headers, 'Content-Type', 'name') ?? '';

        return [
            'content' => $content,
            'name' => $name,
            'type' => $headers->get('Content-Type')?->getBodyAsString() ?? '',
            'contentId' => self::ownContentId($headers, $name, $images),
        ];
    }

    /**
     * The id that the part has, whatever its disposition. A signed email
     * has an image from `embed()` without one, if only its CSS names the
     * image, and then the file name is the id.
     */
    private static function ownContentId(#[\SensitiveParameter] Headers $headers, string $name, #[\SensitiveParameter] MailerImages $images): ?string
    {
        $written = \trim($headers->get('Content-ID')?->getBodyAsString() ?? '', '<> ');
        if ($written !== '') {
            return $written;
        }

        return self::value($headers, 'Content-Disposition') === 'inline' ? $images->idInHtml($name) : null;
    }

    /**
     * A file from `attach()` or `embed()`. The app may give its charset as a
     * header's parameter, which `getContentType()` leaves out.
     *
     * @return File
     */
    private static function attachedFile(#[\SensitiveParameter] DataPart $part, ?string $contentId): array
    {
        $charset = self::parameter($part->getHeaders(), 'Content-Type', 'charset');

        return [
            'content' => $part->getBody(),
            'name' => MailerImages::nameOf($part),
            'type' => $part->getContentType() . ($charset === null ? '' : "; charset={$charset}"),
            'contentId' => $contentId,
        ];
    }

    /**
     * Each file with content. A name with a path keeps its last part, since
     * the API takes a file name alone.
     *
     * @param list<File> $files
     *
     * @return list<Attachment>
     */
    private static function attachments(#[\SensitiveParameter] array $files): array
    {
        $attachments = [];
        foreach ($files as ['content' => $content, 'name' => $written, 'type' => $writtenType, 'contentId' => $contentId]) {
            if ($content === '') {
                continue;
            }
            $type = self::typeWithCharset($writtenType);
            $name = self::lastSegment(MailerText::wellFormed($written));
            if ($name === '') {
                $name = self::missingName($type, $attachments);
            }
            $attachments[] = Attachment::fromBytes($content, name: $name, contentType: $type, contentId: $contentId === '' ? $name : $contentId);
        }

        return $attachments;
    }

    /**
     * As SMTP submission names a file without a name, so that a move to the
     * driver changes no file's name.
     *
     * @param list<Attachment> $earlier
     */
    private static function missingName(string $type, #[\SensitiveParameter] array $earlier): string
    {
        $place = \count($earlier) + 1;
        $bareType = \strtolower(\explode(';', $type)[0]);
        if ($bareType !== 'text/calendar') {
            return "bilaga-{$place}" . (self::FILE_ENDINGS[$bareType] ?? '');
        }

        return \in_array('invite.ics', \array_column($earlier, 'name'), true) ? "invite-{$place}.ics" : 'invite.ics';
    }

    /**
     * The API keeps no parameter but a charset with a valid name, and leaves
     * out the rest, as SMTP submission does.
     */
    private static function typeWithCharset(string $written): string
    {
        $type = \trim(\explode(';', $written)[0]);
        $charset = self::parameterIn($written, 'charset') ?? '';

        return \preg_match(self::CHARSET, $charset) === 1 ? "{$type}; charset={$charset}" : $type;
    }

    /** What follows a file name's last slash or backslash, as Twig names an image after its template path. */
    private static function lastSegment(string $written): string
    {
        $tail = \strrchr(\strtr($written, '\\', '/'), '/');

        return $tail === false ? $written : \substr($tail, 1);
    }

    /** A header's value in lower case, without its parameters; empty for a header that the part lacks. */
    private static function value(#[\SensitiveParameter] Headers $headers, string $name): string
    {
        return \strtolower(\trim(\explode(';', $headers->get($name)?->getBodyAsString() ?? '')[0]));
    }

    /**
     * A header's parameter, which the app may write into the value, as in
     * the subtype `calendar; name="invite.ics"`; `null` for an empty one.
     */
    private static function parameter(#[\SensitiveParameter] Headers $headers, string $header, string $name): ?string
    {
        $written = $headers->get($header);
        if (!$written instanceof UnstructuredHeader) {
            return null;
        }
        $value = self::parameterIn($written->getValue(), $name) ?? ($written instanceof ParameterizedHeader ? $written->getParameter($name) : '');

        return $value === '' ? null : $value;
    }

    private static function parameterIn(string $written, string $name): ?string
    {
        \preg_match_all(self::PARAMETER, $written, $parameters, \PREG_SET_ORDER);
        foreach ($parameters as [, $key, $value]) {
            if (\strcasecmp($key, $name) === 0) {
                return \trim($value, " \t\"");
            }
        }

        return null;
    }

    /**
     * A body read whole, a stream rewound where it can be, in UTF-8; `null`
     * for an empty one.
     *
     * @param null|resource|string $body
     *
     * @throws TransportException
     */
    private static function utf8(#[\SensitiveParameter] mixed $body, string $charset): ?string
    {
        if ($body === null) {
            return null;
        }
        $text = (new TextPart($body))->getBody();

        return $text === '' ? null : self::converted($text, $charset);
    }

    /** @throws TransportException */
    private static function converted(#[\SensitiveParameter] string $text, string $charset): string
    {
        $wider = self::WIDER_CHARSETS[\strtolower($charset)] ?? $charset;
        if (\strcasecmp($wider, 'UTF-8') === 0) {
            return MailerText::wellFormed($text);
        }
        try {
            $converted = \mb_convert_encoding($text, 'UTF-8', $wider);
        } catch (\ValueError) {
            $converted = false;
        }
        if ($converted === false) {
            throw new TransportException("PHP cannot convert the message's text from {$charset} to UTF-8, which the API takes.");
        }

        return $converted;
    }
}
