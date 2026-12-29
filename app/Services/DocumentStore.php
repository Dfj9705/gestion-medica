<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\PrivateDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class DocumentStore
{
    public function store(Branch $branch, string $module, array $values): void
    {
        abort_unless(array_key_exists($module, config('access.modules')), 403);
        Gate::authorize('create', [PrivateDocument::class, $branch, $module]);
        $data = validator($values, ['name' => 'required|string|max:120', 'file' => 'required|file|mimes:pdf,png,jpg,jpeg|max:5120'])->validate();
        $path = $data['file']->store("documents/{$branch->id}", 'local');
        abort_unless($path, 500);
        try {
            DB::transaction(fn () => $branch->documents()->create(['module' => $module, 'name' => $data['name'], 'user_id' => auth()->id(), 'path' => $path]));
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }

    }
}
