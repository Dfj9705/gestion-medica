<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StructureManager
{
    private function central(User $user): void
    {

        abort_unless(in_array($user->access, ['technical', 'owner'], true), 403);
        abort_unless(app(BranchAccess::class)->available($user)->doesntExist() || app(BranchAccess::class)->available($user)->whereKey((int) session('branch'))->exists(), 403);

    }

    public function structure(User $user, string $kind, array $values, int $id = 0, bool $delete = false): void
    {
        $this->central($user);
        $orgs = Organization::query()->when($user->access === 'owner', fn ($q) => $q->whereKey($user->organization_id));
        $brands = Brand::whereIn('organization_id', (clone $orgs)->select('id'));
        $query = match ($kind) {
            'organization' => $orgs,
            'brand' => $brands,
            'branch' => Branch::whereIn('brand_id', (clone $brands)->select('id')),
        };
        abort_if($kind === 'organization' && $user->access !== 'technical' && (! $id || $delete), 403);
        $record = $id ? $query->findOrFail($id) : $query->newModelInstance();
        if ($delete) {
            abort_unless($id, 404);
            $used = match ($kind) {
                'organization' => $record->brands()->exists() || User::where('organization_id', $id)->exists() || DB::table('document_sequences')->where('organization_id', $id)->exists(),
                'brand' => $record->branches()->exists(),
                'branch' => $record->memberships()->exists() || $record->documents()->exists(),
            };
            if ($used) {
                throw ValidationException::withMessages(['name' => 'Hay registros asociados. Desactiva el registro para conservar el historial.']);
            }
            $record->delete();
            if ($kind === 'branch' && $record->logo) {
                Storage::disk('local')->delete($record->logo);
            }

            return;
        }
        $data = validator($values, ['name' => 'required|string|max:120', 'active' => 'required|boolean'])->validate();
        if ($kind === 'organization') {
            $data += validator($values, ['tax_id' => ['required', 'string', 'max:30', Rule::unique('organizations')->ignore($record)]])->validate();
        } elseif ($kind === 'brand') {
            $parent = $id ? $record->organization_id : $orgs->findOrFail((int) ($values['parent'] ?? 0))->id;
            $data['organization_id'] = $parent;
            validator($values, ['name' => Rule::unique('brands')->where('organization_id', $parent)->ignore($record)])->validate();
        } else {
            $parent = $id ? $record->brand_id : $brands->findOrFail((int) ($values['parent'] ?? 0))->id;
            $data['brand_id'] = $parent;
            validator($values, ['name' => Rule::unique('branches')->where('brand_id', $parent)->ignore($record)])->validate();
            $data += validator($values, ['modules' => 'sometimes|array', 'modules.*' => ['distinct', Rule::in(array_keys(config('access.modules')))]])->validate();
            $data['modules'] ??= [];
            $data += $this->settings($values);
        }
        DB::transaction(fn () => $record->fill($data)->save());

    }

    private function settings(array $values): array
    {
        $data = validator($values, ['header' => 'nullable|string|max:255', 'phone' => 'nullable|string|max:255', 'address' => 'nullable|string|max:255', 'hours' => 'nullable|string|max:255', 'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048'])->validate();
        unset($data['logo']);
        if (isset($values['logo'])) {
            $data['logo'] = $values['logo']->store('logos', 'local');
            abort_unless($data['logo'], 500);
        }

        return $data;
    }

    public function settingsForSite(User $user, Branch $site, array $values): void
    {
        $access = app(BranchAccess::class);
        abort_unless($access->allows($user, $site, 'branch.edit', 'administration'), 403);
        $site->update($this->settings($values));

    }
}
