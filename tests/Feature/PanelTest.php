<?php

namespace Tests\Feature;

use App\Filament\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use DatabaseTransactions;

    public function test_database_is_isolated(): void
    {
        $this->assertSame('gestion_medica_test', DB::selectOne('select database() as db')->db);
    }

    public function test_guest_sees_spanish_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk()->assertSee('Entre a su cuenta');
    }

    public function test_local_account_can_sign_in(): void
    {
        $user = User::factory()->create(['email' => 'demo@example.test', 'access' => 'technical']);
        Livewire::test(Login::class)->set('data.email', $user->email)
            ->set('data.password', 'password')->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $this->get('/admin')->assertOk();
    }

    public function test_other_accounts_are_forbidden(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    }

    public function test_demo_is_denied_outside_development(): void
    {
        $user = User::factory()->create(['email' => 'demo@example.test', 'access' => 'technical']);
        $this->app->detectEnvironment(fn () => 'production');
        $this->actingAs($user)->get('/admin')->assertForbidden();
    }
}
