<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchRate;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\LabTransfer;
use App\Models\Membership;
use App\Models\Patient;
use App\Models\SpecimenType;
use App\Models\User;
use App\Services\Catalog;
use App\Services\LabWorkflow;
use App\Services\Pricing;
use App\Services\Reception;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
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
        Membership::factory()->create(['user_id' => $user->id, 'branch_id' => $this->site->id])->givePermissionTo(['catalog.manage', 'catalog.approve', 'rates.manage', 'rates.quote', 'rates.override', 'orders.manage', 'orders.discount', 'orders.cancel', 'orders.approve', 'samples.manage', 'queue.work', 'orders.settings']);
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
}
