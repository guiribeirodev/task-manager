<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends ApiController
{
    public function store(Request $request)
    {
        $data = $this->validate($request->all(), [
            'id' => 'nullable|integer',
            'username' => 'present|string',
            'email' => 'required|email:rfc',
            'password' => 'present|string',
        ]);

        try {
            $user = DB::transaction(function () use ($data) {
                $this->ensureUnique($data);
                $data['password'] = password_hash($data['password'], PASSWORD_ARGON2ID);
                if (!isset($data['id'])) {
                    unset($data['id']);
                }

                return User::create($data);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->ensureUnique($data);
            abort(409, 'User already exists');
        }

        return response()->json($user, 201);
    }

    public function index(Request $request)
    {
        return ['users' => $this->page(User::query(), $this->validate($request->query(), $this->pageRules()))];
    }

    public function show(string $id)
    {
        return User::find($id) ?? abort(404, 'User not found');
    }

    private function ensureUnique(array $data): void
    {
        foreach (['id' => 'User', 'username' => 'Username', 'email' => 'Email'] as $field => $label) {
            abort_if(isset($data[$field]) && User::where($field, $data[$field])->exists(), 409, "{$label} already exists");
        }
    }
}
