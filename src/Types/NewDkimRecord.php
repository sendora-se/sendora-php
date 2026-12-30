<?php

declare(strict_types=1);

namespace Sendora\Types;

use Sendora\Internal\Json;
use Sendora\Internal\JsonObject;
use Sendora\Internal\KeepsJson;

/** The DNS record of a new DKIM key, to add beside the record that is there. */
final readonly class NewDkimRecord implements \JsonSerializable
{
    use KeepsJson;

    /**
     * @param string $type `TXT`
     * @param string $host the name to create it under
     * @param string $value the value it must hold
     * @param \DateTimeImmutable $createdAt when the key was created, in UTC
     */
    public function __construct(
        public string $type,
        public string $host,
        public string $value,
        public \DateTimeImmutable $createdAt,
        private ?JsonObject $json = null,
    ) {}

    /** @internal */
    public static function fromWire(#[\SensitiveParameter] JsonObject $json): self
    {
        return new self(
            type: Json::string($json, 'type'),
            host: Json::string($json, 'host'),
            value: Json::string($json, 'value'),
            createdAt: Json::time($json, 'createdAt'),
            json: $json,
        );
    }
}
