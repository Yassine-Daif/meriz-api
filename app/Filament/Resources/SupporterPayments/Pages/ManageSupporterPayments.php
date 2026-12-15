<?php

namespace App\Filament\Resources\SupporterPayments\Pages;

use App\Filament\Resources\SupporterPayments\SupporterPaymentResource;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

class ManageSupporterPayments extends ManageRecords
{
    protected static string $resource = SupporterPaymentResource::class;

    /** Dans l'adresse, pour que l'alerte du tableau de bord ouvre le bon onglet. */
    #[Url]
    public ?string $activeTab = null;

    protected function getHeaderActions(): array
    {
        // Un soutien ne naît que par le webhook Ko-fi.
        return [];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return [
            'tous' => Tab::make('Tous')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_test', false)),
            'a-rattacher' => Tab::make('À rattacher')
                ->modifyQueryUsing(fn (Builder $query) => $query->toMatch()),
            'anonymes' => Tab::make('Dons anonymes')
                ->modifyQueryUsing(fn (Builder $query) => $query->real()->where('is_public', false)),
            'tests' => Tab::make('Tests')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_test', true)),
        ];
    }
}
