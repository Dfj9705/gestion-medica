<?php

namespace Tests\Feature;

use App\Filament\Resources\Captures\Pages\Capture;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Models\Branch;
use App\Models\BranchRate;
use App\Models\ClinicalReport;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\LabTask;
use App\Models\Membership;
use App\Models\Patient;
use App\Models\ReportDelivery;
use App\Models\ResultEvent;
use App\Models\ResultFile;
use App\Models\SpecimenType;
use App\Models\User;
use App\Services\Catalog;
use App\Services\LabWorkflow;
use App\Services\Pricing;
use App\Services\Reception;
use App\Services\Reports;
use App\Services\Results;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ResultsTest extends TestCase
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
        Membership::factory()->create(['user_id' => $user->id, 'branch_id' => $this->site->id])->givePermissionTo(['catalog.manage', 'catalog.approve', 'rates.manage', 'rates.quote', 'rates.override', 'results.capture', 'results.supervise', 'results.void', 'results.authorize', 'reports.design', 'reports.deliver', 'reports.sign', 'orders.manage', 'orders.discount', 'orders.cancel', 'samples.manage', 'queue.work', 'orders.settings', 'orders.approve']);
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

    private function startTask(string $type = 'number'): LabTask
    {
        $this->version['type'] = $type;
        $p = ['name' => 'Parámetro ficticio', 'type' => 'number', 'ranges' => [['age_unit' => 'años', 'reference' => 'Ejemplo', 'high' => 5, 'critical_high' => 8]]];
        $choice = ['name' => 'Selección ficticia', 'type' => 'choice', 'options' => ['Uno', 'Dos']];
        $this->version['parameters'] = match ($type) {
            'number' => [$p],'choice' => [$choice],'multiple' => [$p, $choice],default => []
        };
        $r = app(Reception::class);
        $t = $r->confirm($r->draft($this->input())->id, 1)->tasks()->sole();
        $w = app(LabWorkflow::class);
        $w->sample($t->lab_sample_id, 'Recolectada');
        $w->sample($t->lab_sample_id, 'Recibida');
        $w->task($t->id, 'take');
        $w->task($t->id, 'start');

        return $t;
    }

    private function sign(): void
    {
        app(Reports::class)->profile('professional', ['title' => 'Prueba', 'registration' => 'QA', 'signature' => UploadedFile::fake()->image('a.png'), 'seal' => UploadedFile::fake()->image('b.png')]);
    }

    public function test_lock_and_critical(): void
    {
        $t = $this->startTask();
        $a = app(Results::class);
        $r = $a->open($t->id);
        $this->assertSame(['↑', true], $a->flags($r->definition['parameters'][0], 9));
        try {
            $a->save($r->id, $r->sequence, ['values' => [['value' => '9']]], true);
            $this->fail();
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        $this->loginPerson();
        try {
            $a->open($t->id);
            $this->fail();
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        $this->travel(5)->minutes();
        $this->assertSame(auth()->id(), $a->open($t->id)->locked_by);
    }

    public function test_version_and_verification(): void
    {
        $t = $this->startTask('multiple');
        $a = app(Results::class);
        $r = $a->open($t->id);
        $a->save($r->id, $r->sequence, ['values' => [['value' => '6.00'], ['value' => 'Uno']], 'internal' => 'Privado'], true);
        $this->sign();
        try {
            $a->authorize([$r->id]);
            $this->fail();
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        $this->loginPerson();
        $this->sign();
        $a->authorize([$r->id]);
        $report = ClinicalReport::whereLabOrderId($t->lab_order_id)->sole();
        $this->assertStringStartsWith('%PDF', base64_decode($report->pdf));
        $this->get('/verificar/'.$report->token)->assertOk()->assertSee($report->code())->assertDontSee('Ficticio')->assertDontSee('Privado');
        $this->assertFalse($t->order->deliverable());
        $t->order->forceFill(['payment' => 'Pagado'])->save();
        app(Reports::class)->deliver($report->id, 0, 'print');
        $a->decide($r->id, 'Corregir', 'Motivo');
        $this->assertNotNull($report->refresh()->revoked_at);
        $this->assertNotNull(ReportDelivery::whereClinicalReportId($report->id)->sole()->notice_required_at);
        $d = $a->open($t->id);
        $a->save($d->id, $d->sequence, ['values' => [['value' => '4.00'], ['value' => 'Dos']]], true);
        $this->loginPerson();
        $this->sign();
        $a->authorize([$d->id]);
        $this->get('/verificar/'.$report->token)->assertSee('V2');
    }

    public function test_file_access_and_void(): void
    {
        $t = $this->startTask('file');
        $a = app(Results::class);
        $r = $a->open($t->id);
        $a->save($r->id, $r->sequence, ['values' => [['upload' => UploadedFile::fake()->image('informe.png')]]], true);
        $this->loginPerson();
        $this->sign();
        $a->authorize([$r->id]);
        $report = ClinicalReport::whereLabOrderId($t->lab_order_id)->sole();
        $file = ResultFile::whereClinicalResultId($r->id)->sole();
        try {
            app(Reports::class)->download($report->id, $file->id);
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $t->order->forceFill(['payment' => 'Pagado'])->save();
        $this->assertSame('image/png', app(Reports::class)->download($report->id, $file->id)->headers->get('Content-Type'));
        $a->decide($r->id, 'Anular', 'Prueba');
        $this->assertNotNull($report->refresh()->revoked_at);
    }

    public function test_catalog_changes_preserve_history(): void
    {
        $t = $this->startTask('choice');
        $a = app(Results::class);
        $r = $a->open($t->id);
        $a->save($r->id, $r->sequence, ['values' => [['value' => 'Uno']]]);
        $this->version['parameters'][0]['options'] = ['Otra'];
        $v = $this->catalog->propose($this->version);
        $this->loginPerson();
        $this->catalog->approve($v->id);
        $this->travel(6)->minutes();
        $updated = $a->open($t->id);
        $this->assertSame($v->id, $updated->exam_version_id);
        $this->assertSame([0], $updated->payload['changed']);
        $this->assertSame('Uno', ResultEvent::whereClinicalResultId($r->id)->whereAction('Versión anterior')->sole()->details['payload']['values'][0]['value']);
        $this->expectException(ValidationException::class);
        $a->save($r->id, $updated->sequence, [], true);
    }

    public function test_panel_capture_and_autosave(): void
    {
        $t = $this->startTask();
        foreach (['captura', 'revision-clinica', 'informes', 'mi-firma', 'membrete', 'entregas'] as $slug) {
            $this->get('/admin/'.$slug)->assertOk();
        }
        $page = Livewire::test(Capture::class, ['task' => $t->id]);
        $page->set('data.values.0.value', '4.25')->call('autosave')->assertHasNoErrors();
        $this->assertSame('4.25', $t->refresh()->currentResult->payload['values'][0]['value']);
        $page->call('save', true)->assertHasNoErrors();
        $this->assertSame('Resultado registrado', $t->refresh()->status);
    }

    public function test_long_report(): void
    {
        $t = $this->startTask('number');
        $a = app(Results::class);
        $this->version['type'] = 'multiple';
        $p = $this->version['parameters'][0];
        $values = [];
        for ($i = 0; $i < 55; $i++) {
            $this->version['parameters'][$i] = ['name' => 'Métrica de prueba '.$i] + $p;
            $values[] = ['value' => '6.00', 'public' => 'Observación ficticia número '.$i];
        }
        $v = $this->catalog->propose($this->version);
        $this->loginPerson();
        $this->catalog->approve($v->id);
        $r = $a->open($t->id);
        $r = $a->save($r->id, $r->sequence, ['values' => $values, 'public' => 'Ejemplo de texto largo con caracteres especiales.', 'internal' => 'Reservado'], true);
        $this->loginPerson();
        $this->sign();
        $a->authorize([$r->id]);
        $pdf = base64_decode(ClinicalReport::whereLabOrderId($t->lab_order_id)->sole()->pdf);
        $this->assertGreaterThan(1, preg_match_all('~/Type\s*/Page\b~', $pdf));

    }

    public function test_review_revision_and_authorization_permissions(): void
    {
        $t = $this->startTask();
        $a = app(Results::class);
        $r = $a->open($t->id);
        $r = $a->save($r->id, $r->sequence, ['values' => [['value' => '3.40']]], true);
        $this->loginPerson();
        $this->sign();
        $r = $a->save($r->id, $r->sequence, ['values' => [['value' => '2.30']], 'reason' => 'Ajuste de prueba'], true, true);
        $this->assertCount(2, $r->editors);
        try {
            $a->authorize([$r->id]);
            $this->fail();
        } catch (ValidationException) {
            $this->assertSame('En revisión', $r->refresh()->status);
        }
        $this->loginPerson();
        $this->sign();
        Membership::whereUserId(auth()->id())->sole()->revokePermissionTo('results.authorize');
        try {
            $a->authorize([$r->id]);
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->loginPerson();
        $this->sign();
        Livewire::test(ListReviews::class)->callTableAction('approve', $r)->assertHasNoErrors();
        $this->assertSame('Autorizado', $r->refresh()->status);
    }

    public function test_supervisor_unlock_and_return(): void
    {
        $t = $this->startTask();
        $a = app(Results::class);
        $r = $a->open($t->id);
        $this->loginPerson();
        $a->unlock($r->id, 'Prueba');
        $this->assertFalse($r->refresh()->busy());
        $r = $a->open($t->id);
        $r = $a->save($r->id, $r->sequence, ['values' => [['value' => '4.25']]], true);
        $this->loginPerson();
        $a->decide($r->id, 'Devolver', 'Revisar captura');
        $this->assertSame('Borrador', $r->refresh()->status);
        $this->assertSame('En proceso', $t->refresh()->status);
    }

    public function test_wrong_branch_and_preview_access(): void
    {
        $t = $this->startTask('file');
        $a = app(Results::class);
        $r = $a->open($t->id);
        $a->save($r->id, $r->sequence, ['values' => [['upload' => UploadedFile::fake()->image('qa.jpg')]]], true);
        $file = ResultFile::whereClinicalResultId($r->id)->sole();
        $url = route('result.preview', [$r->id, $file->id]);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('result.preview', [$r->id, 999999]))->assertNotFound();
        $this->site = Branch::factory()->create(['brand_id' => $this->site->brand_id]);
        $this->loginPerson();
        $this->get($url)->assertNotFound();
    }

    public function test_bulk_authorization_rolls_back_on_editor_conflict(): void
    {
        $t = $this->startTask();
        $second = $t->refresh()->replicate();
        $version = $this->catalog->propose($this->version);
        $this->loginPerson();
        $this->catalog->approve($version->id);
        $second->exam_version_id = $version->id;
        $second->save();
        $a = app(Results::class);
        $r = $a->open($t->id);
        $a->save($r->id, $r->sequence, ['values' => [['value' => '1']]], true);
        $this->loginPerson();
        $this->sign();
        $other = $a->open($second->id);
        $a->save($other->id, $other->sequence, ['values' => [['value' => '4']]], true);
        try {
            $a->authorize([$r->id, $other->id]);
            $this->fail();
        } catch (ValidationException) {
            $this->assertSame('En revisión', $r->refresh()->status);
        }
        $this->loginPerson();
        $this->sign();
        $a->authorize([$r->id, $other->id]);
        $this->assertSame('Completada', $t->order->refresh()->status);
        $this->assertSame(1, ClinicalReport::whereLabOrderId($t->lab_order_id)->count());
    }
}
