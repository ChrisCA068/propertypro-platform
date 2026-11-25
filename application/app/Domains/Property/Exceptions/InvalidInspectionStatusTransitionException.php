<?php

namespace App\Domains\Property\Exceptions;

use Exception;

class InvalidInspectionStatusTransitionException extends Exception
{
    public function __construct(string $message = 'Invalid inspection status transition requested.')
    {
        parent::__construct($message);
    }
}
