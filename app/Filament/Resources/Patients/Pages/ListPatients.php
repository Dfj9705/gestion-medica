<?php

namespace App\Filament\Resources\Patients\Pages;

use App\Filament\ResourceList;
use App\Filament\Resources\Patients\PatientResource;

class ListPatients extends ResourceList
{
    protected static string $resource = PatientResource::class;
}
