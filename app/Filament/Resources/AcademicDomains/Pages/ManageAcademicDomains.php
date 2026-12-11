<?php

namespace App\Filament\Resources\AcademicDomains\Pages;

use App\Filament\Resources\AcademicDomains\AcademicDomainResource;
use App\Services\AcademicEmailChecker;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageAcademicDomains extends ManageRecords
{
    protected static string $resource = AcademicDomainResource::class;

    public function getSubheading(): ?string
    {
        return 'Ajoutés ici sans déploiement. S\'y ajoutent la liste du code et environ 29 000 domaines d\'universités et d\'écoles importés (resources/academic).';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Ajouter un domaine')
                ->mutateDataUsing(fn (array $data) => [...$data, 'added_by' => auth()->id()]),
            Action::make('test')
                ->label('Tester une adresse')
                ->color('gray')
                ->schema([
                    TextInput::make('email')->label('Adresse email')->email()->required(),
                ])
                ->action(function (array $data) {
                    $rule = app(AcademicEmailChecker::class)->explain($data['email']);
                    Notification::make()
                        ->title($rule === null ? 'Adresse non reconnue comme scolaire' : 'Adresse reconnue comme scolaire')
                        ->body($rule === null ? 'Aucune règle ne la couvre. Ajoutez son domaine si l\'établissement est vérifié.' : 'Règle : '.$rule.'.')
                        ->status($rule === null ? 'warning' : 'success')
                        ->send();
                }),
        ];
    }
}
