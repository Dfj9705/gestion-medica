<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Organization;
use App\Models\User;
use App\Services\BranchAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManagementController extends Controller
{
    public function select(Request $request, BranchAccess $access): RedirectResponse
    {
        $id = $request->validate(['branch' => 'required|integer|min:1'])['branch'];
        abort_unless($access->available($request->user())->whereKey($id)->exists(), 403);
        session(['branch' => (int) $id]);

        return to_route('filament.admin.pages.dashboard');
    }

    private function central(Request $request): User
    {
        $user = $request->user();
        abort_unless(in_array($user->access, ['technical', 'owner'], true), 403);
        abort_unless(app(BranchAccess::class)->available($user)->doesntExist() || app(BranchAccess::class)->available($user)->whereKey((int) session('branch'))->exists(), 403);

        return $user;
    }

    public function structure(Request $request, string $kind, int $id = 0): RedirectResponse
    {
        $user = $this->central($request);
        $orgs = Organization::query()->when($user->access === 'owner', fn ($q) => $q->whereKey($user->organization_id));
        $brands = Brand::whereIn('organization_id', (clone $orgs)->select('id'));
        $query = match ($kind) {
            'organization' => $orgs,
            'brand' => $brands,
            'branch' => Branch::whereIn('brand_id', (clone $brands)->select('id')),
        };
        abort_if($kind === 'organization' && $user->access !== 'technical' && (! $id || $request->isMethod('delete')), 403);
        $record = $id ? $query->findOrFail($id) : $query->newModelInstance();
        if ($request->isMethod('delete')) {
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

            return to_route('filament.admin.pages.dashboard')->with('status', 'Registro eliminado.');
        }
        $data = $request->validate(['name' => 'required|string|max:120', 'active' => 'required|boolean']);
        if ($kind === 'organization') {
            $data += $request->validate(['tax_id' => ['required', 'string', 'max:30', Rule::unique('organizations')->ignore($record)]]);
        } elseif ($kind === 'brand') {
            $parent = $id ? $record->organization_id : $orgs->findOrFail($request->integer('parent'))->id;
            $data['organization_id'] = $parent;
            $request->validate(['name' => Rule::unique('brands')->where('organization_id', $parent)->ignore($record)]);
        } else {
            $parent = $id ? $record->brand_id : $brands->findOrFail($request->integer('parent'))->id;
            $data['brand_id'] = $parent;
            $request->validate(['name' => Rule::unique('branches')->where('brand_id', $parent)->ignore($record)]);
            $data += $request->validate(['modules' => 'sometimes|array', 'modules.*' => ['distinct', Rule::in(array_keys(config('access.modules')))]]);
            $data['modules'] ??= [];
            $data += $this->settings($request);
        }
        DB::transaction(fn () => $record->fill($data)->save());

        return to_route('filament.admin.pages.dashboard')->with('status', 'Configuración guardada.');
    }

    private function settings(Request $request): array
    {
        $data = $request->validate(['header' => 'nullable|string|max:255', 'phone' => 'nullable|string|max:255', 'address' => 'nullable|string|max:255', 'hours' => 'nullable|string|max:255', 'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048']);
        unset($data['logo']);
        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('logos', 'local');
            abort_unless($data['logo'], 500);
        }

        return $data;
    }

    public function settingsForSite(Request $request, BranchAccess $access): RedirectResponse
    {
        $site = $request->attributes->get('activeBranch');
        abort_unless($access->allows($request->user(), $site, 'branch.edit', 'administration'), 403);
        $site->update($this->settings($request));

        return to_route('filament.admin.pages.dashboard')->with('status', 'Datos de la sede actualizados.');
    }

    public function logo(Request $request): StreamedResponse
    {
        $site = $request->attributes->get('activeBranch');
        abort_unless($site->logo, 404);

        return Storage::disk('local')->response($site->logo, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
