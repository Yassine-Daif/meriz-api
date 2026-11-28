<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Les totaux d'une journée, en heure de Paris. Aucune donnée individuelle.
 *
 * Écrit chaque nuit par meriz:daily-stats, lu par la page Croissance.
 *
 * @property Carbon $day
 * @property int|null $active_day
 * @property int|null $active_week
 * @property int|null $active_month
 */
#[Fillable([
    'day', 'signups', 'signups_student', 'signups_teacher', 'verified_signups',
    'active_day', 'active_week', 'active_month', 'active_web', 'active_desktop',
    'documents_created', 'submissions',
])]
class DailyStat extends Model
{
    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d'];
    }
}
