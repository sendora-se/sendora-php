<?php

declare(strict_types=1);

namespace Sendora\Types;

use Sendora\Internal\Json;
use Sendora\Internal\JsonObject;
use Sendora\Internal\KeepsJson;

/** The DNS record that an earlier DKIM key left. */
final readonly class OldDkimRecord implements \JsonSerializable
{
    use KeepsJson;

    /**
     * @param string $type `TXT`
     * @param string $host the name that the record is under
     * @param \DateTimeImmutable $keepUntil remove the record after this, in UTC
     */
    public function __construct(
        public string $type,
        public string $host,
        public \DateTimeImmutable $keepUntil,
        private ?JsonObject $json = null,
    ) {}

    /** @internal */
    public static function fromWire(#[\SensitiveParameter] JsonObject $json): self
    {
        return new self(
            type: Json::string($json, 'type'),
            host: Json::string($json, 'host'),
            keepUntil: Json::time($json, 'keepUntil'),
            json: $json,
        );
    }
}
