<?php

declare(strict_types=1);

namespace Sendora\Events;

use Sendora\Internal\Json;
use Sendora\Internal\JsonObject;
use Sendora\Internal\KeepsJson;

/** Why a message waits. */
final readonly class DeferredDetails implements \JsonSerializable
{
    use KeepsJson;

    /**
     * @param null|int $code the SMTP status that came with `response`: the receiver's, or that of Sendora's mail server where it wrote the text; `null` when there was none
     * @param null|string $response the receiver's reply, or a text from Sendora or its mail server when the receiver gave none, as when its server did not answer
     */
    public function __construct(
        public ?int $code,
        public ?string $response,
        private ?JsonObject $json = null,
    ) {}

    /** @internal */
    public static function fromWire(#[\SensitiveParameter] JsonObject $json): self
    {
        return new self(
            code: Json::nullableInt($json, 'code'),
            response: Json::nullableString($json, 'response'),
            json: $json,
        );
    }
}
