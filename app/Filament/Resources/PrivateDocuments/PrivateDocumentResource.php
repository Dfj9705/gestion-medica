<?php

namespace App\Filament\Resources\PrivateDocuments;

use App\Filament\BranchContext;
use App\Filament\PanelResource;
use App\Models\PrivateDocument;
use App\Services\DocumentStore;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PrivateDocumentResource extends PanelResource
{
    protected static ?string $model = PrivateDocument::class;

    protected static ?string $slug = 'documentos';

    protected static ?string $modelLabel = 'Documento';

    protected static ?string $pluralModelLabel = 'Documentos privados';

    protected static string|\UnitEnum|null $navigationGroup = 'Archivos';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 7;

    public static function getPages(): array
    {
        return ['index' => Pages\ListPrivateDocuments::route('/')];
    }

    protected static function permitted(BranchContext $context): bool
    {
        return $context->site && $context->site->modules && ($context->allows('documents.read') || $context->allows('documents.create'));
    }

    public static function getEloquentQuery(): Builder
    {
        $c = static::context();

        return parent::getEloquentQuery()->where('branch_id', $c->site->id)->whereIn('module', $c->allows('documents.read') ? $c->site->modules : []);
    }

    public static function table(Table $table): Table
    {
        $c = static::context();
        $modules = array_intersect_key(config('access.modules'), array_flip($c->site->modules));
        $actions = [Action::make('upload')->label('Subir documento')->visible($c->allows('documents.create'))->schema([
            Select::make('module')->label('Módulo')->required()->options($modules),
            TextInput::make('name')->label('Nombre')->required()->maxLength(120),
            FileUpload::make('file')->label('PDF, PNG o JPEG')->required()->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg'])->storeFiles(false)->maxSize(5120),
        ])->action(fn (array $data) => static::applyChange(fn () => app(DocumentStore::class)->store($c->site, $data['module'], $data)))];
        if ($c->allows('documents.read') && $c->allows('documents.export')) {
            foreach ($modules as $key => $name) {
                $actions[] = Action::make('export_'.$key)->label('Exportar listado · '.$name)->url(route('site.export', [$c->site, $key]));
            }
        }

        return $table->columns([
            TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
            TextColumn::make('module')->label('Módulo')->formatStateUsing(fn (string $state) => config('access.modules.'.$state)),
            TextColumn::make('created_at')->label('Fecha')->dateTime('d/m/Y H:i', 'America/Guatemala')->sortable(),
        ])->headerActions($actions)->recordActions([Action::make('download')->label('Descargar')->url(fn (PrivateDocument $record) => route('site.download', [$c->site, $record]))]);
    }
}
