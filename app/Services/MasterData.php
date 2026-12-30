<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Exam;
use App\Models\ExamProfile;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;

abstract class MasterData
{
    protected function site(string $permission): Branch
    {
        $user = auth()->user();
        abort_unless($user, 403);
        $access = app(BranchAccess::class);
        $site = $access->available($user)->whereKey((int) session('branch'))->first();
        abort_unless($site && $access->allows($user, $site, $permission, 'laboratory'), 403);

        return $site;
    }

    protected function lock(Branch $site): Organization
    {
        return Organization::lockForUpdate()->findOrFail($site->brand->organization_id);
    }

    protected function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['data' => $message]);
        }
    }

    protected function uniqueCode(int $org, string $code, ?object $except = null): void
    {
        foreach ([Exam::class, ExamProfile::class] as $class) {
            $query = $class::forOrg($org)->where('code', $code);
            if ($except instanceof $class) {
                $query->whereKeyNot($except->id);
            }
            $this->check(! $query->exists(), 'El código ya está en uso en el catálogo.');
        }
    }
}
