<?php

namespace App\Filament\Resources\LabTasks\Pages;

use App\Filament\ResourceList;
use App\Filament\Resources\LabTasks\LabTaskResource;

class ListLabTasks extends ResourceList
{
    protected static string $resource = LabTaskResource::class;
}
