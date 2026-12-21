<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PortalAdminOnly;
use App\Models\Portal\AuditLog;
use App\Models\Setting;
use App\Portal\Support\SupportDesk;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * V5.2: Support Center configuration: ticket categories, the status workflow and whether clients choose a priority.
 * Keys stay stable once tickets use them; deactivate a category instead of removing it.
 */
class SupportSettings extends Page
{
    use PortalAdminOnly;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|UnitEnum|null $navigationGroup = 'Client portal';

    protected static ?string $navigationLabel = 'Support settings';

    protected static ?string $title = 'Support Center settings';

    protected static ?string $slug = 'support-settings';

    protected static ?int $navigationSort = 4;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'categories' => collect(SupportDesk::categories())->map(fn ($c, $k) => ['key' => $k] + $c)->values()->all(),
            'statuses' => collect(SupportDesk::statuses())->map(fn ($s, $k) => ['key' => $k] + $s)->values()->all(),
            'client_priority' => SupportDesk::clientPriority(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Callout::make('Bilingual labels')->description('Clients see the Arabic or English label in their language. The key identifies the value in stored tickets: keep it unchanged once used. "new" (first status) and "closed" always exist.')->info()->columnSpanFull(),
            Section::make('Ticket categories')->schema([
                Repeater::make('categories')->hiddenLabel()->columns(4)->reorderable()->addActionLabel('Add category')->schema([
                    TextInput::make('key')->required()->maxLength(40)->regex('/^[a-z0-9_]+$/')->helperText('lowercase_with_underscores'),
                    TextInput::make('en')->label('English')->required()->maxLength(80),
                    TextInput::make('ar')->label('Arabic')->maxLength(80)->extraInputAttributes(['dir' => 'rtl']),
                    Toggle::make('active')->default(true)->inline(false),
                ]),
            ]),
            Section::make('Status workflow')->description('In workflow order. "Closed" statuses end the ticket; "awaiting client" is used when WAFA requests more information.')->schema([
                Repeater::make('statuses')->hiddenLabel()->columns(5)->reorderable()->addActionLabel('Add status')->schema([
                    TextInput::make('key')->required()->maxLength(30)->regex('/^[a-z0-9_]+$/'),
                    TextInput::make('en')->label('English')->required()->maxLength(60),
                    TextInput::make('ar')->label('Arabic')->maxLength(60)->extraInputAttributes(['dir' => 'rtl']),
                    Toggle::make('closed')->label('Closes the ticket')->inline(false),
                    Toggle::make('client_action')->label('Awaiting client')->inline(false),
                ]),
            ]),
            Section::make('Priority')->schema([
                Toggle::make('client_priority')->label('Clients may choose a priority (low, normal, high, urgent)')->helperText('When off, client tickets are opened as "normal"; WAFA can still see and filter by priority.'),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save')->submit('save')->keyBindings(['mod+s'])])->sticky()]),
        ]);
    }

    public function save(): void
    {
        $d = $this->form->getState();
        $clean = function (array $rows, array $bools): array {
            $out = [];
            foreach ($rows as $r) {
                $k = SupportDesk::key((string) ($r['key'] ?? ''));
                if ($k === '' || isset($out[$k])) {
                    continue;
                }
                $out[$k] = ['key' => $k, 'en' => trim(strip_tags((string) $r['en'])), 'ar' => trim(strip_tags((string) ($r['ar'] ?? '')))]
                    + array_combine($bools, array_map(fn ($b) => (bool) ($r[$b] ?? false), $bools));
            }

            return array_values($out);
        };
        Setting::put(SupportDesk::SETTINGS, [
            'categories' => $clean((array) ($d['categories'] ?? []), ['active']),
            'statuses' => $clean((array) ($d['statuses'] ?? []), ['closed', 'client_action']),
            'client_priority' => (bool) ($d['client_priority'] ?? true),
        ]);
        AuditLog::record('support.settings_saved', null, ['admin' => auth()->id()]);
        Notification::make()->success()->title('Saved')->send();
        $this->mount();
    }
}
