<?php

namespace App\Filament\Resources\Portal\Clients;

use App\Filament\Concerns\PortalAdminOnly;
use App\Models\Portal\Client;
use App\Portal\Requests\RequestTypes;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

class ClientResource extends Resource
{
    use PortalAdminOnly;

    protected static ?string $model = Client::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|UnitEnum|null $navigationGroup = 'Client portal';

    protected static ?string $navigationLabel = 'Clients';

    protected static ?string $modelLabel = 'portal client';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Company profile')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(120)->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, $set, $get) => $get('slug') ? null : $set('slug', Str::slug((string) $state))),
                TextInput::make('name_ar')->label('Name — العربية')->maxLength(120)->extraInputAttributes(['dir' => 'rtl']),
                TextInput::make('slug')->required()->maxLength(60)->alphaDash()->unique(ignoreRecord: true),
                TextInput::make('currency')->required()->default('EGP')->length(3),
                FileUpload::make('logo_path')->label('Client logo')->disk('media')->directory('portal/logos')->image()
                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml'])->maxSize(2048)
                    ->helperText('Upload only an authentic logo supplied or approved by the client. Leave empty to show the name with a neutral monogram.')
                    ->columnSpanFull(),
            ]),
            Section::make('Access & privacy')->columns(2)->schema([
                Toggle::make('is_active')->label('Portal access active')->default(true),
                Toggle::make('is_demo')->label('Synthetic demo client (shows the DEMO banner)')->default(false)
                    ->visible(fn () => (bool) config('portal.demo_data'))
                    ->helperText('Staging only. On Production demo clients cannot sign in.'),
                Toggle::make('member_level_access')->label('Allow employee-level (identifiable) claim detail')
                    ->helperText('Keep OFF until the client has confirmed in writing its authorisation, privacy basis and access policy. When off, client users see only aggregated, de-identified analytics.')
                    ->default(false)->columnSpanFull(),
                TextInput::make('small_group_threshold')->label('Small-group suppression (minimum members)')->numeric()->minValue(3)->maxValue(50)->default(5)->required()
                    ->helperText('Diagnosis, ICD and medical-category groups with fewer distinct members are hidden from users without identity access.'),
                Textarea::make('notes')->rows(3)->maxLength(2000)->columnSpanFull(),
            ]),
            Section::make('Catalog — plans, regions, Offline service groups')->collapsible()->collapsed()->columns(1)
                ->description('Canonical values shown to the client. Raw values from the insurer files are mapped to these under Client portal → Value mappings. Annual limits are INDIVIDUAL, per policy year, and govern future Offline allocations only. Saving rebuilds the derived plan / region fields (amounts never change).')
                ->schema([
                    Repeater::make('catalog.plans')->label('Plans')->columns(3)->defaultItems(0)->reorderable()
                        ->schema([
                            TextInput::make('code')->required()->maxLength(10)->helperText('e.g. A+ (never merged with A)'),
                            TextInput::make('label')->required()->maxLength(40)->helperText('Shown to the client, e.g. Plan A+'),
                            TextInput::make('limit')->label('Annual individual limit (EGP)')->numeric()->minValue(0),
                        ]),
                    Repeater::make('catalog.regions')->label('Regions')->columns(2)->defaultItems(0)->reorderable()
                        ->schema([
                            TextInput::make('name')->required()->maxLength(40),
                            TagsInput::make('aliases')->label('Approved aliases')->helperText('Exact alternative spellings only. Never guess.'),
                        ]),
                    Repeater::make('catalog.service_groups')->label('Offline target service groups')->columns(2)->defaultItems(0)->reorderable()
                        ->schema([
                            TextInput::make('name')->required()->maxLength(60),
                            TagsInput::make('aliases')->label('Sub-categories mapped automatically (exact names)'),
                        ]),
                    Toggle::make('catalog.region_via_family')->label('Lines without their own Active-Members match take their verified family\'s region (only when it is unique)'),
                ]),
            Section::make('Service requests')->collapsible()->collapsed()->columns(2)
                ->description('Which request types this client\'s users can submit, the documents listed for each, and whether at least one document is required to submit. Nothing here grants coverage or decides eligibility.')
                ->schema(collect(RequestTypes::all())->map(fn ($def, $type) => Section::make(__('portal.req.types.'.$type.'.title', [], 'en'))->compact()->columns(2)->schema([
                    Toggle::make("service_settings.types.$type.enabled")->label('Enabled')->formatStateUsing(fn ($state) => $state ?? true),
                    Toggle::make("service_settings.types.$type.require_documents")->label('Require a document to submit')->formatStateUsing(fn ($state) => $state ?? $def['require_documents']),
                    TagsInput::make("service_settings.types.$type.documents")->label('Document checklist (leave empty for the default)')->columnSpanFull()
                        ->placeholder(implode(' · ', array_map(fn ($d) => __('portal.req.docs.'.$d, [], 'en'), $def['documents']))),
                    Textarea::make("service_settings.types.$type.instructions")->label('Instructions shown on the form')->rows(2)->maxLength(600)->columnSpanFull(),
                ]))->values()->all()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable()->description(fn (Client $r) => $r->name_ar),
            TextColumn::make('slug'),
            TextColumn::make('users_count')->counts('users')->label('Users'),
            IconColumn::make('is_active')->label('Active')->boolean(),
            IconColumn::make('is_demo')->label('Demo')->boolean(),
            IconColumn::make('member_level_access')->label('Identity access')->boolean(),
            TextColumn::make('updated_at')->since(),
            TextColumn::make('family_link')->label('Families')->formatStateUsing(fn ($state) => $state === 'none' ? 'Off' : 'On'),
        ])->defaultSort('name')->recordActions([
            EditAction::make(),
            Action::make('dataSettings')->label('Visibility & families')->icon('heroicon-o-eye-slash')
                ->url(fn (Client $r) => self::getUrl('data', ['record' => $r])),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClients::route('/'),
            'create' => Pages\CreateClient::route('/create'),
            'edit' => Pages\EditClient::route('/{record}/edit'),
            'data' => Pages\ClientDataSettings::route('/{record}/data-settings'),
        ];
    }
}
