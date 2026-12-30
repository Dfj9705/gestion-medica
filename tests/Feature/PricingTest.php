<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchRate;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\ExamProfile;
use App\Models\Membership;
use App\Models\RateWindow;
use App\Models\SpecimenType;
use App\Models\User;
use App\Services\Catalog;
use App\Services\Pricing;
use Carbon\CarbonImmutable;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PricingTest extends TestCase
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

    public function test_windows(): void
    {
        $p = $this->ready();
        $ids = [$this->exam->id];
        $time = fn ($s) => CarbonImmutable::parse('2026-01-06 '.$s, 'America/Guatemala');
        $p->save(RateWindow::class, ['weekday' => 1, 'start_time' => '20:00', 'end_time' => '06:00', 'active' => true]);
        $this->assertSame('18.02', $p->quote($ids, [], $time('01:00'))['total']);
        $this->assertSame('12.35', $p->quote($ids, [], $time('06:00'))['total']);
        $p->save(RateWindow::class, ['holiday' => '2026-01-06', 'start_time' => '08:00', 'end_time' => '10:00', 'active' => true]);
        $this->assertSame('12.35', $p->quote($ids, [], $time('01:00'))['total']);
        $this->assertSame('18.02', $p->quote($ids, [], $time('08:00'))['total']);
        foreach (['tarifas', 'horarios'] as $slug) {
            $this->get('/admin/'.$slug)->assertOk();
        }
        $this->expectException(ValidationException::class);
        $p->quote($ids, [], null, 'regular');
    }

    public function test_packages(): void
    {
        $p = $this->ready();
        $ids = [$this->exam->id];
        $profile = $this->catalog->save(ExamProfile::class, ['code' => 'PK', 'name' => 'Paquete', 'components' => $ids, 'price' => '11.25', 'active' => true]);
        $this->assertSame('11.25', $p->quote($ids, [$profile->id])['total']);
        $this->assertSame('18.02', $p->quote($ids, [], null, 'special', 'Prueba')['total']);
        $p->save(BranchRate::class, ['exam_id' => $this->exam->id, 'starts_on' => '2025-01-02', 'enabled' => false]);
        $this->expectException(ValidationException::class);
        $p->quote($ids);
    }
}
