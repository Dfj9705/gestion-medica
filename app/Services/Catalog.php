<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\ExamProfile;
use App\Models\ExamVersion;
use App\Models\MeasureUnit;
use App\Models\Organization;
use App\Models\SpecimenType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class Catalog extends MasterData
{
    public const TYPES = ['number' => 'Numérico', 'text' => 'Texto', 'choice' => 'Cualitativo', 'multiple' => 'Multiparámetro', 'file' => 'Adjunto'];

    public const MONEY = 'numeric|min:0|regex:/^\d{1,10}(\.\d{1,2})?$/';

    public function generated(Organization $org, ExamCategory $category): string
    {
        do {
            $n = app(DocumentSequence::class)->next($org, 'category_'.$category->id);
            $code = sprintf('%s-%03d', $category->prefix, $n);
        } while (Exam::forOrg($org->id)->whereCode($code)->exists() || ExamProfile::forOrg($org->id)->whereCode($code)->exists());

        return $code;
    }

    public function save(string $class, array $data, ?int $id = null): Model
    {
        $site = $this->site('catalog.manage');
        abort_unless(in_array($class, [ExamCategory::class, SpecimenType::class, MeasureUnit::class, Exam::class, ExamProfile::class], true), 403);

        return DB::transaction(function () use ($site, $class, $data, $id) {
            $org = $this->lock($site);
            $item = $id ? $class::forOrg($org->id)->lockForUpdate()->findOrFail($id) : new $class;
            $rules = ['name' => ['required', 'string', 'max:150', Rule::unique($item->getTable())->where('organization_id', $org->id)->ignore($item)], 'active' => 'required|boolean'];
            if ($class === ExamCategory::class) {
                $rules['prefix'] = ['required', 'alpha_num:ascii', 'max:12', Rule::unique('exam_categories')->where('organization_id', $org->id)->ignore($item)];
            }
            if ($class === Exam::class) {
                $rules += ['code' => 'nullable|string|max:40', 'exam_category_id' => 'required|integer', 'sample_group' => 'nullable|string|max:80', 'notes' => 'nullable|string|max:255'];
            }
            if ($class === ExamProfile::class) {
                $rules += ['code' => 'required|string|max:40', 'components' => 'required|array|min:1', 'components.*' => 'integer|distinct', 'price' => 'nullable|'.self::MONEY];
            }
            foreach (['code', 'prefix'] as $key) {
                if (is_string($data[$key] ?? null)) {
                    $data[$key] = mb_strtoupper(trim($data[$key]));
                }
            }
            $v = validator($data, $rules)->validate();
            if ($class === Exam::class) {
                $category = ExamCategory::forOrg($org->id)->findOrFail($v['exam_category_id']);
                if (blank($v['code'] ?? null)) {
                    $v['code'] = $item->code ?? $this->generated($org, $category);
                }
                if ($v['active']) {
                    $this->check($category->active && $id && $item->approved(today('America/Guatemala')->toDateString()) !== null, 'Se requiere categoría activa y una versión aprobada vigente para habilitar el examen.');
                }
            }
            if ($class === ExamProfile::class) {
                $v['components'] = array_map('intval', array_values($v['components']));
                $this->check(Exam::forOrg($org->id)->whereKey($v['components'])->count() === count($v['components']), 'Componentes no válidos.');
                $v['price'] = $v['price'] ?? null;
            }
            if (isset($v['code'])) {
                $this->uniqueCode($org->id, $v['code'], $item);
            }
            $item->forceFill($v + ['organization_id' => $org->id])->save();

            return $item;
        });
    }

    public function propose(array $values): ExamVersion
    {
        $site = $this->site('catalog.manage');

        return DB::transaction(function () use ($site, $values) {
            $org = $this->lock($site);
            $v = validator($values, [
                'exam_id' => 'required|integer', 'price' => 'required|'.self::MONEY, 'starts_on' => 'required|date_format:Y-m-d',
                'type' => ['required', Rule::in(array_keys(self::TYPES))], 'specimen_type_id' => 'required|integer',
                'parameters' => 'nullable|array', 'parameters.*' => 'array:name,type,unit_id,options,optional,group,comment,ranges',
                'parameters.*.name' => 'required|string|max:150|distinct:ignore_case',
                'parameters.*.type' => 'required|in:number,text,choice,file',
                'parameters.*.unit_id' => 'nullable|integer', 'parameters.*.options' => 'nullable|array', 'parameters.*.options.*' => 'string|max:120',
                'parameters.*.optional' => 'boolean', 'parameters.*.group' => 'nullable|string|max:100', 'parameters.*.comment' => 'nullable|string|max:255',
                'parameters.*.ranges' => 'nullable|array', 'parameters.*.ranges.*' => 'array:sex,min_age,max_age,age_unit,reference,low,high,critical_low,critical_high',
                'parameters.*.ranges.*.sex' => 'nullable|string|max:32', 'parameters.*.ranges.*.min_age' => 'nullable|integer|min:0',
                'parameters.*.ranges.*.max_age' => 'nullable|integer|min:0', 'parameters.*.ranges.*.age_unit' => 'required|in:días,meses,años',
                'parameters.*.ranges.*.low' => 'nullable|numeric', 'parameters.*.ranges.*.high' => 'nullable|numeric', 'parameters.*.ranges.*.critical_low' => 'nullable|numeric', 'parameters.*.ranges.*.critical_high' => 'nullable|numeric', 'parameters.*.ranges.*.reference' => 'required|string|max:255',
            ])->validate();
            $exam = Exam::forOrg($org->id)->findOrFail($v['exam_id']);
            $sample = SpecimenType::forOrg($org->id)->whereActive(true)->findOrFail($v['specimen_type_id']);
            $params = array_values($v['parameters'] ?? []);
            $this->check(match ($v['type']) {
                'multiple' => count($params) >= 2,'file' => count($params) === 0,default => count($params) === 1 && $params[0]['type'] === $v['type']
            }, 'Verifica el número y tipo de parámetros. Los adjuntos no requieren parámetros.');
            foreach ($params as $i => $p) {
                if ($p['type'] === 'choice') {
                    $this->check(filled($p['options'] ?? null), 'Ingresa las opciones cualitativas.');
                }
                if (! empty($p['unit_id'])) {
                    $params[$i]['unit'] = MeasureUnit::forOrg($org->id)->whereActive(true)->findOrFail($p['unit_id'])->name;
                }
                foreach ($p['ranges'] ?? [] as $range) {
                    foreach ([['low', 'high'], ['critical_low', 'critical_high'], ['critical_low', 'low'], ['high', 'critical_high']] as [$min,$max]) {
                        $this->check(! isset($range[$min],$range[$max]) || $range[$min] <= $range[$max], 'Revise los límites numéricos.');
                    }
                    $this->check(! isset($range['min_age'],$range['max_age']) || $range['max_age'] >= $range['min_age'], 'Intervalo de edad invertido.');
                }
            }

            return ExamVersion::forceCreate(['organization_id' => $org->id, 'exam_id' => $exam->id, 'price' => $v['price'], 'starts_on' => $v['starts_on'], 'revision' => 1 + $exam->versions()->max('revision'), 'author_id' => auth()->id(),
                'definition' => ['code' => $exam->code, 'name' => $exam->name, 'category' => $exam->category->name, 'type' => $v['type'], 'sample' => $sample->name, 'specimen_type_id' => $sample->id, 'parameters' => $params]]);
        });
    }

    public function approve(int $id): void
    {
        $site = $this->site('catalog.approve');
        DB::transaction(function () use ($site, $id) {
            $org = $this->lock($site);
            $v = ExamVersion::forOrg($org->id)->lockForUpdate()->findOrFail($id);
            abort_if($v->author_id === auth()->id() || $v->approved_at !== null, 403);
            $this->check(! $v->exam->versions()->whereNotNull('approved_at')->where('revision', '>', $v->revision)->exists(), 'Ya se aprobó una revisión posterior.');
            $v->forceFill(['approved_by' => auth()->id(), 'approved_at' => now()])->save();
        });
    }
}
