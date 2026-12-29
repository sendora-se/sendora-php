<?php

declare(strict_types=1);

namespace Sendora\Events;

use Sendora\Internal\Json;
use Sendora\Internal\JsonObject;
use Sendora\Internal\KeepsJson;

/** Why a message bounced. */
final readonly class BouncedDetails implements \JsonSerializable
{
    use KeepsJson;

    /**
     * @param null|int $code the SMTP status that came with `response`: the receiver's, or that of Sendora's mail server where it wrote the text; `null` when there was none
     * @param null|string $response the receiver's reply, or a text from Sendora or its mail server when the receiver gave none, as when its server did not answer
     * @param null|string $classification how the bounce was classified, such as `InvalidRecipient`, or `SendoraFailure` when the message never left Sendora
     * @param bool $hard whether it was a hard bounce, which puts the address on the suppression list, unless the bounce came in before the address was lifted from the list
     * @param bool $expired whether the message expired after repeated deferrals rather than being refused
     */
    public function __construct(
        public ?int $code,
        public ?string $response,
        public ?string $classification,
        public bool $hard,
        public bool $expired,
        private ?JsonObject $json = null,
    ) {}

    /** @internal */
    public static function fromWire(#[\SensitiveParameter] JsonObject $json): self
    {
        return new self(
            code: Json::nullableInt($json, 'code'),
            response: Json::nullableString($json, 'response'),
            classification: Json::nullableString($json, 'classification'),
            hard: Json::bool($json, 'hard'),
            expired: Json::bool($json, 'expired'),
            json: $json,
        );
    }
}
