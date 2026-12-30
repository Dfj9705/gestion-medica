<?php

namespace Tests\Feature;

use App\Filament\Resources\Exams\Pages\ListExams;
use App\Models\Branch;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\ExamProfile;
use App\Models\Membership;
use App\Models\SpecimenType;
use App\Models\User;
use App\Services\Catalog;
use App\Services\DraftImporter;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CatalogTest extends TestCase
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
        Membership::factory()->create(['user_id' => $user->id, 'branch_id' => $this->site->id])->givePermissionTo(['catalog.manage', 'catalog.approve', 'rates.manage', 'rates.quote', 'rates.override']);
        $this->actingAs($user)->withSession(['branch' => $this->site->id]);
    }

    public function test_import_is_repeatable_and_keeps_edits(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'draft');
        try {
            file_put_contents($file, "nombre,categoria\nEjemplo,Pruebas\n");
            $importer = app(DraftImporter::class);
            $org = $this->site->brand->organization_id;
            $this->assertSame([1, 1, 0], $importer->load($file, $org));
            $item = Exam::forOrg($org)->whereName('Ejemplo')->firstOrFail();
            $this->assertFalse((bool) $item->active);
            $this->catalog->save(Exam::class, ['name' => 'Nombre editado', 'exam_category_id' => $item->exam_category_id, 'active' => false, 'code' => 'LIBRE'], $item->id);
            $this->assertSame([0, 0, 1], $importer->load($file, $org));
            $this->assertSame('LIBRE', $item->refresh()->code);
            $this->assertSame('Nombre editado', $item->name);
        } finally {
            unlink($file);
        }
    }

    public function test_all_formats_require_another_approver_and_keep_history(): void
    {
        $this->assertSame('XYZ-001', $this->exam->code);
        $first = $this->catalog->propose($this->version);
        try {
            $this->catalog->approve($first->id);
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->loginPerson();
        $this->catalog->approve($first->id);
        $a = ['name' => 'A', 'type' => 'number'];
        $b = ['name' => 'B', 'type' => 'choice', 'options' => ['X', 'Y']];
        foreach (['number' => [$a], 'choice' => [$b], 'multiple' => [$a, $b]] as $type => $parameters) {
            $last = $this->catalog->propose(['type' => $type, 'parameters' => $parameters, 'price' => '21.10', 'starts_on' => '2040-01-01'] + $this->version);
            $this->assertSame($type, $last->definition['type']);
        }
        $this->loginPerson();
        $this->catalog->approve($last->id);
        $this->assertSame('12.35', $this->exam->approved('2030-01-01')->price);
        $this->assertSame('21.10', $this->exam->approved('2040-01-01')->price);
        $this->assertSame('file', $first->fresh()->definition['type']);
    }

    public function test_profiles_cannot_reuse_codes(): void
    {
        $this->expectException(ValidationException::class);
        $this->catalog->save(ExamProfile::class, ['code' => $this->exam->code, 'name' => 'Perfil', 'components' => [$this->exam->id], 'active' => false]);
    }

    public function test_panel(): void
    {
        foreach (['categorias', 'muestras', 'unidades', 'examenes', 'versiones', 'perfiles'] as $slug) {
            $this->get('/admin/'.$slug)->assertOk();
        }
        Livewire::test(ListExams::class)->callTableAction('modify', $this->exam, ['name' => 'Editado'])->assertHasNoErrors();
        $this->assertSame('Editado', $this->exam->refresh()->name);
    }
}
