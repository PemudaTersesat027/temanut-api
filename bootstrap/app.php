<?php

use App\Http\Middleware\ApiRequestContext;
use App\Http\Middleware\ValidateApiJson;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(ApiRequestContext::class);
        $middleware->api(prepend: [ValidateApiJson::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('api/v1/auth/register')) {
                return null;
            }

            $failed = $exception->validator->failed();
            if ($failed !== [] && collect($failed)->every(
                fn (array $rules): bool => count($rules) === 1 && isset($rules['Unique']),
            )) {
                return response()->json([
                    'message' => 'Username atau email sudah digunakan.',
                    'errors' => $exception->errors(),
                ], 409);
            }

            return null;
        });
        $exceptions->respond(function (Response $response): Response {
            $request = request();
            $status = $response->getStatusCode();
            if (! $request->is('api/*') || $status < 400) {
                return $response;
            }

            $original = json_decode((string) $response->getContent(), true);
            $code = match ($status) {
                400 => 'VALIDATION_ERROR',
                401 => 'UNAUTHENTICATED',
                403 => 'FORBIDDEN',
                404, 405 => 'NOT_FOUND',
                409 => 'CONFLICT',
                413 => 'UPLOAD_TOO_LARGE',
                415 => 'UNSUPPORTED_MEDIA_TYPE',
                422 => 'VALIDATION_ERROR',
                429 => 'RATE_LIMITED',
                503 => 'SERVICE_UNAVAILABLE',
                default => 'INTERNAL_ERROR',
            };
            $message = $status >= 500 ? 'Layanan sedang mengalami gangguan.' : ($original['message'] ?? 'Permintaan tidak dapat diproses.');
            $response->setContent(json_encode([
                'message' => $message,
                'code' => $code,
                'errors' => $original['errors'] ?? null,
                'request_id' => $request->attributes->get('request_id', 'req_'.Str::ulid()),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $response->headers->set('Content-Type', 'application/json');

            return $response;
        });
    })->create();
