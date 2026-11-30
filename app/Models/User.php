<?php

namespace App\Models;

class User extends ApiModel
{
    protected $fillable = ['id', 'username', 'email', 'password'];

    protected $visible = ['id', 'username', 'email'];
}
