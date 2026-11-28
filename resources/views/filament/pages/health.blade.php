<x-filament-panels::page>
    @php
        $health = $this->health();
        $backup = $health->backup();
        $jobs = $health->jobs();
        $report = $health->trafficReportAt();
        $realtime = $health->realtimeAnswers();
        $paris = fn ($date) => $date->clone()->timezone('Europe/Paris')->format('d/m/Y à H:i');
        $size = fn (int $bytes) => $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', ' ').' Mo' : number_format($bytes / 1024, 0, ',', ' ').' Ko';
    @endphp
    <div wire:poll.60s style="display:grid;grid-template-columns:minmax(0,1fr);gap:24px">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:16px">
            <x-filament::section heading="Sauvegarde">
                @if($backup === null)
                    <p style="font-weight:600">Aucune sauvegarde complète relevée.</p>
                    <p class="text-sm text-gray-600 dark:text-gray-300" style="margin-top:6px">Le journal des sauvegardes est lu toutes les 5 minutes par le script de fréquentation.</p>
                @else
                    <p style="font-weight:600">{{ $backup['late'] ? 'En retard' : 'À jour' }}</p>
                    <p style="margin-top:6px">Dernière complète le {{ $paris($backup['at']) }}, {{ $backup['at']->diffForHumans() }}.</p>
                    <p class="text-sm text-gray-600 dark:text-gray-300" style="margin-top:6px">Base {{ $size($backup['base']) }}, fichiers privés {{ $backup['private'] > 0 ? $size($backup['private']) : 'absents' }}. Alerte au-delà de {{ \App\Services\TechnicalHealth::BACKUP_LATE_HOURS }} heures.</p>
                @endif
            </x-filament::section>

            <x-filament::section heading="Erreurs du serveur (5xx)">
                @php($day = $health->serverErrors(1))
                @php($week = $health->serverErrors(7))
                @if($day === null && $week === null)
                    <p style="font-weight:600">Pas encore de rapport de l’API.</p>
                @else
                    <dl style="display:grid;grid-template-columns:auto auto;justify-content:start;gap:6px 16px">
                        <dt>Aujourd’hui</dt><dd style="font-weight:600;font-variant-numeric:tabular-nums">{{ $day ?? '—' }}</dd>
                        <dt>7 derniers jours</dt><dd style="font-weight:600;font-variant-numeric:tabular-nums">{{ $week ?? '—' }}</dd>
                    </dl>
                @endif
                @php($maintenance = $health->maintenanceAnswers(7))
                <p class="text-sm text-gray-600 dark:text-gray-300" style="margin-top:6px">D’après les journaux nginx de l’API. Les 503 viennent du mode maintenance pendant un déploiement : comptés ici, mais sans alerte.@if($maintenance) Dont {{ $maintenance }} sur 7 jours.@endif Le détail des codes est sur la page Fréquentation.</p>
            </x-filament::section>

            <x-filament::section heading="Tâches en file">
                <dl style="display:grid;grid-template-columns:auto auto;justify-content:start;gap:6px 16px">
                    <dt>En attente</dt><dd style="font-weight:600;font-variant-numeric:tabular-nums">{{ $jobs['pending'] }}</dd>
                    <dt>En échec</dt><dd style="font-weight:600;font-variant-numeric:tabular-nums">{{ $jobs['failed'] }}</dd>
                </dl>
                <p class="text-sm text-gray-600 dark:text-gray-300" style="margin-top:6px">Meriz envoie aujourd’hui ses emails sans file : ces nombres restent à zéro tant que rien n’y est mis.</p>
            </x-filament::section>

            <x-filament::section heading="Temps réel">
                <p style="font-weight:600">{{ $realtime ? 'Répond' : 'Ne répond pas' }}</p>
                <p class="text-sm text-gray-600 dark:text-gray-300" style="margin-top:6px">{{ $realtime ? 'Reverb sert la co-édition et le suivi en direct.' : 'Reverb est arrêté, injoignable ou non configuré. La co-édition et le suivi en direct sont coupés.' }}</p>
            </x-filament::section>

            <x-filament::section heading="Relevé de fréquentation">
                @if($report === null)
                    <p style="font-weight:600">Aucun relevé.</p>
                @else
                    <p style="font-weight:600">{{ $report->lt(now()->subMinutes(\App\Services\LiveActivity::VISITORS_STALE_MINUTES)) ? 'En retard' : 'À l’heure' }}</p>
                    <p style="margin-top:6px">Dernier le {{ $paris($report) }}, {{ $report->diffForHumans() }}.</p>
                @endif
                <p class="text-sm text-gray-600 dark:text-gray-300" style="margin-top:6px">Le script tourne toutes les 5 minutes. Il porte aussi l’état de la sauvegarde : s’il s’arrête, celle-ci paraît en retard.</p>
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
