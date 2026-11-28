<?php

namespace App\Domains\Property\Exceptions;

use Exception;

class PlotInventoryException extends Exception
{
    public function __construct(string $message = 'Invalid plot inventory operation.')
    {
        parent::__construct($message);
    }
}
