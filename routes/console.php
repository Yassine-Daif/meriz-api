<?php

use App\Models\ContactMessage;
use App\Services\ServerReadings;
use App\Support\StatsCalendar;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Supprime les jetons d'accès expirés depuis plus de 24 heures.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Supprime les messages de contact de plus de 12 mois (ContactMessage).
Schedule::command('model:prune', ['--model' => [ContactMessage::class]])->daily();

// Les totaux de la veille pour l'admin, juste après minuit à Paris, puis la
// purge des jours d'activité de plus de 35 jours (DailyStatsBuilder).
Schedule::command('meriz:daily-stats')->dailyAt('00:15')->timezone(StatsCalendar::TIMEZONE);

// Un battement par minute : la page Monitoring voit si le planificateur
// tourne encore (ServerReadings::schedulerLate).
Schedule::call(fn () => Cache::forever(ServerReadings::SCHEDULER_KEY, now()->toIso8601String()))
    ->everyMinute()
    ->name('battement-planificateur');
