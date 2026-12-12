<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Les sondes d'Uptime Kuma, lues sur l'API publique de la page de statut
 * (status.meriz.fr). Rien de privé : ce que montre la page publique.
 * Un relevé est gardé 30 secondes pour ne pas interroger Kuma à chaque
 * affichage. Kuma muet ou non configuré : le relevé le dit, sans erreur.
 */
class StatusMonitors
{
    public const CACHE_SECONDS = 30;

    public const CACHE_KEY = 'monitoring.status-page';

    private const TIMEOUT_SECONDS = 3;

    private const INCIDENTS_SHOWN = 10;

    /** États de Kuma : 0 en panne, 1 en ligne, 2 en attente, 3 en maintenance. */
    private const STATES = [0 => 'down', 1 => 'up', 2 => 'pending', 3 => 'maintenance'];

    public function configured(): bool
    {
        return $this->apiUrl() !== null;
    }

    /** Adresse de la page publique, pour le lien du back-office. */
    public function publicUrl(): ?string
    {
        $base = $this->baseUrl('url');

        return $base === null ? null : $base.'/status/'.$this->slug();
    }

    /**
     * @return array{
     *     reachable: bool,
     *     groups: list<array{name: string, monitors: list<array{id: int, name: string, state: string|null, uptime24: float|null, uptime30: float|null, ping: int|null, checkedAt: Carbon|null, message: string}>}>,
     *     incidents: list<array{monitor: string, start: Carbon, end: Carbon|null, message: string}>,
     *     readAt: Carbon
     * }|null null si l'adresse de Kuma n'est pas configurée.
     */
    public function snapshot(): ?array
    {
        if (! $this->configured()) {
            return null;
        }

        /** @var array{reachable: bool, groups: list<array<string, mixed>>, incidents: list<array<string, mixed>>, readAt: string} $raw */
        $raw = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn () => $this->read());

