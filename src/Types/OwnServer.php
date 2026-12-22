<?php

declare(strict_types=1);

namespace Sendora\Types;

use Sendora\Internal\Json;
use Sendora\Internal\JsonObject;
use Sendora\Internal\KeepsJson;
use Sendora\Internal\Values;

/** The server that the key belongs to, its limits and the domains it may send from. */
final readonly class OwnServer implements \JsonSerializable
{
    use KeepsJson;

    /**
     * @param string $serverId the id that every key, stream and message of the server refers to
     * @param string $name the name given at creation, unique within the account
     * @param string $mode whether it delivers; a test server's keys start `sk_test_`. `ServerMode` lists the values this release knows, so a `match` over it needs a `default` arm
     * @param \DateTimeImmutable $createdAt when it was created, in UTC
     * @param string $sendsFrom whether it sends from every verified domain of the account or is locked to some of them. `SendsFrom` lists the values this release knows, so a `match` over it needs a `default` arm
     * @param list<string> $chosenDomains the domains that a locked server may send from, each once it is verified, sorted by name. Empty while `sendsFrom` is `all_domains`, and on a locked server whose domains have all been removed, which sends nothing
     * @param list<ServerLimit> $limits on a live server the account's, its daily cap among them if it has one, and the server's own; on a test server the test cap. Each comes with its use
     * @param null|InboundCap $inboundCap the account's monthly cap on received mail, and its use; `null` on a test server, and for an account whose plan includes no received mail. Past the cap, mail to the account is refused for now, so senders retry
     * @param list<SendableDomain> $sendingDomains the domains that a From address on this server may use now: every verified sending domain of the account, or only the chosen ones on a locked server. One in its 24-hour warning has `failingSince` set. On a test server, simulator.sendora.se comes last. An account key adds a sending domain
     */
    public function __construct(
        public string $serverId,
        public string $name,
        #[Values(ServerMode::class)]
        public string $mode,
        public \DateTimeImmutable $createdAt,
        #[Values(SendsFrom::class)]
        public string $sendsFrom,
        public array $chosenDomains,
        public array $limits,
        public ?InboundCap $inboundCap,
        public array $sendingDomains,
        private ?JsonObject $json = null,
    ) {}

    /** @internal */
    public static function fromWire(#[\SensitiveParameter] JsonObject $json): self
    {
        return new self(
            serverId: Json::string($json, 'serverId'),
            name: Json::string($json, 'name'),
            mode: Json::string($json, 'mode'),
            createdAt: Json::time($json, 'createdAt'),
            sendsFrom: Json::string($json, 'sendsFrom'),
            chosenDomains: Json::strings($json, 'chosenDomains'),
            limits: \array_map(ServerLimit::fromWire(...), Json::objects($json, 'limits')),
            inboundCap: Json::nullableObject($json, 'inboundCap', InboundCap::fromWire(...)),
            sendingDomains: \array_map(SendableDomain::fromWire(...), Json::objects($json, 'sendingDomains')),
            json: $json,
        );
    }
}
