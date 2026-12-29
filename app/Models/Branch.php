<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'brand_id', 'active', 'address', 'header', 'phone', 'hours', 'logo', 'modules'];

    protected function casts(): array
    {
        return ['modules' => 'array', 'role_grants' => 'array'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(PrivateDocument::class);
    }

    public function scopeOperational(Builder $query): void
    {
        $query->where('active', true)->whereHas('brand', fn (Builder $b) => $b->where('active', true)->whereHas('organization', fn (Builder $o) => $o->where('active', true)));
    }

    public function enabled(string $module): bool
    {
        return in_array($module, $this->modules ?? [], true);
    }
}
