<?php

declare(strict_types=1);

namespace RefactorCircus\Keen\Domains\Audit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Keen\Domains\Audit\Http\Requests\ListHistoryRequest;

/**
 * `GET {prefix}/history` (`{key}.history.index`), which Keen serves for every
 * other package. Invokable, so the routes it serves cache.
 */
final class HistoryController
{
    public function __invoke(ListHistoryRequest $request): JsonResponse
    {
        return $request->persist();
    }
}
