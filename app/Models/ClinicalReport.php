<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClinicalReport extends Model
{
    use OrganizationRecord;

    protected $hidden = ['pdf', 'content', 'payload', 'signer', 'details', 'recipient', 'token'];

    protected function casts(): array
    {
        return ['result_ids' => 'array', 'summary' => 'array', 'pdf' => 'encrypted'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LabOrder::class, 'lab_order_id');
    }

    public function code(): string
    {
        return sprintf('INF-%06d-V%d', $this->number, $this->revision);
    }
}
