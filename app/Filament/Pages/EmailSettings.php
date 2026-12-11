<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SuperAdminOnly;
use App\Models\Setting;
use App\Support\MailSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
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
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use UnitEnum;

/**
 * Super Admin page for outgoing email: SMTP server, sender identity, the
 * enquiry notification recipient and a test-email button. The SMTP password
 * is encrypted at rest and never sent back to the browser.
 */
class EmailSettings extends Page
{
    use SuperAdminOnly;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static string|UnitEnum|null $navigationGroup = 'Site';

    protected static ?string $navigationLabel = 'Email & SMTP';

    protected static ?string $title = 'Email & SMTP settings';

    protected static ?string $slug = 'email-settings';

    protected static ?int $navigationSort = 1;

    /** Keys stored in the `mail` settings group (the password is handled separately). */
    protected const FIELDS = ['enabled', 'notify_email', 'host', 'port', 'encryption', 'username', 'from_address', 'from_name'];

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $s = MailSettings::stored();
        $this->form->fill([
            'enabled' => MailSettings::notificationsEnabled(),
            'notify_email' => $s['notify_email'] ?? setting('forms.notify_email'),
            'host' => $s['host'] ?? null,
            'port' => $s['port'] ?? 465,
            'encryption' => $s['encryption'] ?? 'ssl',
            'username' => $s['username'] ?? null,
            'from_address' => $s['from_address'] ?? null,
            'from_name' => $s['from_name'] ?? null,
            // The password is never loaded into the form.
            'password' => null,
            'clear_password' => false,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Callout::make(fn () => $this->statusHeading())
                ->description(fn () => $this->statusText())
                ->status(fn () => $this->statusColor())
                ->columnSpanFull(),

            Section::make('Enquiry notifications')
                ->description('Every contact and registration form submission is always saved under Leads, even when email is switched off or sending fails.')
                ->columns(2)
                ->schema([
                    Toggle::make('enabled')->label('Email me when a new enquiry arrives')->inline(false)->default(true),
                    TextInput::make('notify_email')->label('Send notifications to')->email()->maxLength(190)
                        ->placeholder('Defaults to the contact email')
                        ->helperText('Leave empty to use the contact email from Site settings.'),
                ]),

            Section::make('SMTP server')
                ->description('Your email provider’s outgoing (SMTP) server. For Hostinger email use smtp.hostinger.com, port 465, SSL, and your full mailbox address as the username.')
                ->columns(2)
                ->schema([
                    TextInput::make('host')->label('SMTP host')->maxLength(190)->placeholder('smtp.hostinger.com')
                        ->regex('/^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$/')
                        ->validationMessages(['regex' => 'Enter a host name only, e.g. smtp.hostinger.com (no http:// or spaces).']),
                    TextInput::make('port')->label('Port')->integer()->minValue(1)->maxValue(65535)
                        ->required(fn ($get) => filled($get('host'))),
                    Select::make('encryption')->label('Encryption')->options(MailSettings::ENCRYPTIONS)->native(false)
                        ->required(fn ($get) => filled($get('host'))),
                    TextInput::make('username')->label('Username')->maxLength(190)->autocomplete('off')
                        ->placeholder('name@your-domain.com'),
                    TextInput::make('password')->label('Password')
                        ->password()->revealable(false)->autocomplete('new-password')->maxLength(500)
                        ->dehydrated(fn ($state) => filled($state))
                        ->placeholder(fn () => MailSettings::hasPassword() ? '•••••••• (saved — leave blank to keep)' : 'Not set')
                        ->helperText('Stored encrypted. It is never shown again; leave blank to keep the saved password.'),
                    Toggle::make('clear_password')->label('Remove the saved password')->inline(false)
                        ->visible(fn () => MailSettings::hasPassword()),
                ]),

            Section::make('Sender')
                ->description('How outgoing emails appear to recipients. Most providers require the sender email to be the SMTP mailbox (or an alias of it).')
                ->columns(2)
                ->schema([
                    TextInput::make('from_address')->label('Sender email (From address)')->email()->maxLength(190)
                        ->required(fn ($get) => (bool) $get('enabled') && filled($get('host'))),
                    TextInput::make('from_name')->label('Sender name')->maxLength(120)->placeholder('WAFA'),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([
                    Action::make('save')->label('Save email settings')->submit('save')->keyBindings(['mod+s']),
                    $this->sendTestEmailAction(),
                ])->sticky()]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        $stored = MailSettings::stored();
        $value = array_replace($stored, collect(self::FIELDS)->mapWithKeys(fn ($k) => [$k => $data[$k] ?? null])->all());
        $value['enabled'] = (bool) ($data['enabled'] ?? false);
        $value['port'] = filled($value['port']) ? (int) $value['port'] : null;
        foreach (['host', 'username', 'from_address', 'from_name', 'notify_email'] as $k) {
            $value[$k] = filled($value[$k]) ? trim((string) $value[$k]) : null;
        }

        if (filled($data['password'] ?? null)) {
            $value['password'] = MailSettings::encryptPassword((string) $data['password']);
        } elseif (! empty($data['clear_password'])) {
            $value['password'] = null;
        } else {
            $value['password'] = $stored['password'] ?? null; // keep the existing password
        }

        Setting::put(MailSettings::GROUP, $value);
        MailSettings::apply(refreshMailers: true);

        // Never keep the typed password in the page state.
        $this->data['password'] = null;
        $this->data['clear_password'] = false;

        Notification::make()->success()->title('Email settings saved')->send();
    }

    protected function sendTestEmailAction(): Action
    {
        return Action::make('sendTestEmail')
            ->label('Send test email')
            ->icon('heroicon-o-paper-airplane')
            ->color('gray')
            ->modalHeading('Send a test email')
            ->modalDescription('Uses the saved settings. Save any changes first.')
            ->modalSubmitActionLabel('Send')
            ->schema([
                TextInput::make('to')->label('Send the test to')->email()->required()->maxLength(190)
                    ->default(fn () => auth()->user()?->email ?: MailSettings::recipient()),
            ])
            ->action(function (array $data): void {
                $this->sendTestEmail((string) $data['to']);
            });
    }

    public function sendTestEmail(string $to): bool
    {
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Notification::make()->danger()->title('Enter a valid email address')->send();

            return false;
        }

        MailSettings::apply(refreshMailers: true);
        $from = (string) config('mail.from.address');
        if ($from === '' || ! filter_var($from, FILTER_VALIDATE_EMAIL) || $from === 'hello@example.com') {
            Notification::make()->danger()->title('Test email not sent')
                ->body('Set a sender email (From address) and save before sending a test.')->persistent()->send();

            return false;
        }

        try {
            $site = t(setting('general.site_name'), 'en') ?: 'WAFA';
            Mail::raw(
                "This is a test email from the {$site} website admin.\n\nIf you received it, outgoing email (SMTP) is working.\n\nSent: ".now()->toDayDateTimeString().' ('.config('app.timezone').')',
                fn ($m) => $m->to($to)->subject("[{$site}] Test email"),
            );
        } catch (\Throwable $e) {
            $reason = MailSettings::sanitize($e->getMessage());
            Log::warning('Test email failed ('.class_basename($e).'): '.$reason);
            Notification::make()->danger()->title('Test email failed')
                ->body($reason !== '' ? $reason : 'The mail server rejected the message. Check the SMTP settings.')
                ->persistent()->send();

            return false;
        }

        Notification::make()->success()->title('Test email sent')
            ->body("Sent to {$to}. If it does not arrive within a few minutes, check the spam folder and the sender settings.")->send();

        return true;
    }

    protected function statusHeading(): string
    {
        if (! MailSettings::notificationsEnabled()) {
            return 'Email notifications are switched off';
        }

        return MailSettings::hasSmtpServer() ? 'SMTP server configured' : 'SMTP server not configured yet';
    }

    protected function statusText(): string
    {
        if (! MailSettings::notificationsEnabled()) {
            return 'Enquiries are still saved under Leads; no notification emails are sent.';
        }
        if (! MailSettings::hasSmtpServer()) {
            return 'Enter your SMTP server and sender below, save, then use “Send test email”. Enquiries are saved under Leads either way.';
        }

        return 'Notifications go to '.(MailSettings::recipient() ?? '(no recipient set)').'. Password '.(MailSettings::hasPassword() ? 'saved (encrypted).' : 'not set.');
    }

    protected function statusColor(): string
    {
        if (! MailSettings::notificationsEnabled()) {
            return 'warning';
        }

        return MailSettings::hasSmtpServer() ? 'success' : 'info';
    }
}
