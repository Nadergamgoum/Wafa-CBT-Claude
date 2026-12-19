<?php

namespace App\Filament\Resources\Portal\ClientUsers;

use App\Filament\Concerns\PortalAdminOnly;
use App\Models\Portal\ClientUser;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Password;
use UnitEnum;

class ClientUserResource extends Resource
{
    use PortalAdminOnly;

    protected static ?string $model = ClientUser::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = 'Client portal';

    protected static ?string $navigationLabel = 'Client users';

    protected static ?string $modelLabel = 'client user';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('client_id')->label('Client')->relationship('client', 'name')->required()->native(false),
            Select::make('role')->options(ClientUser::ROLES)->default('viewer')->required()->native(false)
                ->helperText('Viewer: aggregated dashboard only. Analyst: + claim records and members list. Client admin: + members Excel export.'),
            TextInput::make('name')->required()->maxLength(120),
            TextInput::make('email')->email()->required()->maxLength(190)->unique(ignoreRecord: true),
            TextInput::make('password')->password()->revealable()
                ->label(fn (string $operation) => $operation === 'create' ? 'Password' : 'New password (leave empty to keep)')
                ->required(fn (string $operation) => $operation === 'create')
                ->rule(Password::min(12)->mixedCase()->numbers())
                ->dehydrated(fn ($state) => filled($state))
                ->helperText('Share it with the user through a secure channel, never by plain email or chat. At least 12 characters with upper/lower case and a number.'),
            Select::make('locale')->options(['en' => 'English', 'ar' => 'العربية'])->default('en')->native(false),
            Toggle::make('is_active')->label('Active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('email')->searchable(),
            TextColumn::make('client.name')->label('Client'),
            TextColumn::make('role')->badge()->formatStateUsing(fn ($state) => ClientUser::ROLES[$state] ?? $state),
            IconColumn::make('is_active')->label('Active')->boolean(),
            TextColumn::make('last_login_at')->since()->placeholder('Never'),
        ])->filters([
            SelectFilter::make('client_id')->label('Client')->relationship('client', 'name'),
        ])->defaultSort('name')->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClientUsers::route('/'),
            'create' => Pages\CreateClientUser::route('/create'),
            'edit' => Pages\EditClientUser::route('/{record}/edit'),
        ];
    }
}
