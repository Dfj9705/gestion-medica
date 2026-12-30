<?php

namespace Database\Seeders;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local') && DB::connection()->getDatabaseName() === 'gestion_medica', 403);
        $this->call(AccessSeeder::class);
        DB::transaction(function () {
            $user = User::where('email', 'demo@example.test')->firstOrFail();
            $org = Organization::firstOrCreate(['tax_id' => 'DEMO-LOCAL'], ['name' => 'Organización de prueba']);
            $brand = $org->brands()->firstOrCreate(['name' => 'Red de demostración']);
            $user->forceFill(['access' => 'technical', 'username' => 'demo', 'organization_id' => $org->id])->save();
            foreach (['Sede Norte', 'Sede Sur'] as $name) {
                $branch = $brand->branches()->firstOrCreate(['name' => $name], ['modules' => ['administration', 'laboratory']]);
                if ($branch->enabled('laboratory')) {
                    Membership::firstOrCreate(['user_id' => $user->id, 'branch_id' => $branch->id])->givePermissionTo(['catalog.manage', 'rates.manage', 'rates.quote']);
                }
            }
        });
    }
}
