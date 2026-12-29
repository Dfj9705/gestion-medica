<?php

namespace App\Filament\Resources\AuditEntries;

use App\Filament\BranchContext;
use App\Filament\PanelResource;
use App\Models\AuditEntry;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AuditEntryResource extends PanelResource
{
    protected static ?string $model = AuditEntry::class;

    protected static ?string $slug = 'auditoria';

    protected static ?string $modelLabel = 'Evento';

    protected static ?string $pluralModelLabel = 'Bitácora de auditoría';

    protected static string|\UnitEnum|null $navigationGroup = 'Seguridad';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 6;

    public static function getPages(): array
    {
        return ['index' => Pages\ListAuditEntries::route('/')];
    }

    protected static function permitted(BranchContext $context): bool
    {
        return $context->technical;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            TextColumn::make('created_at')->label('Fecha · Guatemala')->dateTime('d/m/Y H:i:s', 'America/Guatemala')->sortable(),
            TextColumn::make('user_id')->label('ID usuario')->placeholder('Sistema'),
            TextColumn::make('branch_id')->label('ID sucursal')->placeholder('Global'),
            TextColumn::make('event')->label('Acción')->badge()->formatStateUsing(fn (string $state) => ['created' => 'Creación', 'updated' => 'Modificación', 'deleted' => 'Eliminación', 'login' => 'Inicio de sesión'][$state] ?? $state),
            TextColumn::make('subject')->label('Registro')->formatStateUsing(fn (string $state) => ['User' => 'Usuario', 'Organization' => 'Organización', 'Brand' => 'Marca', 'Branch' => 'Sucursal', 'PrivateDocument' => 'Documento', 'Membership' => 'Asignación'][$state] ?? $state),
            TextColumn::make('subject_id')->label('ID registro'),
        ]);
    }
}
