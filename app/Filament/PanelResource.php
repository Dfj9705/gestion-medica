<?php

namespace App\Filament;

use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

abstract class PanelResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static bool $isGloballySearchable = false;

    protected static function context(): BranchContext
    {
        return BranchContext::current();
    }

    abstract protected static function permitted(BranchContext $context): bool;

    public static function canViewAny(): bool
    {
        if (! auth()->check()) {
            return false;
        }
        $context = static::context();

        return $context->ready() && static::permitted($context);
    }

    public static function getEloquentQuery(): Builder
    {
        abort_unless(static::canViewAny(), 403);

        return parent::getEloquentQuery();
    }

    protected static function applyChange(\Closure $operation): void
    {
        abort_unless(static::canViewAny(), 403);
        try {
            $operation();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Revisa los datos')->body($exception->validator->errors()->first())->send();
            throw $exception;
        }
        Notification::make()->success()->title('Cambios guardados')->send();
    }
}
