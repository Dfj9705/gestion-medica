<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExamProfile extends Model
{
    use OrganizationRecord;

    protected function casts(): array
    {
        return ['components' => 'array', 'price' => 'decimal:2'];
    }
}
