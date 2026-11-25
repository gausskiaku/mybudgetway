<?php

namespace App\Modules\Shared\Tenancy;

use RuntimeException;

class WorkspaceMismatchException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('A record cannot be written outside the current workspace.');
    }
}
