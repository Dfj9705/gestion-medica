<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportProfile extends Model
{
    use OrganizationRecord;

    protected $hidden = ['pdf', 'content', 'payload', 'signer', 'details', 'recipient', 'token'];

    protected function casts(): array
    {
        return ['details' => 'encrypted:array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
