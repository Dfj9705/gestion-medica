<?php

namespace App\Services;

use App\Models\Clinic;
use App\Models\Patient;
use App\Models\PatientMerge;
use App\Models\Physician;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Directory extends MasterData
{
    public function save(string $class, array $data, ?int $id = null): Model
    {
        abort_unless(in_array($class, [Patient::class, Physician::class, Clinic::class], true), 403);
        $patient = $class === Patient::class;
        $site = $this->site($patient ? 'patients.manage' : 'directory.manage');

        return DB::transaction(function () use ($site, $class, $data, $id, $patient) {
            $org = $this->lock($site);
            $item = $id ? $class::forOrg($org->id)->lockForUpdate()->findOrFail($id) : new $class;
            $rules = ['name' => 'required|string|max:120'];
            foreach (['phone', 'address', 'email'] as $field) {
                $rules[$field] = 'nullable|string|max:255'.($field === 'email' ? '|email' : '');
            }
            foreach (['name', 'surname', 'document', 'license'] as $key) {
                if (is_string($data[$key] ?? null)) {
                    $data[$key] = str($data[$key])->squish()->toString();
                }
            }
            $duplicate = $class::forOrg($org->id)->when($id, fn ($q) => $q->whereKeyNot($id));
            if ($patient) {
                abort_if($item->merged_into !== null, 403);
                $today = today('America/Guatemala')->toDateString();
                $rules += ['surname' => 'required|string|max:120', 'sex' => 'required|string|max:32', 'birth_date' => "nullable|date_format:Y-m-d|before_or_equal:$today", 'document_type' => 'nullable|required_with:document|in:DPI,Pasaporte,Partida,Otro', 'document' => 'nullable|required_with:document_type|string|max:100', 'justification' => 'nullable|string|max:255'];
                if (empty($data['birth_date'])) {
                    $data['birth_date'] = null;
                    $rules += ['age_value' => 'required|integer|min:0|max:99999', 'age_unit' => 'required|in:años,meses,días', 'declared_on' => "required|date_format:Y-m-d|before_or_equal:$today"];
                } else {
                    $item->age_unit = $item->age_value = $item->declared_on = null;
                }
            } else {
                $rules += ['active' => 'required|boolean', 'notes' => 'nullable|string|max:255'];
                if ($class === Clinic::class) {
                    $rules += ['town' => 'nullable|string|max:255', 'department' => 'nullable|string|max:255', 'contact' => 'nullable|string|max:255'];
                } else {
                    $rules += ['license' => 'nullable|string|max:60', 'specialty' => 'nullable|string|max:255', 'justification' => 'nullable|string|max:255', 'branches' => 'required|array|min:1', 'branches.*' => 'integer|distinct', 'clinics' => 'sometimes|array', 'clinics.*' => 'integer|distinct'];
                }
            }
            $values = validator($data, $rules)->validate();
            $branches = $values['branches'] ?? [];
            $clinics = $values['clinics'] ?? [];
            unset($values['branches'],$values['clinics']);
            $item->forceFill($values + ['organization_id' => $org->id]);
            if ($patient) {
                if (filled($item->document)) {
                    $this->check(! (clone $duplicate)->where('document_type', $item->document_type)->where('document', $item->document)->exists(), 'Documento ya registrado en la organización.');
                }
                if ($item->birth_date && $duplicate->where('name', $item->name)->where('surname', $item->surname)->where('birth_date', $item->birth_date)->exists()) {
                    $this->check(filled($item->justification), 'Posible paciente duplicado. Verifica el expediente o indica una justificación.');
                }
                if (! $id) {
                    $item->number = sprintf('EXP-%06d', app(DocumentSequence::class)->next($org, 'patient'));
                }
            } elseif ($class === Physician::class) {
                if (filled($item->license)) {
                    $this->check(! (clone $duplicate)->where('license', $item->license)->exists(), 'Número de colegiado duplicado.');
                }
                if ($duplicate->where('name', $item->name)->exists()) {
                    $this->check(filled($item->justification), 'Hay un médico con el mismo nombre. Indica una justificación.');
                }
                $allowed = app(BranchAccess::class)->available(auth()->user())->whereHas('brand', fn ($q) => $q->where('organization_id', $org->id))->pluck('id')->all();
                abort_if(array_diff($branches, $allowed) || ! in_array($site->id, $branches), 403);
                abort_if($id && (! $item->branches()->whereKey($site->id)->exists() || array_diff($item->branches()->pluck('branches.id')->all(), $allowed)), 403);
                abort_unless(Clinic::forOrg($org->id)->whereKey($clinics)->count() === count($clinics), 403);
            }
            $item->save();
            if ($class === Physician::class) {
                $item->branches()->syncWithPivotValues($branches, ['organization_id' => $org->id]);
                $item->clinics()->syncWithPivotValues($clinics, ['organization_id' => $org->id]);
            }

            return $item;
        });
    }

    public function requestMerge(int $source, int $target, string $reason): PatientMerge
    {
        $site = $this->site('patients.merge');

        return DB::transaction(function () use ($site, $source, $target, $reason) {
            $org = $this->lock($site);
            $this->check(filled($reason) && mb_strlen($reason) <= 255 && Patient::forOrg($org->id)->whereNull('merged_into')->whereKey([$source, $target])->count() === 2, 'Selecciona dos expedientes activos distintos e indica el motivo.');
            $this->check(! PatientMerge::forOrg($org->id)->where('source_id', $source)->whereNull('approved_at')->exists(), 'Ya existe una solicitud para este expediente.');

            return PatientMerge::forceCreate(['organization_id' => $org->id, 'branch_id' => $site->id, 'source_id' => $source, 'target_id' => $target, 'requested_by' => auth()->id(), 'reason' => $reason]);
        });
    }

    public function approveMerge(int $id): void
    {
        $site = $this->site('patients.approve');
        DB::transaction(function () use ($site, $id) {
            $org = $this->lock($site);
            $request = PatientMerge::forOrg($org->id)->where('branch_id', $site->id)->lockForUpdate()->findOrFail($id);
            abort_if($request->requested_by === auth()->id() || $request->approved_at, 403);
            $patients = Patient::forOrg($org->id)->whereNull('merged_into')->whereKey([$request->source_id, $request->target_id])->lockForUpdate()->get();
            $this->check($patients->count() === 2, 'Uno de los expedientes ya fue fusionado.');
            $patients->find($request->source_id)->forceFill(['merged_into' => $request->target_id])->save();
            $request->forceFill(['approved_by' => auth()->id(), 'approved_at' => now()])->save();
        });
    }
}
