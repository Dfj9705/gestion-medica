<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Membership;
use App\Models\User;
use App\Services\BranchAccess;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class RoleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_role_configuration_cannot_cross_sites_or_allow_indirect_escalation(): void
    {
        $this->seed(AccessSeeder::class);
        $a = Branch::factory()->create();
        $b = Branch::factory()->create(['brand_id' => $a->brand_id]);
        $owner = User::factory()->create(['access' => 'owner', 'organization_id' => $a->brand->organization_id]);
        [$manager,$employee] = User::factory(2)->create(['organization_id' => $a->brand->organization_id]);
        Membership::factory()->create(['user_id' => $manager->id, 'branch_id' => $a->id])->assignRole('branch-admin');
        foreach ([$a, $b] as $site) {
            Membership::factory()->create(['user_id' => $employee->id, 'branch_id' => $site->id])->assignRole('cashier');
        }
        $payload = ['role' => 'cashier', 'permissions' => ['finance.sales']];
        $url = route('site.roles', $a);
        $this->actingAs($owner)->withSession(['branch' => $a->id])->post($url, $payload)->assertRedirect();
        $access = app(BranchAccess::class);
        $this->assertTrue($access->allows($employee, $a->fresh(), 'finance.sales'));
        $this->assertFalse($access->allows($employee, $b, 'finance.sales'));
        $this->actingAs($manager)->withSession(['branch' => $a->id])->post($url, $payload)->assertForbidden();
        $this->post(route('site.staff', $a), ['user_id' => $employee->id, 'roles' => ['cashier']])->assertForbidden();
        $this->actingAs($owner)->withSession(['branch' => $a->id])->post($url, ['role' => 'cashier'])->assertRedirect();
        $this->assertFalse($access->allows($employee, $a->fresh(), 'finance.sales'));
    }
}
