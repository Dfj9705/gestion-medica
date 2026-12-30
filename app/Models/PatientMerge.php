<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientMerge extends Model
{
    use OrganizationRecord;

    public function source(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'source_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'target_id');
    }
}
