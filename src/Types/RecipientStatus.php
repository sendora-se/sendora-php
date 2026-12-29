<?php

declare(strict_types=1);

namespace Sendora\Types;

/**
 * Where a recipient's delivery stands: `queued` at first, and `deferred`
 * while the message waits for another try or for its turn. `bounced` when
 * the receiver refused it, or when Sendora gave up on it, as when it found
 * no mail server for the domain or a fault at Sendora kept the message from
 * leaving (`SendoraFailure`). `expired` when it still waited after three
 * days.
 */
enum RecipientStatus: string
{
    case Queued = 'queued';
    case Delivered = 'delivered';
    case Deferred = 'deferred';
    case Bounced = 'bounced';
    case Expired = 'expired';
}
