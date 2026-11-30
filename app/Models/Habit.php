<?php

namespace App\Models;

class Habit extends ApiModel
{
    protected $fillable = ['title', 'description', 'user_id', 'recurrence', 'recurrence_days', 'is_active'];

    protected $casts = ['recurrence_days' => 'array', 'is_active' => 'boolean', 'user_id' => 'integer'];
}
