<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\ClinicalResult;
use App\Models\ExamVersion;
use App\Models\LabTask;
use App\Models\Patient;
use App\Models\ReportProfile;
use App\Models\ResultEvent;
use App\Models\ResultFile;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class Results extends MasterData
{
    public function event(ClinicalResult $r, string $action, array $details = []): void
    {
        ResultEvent::forceCreate(['organization_id' => $r->organization_id, 'branch_id' => $r->branch_id, 'clinical_result_id' => $r->id, 'user_id' => auth()->id(), 'action' => $action, 'details' => $details + ['payload' => $r->payload, 'version' => $r->exam_version_id]]);
    }

    private function transaction(string $permission, callable $fn): mixed
    {
        $site = $this->site($permission);

        return DB::transaction(function () use ($site, $fn) {
            $this->lock($site);

            return $fn($site);
        });
    }

    private function captureSite(): Branch
    {
        $site = Branch::findOrFail((int) session('branch'));

        return $this->site(app(BranchAccess::class)->allows(auth()->user(), $site, 'results.supervise', 'laboratory') ? 'results.supervise' : 'results.capture');
    }

    private function checkEditor(LabTask $t, Branch $site): void
    {
        if (auth()->id() !== $t->assignee_id) {
            $this->site('results.supervise');
        }
        abort_unless($site->id === $t->branch_id, 403);
        $this->check($t->status === 'En proceso', 'El examen debe estar en proceso.');
    }

    private function definition(ExamVersion $v, Patient $patient): array
    {
        $d = $v->definition;
        if ($d['type'] === 'file') {
            $d['parameters'] = [['name' => 'Informe original', 'type' => 'file']];
        }
        foreach ($d['parameters'] as &$p) {
            $matches = [];
            foreach ($p['ranges'] ?? [] as $range) {
                if (filled($range['sex'] ?? null) && mb_strtolower($patient->sex) !== mb_strtolower($range['sex'])) {
                    continue;
                }
                if (isset($range['min_age']) || isset($range['max_age'])) {
                    $unit = $range['age_unit'] ?? null;
                    if (! in_array($unit, ['años', 'meses', 'días'])) {
                        continue;
                    }
                    if ($patient->birth_date) {
                        $birth = CarbonImmutable::parse($patient->birth_date, 'America/Guatemala');
                        $day = today('America/Guatemala');
                        $age = (int) match ($unit) {
                            'años' => $birth->diffInYears($day),'meses' => $birth->diffInMonths($day),default => $birth->diffInDays($day)
                        };
                    } else {
                        if ($patient->age_unit !== $unit || $patient->age_value === null) {
                            continue;
                        }
                        $age = $patient->age_value;
                    }
                    if ($age < ($range['min_age'] ?? 0) || $age > ($range['max_age'] ?? PHP_INT_MAX)) {
                        continue;
                    }
                }
                $matches[] = $range;
            }
            $p['applied'] = count($matches) === 1 ? $matches[0] : [];
        }

        return $d;
    }

    private function version(LabTask $t): ExamVersion
    {
        $v = ExamVersion::findOrFail($t->exam_version_id)->exam->approved(today('America/Guatemala')->toDateString());
        $this->check($v !== null, 'No existe una versión vigente.');

        return $v;
    }

    private function refreshDraft(ClinicalResult $r, ExamVersion $v): void
    {
        if ($v->id === $r->exam_version_id) {
            return;
        }
        $definition = $this->definition($v, $r->task->order->patient);
        $old = $r->definition['parameters'];
        $data = $r->payload;
        $values = [];
        $changed = [];
        foreach ($definition['parameters'] as $i => $p) {
            $keys = array_keys(array_column($old, 'name'), $p['name'], true);
            $j = $keys[0] ?? null;
            if (count($keys) === 1 && $old[$j]['type'] === $p['type'] && ($old[$j]['unit_id'] ?? null) === ($p['unit_id'] ?? null) && ($old[$j]['unit'] ?? null) === ($p['unit'] ?? null) && ($old[$j]['options'] ?? []) === ($p['options'] ?? []) && ($old[$j]['group'] ?? null) === ($p['group'] ?? null)) {
                $values[$i] = $data['values'][$j] ?? [];
                if (isset($values[$i]['value'])) {
                    [$values[$i]['flag']] = $this->flags($p, $values[$i]['value']);
                }
                if (in_array($j, $data['changed'] ?? [])) {
                    $changed[] = $i;
                }
            } else {
                $changed[] = $i;
            }
        }
        $this->event($r, 'Versión anterior');
        $data['values'] = $values;
        $data['removed'] = array_values(array_diff(array_column($old, 'name'), array_column($definition['parameters'], 'name')));
        $data['changed'] = $changed;
        $data['critical_ack'] = false;
        $r->forceFill(['definition' => $definition, 'exam_version_id' => $v->id, 'payload' => $data, 'sequence' => $r->sequence + 1])->save();
        $this->event($r, 'Actualización del catálogo', ['previous_parameters' => array_column($old, 'name')]);
    }

    public function open(int $taskId): ClinicalResult
    {
        $site = $this->captureSite();

        return DB::transaction(function () use ($site, $taskId) {
            $this->lock($site);
            $t = LabTask::whereBranchId($site->id)->findOrFail($taskId);
            $this->checkEditor($t, $site);
            $r = $t->currentResult;
            $v = $this->version($t);
            if (! $r || $r->status === 'Anulado') {
                $r = ClinicalResult::forceCreate(['branch_id' => $site->id, 'organization_id' => $t->organization_id, 'lab_task_id' => $t->id, 'revision' => ($r?->revision ?? 0) + 1, 'exam_version_id' => $v->id, 'definition' => $this->definition($v, $t->order->patient), 'status' => 'Borrador', 'editors' => [], 'payload' => []]);
                $this->event($r, 'Apertura');
            }
            $this->check($r->status === 'Borrador' && $r->branch_id === $site->id, 'No editable.');
            $this->check(! $r->busy() || $r->locked_by === auth()->id(), 'En edición por '.($r->locker?->name ?? 'otro usuario'));
            $this->refreshDraft($r, $v);
            $r->forceFill(['locked_by' => auth()->id(), 'activity' => now(), 'sequence' => $r->sequence + 1])->save();

            return $r;
        });
    }

    public function unlock(int $id, string $reason): void
    {
        $this->transaction('results.supervise', function ($site) use ($id, $reason) {
            $r = ClinicalResult::whereBranchId($site->id)->whereStatus('Borrador')->findOrFail($id);
            $this->check(filled($reason), 'Indique el motivo.');
            $this->event($r, 'Desbloqueo', ['reason' => $reason, 'previous' => $r->locked_by]);
            $r->forceFill(['locked_by' => null, 'activity' => null, 'sequence' => $r->sequence + 1])->save();
        });
    }

    public function flags(array $p, mixed $value): array
    {
        $range = $p['applied'] ?? [];
        if ($p['type'] !== 'number' || ! is_numeric($value)) {
            return ['', false];
        }
        $below = fn ($key) => isset($range[$key]) && $value < $range[$key];
        $above = fn ($key) => isset($range[$key]) && $value > $range[$key];

        return [$below('low') ? '↓' : ($above('high') ? '↑' : ''), $below('critical_low') || $above('critical_high')];
    }

    private function clean(ClinicalResult $r, array $input, bool $submit): array
    {
        $data = validator($input, ['public' => 'nullable|string|max:4000', 'internal' => 'nullable|string|max:4000', 'order_public' => 'nullable|string|max:4000', 'order_internal' => 'nullable|string|max:4000', 'critical_ack' => 'nullable|boolean'])->validate();
        $critical = false;
        foreach ($r->definition['parameters'] as $i => $p) {
            $row = $input['values'][$i] ?? [];
            $a = validator($row, ['public' => 'nullable|string|max:1000', 'internal' => 'nullable|string|max:1000'])->validate();
            if ($p['type'] === 'file') {
                $file = $row['upload'] ?? null;
                if ($file) {
                    validator(['file' => $file], ['file' => 'required|file|mimes:pdf,jpg,jpeg,png|mimetypes:application/pdf,image/jpeg,image/png|max:10240'])->validate();
                    $a['file'] = ResultFile::forceCreate(['branch_id' => $r->branch_id, 'organization_id' => $r->organization_id, 'clinical_result_id' => $r->id, 'user_id' => auth()->id(), 'mime' => $file->getMimeType(), 'content' => base64_encode($file->get())])->id;
                } else {
                    $a['file'] = $r->payload['values'][$i]['file'] ?? null;
                }
                $value = $a['file'];
            } else {
                $value = $row['value'] ?? null;
                $this->check(blank($value) || ((is_string($value) || is_numeric($value)) && mb_strlen((string) $value) <= 4000), 'Valor no válido.');
                if (filled($value)) {
                    if ($p['type'] === 'number') {
                        $this->check(is_numeric($value) && is_finite((float) $value), 'Se requiere un valor numérico.');
                    }
                    if ($p['type'] === 'choice') {
                        $this->check(in_array($value, $p['options'], true), 'Opción no válida.');
                    }
                }
                $a['value'] = $value;
                [$a['flag'],$alert] = $this->flags($p, $value);
                $critical = $critical || $alert;
            }
            if ($submit && (! ($p['optional'] ?? false) || in_array($i, $r->payload['changed'] ?? []))) {
                $this->check(filled($value), 'Complete '.$p['name'].'.');
            }
            $data['values'][$i] = $a;
        }
        $data['removed'] = $r->payload['removed'] ?? [];
        $data['changed'] = $r->payload['changed'] ?? [];
        if ($critical && $submit) {
            $this->check(! empty($data['critical_ack']), 'Confirme la advertencia de valor crítico.');
        }

        return $data;
    }

    public function save(int $id, int $sequence, array $input, bool $submit = false, bool $reviewer = false): ClinicalResult
    {
        $site = $reviewer ? $this->site('results.authorize') : $this->captureSite();

        return DB::transaction(function () use ($id, $sequence, $input, $submit, $reviewer, $site) {
            $this->lock($site);
            $r = ClinicalResult::whereBranchId($site->id)->findOrFail($id);
            $this->check($r->sequence === $sequence, 'El registro cambió. Vuelva a abrirlo.');
            if ($reviewer) {
                $this->check($r->status === 'En revisión' && filled($input['reason'] ?? null) && $r->task->status === 'Resultado registrado', 'Se requiere una revisión pendiente y motivo.');
            } else {
                $this->checkEditor($r->task, $site);
                $this->check($r->status === 'Borrador' && $r->locked_by === auth()->id() && $r->busy(), 'Bloqueo vencido. Vuelva a abrir el resultado.');
                $this->check(! $submit || $r->exam_version_id === $this->version($r->task)->id, 'El catálogo cambió. Reabra para actualizar el borrador.');
            }
            $data = $this->clean($r, $input, $submit || $reviewer);
            $r->payload = $data;
            $r->editors = array_values(array_unique([...$r->editors, auth()->id()]));
            $r->sequence++;
            $r->activity = now();
            if ($submit || $reviewer) {
                $r->locked_by = null;
                $r->status = 'En revisión';
                $r->task->forceFill(['status' => 'Resultado registrado'])->save();
            }
            $r->save();
            $this->event($r, $reviewer ? 'Corrección en revisión' : ($submit ? 'Envío' : 'Guardado'), ['reason' => $input['reason'] ?? null]);

            return $r;
        });
    }

    public function decide(int $id, string $action, string $reason): void
    {
        $this->transaction($action === 'Anular' ? 'results.void' : 'results.authorize', function ($site) use ($id, $action, $reason) {
            $r = ClinicalResult::whereBranchId($site->id)->findOrFail($id);
            $this->check(filled($reason) && in_array($action, ['Devolver', 'Corregir', 'Anular']) && $r->task->currentResult->id === $r->id && $r->task->status !== 'Anulado', 'Revise el motivo y la versión.');
            $this->check($r->status === ($action === 'Devolver' ? 'En revisión' : 'Autorizado'), 'Estado no válido.');
            $this->event($r, $action, ['reason' => $reason]);
            if ($action === 'Devolver') {
                $r->forceFill(['status' => 'Borrador', 'sequence' => $r->sequence + 1])->save();
            } else {
                app(Reports::class)->revoke($r->task->order, $reason);
                $r->forceFill(['status' => $action === 'Anular' ? 'Anulado' : 'Reemplazado'])->save();
                if ($action === 'Corregir') {
                    $new = $r->replicate(['approved_by', 'approved_at', 'signer', 'locked_by', 'activity']);
                    $new->status = 'Borrador';
                    $new->revision++;
                    $new->sequence = 1;
                    $new->save();
                    $this->event($new, 'Nueva versión', ['reason' => $reason]);
                }
            }
            $r->task->forceFill(['status' => 'En proceso'])->save();
            $r->task->order->forceFill(['status' => 'En proceso'])->save();
        });
    }

    public function authorize(array $ids): void
    {
        $this->transaction('results.authorize', function ($site) use ($ids) {
            $profile = ReportProfile::whereBranchId($site->id)->whereKind('professional')->whereUserId(auth()->id())->first();
            $this->check($profile !== null, 'Configure primero su perfil profesional, firma y sello.');
            $rows = ClinicalResult::whereBranchId($site->id)->whereKey($ids)->get();
            $this->check(count($ids) > 0 && $rows->count() === count($ids) && $rows->pluck('task.lab_order_id')->unique()->count() === 1, 'Seleccione resultados de una sola orden.');
            foreach ($rows as $r) {
                $this->check($r->status === 'En revisión' && $r->task->status === 'Resultado registrado' && $r->task->currentResult->id === $r->id, 'Resultado no disponible.');
                $this->check(! in_array(auth()->id(), $r->editors, true), 'No puede autorizar un resultado que modificó.');
                $r->forceFill(['status' => 'Autorizado', 'approved_by' => auth()->id(), 'approved_at' => now(), 'signer' => $profile->details + ['name' => auth()->user()->name, 'branch' => $site->name]])->save();
                $r->task->forceFill(['status' => 'Autorizado'])->save();
                $this->event($r, 'Autorización');
            }
            app(Reports::class)->issue($rows->first()->task->order);
        });
    }

    public function changed(ClinicalResult $result): bool
    {
        return $result->exam_version_id !== $this->version($result->task)->id;
    }

    public function preview(int $result, int $file): Response
    {
        $site = Branch::findOrFail((int) session('branch'));
        abort_unless(collect(['results.authorize', 'results.void'])->contains(fn ($perm) => app(BranchAccess::class)->allows(auth()->user(), $site, $perm, 'laboratory')), 403);
        $r = ClinicalResult::whereBranchId($site->id)->findOrFail($result);
        abort_unless(in_array($file, array_column($r->payload['values'] ?? [], 'file'), true), 404);
        $original = ResultFile::whereBranchId($site->id)->findOrFail($file);
        Audit::record('preview', $original);

        return response(base64_decode($original->content), 200, ['Content-Type' => $original->mime, 'Content-Disposition' => 'inline', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "frame-ancestors 'self'"]);
    }
}
