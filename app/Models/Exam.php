<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exam extends Model
{
    use OrganizationRecord;

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExamCategory::class, 'exam_category_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ExamVersion::class);
    }

    public function approved(string $day): ?ExamVersion
    {
        return $this->versions()->whereNotNull('approved_at')->where('starts_on', '<=', $day)->orderByDesc('starts_on')->orderByDesc('revision')->first();
    }
}
