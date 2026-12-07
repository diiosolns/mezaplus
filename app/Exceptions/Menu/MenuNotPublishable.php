<?php

namespace App\Exceptions\Menu;

use RuntimeException;

/** Publishing refused: $problems lists what must be fixed first (SRS §04, ADR-0016). */
class MenuNotPublishable extends RuntimeException
{
    /** @param  list<string>  $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(__('This menu cannot be published yet.'));
    }
}
