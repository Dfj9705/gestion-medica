<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Clinic extends Model
{
    use OrganizationRecord;

    public function physicians(): BelongsToMany
    {
        return $this->belongsToMany(Physician::class)->withTimestamps();
    }
}
