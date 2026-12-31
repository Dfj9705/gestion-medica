<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportDelivery extends Model
{
    use OrganizationRecord;

    protected $hidden = ['pdf', 'content', 'payload', 'signer', 'details', 'recipient', 'token'];

    protected function casts(): array
    {
        return ['recipient' => 'encrypted:array'];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(ClinicalReport::class, 'clinical_report_id');
    }
}
