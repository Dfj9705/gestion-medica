<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\ResourceList;
use App\Filament\Resources\Users\UserResource;

class ListUsers extends ResourceList
{
    protected static string $resource = UserResource::class;
}
