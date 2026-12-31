<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Exam;
use App\Models\ExamVersion;
use App\Models\LabOrder;
use App\Models\LabTask;
use App\Models\Patient;
use App\Models\Physician;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class Reception extends MasterData
{
    public const PRIORITY = [1 => 'Emergencia', 2 => 'Urgente', 3 => 'Normal'];

    public const CHANNELS = ['print' => 'Impreso', 'email' => 'Correo electrónico', 'portal' => 'Portal del paciente'];

    public static function settings(Branch $site): array
    {
        return json_decode($site->reception ?? '{}', true) + ['channels' => array_keys(self::CHANNELS), 'format' => 'letter', 'label' => 'both'];
    }

    public function configure(array $data): void
    {
        $site = $this->site('orders.settings');
        $v = validator($data, ['channels' => 'required|array', 'channels.*' => Rule::in(array_keys(self::CHANNELS)), 'format' => 'required|in:letter,ticket', 'label' => 'required|in:both,qr,bar'])->validate();
        $site->forceFill(['reception' => json_encode($v)])->save();
    }

    private function validateInput(array $input, Branch $site, bool $confirm): array
    {
        $org = $site->brand->organization_id;
        $v = validator($input, [
            'patient_id' => 'required|integer', 'physician_id' => 'nullable|integer', 'priority' => 'required|integer|between:1,3',
            'exams' => 'nullable|array', 'profiles' => 'nullable|array', 'exams.*' => 'integer|distinct', 'profiles.*' => 'integer|distinct',
            'mode' => 'nullable|in:auto,special,regular', 'reason' => 'nullable|string|max:255',
            'recipients' => ($confirm ? 'required' : 'nullable').'|array', 'recipients.*' => 'array:kind,name,identity,authorization,email,channels',
            'recipients.*.kind' => 'required|in:Paciente,Médico,Clínica,Tercero', 'recipients.*.name' => 'nullable|string|max:150', 'recipients.*.identity' => 'nullable|string|max:100', 'recipients.*.authorization' => 'nullable|string|max:255', 'recipients.*.email' => 'nullable|email|max:255', 'recipients.*.channels' => 'required|array', 'recipients.*.channels.*' => Rule::in(self::settings($site)['channels']),
            'discounts' => 'nullable|array', 'discounts.*' => 'array:exam_id,kind,value,reason', 'discounts.*.exam_id' => 'nullable|integer', 'discounts.*.kind' => 'required|in:fixed,percent', 'discounts.*.value' => 'required|'.Catalog::MONEY, 'discounts.*.reason' => 'required|string|max:255',
        ])->validate();
        Patient::forOrg($org)->whereNull('merged_into')->findOrFail($v['patient_id']);
        if (! empty($v['physician_id'])) {
            Physician::forOrg($org)->whereActive(true)->whereHas('branches', fn ($q) => $q->whereKey($site->id))->findOrFail($v['physician_id']);
        }
        foreach ($v['recipients'] ?? [] as $r) {
            if ($r['kind'] === 'Tercero') {
                $this->check(filled($r['identity'] ?? null) && filled($r['authorization'] ?? null), 'Faltan identidad y autorización del tercero.');
            }
            if ($r['kind'] === 'Médico') {
                $this->check(! empty($v['physician_id']), 'Seleccione al médico referente.');
            }
            if (in_array($r['kind'], ['Clínica', 'Tercero'])) {
                $this->check(filled($r['name'] ?? null), 'Indique el nombre del destinatario.');
            }
            if (in_array('email', $r['channels'])) {
                $this->check(filled($r['email'] ?? null), 'Falta el correo del destinatario.');
            }
        }
        if (! empty($v['discounts'])) {
            $this->site('orders.discount');
        }
        if (($v['mode'] ?? 'auto') !== 'auto') {
            $this->site('rates.override');
        }

        return $v;
    }

    private function allowed(LabOrder $order): void
    {
        if ($order->creator_id !== auth()->id()) {
            $this->site('orders.resume');
        }
    }

    public function draft(array $input, ?int $id = null): LabOrder
    {
        $site = $this->site('orders.manage');

        return DB::transaction(function () use ($site, $id, $input) {
            $org = $this->lock($site);
            $order = $id ? LabOrder::whereBranchId($site->id)->whereStatus('Borrador')->lockForUpdate()->findOrFail($id) : new LabOrder;
            if ($id) {
                $this->allowed($order);
                $this->check((int) ($input['revision'] ?? 0) === $order->revision, 'Actualice el borrador antes de guardar.');
            }
            $v = $this->validateInput($input, $site, false);
            $order->forceFill(['organization_id' => $org->id, 'branch_id' => $site->id, 'creator_id' => $order->creator_id ?? auth()->id(), 'patient_id' => $v['patient_id'], 'priority' => $v['priority'], 'input' => $v, 'revision' => 1 + ($order->revision ?? 0)])->save();

            return $order->refresh();
        });
    }

    private function cents(string $value): int
    {
        $parts = explode('.', $value);

        return 100 * (int) $parts[0] + (int) str_pad($parts[1] ?? '', 2, '0');
    }

    private function discount(array $quote, array $discounts): array
    {
        $subtotal = $eligible = $this->cents($quote['total']);
        $byId = [];
        foreach ($quote['lines'] as $line) {
            if (! $line['included']) {
                $byId[$line['exam_id']] = $this->cents($line['price']);
            }
        }
        $indexed = [];
        $saved = 0;
        foreach ($discounts as $d) {
            $key = (int) ($d['exam_id'] ?? 0);
            $this->check(! isset($indexed[$key]) && (! $key || isset($byId[$key])), 'Descuento duplicado o examen sin precio individual.');
            $indexed[$key] = $d;
        }
        krsort($indexed);
        foreach ($indexed as $key => $d) {
            $base = $key ? $byId[$key] : $eligible;
            $value = $this->cents((string) $d['value']);
            $percent = $d['kind'] === 'percent';
            $this->check($value > 0 && $base > 0 && $value <= ($percent ? 10000 : $base), 'El descuento excede el importe disponible.');
            $amount = $percent ? intdiv($base * $value + 5000, 10000) : $value;
            $indexed[$key]['amount_cents'] = $amount;
            $saved += $amount;
            if ($key) {
                $eligible -= $base;
            }
        }
        $quote['subtotal'] = $quote['total'];
        $quote['discounts'] = $indexed;
        $quote['total'] = sprintf('%d.%02d', intdiv($subtotal - $saved, 100), ($subtotal - $saved) % 100);

        return $quote;
    }

    public function preview(LabOrder $order): array
    {
        $site = $this->site('orders.manage');
        abort_unless($order->branch_id === $site->id, 403);
        $this->allowed($order);
        $v = $this->validateInput($order->input, $site, true);

        return $this->discount(app(Pricing::class)->quote($v['exams'] ?? [], $v['profiles'] ?? [], null, $v['mode'] ?? 'auto', $v['reason'] ?? null), $v['discounts'] ?? []);
    }

    public function confirm(int $id, int $revision, ?string $expected = null): LabOrder
    {
        $site = $this->site('orders.manage');

        return DB::transaction(function () use ($site, $id, $revision, $expected) {
            $org = $this->lock($site);
            $order = LabOrder::whereBranchId($site->id)->lockForUpdate()->findOrFail($id);
            $this->allowed($order);
            if ($order->number) {
                return $order;
            }
            $this->check($revision === $order->revision, 'El borrador cambió. Revíselo nuevamente.');
            $q = $this->preview($order);
            $this->check($expected === null || $expected === $q['total'], 'La tarifa cambió. Revise el nuevo total.');
            $order->forceFill(['quote' => $q, 'status' => 'Registrada', 'confirmed_at' => now(), 'number' => app(DocumentSequence::class)->next($org, 'lab_order')])->save();
            $groups = [];
            foreach ($q['lines'] as $line) {
                $v = ExamVersion::findOrFail($line['version_id']);
                $def = $v->definition;
                $group = Exam::findOrFail($line['exam_id'])->sample_group;
                $key = $def['specimen_type_id'].'|'.(filled($group) ? 'group'.$group : 'exam'.$line['exam_id']);
                $sample = $groups[$key] ??= app(LabWorkflow::class)->newSample($order, $site, $def['sample']);
                LabTask::forceCreate(['organization_id' => $org->id, 'branch_id' => $site->id, 'lab_order_id' => $id, 'lab_sample_id' => $sample->id, 'exam_version_id' => $v->id, 'name' => $def['name'], 'category' => $def['category'], 'priority' => $order->priority, 'history' => []]);
            }

            return $order;
        });
    }
}
