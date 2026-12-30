<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\DraftImporter;
use Illuminate\Console\Command;

class ImportDrafts extends Command
{
    protected $signature = 'catalog:import-drafts {file} {--organization=}';

    protected $description = 'Carga categorías y exámenes como borradores locales';

    public function handle(DraftImporter $importer): int
    {
        if (! app()->environment('local', 'testing') || ! is_file($this->argument('file')) || ! filled($this->option('organization'))) {
            $this->error('Revisa el entorno, la organización y el archivo local.');

            return self::FAILURE;
        }
        $org = Organization::where('tax_id', $this->option('organization'))->firstOrFail();
        [$cats,$exams,$skip] = $importer->load($this->argument('file'), $org->id);
        $this->info("Categorías nuevas $cats · Exámenes nuevos $exams · Omitidos $skip");

        return self::SUCCESS;
    }
}
