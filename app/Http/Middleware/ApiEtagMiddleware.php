<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Genera un ETag determinista para respuestas GET 200 JSON de la API.
 * Si el cliente envía If-None-Match coincidente, devuelve 304 Not Modified con 0 bytes de cuerpo.
 */
class ApiEtagMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (!$request->isMethod('GET') || $response->getStatusCode() !== 200) {
            return $response;
        }

        $content = $response->getContent();
        if (!is_string($content)) {
            return $response;
        }

        $etag = '"' . md5($content) . '"';
        $response->headers->set('ETag', $etag);
        $response->headers->set('Cache-Control', 'private, must-revalidate');

        $ifNoneMatch = trim((string) $request->headers->get('If-None-Match', ''));
        if ($ifNoneMatch !== '') {
            $candidates = array_map('trim', explode(',', $ifNoneMatch));
            foreach ($candidates as $candidate) {
                $normalized = preg_replace('/^W\//i', '', $candidate) ?? $candidate;
                if ($normalized === $etag || $normalized === '*') {
                    $response->setStatusCode(304);
                    $response->setContent('');
                    $response->headers->remove('Content-Length');
                    break;
                }
            }
        }

        return $response;
    }
}
