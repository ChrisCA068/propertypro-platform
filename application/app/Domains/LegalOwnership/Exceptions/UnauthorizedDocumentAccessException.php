<?php

namespace App\Domains\LegalOwnership\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

class UnauthorizedDocumentAccessException extends HttpException
{
    public function __construct(string $message = 'You are not authorized to view or download this legal ownership instrument.')
    {
        parent::__construct(403, $message);
    }
}
