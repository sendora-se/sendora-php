<?php

declare(strict_types=1);

namespace Sendora\Types;

/**
 * A step of a message's timeline: `Reception` when the mail server took
 * the message, `Delivery`, `TransientFailure` when it has to be tried
 * again, `Delayed` when it waits for its turn, `Bounce`, `OOB` for a bounce
 * report received by mail, `Expiration` when it still waited after three
 * days, `Feedback` for a report from the receiver, such as a spam
 * complaint, and `Open` and `Click` for what tracking recorded.
 */
enum MessageEventType: string
{
    case Reception = 'Reception';
    case Delivery = 'Delivery';
    case Bounce = 'Bounce';
    case TransientFailure = 'TransientFailure';
    case Expiration = 'Expiration';
    case AdminBounce = 'AdminBounce';
    case Oob = 'OOB';
    case Feedback = 'Feedback';
    case AdminRebind = 'AdminRebind';
    case DeferredInjectionRebind = 'DeferredInjectionRebind';
    case Rejection = 'Rejection';
    case Delayed = 'Delayed';
    case Open = 'Open';
    case Click = 'Click';
}
