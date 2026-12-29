<?php

namespace App\Services\Billing\Gateways;

use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

/** The provider surely created nothing, so the customer may try again. */
class CheckoutRejected extends RuntimeException
{
    public static function from(Throwable $exception): self
    {
        // A provider's answer may hold details that don't belong in the log.
        return new self(
            match (true) {
                $exception instanceof RequestException => 'HTTP '.$exception->response->status(),
                $exception instanceof RuntimeException => $exception->getMessage(),
                default => $exception::class,
            },
            previous: $exception
        );
    }

    /** For throw() on the request that creates the checkout. */
    public static function whenRefused(
        Response $response,
        RequestException $exception
    ): void {
        // After a timeout or a conflict it may exist all the same.
        if (
            $response->clientError()
            && ! in_array($response->status(), [408, 409], true)
        ) {
            throw self::from($exception);
        }
    }
}
