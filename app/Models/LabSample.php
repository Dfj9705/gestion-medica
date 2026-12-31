<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LabSample extends Model
{
    use OrganizationRecord;

    protected function casts(): array
    {
        return ['history' => 'array'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LabOrder::class, 'lab_order_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(LabTask::class);
    }
}
