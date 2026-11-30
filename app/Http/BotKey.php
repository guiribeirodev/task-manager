<?php

namespace App\Http;

use Closure;
use Illuminate\Http\Request;

class BotKey
{
    public function handle(Request $request, Closure $next)
    {
        $key = config('task_manager.bot_key');
        $provided = $request->header('X-Bot-Api-Key');

        abort_if($provided === null || $provided === '', 401, 'Not authenticated', ['WWW-Authenticate' => 'APIKey']);
        abort_unless(
            is_string($key) && $key !== '' && hash_equals($key, $provided),
            401,
            'Acesso não autorizado: Apenas o Bot tem permissão de chamar esta API.'
        );

        return $next($request);
    }
}
