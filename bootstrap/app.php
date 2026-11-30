<?php

use App\Http\BotKey;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(api: __DIR__.'/../routes/api.php', apiPrefix: '')
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->remove([
            Illuminate\Foundation\Http\Middleware\TrimStrings::class,
            Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        ]);
        $middleware->alias(['bot' => BotKey::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn () => true);
        $exceptions->render(function (ValidationException $exception, Request $request) {
            $source = in_array($request->method(), ['GET', 'HEAD']) ? 'query' : 'body';
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $location = array_map(fn ($part) => ctype_digit($part) ? (int) $part : $part, explode('.', $field));
                $errors[] = ['loc' => [$source, ...$location], 'msg' => $messages[0], 'type' => 'value_error'];
            }
            return response()->json(['detail' => $errors], 422);
        });
        $exceptions->render(function (HttpExceptionInterface $exception) {
            $status = $exception->getStatusCode();
            $detail = $exception->getMessage() ?: (Symfony\Component\HttpFoundation\Response::$statusTexts[$status] ?? 'Error');
            return response()->json(['detail' => $detail], $status, $exception->getHeaders());
        });
    })
    ->create();
