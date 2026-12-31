<?php

declare(strict_types=1);

namespace Sendora\Internal;

use Sendora\Attachment;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Header\HeaderInterface;
use Symfony\Component\Mime\Header\Headers;
use Symfony\Component\Mime\Header\MailboxListHeader;
use Symfony\Component\Mime\Header\ParameterizedHeader;
use Symfony\Component\Mime\Header\UnstructuredHeader;
use Symfony\Component\Mime\Message;

/**
 * A Symfony email as the arguments of `email->send()`, read as Sendora's
 * SMTP submission reads a message: the envelope says who gets it, the
 * headers how it shows, and the tag, metadata and `X-Sendora-` headers
 * what the API's own fields would.
 *
 * @internal
 *
 * @phpstan-type Recipient array{email: string, name: null|string}
 * @phpstan-type SendArguments array{
 *     from: Recipient,
 *     to: list<Recipient>,
 *     subject: string,
 *     streamId: null|string,
 *     cc: list<Recipient>,
 *     bcc: list<Recipient>,
 *     text: null|string,
 *     html: null|string,
 *     headers: array<string, string>,
 *     attachments: list<Attachment>,
 *     tag: null|string,
 *     metadata: array<array-key, string>,
 *     idempotencyKey: null|string,
 *     trackOpens: null|bool,
 *     trackLinks: null|bool,
 * }
 */
final class MailerMapping
{
    /** SMTP submission passes these on, and every other `X-` header but Sendora's own and those it reads. */
    private const PASSED = ['Reply-To', 'In-Reply-To', 'References', 'List-Unsubscribe', 'List-Unsubscribe-Post'];
    private const PASSED_PREFIX = 'X-';
    private const OWN_PREFIX = 'X-Sendora-';
    /** Sendora's own header first: the first of these that a message has gives its tag. */
    private const TAG_HEADERS = ['X-Sendora-Tag', 'X-Tag'];
    /** Sendora's own prefix last, so its entry wins over the other's for the same key. */
    private const METADATA_PREFIXES = ['X-Metadata-', 'X-Sendora-Metadata-'];
    private const STREAM_HEADER = 'X-Sendora-Stream';
    private const IDEMPOTENCY_HEADER = 'X-Sendora-Idempotency-Key';
    private const TRACK_OPENS_HEADER = 'X-Sendora-Track-Opens';
    private const TRACK_LINKS_HEADER = 'X-Sendora-Track-Links';
    /** Symfony's `TrackingHeader`, read by its name, since Symfony has the class only from 8.2 on. */
    private const SYMFONY_TRACKING_HEADER = 'X-Track';
    private const SYMFONY_FLAG = '/^[ \t]*(?:opens|clicks)[ \t]*=[ \t]*(?:true|false|default)[ \t]*\z/';
    private const MAX_HEADER_VALUE = 998;

    /**
     * @return SendArguments
     *
     * @throws TransportException the message cannot be one send: it has two From addresses or two different tags, a tracking header that is not `true` or `false` or is both, or text in a charset PHP cannot convert
     */
    public static function arguments(
        #[\SensitiveParameter]
        Message $message,
        #[\SensitiveParameter]
        Envelope $envelope,
        ?string $stream,
    ): array {
        $isSigned = !$message instanceof Email;
        $email = $isSigned ? new Email($message->getHeaders(), $message->getBody()) : $message;
        $headers = $email->getHeaders();
        $recipients = self::recipients($email, $envelope, $isSigned);
        $content = MailerContent::of($email);

        return [
            'from' => self::from($email, $envelope),
            'to' => $recipients['to'],
            'subject' => MailerText::storable($email->getSubject() ?? ''),
            'streamId' => self::first($headers, self::STREAM_HEADER) ?? $stream,
            'cc' => $recipients['cc'],
            'bcc' => $recipients['bcc'],
            'text' => $content['text'],
            'html' => $content['html'],
            'headers' => self::passed($headers),
            'attachments' => $content['attachments'],
            'tag' => self::tag($headers),
            'metadata' => self::metadata($headers),
            'idempotencyKey' => self::first($headers, self::IDEMPOTENCY_HEADER),
            'trackOpens' => self::tracking($headers, self::TRACK_OPENS_HEADER, 'opens'),
            'trackLinks' => self::tracking($headers, self::TRACK_LINKS_HEADER, 'clicks'),
        ];
    }

