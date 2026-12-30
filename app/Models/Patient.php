<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Patient extends Model
{
    use OrganizationRecord;

    public function age(): string
    {
        if ($this->birth_date) {
            $date = Carbon::parse($this->birth_date, 'America/Guatemala');
            $now = today('America/Guatemala');
            foreach (['Years' => 'años', 'Months' => 'meses', 'Days' => 'días'] as $unit => $label) {
                $value = (int) $date->{'diffIn'.$unit}($now);
                if ($value || $unit === 'Days') {
                    return "$value $label";
                }
            }
        }

        return "$this->age_value $this->age_unit (al $this->declared_on)";
    }

    public function canonical(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into');
    }
}
