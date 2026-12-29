<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Membership;
use App\Models\User;
use App\Services\BranchAccess;
use App\Services\DocumentSequence;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use DatabaseTransactions;

    public function test_grants_are_scoped_to_each_membership(): void
    {
        $this->seed(AccessSeeder::class);
        $a = Branch::factory()->create();
        $b = Branch::factory()->create(['brand_id' => $a->brand_id]);
        $user = User::factory()->create(['organization_id' => $a->brand->organization_id]);
        $membership = Membership::factory()->create(['user_id' => $user->id, 'branch_id' => $a->id]);
        $membership->assignRole(['branch-admin', 'doctor']);
        $membership->givePermissionTo(['finance.sales', 'operations.approve']);
        $access = app(BranchAccess::class);
        $this->assertTrue($access->allows($user, $a, 'staff.manage'));
        $this->assertTrue($access->allows($user, $a, 'finance.sales'));
        $this->assertFalse($access->allows($user, $a, 'finance.costs'));
        $this->assertFalse($access->mayApprove($user, $a, 'laboratory', $user->id));
        $this->assertTrue($access->mayApprove($user, $a, 'laboratory', $user->id + 1));
        $this->assertFalse($access->mayApprove($user, $a, 'hospital', $user->id + 1));
        $this->assertFalse($access->available($user)->whereKey($b)->exists());
        Membership::factory()->create(['user_id' => $user->id, 'branch_id' => $b->id])->assignRole('reception');
        $this->assertFalse($access->allows($user, $b, 'staff.manage'));
        $this->assertFalse($access->allows($user, $b, 'finance.sales'));
    }

    public function test_owner_sees_future_sites_in_own_organization_only(): void
    {
        $a = Branch::factory()->create();
        $owner = User::factory()->create(['access' => 'owner', 'organization_id' => $a->brand->organization_id]);
        $b = Branch::factory()->create(['brand_id' => $a->brand_id]);
        $other = Branch::factory()->create();
        $access = app(BranchAccess::class);
        $this->assertTrue($access->allows($owner, $b, 'results.history', 'laboratory'));
        $this->assertFalse($access->allows($owner, $other, 'results.history'));
        $technical = User::factory()->create(['access' => 'technical']);
        $this->assertFalse($access->allows($technical, $b, 'clinical.history'));
        $b->update(['active' => false]);
        $this->assertFalse($access->allows($owner, $b, 'results.history'));
    }

    public function test_sequences_are_shared_across_sites_but_not_document_types(): void
    {
        $a = Branch::factory()->create();
        $b = Branch::factory()->create(['brand_id' => $a->brand_id]);
        $sequence = app(DocumentSequence::class);
        $this->assertSame(1, $sequence->next($a->brand->organization, 'order'));
        $this->assertSame(1, $sequence->next($b->brand->organization, 'receipt'));
        $this->assertSame(2, $sequence->next($b->brand->organization, 'order'));
    }
}
