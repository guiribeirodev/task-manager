<?php

namespace App\Models;

class HabitLog extends ApiModel
{
    protected $fillable = ['habit_id', 'date', 'status', 'notes'];

    protected $casts = ['date' => 'date:Y-m-d', 'habit_id' => 'integer'];
}
