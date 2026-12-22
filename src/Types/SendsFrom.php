<?php

declare(strict_types=1);

namespace Sendora\Types;

/**
 * Whether a server sends from every verified domain of the account
 * (`all_domains`) or is locked to some of them (`chosen_domains`).
 */
enum SendsFrom: string
{
    case AllDomains = 'all_domains';
    case ChosenDomains = 'chosen_domains';
}
