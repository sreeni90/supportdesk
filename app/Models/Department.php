<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'active'])]
class Department extends Model
{
    protected function casts(): array
    {
        return ['first_response_hours' => 'array'];
    }
}