    /**
     * The From header's one address, or the envelope's sender for a message
     * with none, as over SMTP. Laravel puts its return path in the envelope,
     * so the header wins.
     *
     * @return Recipient
     *
     * @throws TransportException
     */
    private static function from(
        #[\SensitiveParameter]
        Email $email,
        #[\SensitiveParameter]
        Envelope $envelope,
    ): array {
        $from = $email->getFrom();
        if (\count($from) > 1) {
            throw new TransportException(\sprintf('A message sent through Sendora has one From address, and this one has %d.', \count($from)));
        }

        return self::recipient($from[0] ?? $envelope->getSender());
    }

    /**
     * Each of the envelope's recipients once, placed by the headers: To
     * first, then Cc, then Bcc. One that no header names goes to `bcc`, so
     * that nobody else sees it. A header's address that the envelope lacks
     * gets nothing.
     *
     * The API requires a `to`, and a listener that redirects every email
     * leaves none. Then the first unnamed recipient goes there. Symfony's
     * signers hand over a plain `Message` without the Bcc header, so in it
     * that recipient may be a hidden copy, and has to be alone.
     *
     * @return array{to: list<Recipient>, cc: list<Recipient>, bcc: list<Recipient>}
     */
    private static function recipients(
        #[\SensitiveParameter]
        Email $email,
        #[\SensitiveParameter]
        Envelope $envelope,
        bool $isSigned,
    ): array {
        $named = [];
        foreach (['to' => $email->getTo(), 'cc' => $email->getCc(), 'bcc' => $email->getBcc()] as $kind => $addresses) {
            foreach ($addresses as $address) {
                $named[self::key($address)] ??= [$kind, $address];
            }
        }
        $placed = ['to' => [], 'cc' => [], 'bcc' => []];
        foreach ($envelope->getRecipients() as $recipient) {
            $key = self::key($recipient);
            [$kind, $address] = $named[$key] ?? ['bcc', $recipient];
            $placed[$kind][$key] ??= self::recipient($address);
        }
        $unnamed = \array_key_first(\array_diff_key($placed['bcc'], $named));
        $isAlone = \count($placed['cc']) + \count($placed['bcc']) === 1;
        if ($placed['to'] === [] && $unnamed !== null && ($isAlone || !$isSigned)) {
            $placed['to'][] = $placed['bcc'][$unnamed];
            unset($placed['bcc'][$unnamed]);
        }

        return ['to' => \array_values($placed['to']), 'cc' => \array_values($placed['cc']), 'bcc' => \array_values($placed['bcc'])];
    }

