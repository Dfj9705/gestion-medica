<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\LabCancellation;
use App\Models\LabOrder;
use App\Models\LabSample;
use App\Models\LabTask;
use App\Models\LabTransfer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LabWorkflow extends MasterData
{
    private function event(string $event, array $fields = []): array
    {
        return ['event' => $event, 'user' => auth()->id(), 'at' => now()->toIso8601String()] + $fields;
    }

    public function newSample(LabOrder $order, Branch $site, string $type, ?int $previous = null): LabSample
    {
        return LabSample::forceCreate(['organization_id' => $order->organization_id, 'branch_id' => $site->id, 'lab_order_id' => $order->id, 'number' => app(DocumentSequence::class)->next($order->organization, 'lab_sample'), 'type' => $type, 'history' => [$this->event('Alta', ['previous' => $previous])]]);
    }

    public function sample(int $id, string $action, array $data = []): void
    {
        $site = $this->site('samples.manage');
        DB::transaction(function () use ($site, $id, $action, $data) {
            $org = $this->lock($site);
            $s = LabSample::whereBranchId($site->id)->lockForUpdate()->findOrFail($id);
            $tasks = ($s->additional_task_id ? LabTask::whereKey($s->additional_task_id) : $s->tasks())->where('status', '!=', 'Anulado')->get();
            $this->check($tasks->isNotEmpty() && ! in_array($s->status, ['Anulada', 'Rechazada', 'Procesada']), 'Muestra cerrada.');
            $context = [];
            switch ($action) {
                case 'Recolectada':$this->check($s->status === 'Pendiente', 'Ya recolectada.');
                    break;
                case 'Recibida':$this->check($s->status === 'Recolectada', 'Revise la recepción del traslado.');
                    break;
                case 'Procesada':
                    $this->check($s->status === 'Recibida' && $tasks->every(fn ($t) => in_array($t->status, ['En proceso', 'Resultado registrado', 'Autorizado'])), 'Hay exámenes sin iniciar.');
                    break;
                case 'En traslado':
                    $this->check(in_array($s->status, ['Recolectada', 'Recibida']) && $tasks->every(fn ($t) => $t->status === 'Pendiente'), 'No se puede trasladar.');
                    $to = Branch::operational()->whereKeyNot($site->id)->whereHas('brand', fn ($q) => $q->whereOrganizationId($org->id))->findOrFail((int) ($data['destination_id'] ?? 0));
                    $this->check($to->enabled('laboratory'), 'Destino sin laboratorio.');
                    LabTransfer::forceCreate(['organization_id' => $org->id, 'branch_id' => $site->id, 'lab_order_id' => $s->lab_order_id, 'lab_sample_id' => $id, 'destination_id' => $to->id, 'sender_id' => auth()->id()]);
                    $context = ['destination' => $to->id];
                    break;
                case 'Rechazada':
                    $this->check(in_array($s->status, ['Recolectada', 'Recibida']) && $tasks->every(fn ($t) => in_array($t->status, ['Pendiente', 'En proceso'])), 'No puede rechazar esta muestra.');
                    $context = validator($data, ['reason' => 'required|string|max:255'])->validate();
                    $new = $this->newSample($s->order, $site, $s->type, $s->id);
                    if ($s->additional_task_id) {
                        $new->forceFill(['additional_task_id' => $s->additional_task_id])->save();
                        $context['replacement'] = $new->id;
                        break;
                    }
                    foreach ($tasks as $task) {
                        $task->forceFill(['lab_sample_id' => $new->id, 'status' => 'Pendiente', 'history' => [...$task->history, $this->event('Nueva muestra', ['from' => $id, 'to' => $new->id])]])->save();
                    }
                    $context['replacement'] = $new->id;
                    break;
                case 'Agregar':
                    $this->check(! $s->additional_task_id && in_array($s->status, ['Pendiente', 'Recolectada', 'Recibida']), 'Seleccione la muestra principal.');
                    $task = $tasks->findOrFail((int) $data['task_id']);
                    $this->check(in_array($task->status, ['Pendiente', 'En proceso']), 'Examen cerrado.');
                    $new = $this->newSample($s->order, $site, $s->type, $id);
                    $new->forceFill(['additional_task_id' => $task->id])->save();
                    $context = ['new' => $new->id];
                    $task->forceFill(['history' => [...$task->history, $this->event('Muestra adicional', ['sample' => $new->number])]])->save();
                    break;
                case 'Separar':
                    $this->check($s->status === 'Pendiente' && $tasks->count() > 1, 'Se requieren varios exámenes pendientes.');
                    $task = $tasks->findOrFail((int) $data['task_id']);
                    $new = $this->newSample($s->order, $site, $s->type, $id);
                    $task->forceFill(['lab_sample_id' => $new->id, 'history' => [...$task->history, $this->event('Separar', ['from' => $id, 'to' => $new->id])]])->save();
                    $context = ['new' => $new->id];
                    break;
                default:abort(422);
            }
            $s->forceFill(['status' => in_array($action, ['Separar', 'Agregar']) ? $s->status : $action, 'history' => [...$s->history, $this->event($action, $context)]])->save();
        });
    }

    public function receive(int $id): void
    {
        $site = $this->site('samples.manage');
        DB::transaction(function () use ($site, $id) {
            $this->lock($site);
            $t = LabTransfer::whereDestinationId($site->id)->whereNull('received_at')->lockForUpdate()->findOrFail($id);
            $s = $t->sample;
            $this->check($s->status === 'En traslado' && $s->branch_id === $t->branch_id, 'Traslado no disponible.');
            $t->forceFill(['receiver_id' => auth()->id(), 'received_at' => now()])->save();
            $s->forceFill(['branch_id' => $site->id, 'status' => 'Recibida', 'history' => [...$s->history, $this->event('Recibida', ['site' => $site->id])]])->save();
            foreach ($s->tasks()->where('status', '!=', 'Anulado')->get() as $task) {
                $task->forceFill(['branch_id' => $site->id, 'assignee_id' => null, 'history' => [...$task->history, $this->event('Traslado', ['site' => $site->id])]])->save();
            }
        });
    }

    public function task(int $id, string $action, ?int $user = null): void
    {
        $site = $this->site($action === 'assign' ? 'queue.assign' : 'queue.work');
        DB::transaction(function () use ($site, $id, $action, $user) {
            $this->lock($site);
            $t = LabTask::whereBranchId($site->id)->lockForUpdate()->findOrFail($id);
            $this->check(in_array($t->status, ['Pendiente', 'En proceso']) && $t->sample->status !== 'En traslado', 'Examen no disponible.');
            if ($action === 'assign') {
                $worker = User::findOrFail($user);
                abort_unless(app(BranchAccess::class)->allows($worker, $site, 'queue.work', 'laboratory'), 403);
                $t->assignee_id = $user;
            } elseif ($action === 'take') {
                $this->check(! $t->assignee_id, 'Ya tiene responsable.');
                $t->assignee_id = auth()->id();
            } else {
                abort_unless($action === 'start' && $t->assignee_id === auth()->id(), 403);
                $this->check($t->status === 'Pendiente' && $t->sample->status === 'Recibida', 'Se requiere una muestra recibida.');
                $t->status = 'En proceso';
                $t->order->forceFill(['status' => 'En proceso'])->save();
            }
            $t->history = [...$t->history, $this->event($action, ['assignee' => $t->assignee_id])];
            $t->save();
        });
    }

    public function cancel(int $id, array $data): LabCancellation
    {
        $site = $this->site('orders.cancel');

        return DB::transaction(function () use ($site, $id, $data) {
            $org = $this->lock($site);
            $o = LabOrder::whereBranchId($site->id)->whereNotNull('number')->findOrFail($id);
            $v = validator($data, ['reason' => 'required|string|max:255', 'lab_task_id' => 'nullable|integer', 'resolution' => 'nullable|in:Devolución,Saldo a favor'])->validate();
            if (! empty($v['lab_task_id'])) {
                $o->tasks()->where('status', '!=', 'Anulado')->findOrFail($v['lab_task_id']);
            }
            $this->check($o->status !== 'Cancelada' && ! LabCancellation::whereLabOrderId($id)->whereNull('approved_at')->exists(), 'Orden cancelada o con solicitud pendiente.');
            $paid = in_array($o->payment, ['Pagado', 'Parcial']);
            $this->check(! $paid || filled($v['resolution'] ?? null), 'Indique devolución o saldo a favor.');
            $c = LabCancellation::forceCreate($v + ['branch_id' => $site->id, 'organization_id' => $org->id, 'lab_order_id' => $id, 'creator_id' => auth()->id(), 'original_payment' => $o->payment]);
            if (! $paid && ! $o->tasks()->whereNotIn('status', ['Pendiente', 'Anulado'])->exists()) {
                $this->apply($c);
            }

            return $c;
        });
    }

    public function approve(int $id): void
    {
        $site = $this->site('orders.approve');
        DB::transaction(function () use ($site, $id) {
            $this->lock($site);
            $c = LabCancellation::whereBranchId($site->id)->whereNull('approved_at')->lockForUpdate()->findOrFail($id);
            abort_if($c->creator_id === auth()->id(), 403);
            $this->apply($c);
        });
    }

    private function apply(LabCancellation $c): void
    {
        $o = $c->order;
        $this->check($o->payment === $c->original_payment, 'El pago cambió. Revise la solicitud.');
        $tasks = $o->tasks()->where('status', '!=', 'Anulado')->when($c->lab_task_id, fn ($q, $id) => $q->whereKey($id))->get();
        app(Reports::class)->revoke($o, $c->reason);
        foreach ($tasks as $t) {
            if ($r = $t->currentResult) {
                if ($r->status === 'Autorizado') {
                    $this->site('results.void');
                }
                app(Results::class)->event($r, 'Anulación del examen', ['reason' => $c->reason]);
                $r->forceFill(['status' => 'Anulado', 'locked_by' => null])->save();
            }
            $t->forceFill(['status' => 'Anulado', 'history' => [...$t->history, $this->event('Anulado', ['request' => $c->id])]])->save();
            foreach (LabSample::whereAdditionalTaskId($t->id)->whereNotIn('status', ['Anulada', 'Rechazada', 'Procesada'])->get() as $extra) {
                $extra->forceFill(['status' => 'Anulada', 'history' => [...$extra->history, $this->event('Anulada')]])->save();
            }
            $s = $t->sample;
            if (! $s->tasks()->where('status', '!=', 'Anulado')->exists()) {
                $s->forceFill(['status' => 'Anulada', 'history' => [...$s->history, $this->event('Anulada')]])->save();
            }
        }
        if (! $o->tasks()->where('status', '!=', 'Anulado')->exists()) {
            $o->status = 'Cancelada';
            if (in_array($o->payment, ['Pendiente', 'Crédito'])) {
                $o->payment = 'Anulado';
            }
            $o->save();
        }
        app(Reports::class)->issue($o);
        $c->forceFill(['approver_id' => auth()->id(), 'approved_at' => now()])->save();
    }
}
