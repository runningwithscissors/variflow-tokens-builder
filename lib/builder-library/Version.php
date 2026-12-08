<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library;

/** Builder's version, and the Tokens Integration API it needs. One place, so nothing can disagree. */
final class Version
{
    public const VERSION = '1.3.0';

    /** Integration::API_VERSION 3 = Variflow Tokens 1.3.0: grid() and variants(). */
    public const MIN_TOKENS_API = 3;

    /** The oldest Variflow Tokens Builder installs on, as EE has it installed (its module row). */
    public const MIN_TOKENS = '1.3.0';
}
