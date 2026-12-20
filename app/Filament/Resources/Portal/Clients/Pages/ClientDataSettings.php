<?php

namespace App\Filament\Resources\Portal\Clients\Pages;

use App\Filament\Resources\Portal\Clients\ClientResource;
use App\Models\Portal\AuditLog;
use App\Models\Portal\Client;
use App\Portal\FamilyLinker;
use App\Portal\FieldAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;

/**
 * Super Admin: which fields each client screen may show / search / filter / export, and how claim lines are linked
 * into families. Enforced server-side by the portal APIs (App\Portal\FieldAccess); totals never change.
 */
class ClientDataSettings extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ClientResource::class;

    protected static ?string $title = 'Data visibility & families';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $matrix = $this->record->fields()->matrix();
        $fill = ['family_link' => $this->record->family_link ?? 'none'];
        foreach ($matrix as $scope => $fields) {
            foreach ($fields as $field => $flags) {
                $fill['fa'][$scope][$field] = array_keys(array_filter($flags));
            }
        }
        $this->form->fill($fill);
    }

    public function getTitle(): string
    {
        return 'Data visibility & families — '.$this->record->name;
    }

    public function form(Schema $schema): Schema
    {
        $sections = [];
        foreach (FieldAccess::SCOPES as $scope => $label) {
            $flags = array_intersect_key(FieldAccess::FLAGS, array_flip(FieldAccess::SCOPE_FLAGS[$scope]));
            $sections[] = Section::make($label)->collapsible()->collapsed($scope !== 'consumption')->columns(2)
                ->description(match ($scope) {
                    'consumption' => 'Executive overview and Detailed analysis: charts, filters, employee search and claim records. A field that is not Visible is never searchable, filterable or shown in detail. Hiding a field never removes rows: totals stay exact.',
                    'family' => 'Family cards in Detailed analysis (needs family linkage below, employee-level access on the client and the user\'s member-identity permission).',
                    'members' => 'Active Members list columns, search and filters. Inactive members are never listed.',
                    default => 'Columns included in the Active Members Excel export.',
                })
                ->schema(collect(FieldAccess::FIELDS[$scope])->map(fn ($f, $field) => CheckboxList::make("fa.$scope.$field")
                    ->label($f[0].($f[2] ? ' (identity — also needs member-identity permission)' : ''))
                    ->options($flags)->columns(count($flags))->gridDirection('row'))->values()->all());
        }

        return $schema->statePath('data')->components([
            Callout::make('Privacy defaults')->info()->columnSpanFull()
                ->description('Employee status (active, deleted, inactive, out of service), deletion dates and status reasons are never shown to clients, whatever is set here: every status stays searchable and inside all totals, and WAFA admins keep the status internally. Claim/card references and internal codes are hidden by default. Upload dates, file names, versions, replacement history and offline rules are never shown to clients. Every rule is enforced on the server (search, sorting, filters, charts, records, exports and errors).'),
            ...$sections,
            Section::make('Family linkage (Employee & Family views)')->columns(1)
                ->description('Families are built only from explicit principal identifiers — never from surnames. Check the assessment before enabling.')
                ->schema([
                    Select::make('family_link')->label('Link claims to families using')->options(Client::FAMILY_LINKS)->required()->live()->native(false),
                    Text::make(fn ($get) => $this->assessment((string) $get('family_link'))),
                ]),
        ]);
    }

    protected function assessment(string $mode): string
    {
        if ($mode === 'none') {
            return 'Family views are disabled.';
        }
        $a = FamilyLinker::assess($this->record->id, $mode);
        if (! $a['lines']) {
            return 'No published consumption yet: the linkage will be applied when data is published.';
        }

        return sprintf('Assessment on current published data: %s of %s claim lines linked (%.1f%%, EGP %s of %s); %s families; %s families without their principal in the data; %s member identities could not be linked (they stay in all totals but are left out of family views)%s.',
            number_format($a['linked_lines']), number_format($a['lines']), $a['coverage_pct'], number_format($a['linked_amount'], 2), number_format($a['amount'], 2),
            number_format($a['families']), number_format($a['families_without_principal']), number_format($a['unlinked_people']),
            in_array($mode, ['members', 'members_then_suffix'], true) ? '; members list entries with a principal number: '.number_format($a['members_list_size']) : '');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save visibility & family settings')->submit('save')])->sticky()]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $config = [];
        foreach ($state['fa'] ?? [] as $scope => $fields) {
            foreach ((array) $fields as $field => $flags) {
                foreach (FieldAccess::SCOPE_FLAGS[$scope] ?? [] as $flag) {
                    $config[$scope][$field][$flag] = in_array($flag, (array) $flags, true);
                }
            }
        }
        $config = FieldAccess::sanitize($config);
        $link = array_key_exists($state['family_link'] ?? '', Client::FAMILY_LINKS) ? $state['family_link'] : 'none';
        $old = $this->record->family_link;
        $this->record->update(['field_access' => $config, 'family_link' => $link]);
        $rebuild = FamilyLinker::rebuild($this->record->id);
        AuditLog::record('client.data_settings_saved', $this->record->id, ['family_link' => $link, 'family_link_before' => $old, 'family_groups' => $rebuild['groups'] ?? 0]);
        Notification::make()->success()->title('Saved — applied to the client portal immediately')->send();
    }
}
