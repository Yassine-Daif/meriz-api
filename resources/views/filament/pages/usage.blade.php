<x-filament-panels::page>
    @php
        $metrics = $this->metrics();
        $percent = fn (?int $part, int $whole) => \App\Filament\Pages\Usage::percent($part, $whole);
        $number = fn (int $value) => number_format($value, 0, ',', ' ');
        $cell = 'padding:8px 10px;font-variant-numeric:tabular-nums';
        $muted = 'text-sm text-gray-600 dark:text-gray-300';
    @endphp
    <div style="display:grid;grid-template-columns:minmax(0,1fr);gap:24px">
        <x-filament::section heading="Retour des inscrits, par semaine d’inscription" description="Part des comptes d’une semaine qui ont utilisé Meriz connectés 1, 4 et 8 semaines plus tard.">
            @php($cohorts = $metrics->cohorts())
            @if($cohorts === [])
                <p class="{{ $muted }}">Pas encore de vague mesurée : le premier calcul a lieu la nuit qui suit la mise en ligne.</p>
            @else
                <div style="overflow-x:auto">
                    <table style="width:100%;text-align:left;border-collapse:collapse">
                        <thead><tr>
                            <th scope="col" style="{{ $cell }}">Semaine du</th><th scope="col" style="{{ $cell }}">Inscrits</th>
                            <th scope="col" style="{{ $cell }}">1 semaine après</th><th scope="col" style="{{ $cell }}">4 semaines après</th><th scope="col" style="{{ $cell }}">8 semaines après</th>
                        </tr></thead>
                        <tbody>
                        @foreach($cohorts as $cohort)
                            <tr style="border-top:1px solid #8883">
                                <th scope="row" style="{{ $cell }};font-weight:500">{{ $cohort['week']->format('d/m/Y') }}</th>
                                <td style="{{ $cell }}">{{ $cohort['size'] }}</td>
                                @foreach(['week_1', 'week_4', 'week_8'] as $key)
                                    <td style="{{ $cell }}">
                                        @if($cohort[$key] === null)
                                            <span class="{{ $muted }}">pas encore mesurable</span>
                                        @elseif($cohort['size'] === 0)
                                            —
                                        @else
                                            {{ $percent($cohort[$key], $cohort['size']) }} % ({{ $cohort[$key] }})
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,380px),1fr));gap:24px;min-width:0">
            <x-filament::section heading="Premiers pas" description="Comptes qui ont créé un document dans leurs 7 premiers jours. Seuls les comptes d’au moins 7 jours entrent dans le calcul.">
                <dl style="display:grid;gap:12px">
                    @foreach([30 => '30 derniers jours', 90 => '90 derniers jours'] as $days => $label)
                        @php($activation = $metrics->activation($days))
                        <div>
                            <dt class="{{ $muted }}">Inscrits des {{ $label }}</dt>
                            <dd style="font-size:1.5rem;font-weight:700;font-variant-numeric:tabular-nums">
                                {{ $activation['eligible'] === 0 ? '—' : $percent($activation['activated'], $activation['eligible']).' %' }}
                                <span style="font-size:1rem;font-weight:400">{{ $activation['activated'] }} sur {{ $activation['eligible'] }}</span>
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </x-filament::section>

            <x-filament::section heading="Parcours des profs" description="Comptes prof qui ont franchi chaque étape, en part du total.">
                @php($funnel = $metrics->teacherFunnel())
                @php($teachers = reset($funnel))
                <dl style="display:grid;gap:10px">
                    @foreach($funnel as $step => $count)
                        <div style="display:grid;grid-template-columns:minmax(0,1fr) auto;gap:12px;align-items:baseline">
                            <dt>{{ $step }}</dt>
                            <dd style="font-weight:600;font-variant-numeric:tabular-nums">{{ $count }}@if(! $loop->first && $teachers > 0) <span style="font-weight:400">({{ $percent($count, $teachers) }} %)</span>@endif</dd>
                        </div>
                    @endforeach
                </dl>
            </x-filament::section>
        </div>

        <x-filament::section heading="Notions de la 2.0" description="Documents qui portent chaque notion, relevés chaque nuit sur l’ensemble des documents.">
            @php($adoption = $metrics->adoption())
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:16px">
                @foreach(['inheritance' => 'Héritage', 'relative' => 'Identifiant relatif (R)', 'cif' => 'Contraintes (CIF)', 'reviewed' => 'Dictionnaire relu'] as $key => $label)
                    <div>
                        <p class="{{ $muted }}">{{ $label }}</p>
                        <p style="font-size:1.5rem;font-weight:700;font-variant-numeric:tabular-nums">{{ $adoption[$key] ?? '—' }}</p>
                    </div>
                @endforeach
                <div>
                    <p class="{{ $muted }}">Examens lancés, 30 jours</p>
                    <p style="font-size:1.5rem;font-weight:700;font-variant-numeric:tabular-nums">{{ $adoption['exams'] }}</p>
                </div>
            </div>
            <p class="{{ $muted }}" style="margin-top:12px">
                {{ $adoption['day'] === null ? 'Pas encore de relevé : le premier a lieu cette nuit.' : 'Relevé du '.$adoption['day']->format('d/m/Y').', sur '.$number($adoption['documents']).' documents aujourd’hui.' }}
            </p>
        </x-filament::section>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,380px),1fr));gap:24px;min-width:0">
            <x-filament::section heading="Exercices ouverts, 30 jours" description="Compteur sans identifiant envoyé par l’application à l’ouverture d’un exercice de la banque.">
                @php($opens = $metrics->exerciseOpens())
                <div style="overflow-x:auto">
                    <table style="width:100%;text-align:left;border-collapse:collapse">
                        <thead><tr><th scope="col" style="{{ $cell }}">Exercice</th><th scope="col" style="{{ $cell }}">Énoncé</th><th scope="col" style="{{ $cell }}">Corrigé</th></tr></thead>
                        <tbody>
                        @foreach($opens as $exercise => $count)
                            <tr style="border-top:1px solid #8883">
                                <th scope="row" style="{{ $cell }};font-weight:500">{{ \App\Http\Requests\Stats\ExerciseOpenedRequest::EXERCISES[$exercise] }}</th>
                                <td style="{{ $cell }}">{{ $count['start'] }}</td><td style="{{ $cell }}">{{ $count['solution'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

            <x-filament::section heading="Versions en circulation" description="Comptes connectés sur 30 jours, d’après leur session la plus récente.">
                @php($versions = $metrics->versions())
                @if($versions === [])
                    <p class="{{ $muted }}">Aucun compte connecté sur 30 jours.</p>
                @else
                    <table style="width:100%;text-align:left;border-collapse:collapse">
                        <thead><tr><th scope="col" style="{{ $cell }}">Version</th><th scope="col" style="{{ $cell }}">Plateforme</th><th scope="col" style="{{ $cell }}">Comptes</th></tr></thead>
                        <tbody>
                        @foreach($versions as $row)
                            <tr style="border-top:1px solid #8883">
                                <td style="{{ $cell }}">{{ $row['version'] }}</td><td style="{{ $cell }}">{{ $row['platform'] }}</td><td style="{{ $cell }}">{{ $row['accounts'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <p class="{{ $muted }}" style="margin-top:12px">« Avant 2.0 » : une session ouverte par une version qui n’annonce pas son numéro.</p>
                @endif
            </x-filament::section>
        </div>

        <x-filament::section heading="Heures d’affluence" description="Requêtes de l’API sur 30 jours, par jour de la semaine et heure de Paris, hors appels de service. Plus la case est foncée, plus il y a de requêtes.">
            @php($hours = $metrics->peakHours())
            @if($hours === null)
                <p class="{{ $muted }}">Pas encore de relevé : il apparaît après le prochain passage du script de fréquentation.</p>
            @else
                @php($peak = max(1, max(array_map('max', $hours))))
                <div style="overflow-x:auto">
                    <table style="border-collapse:separate;border-spacing:2px;font-size:.75rem;font-variant-numeric:tabular-nums">
                        <thead><tr>
                            <td></td>
                            @for($hour = 0; $hour < 24; $hour++)
                                <th scope="col" style="padding:2px 4px;font-weight:500;text-align:center">{{ $hour }} h</th>
                            @endfor
                        </tr></thead>
                        <tbody>
                        @foreach(['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'] as $index => $day)
                            <tr>
                                <th scope="row" style="padding:4px 8px 4px 0;font-weight:500;text-align:left">{{ $day }}</th>
                                @foreach($hours[$index] as $hour => $count)
                                    <td style="min-width:2.5rem;padding:6px 4px;text-align:center;border-radius:4px;background:color-mix(in oklab, var(--primary-500) {{ (int) round($count * 40 / $peak) }}%, transparent)">{{ $count }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section heading="Établissements" description="Comptes par domaine d’adresse scolaire confirmée et par établissement rattaché. Sous {{ \App\Services\UsageMetrics::ESTABLISHMENT_MINIMUM }} comptes, rien n’est nommé.">
            @php($establishments = $metrics->establishments())
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:24px">
                @foreach(['domains' => 'Domaines d’adresse scolaire', 'institutions' => 'Établissements rattachés'] as $key => $heading)
                    <div>
                        <h3 style="font-weight:600;margin-bottom:8px">{{ $heading }}</h3>
                        @forelse($establishments[$key]['named'] as $name => $count)
                            <div style="display:grid;grid-template-columns:minmax(0,1fr) auto;gap:12px;padding:8px 0;border-bottom:1px solid #8882">
                                <span style="overflow-wrap:anywhere">{{ $name }}</span><span style="font-weight:600;font-variant-numeric:tabular-nums">{{ $count }}</span>
                            </div>
                        @empty
                            <p class="{{ $muted }}">Aucun n’atteint {{ \App\Services\UsageMetrics::ESTABLISHMENT_MINIMUM }} comptes.</p>
                        @endforelse
                        @if($establishments[$key]['others'] > 0)
                            <p class="{{ $muted }}" style="margin-top:8px">Autres, regroupés : {{ $establishments[$key]['others'] }} compte(s).</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Comment ces chiffres sont faits" collapsible collapsed>
            <div style="display:grid;gap:8px">
                <p>Un compte revient une semaine donnée s’il a utilisé Meriz connecté au moins un jour de cette semaine. Le détail de l’activité n’est gardé que 35 jours : une semaine plus ancienne qui n’a pas été mesurée à temps reste « pas encore mesurable ».</p>
                <p>Les notions de la 2.0 sont relevées chaque nuit sur l’état des documents : la valeur dit combien de documents les portent ce jour-là, pas combien les ont essayées.</p>
                <p>L’ouverture d’un exercice est comptée sans compte, sans adresse et sans navigateur : seul le total du jour est gardé.</p>
                <p>Les heures d’affluence viennent des journaux du serveur. Seule la grille de nombres sort du serveur.</p>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
