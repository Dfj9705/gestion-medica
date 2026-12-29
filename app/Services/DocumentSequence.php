<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DocumentSequence
{
    public function next(Organization $organization, string $kind): int
    {
        if (! preg_match('/\A[a-z][a-z0-9_]{0,31}\z/', $kind)) {
            throw new InvalidArgumentException('Tipo de documento inválido.');
        }

        return DB::transaction(function () use ($organization, $kind) {
            $key = ['organization_id' => $organization->getKey(), 'kind' => $kind];
            DB::table('document_sequences')->upsert([$key], ['organization_id', 'kind'], ['kind']);
            $row = DB::table('document_sequences')->where($key);
            $value = (int) $row->lockForUpdate()->value('last_number') + 1;
            $row->update(['last_number' => $value]);

            return $value;
        }, 3);
    }
}
