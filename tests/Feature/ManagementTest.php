<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ManagementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_central_structure_and_scoped_editing(): void
    {
        $a = Branch::factory()->create();
        $other = Branch::factory()->create();
        $owner = User::factory()->create(['organization_id' => $a->brand->organization_id, 'access' => 'owner']);
        $this->actingAs($owner)->get('/admin/sucursales')->assertOk()->assertSee($a->name)->assertDontSee($other->name);
        $this->post('/admin/estructura/branch/'.$other->id, ['name' => 'No', 'active' => 1])->assertNotFound();
        $this->post('/admin/estructura/branch', ['parent' => $a->brand_id, 'name' => 'Nueva', 'active' => 1, 'modules' => ['laboratory']])->assertSessionHasNoErrors();
        $b = Branch::whereName('Nueva')->firstOrFail();
        $this->post('/admin/estructura/branch/'.$b->id, ['name' => 'Sede nueva', 'active' => 1, 'modules' => ['pharmacy']])->assertSessionHasNoErrors();
        $this->assertSame(['pharmacy'], $b->fresh()->modules);
        $this->delete('/admin/estructura/branch/'.$b->id)->assertRedirect();
        $this->assertModelMissing($b);
        $this->assertDatabaseHas('audit_entries', ['subject' => 'Branch', 'subject_id' => $b->id, 'event' => 'deleted', 'user_id' => $owner->id]);
    }

    public function test_branch_manager_cannot_escalate_or_touch_other_sites(): void
    {
        $this->seed(AccessSeeder::class);
        $a = Branch::factory()->create();
        $b = Branch::factory()->create(['brand_id' => $a->brand_id]);
        [$actor,$employee,$outside] = User::factory(3)->create(['organization_id' => $a->brand->organization_id]);
        Membership::factory()->create(['branch_id' => $a->id, 'user_id' => $actor->id])->assignRole('branch-admin');
        $m = Membership::factory()->create(['branch_id' => $a->id, 'user_id' => $employee->id]);
        Membership::factory()->create(['branch_id' => $b->id, 'user_id' => $outside->id]);
        $this->actingAs($actor)->get('/admin/usuarios')->assertOk()->assertSee($employee->email)->assertDontSee($outside->email);
        $url = route('site.staff', $a);
        $this->post($url, ['user_id' => $actor->id])->assertForbidden();
        $this->post($url, ['user_id' => $outside->id])->assertForbidden();
        $this->post($url, ['user_id' => $employee->id, 'permissions' => ['finance.sales']])->assertForbidden();
        $this->post($url, ['user_id' => $employee->id, 'roles' => ['branch-admin']])->assertForbidden();
        $this->post(route('site.staff', $b), ['user_id' => $outside->id])->assertForbidden();
        $this->post($url, ['user_id' => $employee->id, 'roles' => ['cashier', 'reception']])->assertRedirect();
        $this->assertCount(2, $m->fresh()->roles);
        $this->post(route('site.settings', $a), ['phone' => '555', 'modules' => ['hospital']])->assertRedirect();
        $this->assertSame('555', $a->fresh()->phone);
        $this->assertFalse($a->fresh()->enabled('hospital'));
        $this->delete($url, ['user_id' => $employee->id])->assertRedirect();
        $this->assertModelMissing($m);
        $this->assertModelExists($employee);
    }

    public function test_technical_admin_creates_organization_brand_and_staff(): void
    {
        $this->seed(AccessSeeder::class);
        $tech = User::factory()->create(['access' => 'technical']);
        $this->actingAs($tech)->post('/admin/estructura/organization', ['name' => 'Prueba', 'tax_id' => 'DEMO-T', 'active' => 1])->assertRedirect();
        $org = Organization::where('tax_id', 'DEMO-T')->firstOrFail();
        $this->post('/admin/estructura/brand', ['name' => 'Marca', 'parent' => $org->id, 'active' => 1])->assertRedirect();
        $site = Branch::factory()->create(['brand_id' => $org->brands()->firstOrFail()->id]);
        $this->get('/admin')->assertOk();
        $this->post(route('site.staff', $site), ['name' => 'Prueba', 'email' => 'staff@example.test', 'username' => 'staff', 'password' => fake()->password(16, 20), 'roles' => ['doctor'], 'permissions' => ['clinical.history']])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['username' => 'staff', 'organization_id' => $org->id]);
        $this->get('/admin/usuarios')->assertOk()->assertSee('staff@example.test');
    }
}
