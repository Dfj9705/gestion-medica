<?php

namespace Tests\Feature;

use App\Filament\Resources\Patients\Pages\ListPatients;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Membership;
use App\Models\Patient;
use App\Models\Physician;
use App\Models\User;
use App\Services\Directory;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DirectoryTest extends TestCase
{
    use DatabaseTransactions;

    private Branch $site;

    private Directory $service;

    private array $data = ['name' => 'Prueba', 'surname' => 'Ejemplo', 'sex' => 'F', 'birth_date' => '2000-04-05'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
        $this->site = Branch::factory()->create();
        $this->service = app(Directory::class);
        $this->loginPerson();
    }

    private function loginPerson(): void
    {
        $user = User::factory()->create(['organization_id' => $this->site->brand->organization_id]);
        Membership::factory()->create(['user_id' => $user->id, 'branch_id' => $this->site->id])->givePermissionTo(['patients.manage', 'patients.merge', 'patients.approve', 'directory.manage']);
        $this->actingAs($user)->withSession(['branch' => $this->site->id]);
    }

    public function test_identity_document_and_name_conflicts(): void
    {
        $data = $this->data + ['document_type' => 'DPI', 'document' => 'DEMO'];
        $first = $this->service->save(Patient::class, $data);
        $this->assertSame('EXP-000001', $first->number);
        foreach ([$this->data, $data + ['justification' => 'Homónimo']] as $invalid) {
            try {
                $this->service->save(Patient::class, $invalid);
                $this->fail();
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        $second = $this->service->save(Patient::class, $this->data + ['justification' => 'Homónimo verificado']);
        $this->assertSame('EXP-000002', $second->number);
        $this->get('/admin/pacientes')->assertOk()->assertSee($first->number);
    }

    public function test_merge_needs_independent_approval_and_keeps_both_records(): void
    {
        $a = $this->service->save(Patient::class, $this->data);
        $b = $this->service->save(Patient::class, ['name' => 'Otro', 'surname' => 'Ejemplo', 'sex' => 'F', 'age_value' => 6, 'age_unit' => 'meses', 'declared_on' => '2025-01-01']);
        $m = $this->service->requestMerge($a->id, $b->id, 'Revisión de duplicado');
        try {
            $this->service->approveMerge($m->id);
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->loginPerson();
        $this->service->approveMerge($m->id);
        $this->assertSame($b->number, $a->refresh()->canonical->number);
        $this->assertNotSame($m->requested_by, $m->refresh()->approved_by);
        $this->assertStringContainsString('meses', $b->age());
    }

    public function test_referrals_and_license(): void
    {
        $clinic = $this->service->save(Clinic::class, ['name' => 'Prueba', 'active' => true]);
        $data = ['name' => 'Profesional', 'active' => true, 'license' => 'X1', 'branches' => [$this->site->id], 'clinics' => [$clinic->id]];
        $doc = $this->service->save(Physician::class, $data);
        $this->assertTrue($clinic->physicians->contains($doc));
        $this->get('/admin/medicos')->assertOk()->assertSee('Profesional');
        $this->expectException(ValidationException::class);
        $this->service->save(Physician::class, $data + ['justification' => 'Prueba']);
    }

    public function test_patient_action_and_foreign_site_denial(): void
    {
        Livewire::test(ListPatients::class)->callTableAction('add', null, $this->data)->assertHasNoErrors();
        $this->assertDatabaseHas('patients', ['surname' => 'Ejemplo']);
        $other = Branch::factory()->create();
        $this->withSession(['branch' => $other->id]);
        try {
            $this->service->save(Clinic::class, ['name' => 'Otro', 'active' => true]);
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }
}
