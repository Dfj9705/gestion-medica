<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class DraftImporter
{
    public function load(string $path, int $orgId): array
    {
        $stream = fopen($path, 'rb');
        try {
            $header = fgetcsv($stream, 0, ',', '"', '');
            if (! $header || ! in_array('nombre', $header, true) || ! in_array('categoria', $header, true)) {
                throw new InvalidArgumentException('Se requieren columnas nombre y categoria.');
            }
            $rows = [];
            while (($line = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                if ($line === [null]) {
                    continue;
                }
                if (count($line) !== count($header)) {
                    throw new InvalidArgumentException('Número de columnas inválido.');
                }
                $row = array_combine($header, $line);
                $name = trim($row['nombre']);
                $category = trim($row['categoria']);
                $key = hash('sha256', mb_strtolower($name));
                if (isset($rows[$key]) || blank($name) || blank($category) || mb_strlen($name) > 150 || mb_strlen($category) > 150) {
                    throw new InvalidArgumentException('Nombre repetido o inválido en la fila '.(count($rows) + 2));
                }
                $rows[$key] = [$name, $category];
            }
        } finally {
            fclose($stream);
        }

        return DB::transaction(function () use ($rows, $orgId) {
            $org = Organization::lockForUpdate()->findOrFail($orgId);
            $categories = [];
            $added = 0;
            $created = 0;
            foreach ($rows as $key => [$name,$category]) {
                if (Exam::forOrg($orgId)->where('source_key', $key)->exists()) {
                    continue;
                }
                if (! isset($categories[$category])) {
                    $source = hash('sha256', mb_strtolower($category));
                    $model = ExamCategory::forOrg($orgId)->where('source_key', $source)->first();
                    if (! $model) {
                        $base = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper(Str::ascii($category))), 0, 3) ?: 'CAT';
                        $prefix = $base;
                        $i = 1;
                        while (ExamCategory::forOrg($orgId)->wherePrefix($prefix)->exists()) {
                            $prefix = $base.(++$i);
                        }
                        $model = ExamCategory::forceCreate(['organization_id' => $orgId, 'name' => $category, 'prefix' => $prefix, 'source_key' => $source, 'active' => false]);
                        $created++;
                    }
                    $categories[$category] = $model;
                }
                $cat = $categories[$category];
                Exam::forceCreate(['organization_id' => $orgId, 'name' => $name, 'source_key' => $key, 'active' => false, 'exam_category_id' => $cat->id, 'code' => app(Catalog::class)->generated($org, $cat)]);
                $added++;
            }

            return [$created, $added, count($rows) - $added];
        });
    }
}
