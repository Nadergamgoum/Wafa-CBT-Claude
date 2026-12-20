<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PortalAdminOnly;
use App\Models\Portal\AuditLog;
use App\Models\Setting;
use App\Portal\Requests\Notifier;
use App\Portal\Requests\RequestTypes;
use BackedEnum;
use Filament\Actions\Action;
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
 * Whether clients may use online service requests at all (V5.1 switch, off = "Coming soon"), who at WAFA is e-mailed about service requests, and the (bilingual) wording of every request e-mail. E-mails never
 * contain diagnoses, ID numbers, attachments or health data: only the reference, type and status, with a link to the
 * signed-in page. Uses the existing Email & SMTP settings.
 */
class RequestNotificationSettings extends Page
{
    use PortalAdminOnly;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell-alert';

    protected static string|UnitEnum|null $navigationGroup = 'Client portal';

    protected static ?string $navigationLabel = 'Request settings';

    protected static ?string $title = 'Service request settings';

    protected static ?string $slug = 'request-notifications';

    protected static ?int $navigationSort = 2;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $s = Notifier::settings();
        $this->form->fill(['requests_enabled' => RequestTypes::live(), 'notify_emails' => $s['notify_emails'] ?? '', 'urgent_emails' => $s['urgent_emails'] ?? '', 'templates' => $s['templates'] ?? []]);
    }

    public function form(Schema $schema): Schema
    {
        $templates = [];
        foreach (Notifier::EVENTS as $event) {
            $fields = [];
            foreach (['en' => 'English', 'ar' => 'Arabic'] as $loc => $lang) {
                $fields[] = TextInput::make("templates.$event.$loc.subject")->label("Subject ($lang)")->maxLength(160)
                    ->placeholder(__('portal_mail.'.$event.'.subject', [], $loc))->extraInputAttributes($loc === 'ar' ? ['dir' => 'rtl'] : []);
                $fields[] = TextInput::make("templates.$event.$loc.line")->label("Message ($lang)")->maxLength(400)
                    ->placeholder(__('portal_mail.'.$event.'.line', [], $loc))->extraInputAttributes($loc === 'ar' ? ['dir' => 'rtl'] : []);
            }
            $templates[] = Section::make(__('portal_mail.'.$event.'.title', [], 'en'))->columns(2)->collapsed()->schema($fields);
        }

        return $schema->statePath('data')->components([
            Callout::make('Privacy')->description('Request e-mails carry only the reference, request type and status, plus a link to sign in. Placeholders: :reference, :type, :status. Leave a field empty to use the default wording shown in grey.')->info()->columnSpanFull(),
            Section::make('Client access')->description('While off, clients see the six request cards as "Coming soon" and every request page, API and submission is refused on the server. Workflows, data and these Admin tools stay in place.')->schema([
                Toggle::make('requests_enabled')->label('Enable online service requests for clients')
                    ->helperText('Applies to all client portals at once, with no rebuild or redeploy. Per-client request types are set under Clients → Service requests.'),
            ]),
            Section::make('WAFA recipients')->columns(2)->schema([
                TextInput::make('notify_emails')->label('New requests and client replies')->helperText('Comma-separated. Empty = the enquiry recipient from Email & SMTP. When a request is assigned, only the assignee is e-mailed.')->maxLength(500),
                TextInput::make('urgent_emails')->label('Also notify for urgent requests')->helperText('Comma-separated designated staff.')->maxLength(500),
            ]),
            Section::make('E-mail wording')->description('Bilingual subjects and messages per event.')->schema($templates),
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
        $clean = fn ($v) => implode(', ', array_values(array_filter(array_map('trim', explode(',', (string) $v)), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
        $templates = [];
        foreach (Notifier::EVENTS as $event) {
            foreach (['en', 'ar'] as $loc) {
                foreach (['subject', 'line'] as $k) {
                    $v = trim(strip_tags((string) ($d['templates'][$event][$loc][$k] ?? '')));
                    if ($v !== '') {
                        $templates[$event][$loc][$k] = $v;
                    }
                }
            }
        }
        Setting::put(Notifier::SETTINGS, ['notify_emails' => $clean($d['notify_emails'] ?? ''), 'urgent_emails' => $clean($d['urgent_emails'] ?? ''), 'templates' => $templates]);
        AuditLog::record('requests.notifications_saved', null, ['admin' => auth()->id()]);
        $live = (bool) ($d['requests_enabled'] ?? false);
        if ($live !== RequestTypes::live()) {
            Setting::put(RequestTypes::FEATURES, array_merge(Setting::group(RequestTypes::FEATURES), ['requests_enabled' => $live]));
            AuditLog::record($live ? 'requests.enabled' : 'requests.disabled', null, ['admin' => auth()->id()]);
        }
        Notification::make()->success()->title('Saved')->send();
        $this->mount();
    }
}
