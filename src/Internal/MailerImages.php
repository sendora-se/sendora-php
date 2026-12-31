<?php

declare(strict_types=1);

namespace Sendora\Internal;

use Symfony\Component\Mime\Part\DataPart;

/**
 * @internal
 */
final class MailerImages
{
    /**
     * Symfony's own patterns for the images that it shows over SMTP, so that
     * the driver shows the same ones. `(*SKIP)` steps over a tag that names
     * none. Without it, and without PCRE's JIT, HTML of tags that never close
     * takes minutes.
     */
    private const NAMED = [
        '/<img\s++(?:[^>]*src\s*=\s*(?|(["\'])cid:(.+?)\1|()cid:([^>\s]+))|[^>]*+(*SKIP)(*F))/i',
        '/<\w+\s++(?:[^>]*background\s*=\s*(?|(["\'])cid:(.+?)\1|()cid:([^>\s]+))|[^>]*+(*SKIP)(*F))/i',
    ];
    /**
     * Visible ASCII, since a mail server may refuse any other header. The
     * API refuses angle brackets, and a mail client decodes a `%`.
     */
    private const NAME_THAT_IS_AN_ID = '/\A[!-$&-;=?-~]{0,255}\z/';

    /** @var array<string, string> what the HTML gets for each `cid:` reference whose name is no id */
    private array $references = [];

    public function __construct(#[\SensitiveParameter] private readonly string $html) {}

    /** The HTML to send, once every file has its id. */
    public function html(): string
    {
        return \strtr($this->html, $this->references);
    }

    /**
     * An attached file shows only where no other file does. So an image that
     * is both embedded and attached stays a file too.
     *
     * @param array<DataPart> $parts
     *
     * @return array<null|string> by the part's key, `null` for a plain file
     */
    public function contentIds(#[\SensitiveParameter] array $parts): array
    {
        $named = $this->named();
        $decoded = \rawurldecode(\html_entity_decode($this->html));
        $ids = [];
        $attached = [];
        foreach ($parts as $place => $part) {
            $id = $part->hasContentId() ? $part->getContentId() : null;
            $shown = match (true) {
                $id !== null && \stripos($decoded, "cid:{$id}") !== false => $id,
                \in_array($part->getName(), $named, true) => $this->nameId($part->getName()),
                // An older Symfony writes the id over the name of a part that it has shown.
                \in_array($part->getFilename(), $named, true) => $this->nameId($part->getFilename()),
                default => null,
            };
            if ($part->getDisposition() === 'inline') {
                $ids[$place] = $shown ?? $id ?? $this->nameId(self::nameOf($part));
            } else {
                $attached[$place] = $shown;
            }
        }
        foreach ($attached as $place => $id) {
            $ids[$place] = \in_array($id, $ids, true) ? null : $id;
        }

        return $ids;
    }

    /**
     * The file's name, or else the one from `setName()`, as over SMTP. Once
     * SMTP has shown a file that has neither, Symfony keeps the file's id as
     * that second name.
     */
    public static function nameOf(#[\SensitiveParameter] DataPart $part): string
    {
        $fileName = $part->getFilename() ?? '';
        if ($fileName !== '') {
            return $fileName;
        }
        $name = $part->getName() ?? '';

        return $part->hasContentId() && $name === $part->getContentId() ? '' : $name;
    }

    /** @return null|string `null` if the HTML does not name the file */
    public function idInHtml(string $name): ?string
    {
        return $name !== '' && \str_contains($this->html, "cid:{$name}") ? $this->nameId($name) : null;
    }

    /**
     * A name that is no id gets one made from it, the same each time, so that
     * an email sent again is the same email.
     *
     * @return null|string `null` if the name is no id and the HTML lacks it
     */
    private function nameId(string $name): ?string
    {
        if (\preg_match(self::NAME_THAT_IS_AN_ID, $name) === 1) {
            return $name;
        }
        $id = \hash('sha256', $name) . '@sendora';
        $references = ["cid:{$name}" => "cid:{$id}", 'cid:' . \rawurlencode($name) => "cid:{$id}"];
        if (\strtr($this->html, $references) === $this->html) {
            return null;
        }
        $this->references += $references;

        return $id;
    }

    /** @return list<string> */
    private function named(): array
    {
        $names = [];
        foreach (self::NAMED as $pattern) {
            \preg_match_all($pattern, $this->html, $found);
            $names = [...$names, ...$found[2]];
        }

        return $names;
    }
}
