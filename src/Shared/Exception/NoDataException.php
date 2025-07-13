<?php

namespace App\Shared\Exception;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class NoDataException extends NotFoundHttpException
{
    public function __construct(string $message = 'No data available for the requested period.', \Throwable $previous = null, int $code = 0, array $headers = [])
    {
        parent::__construct($message, $previous, $code, $headers);
    }
}