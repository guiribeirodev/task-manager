<?php

namespace App\Http\Controllers;

use App\Models\Habit;
use App\Models\HabitLog;
use App\Support\Recurrence;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HabitController extends ApiController
{
    public function index(Request $request)
    {
        $filters = $this->filters($request, ['is_active' => 'boolean'], 1, 100);

        return ['habits' => $this->page(Habit::query(), $filters)];
    }

    public function store(Request $request)
    {
        $data = $this->validate($this->normalizeBoolean($request->all(), 'is_active'), [
            'title' => 'present|string',
            'description' => 'sometimes|string',
            'user_id' => 'nullable|integer',
            'is_active' => 'sometimes|required|boolean',
        ] + $this->recurrenceRules());
        $data += ['recurrence' => 'daily'];
        $this->validateDays($data, $data['recurrence']);

        return response()->json(Habit::create($data)->refresh(), 201);
    }

    public function show(string $id)
    {
        return $this->find($id);
    }

    public function update(Request $request, string $id)
    {
        $data = $this->validate($this->normalizeBoolean($request->all(), 'is_active'), [
            'title' => 'sometimes|string',
            'description' => 'sometimes|string',
            'is_active' => 'sometimes|required|boolean',
        ] + $this->recurrenceRules());

        return DB::transaction(function () use ($data, $id) {
            $habit = $this->find($id, lock: true);
            $this->validateDays($data + ['recurrence_days' => $habit->recurrence_days], $data['recurrence'] ?? $habit->recurrence);
            $habit->fill($data)->save();

            return $habit->refresh();
        });
    }

    public function destroy(string $id)
    {
        $deleted = Habit::whereKey($id)->delete();
        abort_unless($deleted, 404, 'Habit not found.');

        return ['message' => 'Habit has been deleted successfully.'];
    }

    public function daily(Request $request)
    {
        $input = $this->validate($request->query(), ['date' => 'date_format:Y-m-d', 'telegram_id' => 'integer']);
        $date = isset($input['date']) ? CarbonImmutable::parse($input['date']) : CarbonImmutable::today();
        $query = $this->forTelegram(Habit::where('is_active', true), $input);
        $habits = $query->orderBy('id')->get()->filter(function (Habit $habit) use ($date) {
            $created = $habit->created_at->toImmutable()->startOfDay();

            return $date >= $created && Recurrence::matches($habit->recurrence, $habit->recurrence_days, $date, $created, habit: true);
        });
        $statuses = HabitLog::whereIn('habit_id', $habits->modelKeys())
            ->where('date', $date->toDateString())->pluck('status', 'habit_id');

        return [
            'date' => $date->toDateString(),
            'habits' => $habits->map(fn (Habit $habit) => $habit->toArray() + [
                'status' => $statuses[$habit->id] ?? 'pending',
            ])->values(),
        ];
    }

    public function checkin(Request $request, string $id)
    {
        $data = $this->validate($request->all(), [
            'date' => 'nullable|date_format:Y-m-d',
            'status' => 'sometimes|string',
            'notes' => 'sometimes|nullable|string',
        ]);
        $date = $data['date'] ?? CarbonImmutable::today()->toDateString();
        $log = DB::transaction(function () use ($data, $id, $date) {
            $habit = $this->find($id, lock: true);
            $values = ['habit_id' => $habit->id, 'date' => $date, 'status' => $data['status'] ?? 'done'];
            $update = ['status', 'updated_at'];
            if (isset($data['notes'])) {
                $values['notes'] = $data['notes'];
                $update[] = 'notes';
            }
            HabitLog::upsert([$values], ['habit_id', 'date'], $update);

            return HabitLog::where('habit_id', $habit->id)->where('date', $date)->firstOrFail();
        });

        return response()->json($log, 201);
    }

    public function logs(Request $request, string $id)
    {
        $habit = $this->find($id);
        $filters = $this->validate($request->query(), [
            'from_date' => 'date_format:Y-m-d',
            'to_date' => 'date_format:Y-m-d',
            'status' => 'sometimes|string',
        ]);
        $query = HabitLog::where('habit_id', $habit->id);
        foreach (['from_date' => '>=', 'to_date' => '<='] as $field => $operator) {
            if (isset($filters[$field])) {
                $query->where('date', $operator, $filters[$field]);
            }
        }
        if (($filters['status'] ?? '') !== '') {
            $query->where('status', $filters['status']);
        }

        return ['logs' => $query->orderByDesc('date')->get()];
    }

    public function stats(string $id)
    {
        $habit = $this->find($id);
        $logs = HabitLog::where('habit_id', $habit->id)->pluck('status', 'date');
        $counts = $logs->countBy();
        $today = CarbonImmutable::today();
        $created = $habit->created_at->toImmutable()->startOfDay();
        $total = $current = $longest = 0;

        for ($date = $created; $date <= $today; $date = $date->addDay()) {
            if (!Recurrence::matches($habit->recurrence, $habit->recurrence_days, $date, $created, habit: true)) {
                continue;
            }
            ++$total;
            $status = $logs[$date->toDateString()] ?? null;
            if ($status === 'done') {
                ++$current;
                $longest = max($longest, $current);
            } elseif ($status !== 'skipped' && !($date->isSameDay($today) && $status === null)) {
                $current = 0;
            }
        }

        $completed = $counts['done'] ?? 0;

        return [
            'habit_id' => $habit->id,
            'current_streak' => $current,
            'longest_streak' => $longest,
            'completion_rate' => $total ? round($completed / $total * 100, 1, PHP_ROUND_HALF_EVEN) : 0.0,
            'total_scheduled_days' => $total,
            'completed_days' => $completed,
            'missed_days' => $counts['missed'] ?? 0,
            'skipped_days' => $counts['skipped'] ?? 0,
        ];
    }

    private function find(string $id, bool $lock = false): Habit
    {
        $query = Habit::whereKey($id);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() ?? abort(404, 'Habit not found.');
    }
}
