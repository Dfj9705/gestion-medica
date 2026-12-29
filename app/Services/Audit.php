<?php

namespace App\Services;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Audit
{
    public static function record(string $event, Model $subject, ?int $actor = null): void
    {
        DB::table('audit_entries')->insert([
            'user_id' => $actor ?? auth()->id(),
            'branch_id' => $subject instanceof Branch ? $subject->id : ($subject->branch_id ?? (request()->hasSession() ? session('branch') : null)),
            'event' => $event, 'subject' => class_basename($subject), 'subject_id' => $subject->getKey(),
        ]);
    }
}
