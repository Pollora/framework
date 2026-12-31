<?php

declare(strict_types=1);

namespace Pollora\Exceptions\Infrastructure\Handlers;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * What an error view of a module is given outside debug mode: the status, the headers and a message written for
 * the visitor, with no file, line, trace or previous exception.
 *
 * @internal
 */
final class RedactedHttpException extends HttpException
{
    /**
     * @param  string  $neutral  The message shown for an exception that was converted from another one.
     */
    public function __construct(HttpExceptionInterface $exception, string $neutral)
    {
        // A message the application wrote (`abort(403, ...)`) is meant to be read; the one of a converted
        // exception (a missing model, a refused policy) comes from inside the application.
        $message = $exception->getPrevious() instanceof \Throwable ? $neutral : $exception->getMessage();

        parent::__construct($exception->getStatusCode(), $message, null, $exception->getHeaders());

        $this->file = '';
        $this->line = 0;
        (new \ReflectionProperty(\Exception::class, 'trace'))->setValue($this, []);
    }
}