        return $this->hydrate($raw);
    }

    /**
     * Ce qui demande un coup d'œil, en phrases. Vide si tout va bien ou si
     * Kuma n'est pas configuré (la page le dit à part).
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $snapshot = $this->snapshot();

        if ($snapshot === null) {
            return [];
        }

        if (! $snapshot['reachable']) {
            return ['La page de statut (Uptime Kuma) ne répond pas.'];
        }

        $problems = [];
        foreach ($snapshot['groups'] as $group) {
            foreach ($group['monitors'] as $monitor) {
                if ($monitor['state'] === 'down') {
                    $problems[] = 'Sonde en panne : '.$monitor['name'].'.';
                }
            }
        }

        return $problems;
    }

    /** @return array{reachable: bool, groups: list<array<string, mixed>>, incidents: list<array<string, mixed>>, readAt: string} */
    private function read(): array
    {
        $failed = ['reachable' => false, 'groups' => [], 'incidents' => [], 'readAt' => now()->toIso8601String()];
        $api = $this->apiUrl().'/api/status-page';

        try {
            $page = Http::timeout(self::TIMEOUT_SECONDS)->acceptJson()->get($api.'/'.$this->slug());
            $beats = Http::timeout(self::TIMEOUT_SECONDS)->acceptJson()->get($api.'/heartbeat/'.$this->slug());
        } catch (Throwable) {
            return $failed;
        }

        if (! $page->successful() || ! $beats->successful()) {
            return $failed;
        }

        $groupList = $page->json('publicGroupList');
        $heartbeats = $beats->json('heartbeatList');
        $uptimes = $beats->json('uptimeList');

        if (! is_array($groupList) || ! is_array($heartbeats)) {
            return $failed;
        }

        $groups = [];
        $incidents = [];
        foreach ($groupList as $group) {
            if (! is_array($group) || ! is_array($group['monitorList'] ?? null)) {
                continue;
            }
            $monitors = [];
            foreach ($group['monitorList'] as $monitor) {
                if (! is_array($monitor) || ! is_int($monitor['id'] ?? null)) {
                    continue;
                }
                $id = $monitor['id'];
                $name = is_string($monitor['name'] ?? null) ? $monitor['name'] : 'Sonde '.$id;
                $list = array_values(array_filter(
                    is_array($heartbeats[(string) $id] ?? null) ? $heartbeats[(string) $id] : [],
                    fn ($beat) => is_array($beat) && is_int($beat['status'] ?? null) && is_string($beat['time'] ?? null),
                ));
                $last = $list === [] ? null : $list[array_key_last($list)];
                $pings = array_values(array_filter(array_map(fn (array $beat) => $beat['ping'] ?? null, $list), 'is_int'));
                $uptime24 = $uptimes[$id.'_24'] ?? null;

                $monitors[] = [
                    'id' => $id,
                    'name' => $name,
                    'state' => $last === null ? null : (self::STATES[$last['status']] ?? null),
                    'uptime24' => is_int($uptime24) || is_float($uptime24) ? (float) $uptime24 : null,
                    'uptime30' => $this->uptimeOver30Days($id),
                    'ping' => $pings === [] ? null : (int) round(array_sum($pings) / count($pings)),
                    'checkedAt' => $last['time'] ?? null,
                    'message' => is_string($last['msg'] ?? null) ? $last['msg'] : '',
                ];
                array_push($incidents, ...$this->incidents($name, $list));
            }
            $groups[] = ['name' => is_string($group['name'] ?? null) ? $group['name'] : '', 'monitors' => $monitors];
        }

        usort($incidents, fn (array $a, array $b) => strcmp($b['start'], $a['start']));

        return [
            'reachable' => true,
            'groups' => $groups,
            'incidents' => array_slice($incidents, 0, self::INCIDENTS_SHOWN),
            'readAt' => now()->toIso8601String(),
        ];
    }

    /**
     * Les pannes visibles dans les derniers battements que Kuma publie :
     * chaque suite d'états « en panne », avec son début et sa fin.
     *
     * @param  list<array{status: int, time: string, msg?: mixed}>  $beats
     * @return list<array{monitor: string, start: string, end: string|null, message: string}>
     */
    private function incidents(string $monitor, array $beats): array
    {
        $incidents = [];
        $current = null;
        foreach ($beats as $beat) {
            if ($beat['status'] === 0 && $current === null) {
                $current = ['monitor' => $monitor, 'start' => $beat['time'], 'end' => null, 'message' => is_string($beat['msg'] ?? null) ? $beat['msg'] : ''];
            } elseif ($beat['status'] === 1 && $current !== null) {
                $current['end'] = $beat['time'];
                $incidents[] = $current;
                $current = null;
            }
        }
        if ($current !== null) {
            $incidents[] = $current;
        }

        return $incidents;
    }

    /**
     * La page publique ne donne que les 24 dernières heures. Le badge
     * public de Kuma porte la disponibilité sur 720 heures (30 jours).
     */
    private function uptimeOver30Days(int $id): ?float
    {
        try {
            $badge = Http::timeout(self::TIMEOUT_SECONDS)->get($this->apiUrl().'/api/badge/'.$id.'/uptime/720');
        } catch (Throwable) {
            return null;
        }

        if (! $badge->successful() || preg_match_all('/>\s*(\d+(?:\.\d+)?)\s*%\s*</', $badge->body(), $matches) === 0) {
            return null;
        }

        return ((float) end($matches[1])) / 100;
    }

    /**
     * @param  array{reachable: bool, groups: list<array<string, mixed>>, incidents: list<array<string, mixed>>, readAt: string}  $raw
     * @return array{reachable: bool, groups: list<array{name: string, monitors: list<array{id: int, name: string, state: string|null, uptime24: float|null, uptime30: float|null, ping: int|null, checkedAt: Carbon|null, message: string}>}>, incidents: list<array{monitor: string, start: Carbon, end: Carbon|null, message: string}>, readAt: Carbon}
     */
    private function hydrate(array $raw): array
    {
        $time = fn (?string $value) => $value === null ? null : Carbon::parse($value, 'UTC');

        return [
            'reachable' => $raw['reachable'],
            'groups' => array_map(fn (array $group) => [
                'name' => $group['name'],
                'monitors' => array_map(fn (array $monitor) => [...$monitor, 'checkedAt' => $time($monitor['checkedAt'])], $group['monitors']),
            ], $raw['groups']),
            'incidents' => array_map(fn (array $incident) => [
                ...$incident,
                'start' => $time($incident['start']),
                'end' => $time($incident['end']),
            ], $raw['incidents']),
            'readAt' => Carbon::parse($raw['readAt']),
        ];
    }

    /** Adresse interrogée par le serveur : l'adresse interne si elle est donnée. */
    private function apiUrl(): ?string
    {
        return $this->baseUrl('api_url') ?? $this->baseUrl('url');
    }

    private function baseUrl(string $key): ?string
    {
        $value = config('services.status_page.'.$key);

        return is_string($value) && trim($value) !== '' ? rtrim(trim($value), '/') : null;
    }

    private function slug(): string
    {
        $slug = config('services.status_page.slug');

        return is_string($slug) && $slug !== '' ? $slug : 'meriz';
    }
}
