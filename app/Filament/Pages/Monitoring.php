<?php

namespace App\Filament\Pages;

use App\Services\ServerReadings;
use App\Services\StatusMonitors;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** Les sondes de la page de statut et l'état de la machine. */
class Monitoring extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?string $title = 'Monitoring';

    protected static ?string $slug = 'monitoring';

    protected static string|\UnitEnum|null $navigationGroup = 'Pilotage';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.monitoring';

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true && ! auth()->user()->isAnonymized();
    }

    public function getSubheading(): ?string
    {
        return 'Les sondes de la page de statut, et la charge, la mémoire, le disque et les services du serveur.';
    }

    public function monitors(): StatusMonitors
    {
        return app(StatusMonitors::class);
    }

    public function server(): ServerReadings
    {
        return app(ServerReadings::class);
    }
}
