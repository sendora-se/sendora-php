<?php

declare(strict_types=1);

namespace Sendora\Internal;

use Sendora\Exception\ApiConnectionException;

/** @internal */
interface Transport
{
    /**
     * @throws ApiConnectionException when no answer came
     */
    public function send(#[\SensitiveParameter] Call $call): Reply;
}
