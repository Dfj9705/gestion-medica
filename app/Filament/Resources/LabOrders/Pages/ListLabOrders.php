<?php

namespace App\Filament\Resources\LabOrders\Pages;

use App\Filament\ResourceList;
use App\Filament\Resources\LabOrders\LabOrderResource;

class ListLabOrders extends ResourceList
{
    protected static string $resource = LabOrderResource::class;
}
