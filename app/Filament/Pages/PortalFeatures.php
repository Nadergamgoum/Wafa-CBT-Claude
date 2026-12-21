<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PortalAdminOnly;
use App\Portal\Features;
use BackedEnum;
use Filament\Actions\Action;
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
 * V5.2: one place for the client-portal module switches (WAFA Admin → Client portal → Feature switches).
 * Each switch is independent, applies to every client portal at once with no rebuild or redeploy, and is audited.
 * While a switch is off clients still see the module's preview page, but nothing can be submitted, uploaded or sent.
 */
class PortalFeatures extends Page
{
    use PortalAdminOnly;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static string|UnitEnum|null $navigationGroup = 'Client portal';

    protected static ?string $navigationLabel = 'Feature switches';

    protected static ?string $title = 'Client portal feature switches';

    protected static ?string $slug = 'portal-features';

    protected static ?int $navigationSort = 0;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(Features::states());
    }

    public function form(Schema $schema): Schema
    {
        $sections = [];
        foreach (Features::ALL as $key => [, $label, $desc]) {
            $on = Features::on($key);
            $sections[] = Section::make($label)->description($desc)->schema([
                Toggle::make($key)->label($label)->onColor('success')
                    ->helperText($on ? 'Currently ON: clients can use this module.' : 'Currently OFF: clients see a "Coming soon" preview; every submission, upload and message is refused on the server.'),
            ]);
        }

        return $schema->statePath('data')->components([
            Callout::make('Activate only after verification')->description('Switch a module on only after its security, document handling, permissions and notification flow have been verified. Each change is recorded in the audit log. Clients can never change these switches.')->warning()->columnSpanFull(),
            ...$sections,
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
        $changed = 0;
        foreach (array_keys(Features::ALL) as $key) {
            $changed += (int) Features::set($key, (bool) ($d[$key] ?? false), auth()->id());
        }
        Notification::make()->success()->title($changed ? 'Saved' : 'No changes')->send();
        $this->mount();
    }
}
