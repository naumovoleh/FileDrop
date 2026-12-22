<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class DocumentSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('upload', 'documents.index')) {
            $request->session()->remember('owner_id', fn (): string => (string) Str::uuid());
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
