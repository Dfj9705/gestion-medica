<?php

namespace App\Filament\Resources\LabTasks;

use App\Filament\MasterResource;
use App\Models\LabTask;
use App\Models\User;
use App\Services\BranchAccess;
use App\Services\LabWorkflow;
use App\Services\Reception;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LabTaskResource extends MasterResource
{
    protected static ?string $model = LabTask::class;

    protected static ?string $slug = 'cola';

    protected static ?string $modelLabel = 'Examen';

    protected static ?string $pluralModelLabel = 'Cola de trabajo';

    protected static string|\UnitEnum|null $navigationGroup = 'Recepción';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static ?int $navigationSort = 24;

    protected const string PERMISSION = 'queue.work';

    public static function getPages(): array
    {
        return ['index' => Pages\ListLabTasks::route('/')];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('branch_id', static::context()->site->id);
    }

    protected static function editable(Model $record): bool
    {
        return false;
    }

    protected static function creatable(): bool
    {
        return false;
    }

    protected const string REVIEW = 'queue.assign';

    public static function table(Table $table): Table
    {
        return parent::table($table)->defaultSort(fn (Builder $query) => $query->orderBy('priority')->orderBy('created_at')->orderBy('id'));
    }

    protected static function columns(): array
    {
        return [
            TextColumn::make('priority')->label('Prioridad')->formatStateUsing(fn ($state) => Reception::PRIORITY[$state]),
            TextColumn::make('order.number')->label('Orden'), TextColumn::make('order.patient.number')->label('Expediente'),
            TextColumn::make('order.patient.name')->label('Paciente')->formatStateUsing(fn ($record) => $record->order->patient->name.' '.$record->order->patient->surname),
            TextColumn::make('category')->label('Categoría'), TextColumn::make('name')->label('Examen')->searchable(), TextColumn::make('sample.number')->label('Muestra'), TextColumn::make('status')->label('Estado'), TextColumn::make('assignee.name')->label('Responsable')];
    }

    private static function workers(): array
    {
        $site = static::context()->site;

        return User::whereIn('id', $site->memberships()->select('user_id'))->get()->filter(fn ($u) => app(BranchAccess::class)->allows($u, $site, 'queue.work', 'laboratory'))->pluck('name', 'id')->all();
    }

    protected static function filters(): array
    {
        return [SelectFilter::make('priority')->label('Prioridad')->options(Reception::PRIORITY), SelectFilter::make('category')->label('Categoría')->options(fn () => static::getEloquentQuery()->distinct()->pluck('category', 'category')), SelectFilter::make('status')->label('Estado')->options(fn () => static::getEloquentQuery()->distinct()->pluck('status', 'status')), SelectFilter::make('assignee_id')->label('Responsable')->options(fn () => static::workers()), Filter::make('date')->schema([DatePicker::make('day')->label('Fecha')])->query(fn (Builder $query, array $data) => $query->when($data['day'] ?? null, fn ($q, $d) => $q->whereDate('created_at', $d)))];
    }

    protected static function actions(): array
    {
        return [
            Action::make('take')->label('Tomar')->visible(fn ($record) => static::context()->allows('queue.work') && ! $record->assignee_id && $record->status === 'Pendiente')->action(fn ($record) => static::applyChange(fn () => app(LabWorkflow::class)->task($record->id, 'take'))),
            Action::make('assign')->label('Asignar')->visible(static::context()->allows('queue.assign'))->schema(fn () => [Select::make('user')->label('Responsable')->required()->options(static::workers())])->action(fn ($record, array $data) => static::applyChange(fn () => app(LabWorkflow::class)->task($record->id, 'assign', $data['user']))),
            Action::make('start')->label('Iniciar')->visible(fn ($record) => $record->assignee_id === auth()->id() && $record->status === 'Pendiente')->action(fn ($record) => static::applyChange(fn () => app(LabWorkflow::class)->task($record->id, 'start'))),
            Action::make('history')->label('Historial')->modalContent(fn ($record) => view('panel.lab-history', ['record' => $record]))->modalSubmitAction(false)];
    }
}
