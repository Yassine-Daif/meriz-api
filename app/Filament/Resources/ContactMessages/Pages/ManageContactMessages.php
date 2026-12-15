<?php

namespace App\Filament\Resources\ContactMessages\Pages;

use App\Filament\Resources\ContactMessages\ContactMessageResource;
use App\Models\ContactMessage;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

class ManageContactMessages extends ManageRecords
{
    protected static string $resource = ContactMessageResource::class;

    /** Dans l'adresse, pour qu'un lien ouvre directement les demandes d'annonce. */
    #[Url]
    public ?string $activeTab = null;

    protected function getHeaderActions(): array
    {
        // Un message ne naît que par le formulaire du site.
        return [];
    }

    /**
     * Les demandes d'annonce (page « Annoncer sur Meriz ») à part des
     * messages ordinaires.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $newAds = ContactMessage::query()->where('topic', ContactMessage::ADVERTISING)->where('status', ContactMessage::NEW)->count();

        return [
            'tous' => Tab::make('Tous'),
            'messages' => Tab::make('Messages')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('topic', '!=', ContactMessage::ADVERTISING)),
            'annonces' => Tab::make('Demandes d’annonce')
                ->badge($newAds > 0 ? $newAds : null)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('topic', ContactMessage::ADVERTISING)),
        ];
    }
}
