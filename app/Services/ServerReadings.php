<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * L'état de la machine, lu par PHP sans lancer de commande : /proc pour la
 * charge, la mémoire, la durée de fonctionnement et les processus, et
 * l'espace disque. Hors Linux (Windows en test), chaque relevé vaut null.
 */
class ServerReadings
{
    /** Disque plein au-delà de ce pourcentage. */
    public const DISK_ALERT_PERCENT = 85;

    /** Mémoire basse sous ce pourcentage de mémoire disponible. */
    public const MEMORY_LOW_PERCENT = 10;

    /** Le planificateur passe chaque minute : au-delà, il ne tourne plus. */
    public const SCHEDULER_LATE_MINUTES = 5;

    public const SCHEDULER_KEY = 'monitoring.scheduler-last-run';

    /**
     * Les services suivis, reconnus par le nom ou la ligne de commande de
     * leurs processus.
     */
    public const SERVICES = [
        'nginx' => 'Serveur web (nginx)',
        'php-fpm' => 'PHP (php-fpm)',
        'mariadb' => 'Base de données (MariaDB)',
        'reverb' => 'Temps réel (Reverb)',
        'kuma' => 'Supervision (Uptime Kuma)',
    ];

    public function __construct(
        private readonly string $proc = '/proc',
        private readonly string $disk = '/',
    ) {}

    /** @return array{one: float, five: float, fifteen: float, cpus: int}|null */
    public function load(): ?array
    {
        $line = $this->file('loadavg');
        if ($line === null || preg_match('/^(\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?)/', $line, $m) !== 1) {
            return null;
        }
        $cpuinfo = $this->file('cpuinfo');
        $cpus = $cpuinfo === null ? 0 : preg_match_all('/^processor\s*:/m', $cpuinfo);

        return ['one' => (float) $m[1], 'five' => (float) $m[2], 'fifteen' => (float) $m[3], 'cpus' => max(1, $cpus)];
    }

    /** @return array{total: int, available: int, low: bool}|null en octets. */
    public function memory(): ?array
    {
        $meminfo = $this->file('meminfo');
        if ($meminfo === null
            || preg_match('/^MemTotal:\s+(\d+)\s*kB/m', $meminfo, $total) !== 1
            || preg_match('/^MemAvailable:\s+(\d+)\s*kB/m', $meminfo, $available) !== 1
            || (int) $total[1] === 0) {
            return null;
        }
        $totalBytes = (int) $total[1] * 1024;
        $availableBytes = (int) $available[1] * 1024;

        return [
            'total' => $totalBytes,
            'available' => $availableBytes,
            'low' => $availableBytes * 100 < $totalBytes * self::MEMORY_LOW_PERCENT,
        ];
    }

    /** @return array{total: int, free: int, usedPercent: int, full: bool}|null en octets. */
    public function disk(): ?array
    {
        $total = @disk_total_space($this->disk);
        $free = @disk_free_space($this->disk);
        if ($total === false || $free === false || $total <= 0) {
            return null;
        }
        $used = (int) round(($total - $free) * 100 / $total);

        return ['total' => (int) $total, 'free' => (int) $free, 'usedPercent' => $used, 'full' => $used > self::DISK_ALERT_PERCENT];
    }

    /** Secondes depuis le démarrage de la machine. */
    public function uptime(): ?int
    {
        $line = $this->file('uptime');

        return $line !== null && preg_match('/^(\d+)/', $line, $m) === 1 ? (int) $m[1] : null;
    }

    /**
     * Chaque service suivi : true s'il a au moins un processus. null si
     * /proc n'est pas lisible.
     *
     * @return array<string, bool>|null
     */
    public function services(): ?array
    {
        $entries = is_dir($this->proc) ? @scandir($this->proc) : false;
        if ($entries === false) {
            return null;
        }

        $found = array_fill_keys(array_keys(self::SERVICES), false);
        foreach ($entries as $pid) {
            if (! ctype_digit($pid)) {
                continue;
            }
            $name = trim((string) @file_get_contents($this->proc.'/'.$pid.'/comm'));
            $command = str_replace("\0", ' ', (string) @file_get_contents($this->proc.'/'.$pid.'/cmdline'));

            $found['nginx'] = $found['nginx'] || $name === 'nginx';
            $found['php-fpm'] = $found['php-fpm'] || str_starts_with($name, 'php-fpm');
            $found['mariadb'] = $found['mariadb'] || in_array($name, ['mariadbd', 'mysqld'], true);
            $found['reverb'] = $found['reverb'] || str_contains($command, 'reverb:start');
            $found['kuma'] = $found['kuma'] || $name === 'uptime-kuma';
        }

        return $found;
    }

    /** Dernier passage du planificateur Laravel (tâche de chaque minute). */
    public function schedulerLastRun(): ?Carbon
    {
        $value = Cache::get(self::SCHEDULER_KEY);

        return is_string($value) ? Carbon::parse($value) : null;
    }

    public function schedulerLate(): bool
    {
        $last = $this->schedulerLastRun();

        return $last === null || $last->lt(now()->subMinutes(self::SCHEDULER_LATE_MINUTES));
    }

    /**
     * Ce qui demande un coup d'œil, en phrases. Un relevé absent (hors
     * Linux) n'est pas un problème.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];
        $disk = $this->disk();
        $memory = $this->memory();
        $load = $this->load();
        $services = $this->services();

        if ($disk !== null && $disk['full']) {
            $problems[] = 'Disque rempli à '.$disk['usedPercent'].' %.';
        }
        if ($memory !== null && $memory['low']) {
            $problems[] = 'Mémoire disponible sous '.self::MEMORY_LOW_PERCENT.' %.';
        }
        if ($load !== null && $load['five'] > $load['cpus']) {
            $problems[] = 'Charge du serveur au-dessus du nombre de processeurs.';
        }
        foreach ($services ?? [] as $key => $running) {
            if (! $running) {
                $problems[] = 'Service arrêté : '.self::SERVICES[$key].'.';
            }
        }
        if ($services !== null && $this->schedulerLate()) {
            $problems[] = 'Le planificateur n’est pas passé depuis plus de '.self::SCHEDULER_LATE_MINUTES.' minutes.';
        }

        return $problems;
    }

    private function file(string $name): ?string
    {
        $path = $this->proc.'/'.$name;
        $content = is_readable($path) ? @file_get_contents($path) : false;

        return $content === false ? null : $content;
    }
}
