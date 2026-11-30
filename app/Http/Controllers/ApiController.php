<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

abstract class ApiController
{
    protected const PERIOD = 'in:none,daily,weekly,monthly';
    protected const STATE = 'in:draft,todo,doing,done,trash';

    protected function validate(array $input, array $rules): array
    {
        $validator = Validator::make($input, $rules);
        $validator->after(function ($validator) use ($input, $rules) {
            // Laravel skips non-implicit rules for blank strings.
            foreach ($rules as $field => $rule) {
                if (is_string($input[$field] ?? null) && trim($input[$field]) === ''
                    && !in_array($rule, ['present|string', 'sometimes|string', 'sometimes|nullable|string'], true)) {
                    $validator->errors()->add($field, "The {$field} field is invalid.");
                }
            }
        });

        $data = $validator->validate();
        foreach (['id', 'user_id', 'telegram_id', 'offset', 'limit'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = (int) $data[$field];
            }
        }
        if (isset($data['recurrence_days'])) {
            $data['recurrence_days'] = array_map('intval', $data['recurrence_days']);
        }

        return $data;
    }

    protected function pageRules(): array
    {
        return ['offset' => 'integer|min:0', 'limit' => 'integer|min:1'];
    }

    protected function filters(Request $request, array $rules, int $minLength, int $maxLength): array
    {
        return $this->validate($this->normalizeBoolean($request->query(), 'is_active'), $this->pageRules() + $rules + [
            'telegram_id' => 'integer',
            'title' => "string|min:{$minLength}|max:{$maxLength}",
            'description' => "string|min:{$minLength}|max:{$maxLength}",
            'recurrence' => self::PERIOD,
        ]);
    }

    protected function page(Builder $query, array $filters)
    {
        foreach (['title', 'description'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, 'like', '%'.$filters[$field].'%');
            }
        }
        foreach (['state', 'recurrence', 'is_active'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        return $this->forTelegram($query, $filters)->orderBy('id')
            ->offset($filters['offset'] ?? 0)->limit($filters['limit'] ?? 100)->get();
    }

    protected function forTelegram(Builder $query, array $filters): Builder
    {
        return empty($filters['telegram_id']) ? $query : $query->where('user_id', $filters['telegram_id']);
    }

    protected function recurrenceRules(): array
    {
        return [
            'recurrence' => 'sometimes|required|'.self::PERIOD,
            'recurrence_days' => 'nullable|array|list',
            'recurrence_days.*' => 'required|integer',
        ];
    }

    protected function validateDays(array $data, string $period): void
    {
        $range = match ($period) {
            'weekly' => [0, 6],
            'monthly' => [1, 31],
            default => null,
        };

        foreach ($data['recurrence_days'] ?? [] as $index => $day) {
            if ($range && ($day < $range[0] || $day > $range[1])) {
                throw ValidationException::withMessages([
                    "recurrence_days.{$index}" => "Recurrence days must be between {$range[0]} and {$range[1]}.",
                ]);
            }
        }
    }

    protected function normalizeBoolean(array $input, string $field): array
    {
        if (isset($input[$field]) && is_string($input[$field])) {
            $input[$field] = match (strtolower($input[$field])) {
                '1', 'true', 't', 'yes', 'y', 'on' => true,
                '0', 'false', 'f', 'no', 'n', 'off' => false,
                default => $input[$field],
            };
        }

        return $input;
    }
}
