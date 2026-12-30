<?php

namespace App\Models;

use App\Services\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait OrganizationRecord
{
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function scopeForOrg(Builder $query, int $id): Builder
    {
        return $query->where($this->qualifyColumn('organization_id'), $id);
    }

    protected static function bootOrganizationRecord(): void
    {
        foreach (['created', 'updated', 'deleted'] as $action) {
            static::$action(fn (Model $record) => Audit::record($action, $record));
        }
    }
}
