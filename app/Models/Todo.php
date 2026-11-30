<?php

namespace App\Models;

class Todo extends ApiModel
{
    protected $fillable = ['title', 'description', 'state', 'user_id', 'recurrence', 'recurrence_days', 'due_date'];

    protected $casts = ['recurrence_days' => 'array', 'due_date' => 'immutable_datetime', 'user_id' => 'integer'];
}
