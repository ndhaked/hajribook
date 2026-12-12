<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** /v1/dev/* needs the header X-Dev-Key: <HAJRI_DEV_KEY> (API.md §7.1). */
class RequireDevKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) config('hajri.dev_key');

        if ($key === '' || ! hash_equals($key, (string) $request->header('X-Dev-Key'))) {
            throw ApiException::forbidden('Missing or wrong X-Dev-Key.');
        }

        return $next($request);
    }
}
