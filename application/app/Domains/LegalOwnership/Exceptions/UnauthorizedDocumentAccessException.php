<?php

namespace App\Domains\LegalOwnership\Exceptions;

use Exception;

class UnauthorizedDocumentAccessException extends Exception
{
    public function __construct(string $message = 'You are not authorized to view or download this legal ownership instrument.')
    {
        parent::__construct($message);
    }
}
