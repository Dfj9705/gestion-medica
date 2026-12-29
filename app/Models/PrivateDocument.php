<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrivateDocument extends Model
{
    use HasFactory;

    protected $fillable = ['branch_id', 'user_id', 'module', 'name', 'path'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
