<?php

namespace App\Filament\Resources\PatientMerges;

use App\Filament\MasterResource;
use App\Models\Patient;
use App\Models\PatientMerge;
use App\Services\Directory;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PatientMergeResource extends MasterResource
{
    protected static ?string $model = PatientMerge::class;

    protected static ?string $slug = 'fusiones';

    protected static ?string $modelLabel = 'Fusión';

    protected static ?string $pluralModelLabel = 'Fusiones de expedientes';

    protected static string|\UnitEnum|null $navigationGroup = 'Directorio';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?int $navigationSort = 11;

    protected const string PERMISSION = 'patients.merge';

    public static function getPages(): array
    {
        return ['index' => Pages\ListPatientMerges::route('/')];
    }

    protected const string REVIEW = 'patients.approve';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('branch_id', static::context()->site->id);
    }

    protected static function editable(Model $record): bool
    {
        return false;
    }

    protected static function fields(): array
    {
        $fields = [];
        foreach (['source_id' => 'Expediente duplicado', 'target_id' => 'Expediente principal'] as $key => $label) {
            $fields[] = Select::make($key)->label($label)->required()->searchable()->getSearchResultsUsing(fn (string $search) => Patient::forOrg(static::org())->whereNull('merged_into')->where('number', 'like', $search.'%')->limit(25)->get()->mapWithKeys(fn ($p) => [$p->id => "$p->number · $p->name $p->surname"])->all())->getOptionLabelUsing(fn ($value) => Patient::forOrg(static::org())->find($value)?->number);
        }

        return [...$fields, TextInput::make('reason')->label('Motivo')->required()];
    }

    protected static function columns(): array
    {
        return [TextColumn::make('source.number')->label('Duplicado'), TextColumn::make('target.number')->label('Principal'), TextColumn::make('reason')->label('Motivo'), TextColumn::make('requested_by')->label('Solicitante'), TextColumn::make('approved_at')->label('Aprobación')->placeholder('Pendiente')->dateTime('d/m/Y H:i', 'America/Guatemala')];
    }

    protected static function saveItem(array $data, ?Model $record): void
    {
        app(Directory::class)->requestMerge($data['source_id'], $data['target_id'], $data['reason']);
    }

    protected static function actions(): array
    {
        return [Action::make('approve')->label('Aprobar fusión')->requiresConfirmation()->visible(fn (PatientMerge $record) => ! $record->approved_at && $record->requested_by !== auth()->id() && static::context()->allows(static::REVIEW))->action(fn (PatientMerge $record) => static::applyChange(fn () => app(Directory::class)->approveMerge($record->id)))];
    }
}