    /** How an envelope's address is matched with a header's: lowercased, its domain IDN-encoded. */
    private static function key(#[\SensitiveParameter] Address $address): string
    {
        return \strtolower($address->getEncodedAddress());
    }

    /**
     * The address with its domain IDN-encoded, as the API takes it, and its
     * name; one of nothing but blanks is `null`, since the API refuses it.
     *
     * @return Recipient
     */
    private static function recipient(#[\SensitiveParameter] Address $address): array
    {
        $name = MailerText::visible($address->getName());

        return ['email' => $address->getEncodedAddress(), 'name' => $name === '' ? null : $name];
    }

    /**
     * The headers SMTP submission passes on, the first of each name that
     * has a value, with their values as the API takes them.
     *
     * @return array<string, string>
     */
    private static function passed(#[\SensitiveParameter] Headers $headers): array
    {
        $firsts = [];
        foreach (self::all($headers) as $header) {
            $name = $header->getName();
            $key = \strtolower($name);
            if (isset($firsts[$key]) || !self::passes($name) || self::symfonyFlags($header) !== []) {
                continue;
            }
            $value = self::value($header);
            if ($value !== '') {
                $firsts[$key] = [$name, $value];
            }
        }
        $passed = [];
        foreach ($firsts as $lower => [$name, $value]) {
            $passed[$name] = $lower === 'references' ? self::referencesWithin($value) : $value;
        }

        return $passed;
    }

    private static function passes(string $name): bool
    {
        if (self::isOneOf($name, self::PASSED)) {
            return true;
        }
        if (self::isOneOf($name, self::TAG_HEADERS)) {
            return false;
        }
        foreach ([...self::METADATA_PREFIXES, self::OWN_PREFIX] as $prefix) {
            if (self::startsWith($name, $prefix)) {
                return false;
            }
        }

        return self::startsWith($name, self::PASSED_PREFIX);
    }

    /**
     * A header's value decoded and unfolded. Symfony's `getBodyAsString()`
     * folds a long value and encodes words outside ASCII: the API refuses
     * the fold, and would write the encoded words into the message as text.
     * Reply-To's addresses are written out with their names decoded, as
     * SMTP submission writes them, so the API reads them as addresses.
     */
    private static function value(#[\SensitiveParameter] HeaderInterface $header): string
    {
        if ($header instanceof MailboxListHeader) {
            $mailboxes = [];
            foreach ($header->getAddresses() as $address) {
                $mailboxes[] = self::mailbox($address);
            }
            $value = \implode(', ', $mailboxes);
        } elseif ($header instanceof UnstructuredHeader && !$header instanceof ParameterizedHeader) {
            $value = $header->getValue();
        } else {
            $value = $header->getBodyAsString();
        }

        return \trim(MailerText::visible((string) \preg_replace('/\r?\n[ \t]+/', ' ', $value)));
    }

    private static function mailbox(#[\SensitiveParameter] Address $address): string
    {
        $name = MailerText::visible($address->getName());

        return $name === '' ? $address->getEncodedAddress() : '"' . \addcslashes($name, '\\"') . "\" <{$address->getEncodedAddress()}>";
    }

    /**
     * A References value longer than the API takes keeps its first id and
     * its latest ones, as RFC 5537 trims one: the thread's root and the
     * replies nearest this one are what a mail client threads by.
     */
    private static function referencesWithin(string $value): string
    {
        if (\strlen($value) <= self::MAX_HEADER_VALUE) {
            return $value;
        }
        $ids = \explode(' ', (string) \preg_replace('/\s+/', ' ', $value));
        $first = \array_shift($ids);
        $latest = [];
        $length = \strlen($first);
        foreach (\array_reverse($ids) as $id) {
            if ($length + 1 + \strlen($id) > self::MAX_HEADER_VALUE) {
                break;
            }
            \array_unshift($latest, $id);
            $length += 1 + \strlen($id);
        }

        return \implode(' ', [$first, ...$latest]);
    }

    /**
     * `X-Sendora-Tag`'s tag if the message has one, else Laravel's and
     * Symfony's `X-Tag`. The same tag twice counts once, since Laravel adds
     * a mailable's tags again each time it is sent, and two different ones
     * are refused rather than one dropped.
     *
     * @throws TransportException
     */
    private static function tag(#[\SensitiveParameter] Headers $headers): ?string
    {
        foreach (self::TAG_HEADERS as $name) {
            $tags = \array_values(\array_unique(self::values($headers, $name)));
            if (\count($tags) > 1) {
                throw new TransportException(\sprintf('A message sent through Sendora has one tag, and its %s headers give %d different ones.', $name, \count($tags)));
            }
            if ($tags !== []) {
                return $tags[0];
            }
        }

        return null;
    }

    /**
     * Each `X-Metadata-<key>` and `X-Sendora-Metadata-<key>` as an entry,
     * its key's case kept. The first header of a key counts, and Sendora's
     * own wins over the other, keys compared without regard to case.
     *
     * @return array<array-key, string>
     */
    private static function metadata(#[\SensitiveParameter] Headers $headers): array
    {
        $entries = [];
        foreach (self::METADATA_PREFIXES as $prefix) {
            $firsts = [];
            foreach (self::all($headers) as $header) {
                $name = $header->getName();
                if (!self::startsWith($name, $prefix)) {
                    continue;
                }
                $key = \substr($name, \strlen($prefix));
                $value = self::value($header);
                if ($key !== '' && $value !== '') {
                    $firsts[\strtolower($key)] ??= [$key, $value];
                }
            }
            $entries = \array_replace($entries, $firsts);
        }
        $metadata = [];
        foreach ($entries as [$key, $value]) {
            $metadata[$key] = $value;
        }

        return $metadata;
    }

    /**
     * Sendora's own header's switch, or else `false` where Symfony's turns
     * the flag off. Symfony's turns nothing on: the API refuses a `true`
     * from an account that has not confirmed tracking, so the mail would
     * fail.
     *
     * An empty value of Sendora's own throws, as over SMTP, though an empty
     * tag counts as none: PHP writes `false` as an empty string, and
     * dropping the header would leave the stream's switch to decide.
     *
     * @throws TransportException
     */
    private static function tracking(#[\SensitiveParameter] Headers $headers, string $name, string $symfonyFlag): ?bool
    {
        $values = [];
        foreach (self::all($headers, $name) as $header) {
            $values[] = \strtolower(self::value($header));
        }
        $values = \array_unique($values);
        if (\array_diff($values, ['true', 'false']) !== []) {
            throw new TransportException("{$name} is true or false, and this message gives another value.");
        }
        if (\count($values) > 1) {
            throw new TransportException("{$name} is true or false, and this message gives both.");
        }

        if ($values === []) {
            return self::isOffInSymfonys($headers, $symfonyFlag) ? false : null;
        }

        return \in_array('true', $values, true);
    }

    private static function isOffInSymfonys(#[\SensitiveParameter] Headers $headers, string $flag): bool
    {
        foreach (self::all($headers, self::SYMFONY_TRACKING_HEADER) as $header) {
            if (\in_array("{$flag}=false", self::symfonyFlags($header), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The flags of Symfony's tracking header, such as `opens=false`. None
     * for any other header, and for an app's own `X-Track` in another form.
     *
     * @return list<string>
     */
    private static function symfonyFlags(#[\SensitiveParameter] HeaderInterface $header): array
    {
        if (\strcasecmp($header->getName(), self::SYMFONY_TRACKING_HEADER) !== 0) {
            return [];
        }
        $flags = [];
        foreach (\explode(';', \strtolower(self::value($header))) as $part) {
            if (\preg_match(self::SYMFONY_FLAG, $part) === 1) {
                $flags[] = \str_replace([' ', "\t"], '', $part);
            }
        }

        return $flags;
    }

    /** The first value of the headers of a name, an empty one counting as none. */
    private static function first(#[\SensitiveParameter] Headers $headers, string $name): ?string
    {
        return self::values($headers, $name)[0] ?? null;
    }

    /** @return list<string> */
    private static function values(#[\SensitiveParameter] Headers $headers, string $name): array
    {
        $values = [];
        foreach (self::all($headers, $name) as $header) {
            $value = self::value($header);
            if ($value !== '') {
                $values[] = $value;
            }
        }

        return $values;
    }

    /**
     * The headers of a name, or every header, grouped by name in the order
     * each name was first set. Symfony's `all()` declares no item type.
     *
     * @return list<HeaderInterface>
     */
    private static function all(#[\SensitiveParameter] Headers $headers, ?string $name = null): array
    {
        return \array_values(\array_filter(
            \iterator_to_array($headers->all($name), false),
            static fn(mixed $header): bool => $header instanceof HeaderInterface,
        ));
    }

    /** @param list<string> $names */
    private static function isOneOf(string $name, array $names): bool
    {
        return \in_array(\strtolower($name), \array_map(\strtolower(...), $names), true);
    }

    private static function startsWith(string $name, string $prefix): bool
    {
        return \strncasecmp($name, $prefix, \strlen($prefix)) === 0;
    }
}
