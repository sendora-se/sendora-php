<?php

declare(strict_types=1);

namespace Sendora\Types;

/**
 * Where a broadcast stands: `accepted` until the first message is handed to
 * the mail server, `processing` while messages are handed over, `completed`
 * once every message is handed over or has failed, `cancelled` once
 * cancelled.
 */
enum BroadcastStatus: string
{
    case Accepted = 'accepted';
    case Processing = 'processing';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
