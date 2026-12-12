<x-filament-widgets::widget>
    <x-filament::section
        :heading="$problems === [] ? 'Santé technique : tout va bien' : 'Santé technique : '.count($problems).' point(s) à voir'"
        :icon="$problems === [] ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle'"
    >
        @if($problems !== [])
            <ul style="display:grid;gap:6px;list-style:disc;padding-left:20px">
                @foreach($problems as $problem)
                    <li>{{ $problem }}</li>
                @endforeach
            </ul>
        @else
            <p class="text-sm text-gray-600 dark:text-gray-300">Sauvegarde du jour, relevés à l’heure, aucune erreur serveur aujourd’hui.</p>
        @endif
        <p style="margin-top:12px"><a href="{{ $url }}" class="text-primary-700 dark:text-primary-400" style="text-decoration:underline">Voir la santé technique</a> · <a href="{{ $monitoringUrl }}" class="text-primary-700 dark:text-primary-400" style="text-decoration:underline">Voir le monitoring</a></p>
    </x-filament::section>
</x-filament-widgets::widget>
