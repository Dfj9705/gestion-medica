<?php

namespace Tests\Feature;

use App\Filament\Resources\LabOrders\Pages\ListLabOrders;
use App\Models\Branch;
use App\Models\BranchRate;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\LabOrder;
use App\Models\LabSample;
use App\Models\LabTransfer;
use App\Models\Membership;
use App\Models\Patient;
use App\Models\SpecimenType;
use App\Models\User;
use App\Services\Catalog;
use App\Services\LabPrint;
use App\Services\LabWorkflow;
use App\Services\Pricing;
use App\Services\Reception;
use Database\Seeders\AccessSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ReceptionTest extends TestCase
{
    use DatabaseTransactions;

    private Branch $site;

    private Catalog $catalog;

    private Exam $exam;

    private array $version;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
        $this->site = Branch::factory()->create();
        $this->loginPerson();
        $this->catalog = app(Catalog::class);
        $category = $this->catalog->save(ExamCategory::class, ['name' => 'Grupo ficticio', 'prefix' => 'XYZ', 'active' => true]);
        $sample = $this->catalog->save(SpecimenType::class, ['name' => 'Muestra de prueba', 'active' => true]);
        $this->exam = $this->catalog->save(Exam::class, ['name' => 'Prueba ficticia', 'exam_category_id' => $category->id, 'active' => false]);
        $this->version = ['exam_id' => $this->exam->id, 'price' => '12.35', 'starts_on' => '2025-01-01', 'type' => 'file', 'specimen_type_id' => $sample->id];
    }

    private function loginPerson(): void
    {
        $user = User::factory()->create(['organization_id' => $this->site->brand->organization_id]);
        Membership::factory()->create(['user_id' => $user->id, 'branch_id' => $this->site->id])->givePermissionTo(['catalog.manage', 'catalog.approve', 'rates.manage', 'rates.quote', 'rates.override', 'orders.manage', 'orders.discount', 'orders.cancel', 'samples.manage', 'queue.work', 'orders.settings', 'orders.approve']);
        $this->actingAs($user)->withSession(['branch' => $this->site->id]);
    }

    private function ready(): Pricing
    {
        $v = $this->catalog->propose($this->version);
        $this->loginPerson();
        $this->catalog->approve($v->id);
        $this->catalog->save(Exam::class, ['active' => true] + $this->exam->toArray(), $this->exam->id);
        $p = app(Pricing::class);
        $p->save(BranchRate::class, ['exam_id' => $this->exam->id, 'starts_on' => '2025-01-01', 'enabled' => true, 'special_price' => '18.02']);

        return $p;
    }

    private function input(): array
    {
        $this->ready();
        $p = Patient::forceCreate(['organization_id' => $this->site->brand->organization_id, 'number' => 'QA', 'name' => 'Paciente', 'surname' => 'Ficticio', 'sex' => 'F']);

        return ['patient_id' => $p->id, 'priority' => 2, 'exams' => [$this->exam->id], 'recipients' => [['kind' => 'Paciente', 'channels' => ['print']]], 'discounts' => [['kind' => 'percent', 'value' => 10, 'reason' => 'Prueba']]];
    }

    public function test_confirmation_and_replacement(): void
    {
        $r = app(Reception::class);
        $w = app(LabWorkflow::class);
        $o = $r->draft($this->input());
        $this->assertNull($o->number);
        $o = $r->confirm($o->id, 1);
        $this->assertSame('11.11', $o->quote['total']);
        $this->assertSame($o->number, $r->confirm($o->id, 1)->number);
        $t = $o->tasks()->sole();
        $s = $t->sample;
        $w->sample($s->id, 'Recolectada');
        $w->sample($s->id, 'Rechazada', ['reason' => 'Prueba']);
        $this->assertNotEquals($s->id, $t->refresh()->lab_sample_id);
        $w->sample($t->lab_sample_id, 'Recolectada');
        $w->sample($t->lab_sample_id, 'Recibida');
        $w->task($t->id, 'take');
        $w->task($t->id, 'start');
        $this->assertSame('En proceso', $o->refresh()->status);
        $this->assertFalse($o->deliverable());
        $c = $w->cancel($o->id, ['reason' => 'Prueba']);
        $this->assertNull($c->approved_at);
        $this->loginPerson();
        $w->approve($c->id);
        $this->assertSame('Cancelada', $o->refresh()->status);
    }

    public function test_transfer(): void
    {
        $r = app(Reception::class);
        $w = app(LabWorkflow::class);
        $o = $r->confirm($r->draft($this->input())->id, 1);
        $s = $o->tasks()->sole()->sample;
        $to = Branch::factory()->create(['brand_id' => $this->site->brand_id]);
        $w->sample($s->id, 'Recolectada');
        $w->sample($s->id, 'En traslado', ['destination_id' => $to->id]);
        $origin = $this->site->id;
        $this->site = $to;
        $this->loginPerson();
        $w->receive(LabTransfer::whereLabSampleId($s->id)->sole()->id);
        $this->assertSame($to->id, $o->tasks()->sole()->branch_id);
        $this->assertSame($origin, $o->refresh()->branch_id);
    }

    public function test_discount_excludes_previous_discounts(): void
    {
        $r = app(Reception::class);
        $data = $this->input();
        $data['discounts'][] = ['exam_id' => $this->exam->id, 'value' => '1', 'kind' => 'fixed', 'reason' => 'Prueba'];
        $o = $r->draft($data);
        $this->expectException(ValidationException::class);
        $r->confirm($o->id, 1);
    }

    public function test_prints_and_forms(): void
    {
        $r = app(Reception::class);
        $input = $this->input();
        $o = $r->confirm($r->draft($input)->id, 1);
        $printer = app(LabPrint::class);
        foreach ([$printer->receipt($o), $printer->label($o->tasks()->sole()->sample)] as $pdf) {
            ob_start();
            $pdf->sendContent();
            $bytes = ob_get_clean();
            $this->assertStringStartsWith('%PDF', $bytes);
        }
        foreach (['ordenes', 'cola', 'anulaciones', 'configuracion-recepcion', 'muestras-orden', 'traslados'] as $slug) {
            $this->get('/admin/'.$slug)->assertOk();
        }
        Livewire::test(ListLabOrders::class)->callTableAction('add', data: $input)->assertHasNoErrors();
        $this->assertSame(2, LabOrder::wherePatientId($input['patient_id'])->count());
    }

    public function test_draft_owner_and_cross_site_access(): void
    {
        $r = app(Reception::class);
        $input = $this->input();
        $o = $r->draft($input);
        $this->loginPerson();
        try {
            $r->draft($input + ['revision' => 1], $o->id);
            $this->fail('Borrador ajeno');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        Membership::whereUserId(auth()->id())->firstOrFail()->givePermissionTo('orders.resume');
        $this->assertSame(2, $r->draft($input + ['revision' => 1], $o->id)->revision);
        $this->site = Branch::factory()->create(['brand_id' => $this->site->brand_id]);
        $this->loginPerson();
        $this->expectException(ModelNotFoundException::class);
        $r->confirm($o->id, 2);
    }

    public function test_third_party_requires_authorization(): void
    {
        $data = $this->input();
        $data['recipients'] = [['kind' => 'Tercero', 'name' => 'Ejemplo', 'identity' => 'QA', 'channels' => ['print']]];
        $this->expectException(ValidationException::class);
        app(Reception::class)->draft($data);
    }

    public function test_paid_cancellation_requires_second_user_and_keeps_original(): void
    {
        $r = app(Reception::class);
        $w = app(LabWorkflow::class);
        $o = $r->confirm($r->draft($this->input())->id, 1);
        $o->forceFill(['payment' => 'Pagado'])->save();
        $c = $w->cancel($o->id, ['resolution' => 'Saldo a favor', 'reason' => 'Solicitud de prueba']);
        try {
            $w->approve($c->id);
            $this->fail('Autoaprobación');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->loginPerson();
        $w->approve($c->id);
        $this->assertSame('Pagado', $o->refresh()->payment);
        $this->assertSame('Cancelada', $o->status);
        $this->assertSame('Saldo a favor', $c->refresh()->resolution);
        $this->assertFalse($o->deliverable());
    }

    public function test_confirm_action(): void
    {
        $o = app(Reception::class)->draft($this->input());
        Livewire::test(ListLabOrders::class)->callTableAction('preview', $o)->assertHasNoErrors();
        $this->assertSame('Registrada', $o->refresh()->status);
    }

    private function groupedInput(): array
    {
        $input = $this->input();
        $this->exam->forceFill(['sample_group' => 'Grupo de prueba'])->save();
        $item = $this->catalog->save(Exam::class, ['name' => 'Segundo examen ficticio', 'exam_category_id' => $this->exam->exam_category_id, 'active' => false, 'sample_group' => 'Grupo de prueba']);
        $v = $this->catalog->propose(['exam_id' => $item->id, 'price' => '20.00'] + $this->version);
        $this->loginPerson();
        $this->catalog->approve($v->id);
        $this->catalog->save(Exam::class, ['active' => true] + $item->toArray(), $item->id);
        app(Pricing::class)->save(BranchRate::class, ['exam_id' => $item->id, 'starts_on' => '2025-01-01', 'enabled' => true]);
        $input['exams'][] = $item->id;
        $input['discounts'][] = ['exam_id' => $this->exam->id, 'value' => '2.35', 'kind' => 'fixed', 'reason' => 'Ficticio'];

        return $input;
    }

    public function test_shared_sample_and_individual_cancellation(): void
    {
        $r = app(Reception::class);
        $w = app(LabWorkflow::class);
        $o = $r->confirm($r->draft($this->groupedInput())->id, 1);
        $this->assertSame('28.00', $o->quote['total']);
        $this->assertCount(2, $o->tasks);
        $this->assertCount(1, $o->tasks->pluck('lab_sample_id')->unique());
        $first = $o->tasks->first();
        $last = $o->tasks->last();
        $w->cancel($o->id, ['lab_task_id' => $first->id, 'reason' => 'Solicitud de prueba']);
        $this->assertSame('Anulado', $first->refresh()->status);
        $this->assertSame('Pendiente', $last->refresh()->status);
        $this->assertSame('Pendiente', $last->sample->status);
        $this->assertSame('Registrada', $o->refresh()->status);
        $this->assertSame('28.00', $o->quote['total']);
    }

    public function test_split_sample_and_delivery_policy(): void
    {
        $r = app(Reception::class);
        $w = app(LabWorkflow::class);
        $o = $r->confirm($r->draft($this->groupedInput())->id, 1);
        $first = $o->tasks->first();
        $last = $o->tasks->last();
        $w->sample($first->lab_sample_id, 'Separar', ['task_id' => $first->id]);
        $this->assertNotSame($first->refresh()->lab_sample_id, $last->lab_sample_id);
        $o->forceFill(['status' => 'Completada', 'payment' => 'Pagado'])->save();
        $first->forceFill(['status' => 'Autorizado'])->save();
        $this->assertFalse($o->deliverable());
        $last->forceFill(['status' => 'Autorizado'])->save();
        $this->assertTrue($o->deliverable());
        foreach (['Pendiente', 'Parcial', 'Crédito', 'Revertido', 'Anulado'] as $status) {
            $o->payment = $status;
            $this->assertFalse($o->deliverable());
        }
    }

    public function test_extra_sample_preserves_task_and_price(): void
    {
        $r = app(Reception::class);
        $w = app(LabWorkflow::class);
        $o = $r->confirm($r->draft($this->input())->id, 1);
        $t = $o->tasks()->sole();
        $w->sample($t->lab_sample_id, 'Agregar', ['task_id' => $t->id]);
        $extra = LabSample::whereAdditionalTaskId($t->id)->sole();
        $w->sample($extra->id, 'Recolectada');
        $this->assertSame('Recolectada', $extra->refresh()->status);
        $this->assertSame($t->id, $o->tasks()->sole()->id);
        $this->assertSame('11.11', $o->refresh()->quote['total']);
        $w->cancel($o->id, ['reason' => 'Prueba']);
        $this->assertSame('Anulada', $extra->refresh()->status);
    }
}
