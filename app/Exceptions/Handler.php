<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    public function report(Throwable $exception)
    {
        parent::report($exception);
    }

    public function render($request, Throwable $exception)
    {
        return parent::render($request, $exception);
    }

    /**
     * There are no pages, so errors are always JSON, even without the "Accept" header.
     */
    protected function shouldReturnJson($request, Throwable $e): bool
    {
        return true;
    }
}
