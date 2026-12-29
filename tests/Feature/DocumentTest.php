<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Membership;
use App\Models\PrivateDocument;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use DatabaseTransactions;

    public function test_guest_cannot_change_branch(): void
    {
        $this->post('/admin/sede', ['branch' => 1])->assertForbidden();
    }

    public function test_private_files_require_active_branch_module_and_permissions(): void
    {
        Storage::fake('local');
        $this->seed(AccessSeeder::class);
        $a = Branch::factory()->create();
        $b = Branch::factory()->create(['brand_id' => $a->brand_id]);
        $user = User::factory()->create(['organization_id' => $a->brand->organization_id]);
        $m = Membership::factory()->create(['user_id' => $user->id, 'branch_id' => $a->id]);
        $other = PrivateDocument::factory()->create(['branch_id' => $b->id, 'user_id' => $user->id]);
        $this->actingAs($user)->get('/admin')->assertOk();
        $upload = route('site.upload', [$a, 'laboratory']);
        $export = route('site.export', [$a, 'laboratory']);
        $this->post($upload)->assertForbidden();
        $m->givePermissionTo('documents.create');
        $this->post($upload, ['name' => 'Prueba de archivo', 'file' => UploadedFile::fake()->create('prueba.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
        $file = $a->documents()->firstOrFail();
        Storage::disk('local')->assertExists($file->path);
        $download = route('site.download', [$a, $file]);
        $this->get($download)->assertForbidden();
        $this->get('/admin/documentos')->assertDontSee('Prueba de archivo');
        $m->givePermissionTo('documents.read');
        $this->get('/admin/documentos')->assertOk()->assertSee('Prueba de archivo')->assertDontSee($file->path);
        $this->get($download)->assertDownload();
        $this->get(route('site.download', [$a, $other]))->assertNotFound();
        $this->get(route('site.download', [$b, $other]))->assertForbidden();
        $this->get($export)->assertForbidden();
        $m->givePermissionTo('documents.export');
        $list = json_decode($this->get($export)->assertOk()->streamedContent(), true);
        $this->assertSame([$file->id], array_column($list, 'id'));
        $this->assertArrayNotHasKey('path', $list[0]);
        $a->update(['modules' => []]);
        $this->get($download)->assertForbidden();
        $this->get($export)->assertForbidden();
        $this->post($upload)->assertForbidden();
        $this->get('/admin/documentos')->assertDontSee('Prueba de archivo');
    }
}
