<?php

declare(strict_types=1);

namespace Sendora\Types;

use Sendora\Internal\Json;
use Sendora\Internal\JsonObject;
use Sendora\Internal\KeepsJson;
use Sendora\Internal\Values;

/** A recipient that a message left out, since the address was on the stream's suppression list. */
final readonly class SuppressedMessageRecipient implements \JsonSerializable
{
    use KeepsJson;

    /**
     * @param string $address the address, as the message wrote it
     * @param string $kind whether it was in `to`, `cc` or `bcc`; `RecipientKind` lists the values
     * @param string $reason why it was on the list when the message was sent; `SuppressionReason` lists the values this release knows, so a `match` over it needs a `default` arm
     */
    public function __construct(
        public string $address,
        #[Values(RecipientKind::class)]
        public string $kind,
        #[Values(SuppressionReason::class)]
        public string $reason,
        private ?JsonObject $json = null,
    ) {}

    /** @internal */
    public static function fromWire(#[\SensitiveParameter] JsonObject $json): self
    {
        return new self(
            address: Json::string($json, 'address'),
            kind: Json::string($json, 'kind'),
            reason: Json::string($json, 'reason'),
            json: $json,
        );
    }
}
