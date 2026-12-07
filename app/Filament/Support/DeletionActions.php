<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Actions\Calls\DeleteCall;
use App\Actions\Events\DeleteEvent;
use App\Actions\Submissions\DeleteSubmission;
use App\Actions\Submissions\DeleteSubmissions;
use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\Submission;
use App\Support\Deletion\DeletionConfirmation;
use App\Support\Deletion\DeletionSummary;
use App\Support\Deletion\EventEraser;
use App\Support\Tenancy\CurrentOrganization;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Eliminar eventos, convocatorias y propuestas desde el panel (plan 037). Delgadas: la regla, la autorización y la
 * confirmación viven en las Actions (`DeleteEvent`, `DeleteCall`, `DeleteSubmission`, `DeleteSubmissions`); aquí solo se
 * oculta lo que no procede (ocultar no es autorizar), se muestra ANTES de confirmar cuánto se borrará y se pide
 * escribir el nombre. Un error de la Action sale junto al campo de confirmación, dentro de la misma ventana.
 */
final class DeletionActions
{
    public static function event(string|Closure|null $redirectTo = null): Action
    {
        return self::base(Action::make('deleteEvent'), 'event')
            ->modalDescription(function (Event $record): string {
                $notices = EventEraser::publishedNotices($record);

                return $notices > 0
                    ? __('deletion.event.notice_blocked', ['count' => $notices])
                    : __('deletion.event.warning', ['counts' => self::counts(DeletionSummary::forEvent($record))]);
            })
            ->schema(fn (Event $record): array => [self::field(DeletionConfirmation::forEvent($record)[0])])
            ->visible(fn (Event $record): bool => Gate::allows('delete', $record))
            ->successRedirectUrl($redirectTo)
            ->action(function (Event $record, array $data, Schema $schema): void {
                self::run(fn () => app(DeleteEvent::class)->handle(ActionErrors::actor(), $record, $data['confirmation'] ?? null), $schema, __('deletion.event.done'));
            });
    }

    public static function call(): Action
    {
        return self::base(Action::make('deleteCall'), 'call')
            ->modalDescription(fn (CallForSubmissions $record): string => __('deletion.call.warning', ['counts' => self::counts(DeletionSummary::forCall($record))]))
            ->schema(fn (CallForSubmissions $record): array => [self::field(DeletionConfirmation::forCall($record)[0])])
            ->visible(fn (CallForSubmissions $record): bool => Gate::allows('delete', $record))
            ->action(function (CallForSubmissions $record, array $data, Schema $schema): void {
                self::run(fn () => app(DeleteCall::class)->handle(ActionErrors::actor(), $record, $data['confirmation'] ?? null), $schema, __('deletion.call.done'));
            });
    }

    public static function submission(string|Closure|null $redirectTo = null): Action
    {
        return self::base(Action::make('deleteSubmission'), 'submission')
            ->modalDescription(fn (Submission $record): string => __('deletion.submission.warning', ['counts' => self::counts(DeletionSummary::forSubmission($record))]))
            ->schema(fn (Submission $record): array => [self::field(DeletionConfirmation::forSubmission($record)[0])])
            ->visible(fn (Submission $record): bool => Gate::allows('delete', $record))
            ->successRedirectUrl($redirectTo)
            ->action(function (Submission $record, array $data, Schema $schema): void {
                self::run(fn () => app(DeleteSubmission::class)->handle(ActionErrors::actor(), $record, $data['confirmation'] ?? null), $schema, __('deletion.submission.done'));
            });
    }

    /** «Eliminar seleccionadas» sobre las propuestas marcadas en la lista; se confirma escribiendo ELIMINAR. */
    public static function submissions(): BulkAction
    {
        return BulkAction::make('deleteSubmissions')
            ->label(__('deletion.actions.delete_selected'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->modalHeading(__('deletion.submissions.heading'))
            ->modalSubmitActionLabel(__('deletion.actions.confirm'))
            ->modalDescription(fn (Collection $records): string => __('deletion.submissions.warning', [
                'counts' => self::counts(DeletionSummary::forSubmissions($records->modelKeys())),
            ]))
            ->schema([
                TextInput::make('confirmation')
                    ->label(__('deletion.submissions.confirm_word', ['text' => DeletionConfirmation::WORD]))
                    ->helperText(__('deletion.confirm_help'))
                    ->required()
                    ->autocomplete(false),
            ])
            ->visible(fn (): bool => Gate::allows('deleteMany', Submission::class))
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records, array $data, Schema $schema): void {
                self::run(
                    fn () => app(DeleteSubmissions::class)->handle(ActionErrors::actor(), CurrentOrganization::get(), array_values($records->modelKeys()), $data['confirmation'] ?? null),
                    $schema,
                    __('deletion.submissions.done'),
                );
            });
    }

    private static function base(Action $action, string $kind): Action
    {
        return $action
            ->label(__('deletion.actions.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->modalHeading(__("deletion.{$kind}.heading"))
            ->modalSubmitActionLabel(__('deletion.actions.confirm'))
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalIconColor('danger');
    }

    private static function field(string $expected): TextInput
    {
        return TextInput::make('confirmation')
            ->label(__('deletion.confirm_label', ['text' => $expected]))
            ->helperText(__('deletion.confirm_help'))
            ->required()
            ->autocomplete(false);
    }

    /**
     * Ejecuta la Action: un error de validación (confirmación que no coincide, evento con aviso publicado…) se pinta
     * bajo el campo de confirmación y la ventana sigue abierta; el éxito avisa. Una falta de autorización se propaga.
     *
     * @param  callable(): mixed  $operation
     */
    private static function run(callable $operation, Schema $schema, string $successTitle): void
    {
        try {
            $operation();
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                $schema->getStatePath().'.confirmation' => ActionErrors::summary($exception),
            ]);
        }

        Notification::make()->title($successTitle)->success()->send();
    }

    /**
     * «12 propuestas, 31 participantes y 45 archivos»: solo lo que existe (cantidades en cero no se nombran).
     *
     * @param  array<string, int>  $counts
     */
    private static function counts(array $counts): string
    {
        $parts = [];

        foreach ($counts as $key => $count) {
            if ($count > 0 && trans()->has("deletion.counts.{$key}")) {
                $parts[] = trans_choice("deletion.counts.{$key}", $count, ['count' => number_format($count)]);
            }
        }

        if ($parts === []) {
            return __('deletion.nothing');
        }

        $last = array_pop($parts);

        return $parts === [] ? $last : implode(', ', $parts).' '.__('deletion.and').' '.$last;
    }
}
