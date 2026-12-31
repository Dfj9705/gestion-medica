<?php

namespace App\Filament\Resources\Reviews;

use App\Filament\MasterResource;
use App\Filament\Resources\Captures\Pages\Capture;
use App\Models\ClinicalResult;
use App\Services\Results;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class ReviewsResource extends MasterResource
{
    protected static ?string $model = ClinicalResult::class;

    protected static ?string $slug = 'revision-clinica';

    protected static ?string $modelLabel = 'Revisión clínica';

    protected static ?string $pluralModelLabel = 'Revisión clínica';

    protected static string|\UnitEnum|null $navigationGroup = 'Resultados';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-check-badge';

    protected static ?int $navigationSort = 31;

    protected const string PERMISSION = 'results.authorize';

    protected const string REVIEW = 'results.void';

    public static function getPages(): array
    {
        return ['index' => Pages\ListReviews::route('/')];
    }

    protected static function editable(Model $record): bool
    {
        return false;
    }

    protected static function creatable(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery()->where('branch_id', static::context()->site->id);

        return $q->with(['task.order.patient', 'task', 'locker']);
    }

    protected static function columns(): array
    {
        return [TextColumn::make('task.order.number')->label('Orden'), TextColumn::make('task.order.patient.number')->label('Expediente'), TextColumn::make('task.name')->label('Examen')->searchable(), TextColumn::make('revision')->label('Versión'), TextColumn::make('status')->label('Estado'), TextColumn::make('updated_at')->label('Modificación')->dateTime()];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->toolbarActions([BulkAction::make('approveMany')->label('Autorizar selección')->requiresConfirmation()->visible(static::context()->allows('results.authorize'))->action(fn (Collection $records) => static::applyChange(fn () => app(Results::class)->authorize($records->pluck('id')->all())))->deselectRecordsAfterCompletion()]);
    }

    protected static function actions(): array
    {
        $review = static::context()->allows('results.authorize');
        $view = fn ($record) => view('panel.review', ['result' => $record]);
        $actions = [Action::make('read')->label('Consultar')->modalContent($view)->modalSubmitAction(false),
            Action::make('approve')->label('Autorizar')->requiresConfirmation()->visible(fn ($record) => $review && $record->status === 'En revisión' && ! in_array(auth()->id(), $record->editors))->modalContent($view)->action(fn ($record) => static::applyChange(fn () => app(Results::class)->authorize([$record->id]))),
            Action::make('editReview')->label('Corregir en revisión')->visible(fn ($record) => $review && $record->status === 'En revisión')->fillForm(fn ($record) => $record->payload + ['sequence' => $record->sequence])->schema(fn ($record) => [...Capture::fields($record), Hidden::make('sequence'), Textarea::make('reason')->label('Motivo obligatorio')->required()])->action(fn ($record, array $data) => static::applyChange(fn () => app(Results::class)->save($record->id, (int) $data['sequence'], $data, true, true)))];
        foreach (['Devolver', 'Anular', 'Corregir'] as $action) {
            $actions[] = Action::make($action)->label($action === 'Corregir' ? 'Nueva versión' : $action)->visible(fn ($record) => ($action === 'Anular' ? static::context()->allows('results.void') : $review) && $record->status === ($action === 'Devolver' ? 'En revisión' : 'Autorizado'))->schema([Textarea::make('reason')->label('Motivo')->required()->maxLength(255)])->action(fn ($record, array $data) => static::applyChange(fn () => app(Results::class)->decide($record->id, $action, $data['reason'])));
        }

        return $actions;
    }
}
