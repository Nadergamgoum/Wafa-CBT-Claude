<?php

namespace App\Filament\Resources\Portal\OfflineAdjustments\Pages;

use App\Filament\Resources\Portal\OfflineAdjustments\OfflineAdjustmentResource;
use App\Portal\Offline\OfflineAdjustments;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use RuntimeException;

class ViewOfflineAdjustment extends ViewRecord
{
    protected static string $resource = OfflineAdjustmentResource::class;

    public function getTitle(): string
    {
        return 'Offline adjustment #'.$this->record->id;
    }

    protected function getHeaderActions(): array
    {
        $a = fn () => $this->record;
        $rule = fn () => (bool) OfflineAdjustments::strategy($a()->strategy);

        return [
            EditAction::make()->label('Edit request')->visible(fn () => OfflineAdjustmentResource::canEdit($a())),
            Action::make('preview')->label('Refresh preview')->icon('heroicon-o-arrow-path')->color('gray')
                ->visible(fn () => $a()->editable() && ! in_array($a()->status, ['approved', 'withdrawn'], true))
                ->action(fn () => $this->run(fn () => OfflineAdjustments::preview($a()), 'Preview updated')),
            Action::make('calculate')->label('Calculate')->icon('heroicon-o-calculator')
                ->visible(fn () => in_array($a()->status, ['draft', 'awaiting_rule', 'unpublished'], true))
                ->disabled(fn () => ! $rule())->tooltip(fn () => $rule() ? null : 'No approved calculation rule is configured.')
                ->requiresConfirmation()->modalDescription('Runs the approved calculation rule as a dry run. Nothing is shown to the client.')
                ->action(fn () => $this->run(fn () => OfflineAdjustments::calculate($a()), 'Calculated — review and approve')),
            Action::make('approve')->label('Approve')->icon('heroicon-o-check')->color('info')
                ->visible(fn () => $a()->status === 'calculated')->requiresConfirmation()
                ->modalDescription(fn () => 'Approve an estimate of EGP '.number_format((float) ($a()->calculation['total'] ?? 0), 2).' over '.number_format((int) ($a()->calculation['rows'] ?? 0)).' member / sub-category rows using “'.($a()->calculation['strategy_label'] ?? '').'”?')
                ->action(fn () => $this->run(fn () => OfflineAdjustments::approve($a(), auth()->id()), 'Approved')),
            Action::make('publish')->label('Publish to client')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn () => $a()->status === 'approved')->requiresConfirmation()
                ->modalDescription('Adds the approved estimate lines to the client dashboards in one atomic step. Clients see only the totals and the note "Consumption figures may include estimated claims not yet fully settled." — never the rule, percentage or this request.')
                ->action(fn () => $this->run(fn () => OfflineAdjustments::publish($a(), auth()->id()), 'Published')),
            Action::make('unpublish')->label('Unpublish')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                ->visible(fn () => in_array($a()->status, ['published', 'superseded'], true))->requiresConfirmation()
                ->modalDescription('Removes this request\'s estimate lines from the client portal. They are kept in history.')
                ->action(fn () => $this->run(fn () => OfflineAdjustments::unpublish($a()), 'Unpublished')),
            Action::make('withdraw')->label('Withdraw')->icon('heroicon-o-x-mark')->color('gray')
                ->visible(fn () => in_array($a()->status, ['draft', 'awaiting_rule', 'calculated', 'approved', 'unpublished'], true))->requiresConfirmation()
                ->action(fn () => $this->run(fn () => OfflineAdjustments::withdraw($a()), 'Withdrawn')),
        ];
    }

    protected function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->success()->title($ok)->send();
        } catch (RuntimeException $e) {
            Notification::make()->danger()->title($e->getMessage())->persistent()->send();
        }
        $this->record->refresh();
    }
}
