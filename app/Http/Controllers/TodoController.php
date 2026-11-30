<?php

namespace App\Http\Controllers;

use App\Models\Todo;
use App\Support\Recurrence;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TodoController extends ApiController
{
    public function index(Request $request)
    {
        $filters = $this->filters($request, ['state' => self::STATE], 3, 20);

        return ['todos' => $this->page(Todo::query(), $filters)];
    }

    public function store(Request $request)
    {
        $data = $this->validate($request->all(), [
            'title' => 'present|string',
            'description' => 'present|string',
            'state' => 'required|'.self::STATE,
            'user_id' => 'nullable|integer',
            'due_date' => 'nullable|date',
        ] + $this->recurrenceRules());
        $data += ['recurrence' => 'none'];
        $this->validateDays($data, $data['recurrence']);

        return response()->json(Todo::create($data)->refresh(), 200);
    }

    public function update(Request $request, string $id)
    {
        $data = $this->validate($request->all(), [
            'title' => 'sometimes|string',
            'description' => 'sometimes|string',
            'state' => 'sometimes|required|'.self::STATE,
            'due_date' => 'nullable|date',
        ] + $this->recurrenceRules());

        return DB::transaction(function () use ($data, $id) {
            $todo = Todo::whereKey($id)->lockForUpdate()->first() ?? abort(404, 'Task not found.');
            $this->validateDays($data + ['recurrence_days' => $todo->recurrence_days], $data['recurrence'] ?? $todo->recurrence);
            $previousState = $todo->state;
            $todo->fill($data)->save();

            if ($previousState !== 'done' && $todo->state === 'done' && $todo->recurrence !== 'none') {
                Todo::create([
                    'title' => $todo->title,
                    'description' => $todo->description,
                    'state' => 'todo',
                    'user_id' => $todo->user_id,
                    'recurrence' => $todo->recurrence,
                    'recurrence_days' => $todo->recurrence_days,
                    'due_date' => Recurrence::next($todo->recurrence, $todo->recurrence_days, $todo->due_date ?? CarbonImmutable::now()),
                ]);
            }

            return $todo->refresh();
        });
    }

    public function destroy(string $id)
    {
        $deleted = Todo::whereKey($id)->delete();
        abort_unless($deleted, 404, 'Task not found.');

        return ['message' => 'Task has been deleted successfully.'];
    }

    public function schedule(Request $request)
    {
        $filters = $this->validate($request->query(), ['date' => 'date_format:Y-m-d', 'telegram_id' => 'integer']);
        $date = isset($filters['date']) ? CarbonImmutable::parse($filters['date']) : CarbonImmutable::today();
        $query = $this->forTelegram(Todo::where('state', '!=', 'trash'), $filters);
        $items = [];

        foreach ($query->orderBy('id')->cursor() as $todo) {
            $base = $todo->due_date ?? $todo->created_at->toImmutable();
            if ($todo->due_date?->isSameDay($date)) {
                $items[] = $todo->toArray() + ['is_recurring_occurrence' => false];
            } elseif ($date >= $base->startOfDay() && Recurrence::matches($todo->recurrence, $todo->recurrence_days, $date, $base)) {
                $todo->state = 'todo';
                $todo->due_date = $base->setDate($date->year, $date->month, $date->day);
                $items[] = $todo->toArray() + ['is_recurring_occurrence' => true];
            }
        }

        return ['date' => $date->toDateString(), 'todos' => $items];
    }
}
