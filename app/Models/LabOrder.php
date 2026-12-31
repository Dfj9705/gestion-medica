<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LabOrder extends Model
{
    use OrganizationRecord;

    protected function casts(): array
    {
        return ['input' => 'array', 'quote' => 'array'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(LabTask::class);
    }

    public function deliverable(): bool
    {
        return $this->payment === 'Pagado' && $this->status === 'Completada' && $this->tasks()->whereStatus('Autorizado')->exists() && ! $this->tasks()->whereNotIn('status', ['Autorizado', 'Anulado'])->exists();
    }
}
