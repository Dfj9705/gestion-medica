<?php

namespace Tests\Feature;

use App\Filament\Login;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class BranchPanelTest extends TestCase
{
    use DatabaseTransactions;

    public function test_username_login_resets_previous_selection_and_restricts_switching(): void
    {
        $a = Branch::factory()->create();
        $b = Branch::factory()->create(['brand_id' => $a->brand_id]);
        $other = Branch::factory()->create();
        $user = User::factory()->create(['username' => 'ejemplo', 'organization_id' => $a->brand->organization_id]);
        foreach ([$a, $b] as $site) {
            Membership::factory()->create(['branch_id' => $site->id, 'user_id' => $user->id]);
        }
        session(['branch' => $a->id]);
        Livewire::test(Login::class)->set('data.email', 'ejemplo')->set('data.password', 'password')->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_entries', ['event' => 'login', 'user_id' => $user->id]);
        $this->get('/admin')->assertOk()->assertSee('Selecciona una sucursal')->assertDontSee($other->name);
        $this->post('/admin/sede', ['branch' => $other->id])->assertForbidden();
        foreach ([$a, $b] as $site) {
            $this->post('/admin/sede', ['branch' => $site->id])->assertSessionHas('branch', $site->id);
            $this->get('/admin')->assertSee('Sucursal activa')->assertDontSee('Bitácora de auditoría');
        }
    }

    public function test_single_site_is_selected_and_audit_is_technical_only(): void
    {
        $a = Branch::factory()->create();
        $owner = User::factory()->create(['access' => 'owner', 'organization_id' => $a->brand->organization_id]);
        $this->actingAs($owner)->get('/admin')->assertOk()->assertSessionHas('branch', $a->id)->assertDontSee('Bitácora de auditoría');
        $this->actingAs(User::factory()->create(['access' => 'technical']))->get('/admin/auditoria')->assertOk()->assertSee('ID usuario');
        $owner->forceFill(['active' => false])->save();
        $this->actingAs($owner)->get('/admin')->assertForbidden();
    }
}
