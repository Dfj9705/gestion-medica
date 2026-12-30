<?php

namespace App\Filament\Resources\ExamCategories\Pages;

use App\Filament\ResourceList;
use App\Filament\Resources\ExamCategories\ExamCategoryResource;

class ListExamCategories extends ResourceList
{
    protected static string $resource = ExamCategoryResource::class;
}
