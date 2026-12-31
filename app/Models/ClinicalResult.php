<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClinicalResult extends Model
{
    use OrganizationRecord;

    protected $hidden = ['pdf', 'content', 'payload', 'signer', 'details', 'recipient', 'token'];

    protected function casts(): array
    {
        return ['definition' => 'array', 'payload' => 'encrypted:array', 'editors' => 'array', 'activity' => 'datetime', 'approved_at' => 'datetime', 'signer' => 'encrypted:array'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(LabTask::class, 'lab_task_id');
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function busy(): bool
    {
        return $this->locked_by && $this->activity?->gt(now()->subMinutes(5));
    }
}
