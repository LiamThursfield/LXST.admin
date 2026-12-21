<?php

namespace App\Services\Dj\Requests\Exceptions;

use App\Enums\Dj\RequestRefusal;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A public DJ API call the gig's settings don't allow, e.g. requests are closed or the tracklist is hidden.
 * It's an expected answer to the site, not a fault, so it isn't reported to the error log.
 */
class RequestRefused extends RuntimeException implements ShouldntReport
{
    public function __construct(public readonly RequestRefusal $reason)
    {
        parent::__construct($reason->message());
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->reason->message(),
            'reason' => $this->reason->value,
        ], $this->reason->httpStatus());
    }
}
