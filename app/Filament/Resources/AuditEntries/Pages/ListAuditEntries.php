<?php

namespace App\Filament\Resources\AuditEntries\Pages;

use App\Filament\ResourceList;
use App\Filament\Resources\AuditEntries\AuditEntryResource;

class ListAuditEntries extends ResourceList
{
    protected static string $resource = AuditEntryResource::class;
}
