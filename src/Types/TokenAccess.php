<?php

declare(strict_types=1);

namespace Sendora\Types;

/**
 * Whether a server key does everything inside its server (`full`) or can
 * only send (`send_only`), over the API or SMTP. A send-only key works for
 * `email->send()`, `email->sendBatch()`, `broadcasts->send()` and
 * `server->get()`, and every other call throws `send_only_key`.
 */
enum TokenAccess: string
{
    case Full = 'full';
    case SendOnly = 'send_only';
}
