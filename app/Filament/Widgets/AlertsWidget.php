<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Health;
use App\Filament\Pages\Monitoring;
use App\Filament\Resources\ContactMessages\ContactMessageResource;
use App\Filament\Resources\SupporterPayments\SupporterPaymentResource;
use App\Filament\Resources\TeacherVerificationRequests\TeacherVerificationRequestResource;
use App\Models\ContactMessage;
use App\Models\SupporterPayment;
use App\Models\TeacherVerificationRequest;
use App\Services\StatusMonitors;
use App\Services\TechnicalHealth;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * En tête du tableau de bord : ce qui attend une action. Chaque case dit
 * son état en mots, la couleur ne fait que le souligner.
 */
class AlertsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = -30;

    protected ?string $heading = 'À traiter';

    protected ?string $pollingInterval = '60s';

    /** Deux cases par ligne tant que l'écran est étroit : les textes restent lisibles. */
    protected function getColumns(): int|array|null
    {
        return ['md' => 2, 'xl' => 4];
    }

    protected function getStats(): array
    {
        $messages = ContactMessage::query()->where('status', ContactMessage::NEW)->where('topic', '!=', ContactMessage::ADVERTISING)->count();
        $ads = ContactMessage::query()->where('status', ContactMessage::NEW)->where('topic', ContactMessage::ADVERTISING)->count();
        $requests = TeacherVerificationRequest::query()->pending()->count();
        $unmatched = SupporterPayment::query()->whereNull('user_id')->count();

        return array_values(array_filter([
            Stat::make('Messages de contact', $messages)
                ->description($messages === 0 ? 'Aucun message nouveau' : 'Nouveau(x), sans réponse')
                ->descriptionIcon($messages === 0 ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedEnvelope)
                ->color($messages === 0 ? 'gray' : 'warning')
                ->url(ContactMessageResource::getUrl(parameters: ['activeTab' => 'messages'])),
            Stat::make('Demandes d’annonce', $ads)
                ->description($ads === 0 ? 'Aucune demande nouvelle' : 'Nouvelle(s), sans réponse')
                ->descriptionIcon($ads === 0 ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedMegaphone)
                ->color($ads === 0 ? 'gray' : 'warning')
                ->url(ContactMessageResource::getUrl(parameters: ['activeTab' => 'annonces'])),
            Stat::make('Demandes prof', $requests)
                ->description($requests === 0 ? 'Aucune demande en attente' : 'En attente de décision')
                ->descriptionIcon($requests === 0 ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedShieldCheck)
                ->color($requests === 0 ? 'gray' : 'warning')
                ->url(TeacherVerificationRequestResource::getUrl()),
            // Seulement quand un soutien Ko-fi attend d'être rattaché à un compte.
            $unmatched > 0 ? Stat::make('Soutiens à rattacher', $unmatched)
                ->description('Don Ko-fi sans compte retrouvé')
                ->descriptionIcon(Heroicon::OutlinedHeart)
                ->color('warning')
                ->url(SupporterPaymentResource::getUrl(parameters: ['activeTab' => 'a-rattacher'])) : null,
            $this->monitorsStat(),
            $this->backupStat(),
        ]));
    }

    private function monitorsStat(): Stat
    {
        $snapshot = app(StatusMonitors::class)->snapshot();
        $stat = Stat::make('Sondes', '—')->url(Monitoring::getUrl());

        if ($snapshot === null) {
            return $stat->description('Page de statut non configurée')->color('gray');
        }
        if (! $snapshot['reachable']) {
            return $stat->description('La page de statut ne répond pas')
                ->descriptionIcon(Heroicon::OutlinedExclamationTriangle)->color('danger');
        }

        $monitors = collect($snapshot['groups'])->flatMap(fn (array $group) => $group['monitors']);
        $down = $monitors->where('state', 'down')->count();

        return $stat->value($down === 0 ? $monitors->count().' en ligne' : $down.' en panne')
            ->description($down === 0 ? 'Toutes les sondes répondent' : 'Sur '.$monitors->count().' sondes')
            ->descriptionIcon($down === 0 ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedExclamationTriangle)
            ->color($down === 0 ? 'success' : 'danger');
    }

    private function backupStat(): Stat
    {
        $backup = app(TechnicalHealth::class)->backup();
        $stat = Stat::make('Sauvegarde', '—')->url(Health::getUrl());

        if ($backup === null) {
            return $stat->value('Aucune')->description('Aucune sauvegarde complète relevée')
                ->descriptionIcon(Heroicon::OutlinedExclamationTriangle)->color('danger');
        }

        return $stat->value($backup['late'] ? 'En retard' : 'À jour')
            ->description('Dernière '.$backup['at']->diffForHumans())
            ->descriptionIcon($backup['late'] ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedCheckCircle)
            ->color($backup['late'] ? 'danger' : 'success');
    }
}
