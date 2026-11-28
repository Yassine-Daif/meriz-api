<?php

use App\Models\ContactMessage;
use Illuminate\Support\Facades\Schedule;

// Supprime les jetons d'accès expirés depuis plus de 24 heures.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Supprime les messages de contact de plus de 12 mois (ContactMessage).
Schedule::command('model:prune', ['--model' => [ContactMessage::class]])->daily();
