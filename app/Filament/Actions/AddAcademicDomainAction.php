<?php

namespace App\Filament\Actions;

use App\Models\AcademicDomain;
use App\Services\AcademicEmailChecker;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * « Ajouter son domaine » : depuis un compte ou un message de contact,
 * ajoute le domaine de l'adresse à la liste des domaines scolaires.
 * Masquée si l'adresse est déjà reconnue.
 */
class AddAcademicDomainAction
{
    /**
     * @param  Closure(Model): string  $email
     */
    public static function make(Closure $email): Action
    {
        return Action::make('addAcademicDomain')
            ->label('Ajouter son domaine')
            ->icon(Heroicon::OutlinedAcademicCap)
            ->color('gray')
            ->visible(fn (Model $record) => AcademicEmailChecker::domainOf($email($record)) !== null
                && ! app(AcademicEmailChecker::class)->isAcademic($email($record)))
            ->modalHeading('Ajouter ce domaine aux domaines scolaires')
            ->modalDescription('Les adresses de ce domaine et de ses sous-domaines seront reconnues comme scolaires. Les comptes existants le deviennent avec php artisan academic:refresh.')
            ->fillForm(fn (Model $record) => ['pattern' => AcademicEmailChecker::domainOf($email($record))])
            ->schema([
                TextInput::make('pattern')->label('Domaine')->required()->maxLength(255),
                TextInput::make('country')->label('Pays')->maxLength(100),
                TextInput::make('note')->label('Note')->maxLength(500),
            ])
            ->action(function (array $data, Action $action) {
                $pattern = strtolower(trim((string) $data['pattern']));
                $problem = AcademicDomain::problemWith($pattern)
                    ?? (AcademicDomain::query()->where('pattern', $pattern)->exists() ? 'Ce domaine est déjà dans la liste.' : null);

                if ($problem !== null) {
                    Notification::make()->title('Domaine non ajouté')->body($problem)->danger()->send();
                    $action->halt();
                }

                AcademicDomain::query()->create([
                    'pattern' => $pattern,
                    'country' => $data['country'] ?: null,
                    'note' => $data['note'] ?: null,
                    'added_by' => auth()->id(),
                ]);

                Notification::make()->title('Domaine ajouté')->body($pattern.' est maintenant reconnu comme scolaire.')->success()->send();
            });
    }
}
