<?php

namespace Tests\Feature;

use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Filament\Resources\Brands\Pages\ListBrands;
use App\Filament\Resources\Organizations\Pages\ListOrganizations;
use App\Filament\Resources\PrivateDocuments\Pages\ListPrivateDocuments;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FilamentResourceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_home_only_shows_context_and_links_to_authorized_resources(): void
    {
        $this->seed(AccessSeeder::class);
        $site = Branch::factory()->create();
        $admin = User::factory()->create(['access' => 'technical', 'organization_id' => $site->brand->organization_id]);
        $employee = User::factory()->create(['organization_id' => $site->brand->organization_id]);
        $this->actingAs($admin);
        $home = $this->get('/admin')->assertOk()->assertSee($site->name)->assertDontSee($employee->email)->assertDontSee('Crear usuario')->assertDontSee('name="tax_id"', false);
        foreach (['organizaciones', 'marcas', 'sucursales', 'usuarios', 'roles', 'auditoria'] as $slug) {
            $home->assertSee('/admin/'.$slug, false);
            $this->get('/admin/'.$slug)->assertOk()->assertSee($site->name);
        }
        $this->get('/admin/documentos')->assertForbidden();
    }

    public function test_staff_cannot_open_management_pages_by_url(): void
    {
        $site = Branch::factory()->create();
        $user = User::factory()->create(['organization_id' => $site->brand->organization_id]);
        Membership::factory()->create(['user_id' => $user->id, 'branch_id' => $site->id]);
        $this->actingAs($user)->get('/admin')->assertOk();
        foreach (['organizaciones', 'marcas', 'sucursales', 'usuarios', 'roles', 'auditoria', 'documentos'] as $slug) {
            $this->get('/admin/'.$slug)->assertForbidden();
        }
    }

    public function test_native_branch_actions_create_modify_and_remove(): void
    {
        $site = Branch::factory()->create();
        $this->actingAs(User::factory()->create(['access' => 'technical']))->withSession(['branch' => $site->id]);
        Livewire::test(ListBranches::class)->callTableAction('add', null, ['name' => 'Sede adicional', 'parent' => $site->brand_id, 'active' => true, 'modules' => ['administration']])->assertHasNoErrors();
        $new = Branch::whereName('Sede adicional')->firstOrFail();
        Livewire::test(ListBranches::class)->callTableAction('modify', $new, ['name' => 'Sede modificada', 'phone' => '555'])->assertHasNoErrors();
        $this->assertSame('555', $new->refresh()->phone);
        Livewire::test(ListBranches::class)->callTableAction('remove', $new)->assertHasNoErrors();
        $this->assertModelMissing($new);
    }

    public function test_role_and_user_actions_save_only_on_selected_branch(): void
    {
        $this->seed(AccessSeeder::class);
        $site = Branch::factory()->create();
        $this->actingAs(User::factory()->create(['access' => 'technical', 'organization_id' => $site->brand->organization_id]))->withSession(['branch' => $site->id]);
        $role = Role::findByName('cashier', 'web');
        Livewire::test(ListRoles::class)->callTableAction('configure', $role, ['permissions' => ['finance.cash']])->assertHasNoErrors();
        $this->assertSame(['finance.cash'], $site->refresh()->role_grants['cashier']);
        Livewire::test(ListUsers::class)->callTableAction('add', null, ['name' => 'Empleado', 'username' => 'empleado', 'email' => 'personal@example.test', 'password' => fake()->password(16, 20), 'access' => 'staff', 'roles' => ['cashier']])->assertHasNoErrors();
        $employee = User::whereUsername('empleado')->firstOrFail();
        $this->assertTrue($site->memberships()->where('user_id', $employee->id)->firstOrFail()->hasRole('cashier'));
        Livewire::test(ListUsers::class)->callTableAction('assign', $employee, ['roles' => ['doctor']])->assertHasNoErrors();
        $this->assertTrue($site->memberships()->where('user_id', $employee->id)->firstOrFail()->hasRole('doctor'));
    }

    public function test_native_document_action_stores_file_privately(): void
    {
        $this->seed(AccessSeeder::class);
        Storage::fake('local');
        $site = Branch::factory()->create();
        $user = User::factory()->create(['organization_id' => $site->brand->organization_id]);
        Membership::factory()->create(['branch_id' => $site->id, 'user_id' => $user->id])->givePermissionTo(['documents.create', 'documents.read']);
        $this->actingAs($user)->withSession(['branch' => $site->id]);
        Livewire::test(ListPrivateDocuments::class)->callTableAction('upload', null, ['name' => 'Adjunto', 'module' => 'laboratory', 'file' => UploadedFile::fake()->image('ejemplo.png')])->assertHasNoErrors();
        Storage::disk('local')->assertExists($site->documents()->firstOrFail()->path);
    }

    public function test_owner_cannot_open_audit_or_edit_another_organization(): void
    {
        $site = Branch::factory()->create();
        $other = Branch::factory()->create();
        $owner = User::factory()->create(['access' => 'owner', 'organization_id' => $site->brand->organization_id]);
        $this->actingAs($owner)->get('/admin/auditoria')->assertForbidden();
        $this->get('/admin/organizaciones')->assertOk()->assertDontSee($other->brand->organization->tax_id);
        Livewire::test(ListBranches::class)->assertCanSeeTableRecords([$site])->assertCanNotSeeTableRecords([$other]);
    }

    public function test_native_organization_and_brand_actions(): void
    {
        $this->actingAs(User::factory()->create(['access' => 'technical']));
        Livewire::test(ListOrganizations::class)->callTableAction('add', null, ['name' => 'Empresa de prueba', 'tax_id' => 'TEST-TAX', 'active' => true])->assertHasNoErrors();
        $org = Organization::where('tax_id', 'TEST-TAX')->firstOrFail();
        Livewire::test(ListBrands::class)->callTableAction('add', null, ['parent' => $org->id, 'name' => 'Marca de prueba', 'active' => true])->assertHasNoErrors();
        $this->assertTrue($org->brands()->whereName('Marca de prueba')->exists());
    }

    public function test_branch_editor_has_no_structure_or_module_controls(): void
    {
        $this->seed(AccessSeeder::class);
        $site = Branch::factory()->create();
        $user = User::factory()->create(['organization_id' => $site->brand->organization_id]);
        Membership::factory()->create(['user_id' => $user->id, 'branch_id' => $site->id])->assignRole('branch-admin');
        $this->actingAs($user)->withSession(['branch' => $site->id]);
        Livewire::test(ListBranches::class)->assertTableActionHidden('add')->assertTableActionHidden('remove', $site)
            ->callTableAction('modify', $site, ['phone' => '1234', 'modules' => ['pharmacy']])->assertHasNoErrors();
        $this->assertSame('1234', $site->refresh()->phone);
        $this->assertFalse($site->enabled('pharmacy'));
    }
}
