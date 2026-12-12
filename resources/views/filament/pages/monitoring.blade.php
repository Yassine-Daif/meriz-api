<x-filament-panels::page>
    @php
        $monitors = $this->monitors();
        $snapshot = $monitors->snapshot();
        $publicUrl = $monitors->publicUrl();
        $server = $this->server();
        $load = $server->load();
        $memory = $server->memory();
        $disk = $server->disk();
        $uptime = $server->uptime();
        $services = $server->services();
        $scheduler = $server->schedulerLastRun();
        $paris = fn ($date) => $date->clone()->timezone('Europe/Paris')->format('d/m/Y à H:i');
        $percent = fn (?float $ratio) => $ratio === null ? '—' : number_format($ratio * 100, $ratio >= 0.9995 ? 0 : 2, ',', ' ').' %';
        $size = fn (int $bytes) => number_format($bytes / 1073741824, 1, ',', ' ').' Go';
        $states = [
            'up' => ['En ligne', 'success'],
            'down' => ['En panne', 'danger'],
            'pending' => ['En attente', 'warning'],
            'maintenance' => ['En maintenance', 'gray'],
        ];
        $muted = 'text-sm text-gray-600 dark:text-gray-300';
    @endphp
    <div wire:poll.60s style="display:grid;grid-template-columns:minmax(0,1fr);gap:24px">
        <x-filament::section heading="Sondes de la page de statut">
            @if($snapshot === null)
                <p style="font-weight:600">Page de statut non configurée.</p>
                <p class="{{ $muted }}" style="margin-top:6px">Renseignez STATUS_PAGE_URL (et STATUS_PAGE_API_URL sur le serveur) dans le .env de l’API.</p>
            @elseif(! $snapshot['reachable'])
                <p style="font-weight:600">La page de statut ne répond pas.</p>
                <p class="{{ $muted }}" style="margin-top:6px">Uptime Kuma est arrêté ou injoignable depuis l’API. Les sondes ne sont plus relevées et les alertes par email ne partent plus.</p>
            @else
                <div style="display:grid;grid-template-columns:minmax(0,1fr);gap:20px">
                    @foreach($snapshot['groups'] as $group)
                        <div>
                            <h3 style="font-weight:600;margin-bottom:8px">{{ $group['name'] }}</h3>
                            <div style="overflow-x:auto">
                                <table style="width:100%;min-width:640px;table-layout:fixed;border-collapse:collapse;font-variant-numeric:tabular-nums">
                                    <thead>
                                        <tr class="{{ $muted }}" style="text-align:left">
                                            <th scope="col" style="width:28%;padding:6px 12px 6px 0;font-weight:500">Sonde</th>
                                            <th scope="col" style="width:15%;padding:6px 12px;font-weight:500">État</th>
                                            <th scope="col" style="width:11%;padding:6px 12px;font-weight:500">24 h</th>
                                            <th scope="col" style="width:12%;padding:6px 12px;font-weight:500">30 jours</th>
                                            <th scope="col" style="width:16%;padding:6px 12px;font-weight:500">Réponse moyenne</th>
                                            <th scope="col" style="width:18%;padding:6px 0 6px 12px;font-weight:500">Dernier contrôle</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($group['monitors'] as $monitor)
                                            @php([$label, $color] = $states[$monitor['state']] ?? ['Inconnu', 'gray'])
                                            <tr style="border-top:1px solid rgba(127,127,127,.2)">
                                                <th scope="row" style="padding:8px 12px 8px 0;text-align:left;font-weight:500">{{ $monitor['name'] }}</th>
                                                <td style="padding:8px 12px"><x-filament::badge :color="$color">{{ $label }}</x-filament::badge></td>
                                                <td style="padding:8px 12px">{{ $percent($monitor['uptime24']) }}</td>
                                                <td style="padding:8px 12px">{{ $percent($monitor['uptime30']) }}</td>
                                                <td style="padding:8px 12px">{{ $monitor['ping'] === null ? '—' : $monitor['ping'].' ms' }}</td>
                                                <td style="padding:8px 0 8px 12px">{{ $monitor['checkedAt'] === null ? '—' : $monitor['checkedAt']->diffForHumans() }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
            <p class="{{ $muted }}" style="margin-top:12px">
                Lu sur l’API publique de la page de statut, gardé {{ \App\Services\StatusMonitors::CACHE_SECONDS }} secondes.
                @if($publicUrl)
                    <a href="{{ $publicUrl }}" target="_blank" rel="noopener" style="font-weight:600;text-decoration:underline;text-underline-offset:2px">Ouvrir la page de statut<span class="sr-only"> (nouvel onglet)</span></a>.
                @endif
            </p>
        </x-filament::section>

        @if($snapshot !== null && $snapshot['reachable'])
            <x-filament::section heading="Derniers incidents">
                @if($snapshot['incidents'] === [])
                    <p style="font-weight:600">Aucune panne dans les derniers contrôles publiés.</p>
                @else
                    <ul style="display:grid;gap:8px">
                        @foreach($snapshot['incidents'] as $incident)
                            <li>
                                <span style="font-weight:600">{{ $incident['monitor'] }}</span> :
                                @if($incident['end'])
                                    en panne du {{ $paris($incident['start']) }} au {{ $paris($incident['end']) }}, soit {{ $incident['start']->diffForHumans($incident['end'], true) }}.
                                @else
                                    en panne depuis le {{ $paris($incident['start']) }}, <strong>toujours en cours</strong>.
                                @endif
                                @if($incident['message'] !== '')
                                    <span class="{{ $muted }}">{{ $incident['message'] }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                <p class="{{ $muted }}" style="margin-top:8px">Kuma publie les derniers contrôles de chaque sonde, pas tout l’historique. L’historique complet est dans Kuma, par tunnel SSH.</p>
            </x-filament::section>
        @endif

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:16px">
            <x-filament::section heading="Charge">
                @if($load === null)
                    <p style="font-weight:600">Relevé indisponible sur cette machine.</p>
                @else
                    <p style="font-weight:600">{{ $load['five'] > $load['cpus'] ? 'Surchargé' : 'Normale' }}</p>
                    <dl style="display:grid;grid-template-columns:auto auto;justify-content:start;gap:6px 16px;margin-top:6px;font-variant-numeric:tabular-nums">
                        <dt>1 min</dt><dd>{{ number_format($load['one'], 2, ',', ' ') }}</dd>
                        <dt>5 min</dt><dd>{{ number_format($load['five'], 2, ',', ' ') }}</dd>
                        <dt>15 min</dt><dd>{{ number_format($load['fifteen'], 2, ',', ' ') }}</dd>
                    </dl>
                    <p class="{{ $muted }}" style="margin-top:6px">{{ $load['cpus'] }} processeur(s). Alerte si la charge sur 5 minutes dépasse ce nombre.</p>
                @endif
            </x-filament::section>

            <x-filament::section heading="Mémoire">
                @if($memory === null)
                    <p style="font-weight:600">Relevé indisponible sur cette machine.</p>
                @else
                    <p style="font-weight:600">{{ $memory['low'] ? 'Basse' : 'Suffisante' }}</p>
                    <p style="margin-top:6px">{{ $size($memory['available']) }} disponibles sur {{ $size($memory['total']) }}.</p>
                    <p class="{{ $muted }}" style="margin-top:6px">Alerte sous {{ \App\Services\ServerReadings::MEMORY_LOW_PERCENT }} % disponibles.</p>
                @endif
            </x-filament::section>

            <x-filament::section heading="Disque">
                @if($disk === null)
                    <p style="font-weight:600">Relevé indisponible.</p>
                @else
                    <p style="font-weight:600">{{ $disk['full'] ? 'Presque plein' : 'Place suffisante' }}</p>
                    <p style="margin-top:6px">Occupé à {{ $disk['usedPercent'] }} %, {{ $size($disk['free']) }} libres sur {{ $size($disk['total']) }}.</p>
                    <p class="{{ $muted }}" style="margin-top:6px">Alerte au-delà de {{ \App\Services\ServerReadings::DISK_ALERT_PERCENT }} %.</p>
                @endif
            </x-filament::section>

            <x-filament::section heading="Services">
                @if($services === null)
                    <p style="font-weight:600">Relevé indisponible sur cette machine.</p>
                @else
                    <ul style="display:grid;gap:6px">
                        @foreach(\App\Services\ServerReadings::SERVICES as $key => $name)
                            <li style="display:flex;justify-content:space-between;gap:12px">
                                <span>{{ $name }}</span>
                                <x-filament::badge :color="$services[$key] ? 'success' : 'danger'">{{ $services[$key] ? 'Lancé' : 'Arrêté' }}</x-filament::badge>
                            </li>
                        @endforeach
                        <li style="display:flex;justify-content:space-between;gap:12px">
                            <span>Planificateur Laravel</span>
                            <x-filament::badge :color="$server->schedulerLate() ? 'danger' : 'success'">{{ $server->schedulerLate() ? 'En retard' : 'À l’heure' }}</x-filament::badge>
                        </li>
                    </ul>
                    <p class="{{ $muted }}" style="margin-top:6px">
                        Planificateur : {{ $scheduler === null ? 'aucun passage relevé' : 'dernier passage '.$scheduler->diffForHumans() }}.
                        @if($uptime !== null)
                            Serveur démarré il y a {{ \Illuminate\Support\Carbon::now()->subSeconds($uptime)->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}.
                        @endif
                    </p>
                @endif
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
