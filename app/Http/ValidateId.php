<?php

namespace App\Http;

use Closure;
use Illuminate\Http\Request;

class ValidateId
{
    public function handle(Request $request, Closure $next)
    {
        $id = $request->route('id');
        if (filter_var($id, FILTER_VALIDATE_INT) === false) {
            return response()->json(['detail' => [[
                'loc' => ['path', match (true) {
                    $request->is('users/*') => 'user_id',
                    $request->is('todos/*') => 'todo_id',
                    default => 'habit_id',
                }],
                'msg' => 'Input should be a valid integer',
                'type' => 'int_parsing',
            ]]], 422);
        }

        return $next($request);
    }
}
