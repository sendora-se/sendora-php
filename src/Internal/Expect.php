<?php

declare(strict_types=1);

namespace Sendora\Internal;

/** @internal */
enum Expect
{
    case Json;
    case Bytes;
    case Nothing;
}
