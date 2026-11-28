<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Les totaux d'une journée, en heure de Paris. Aucune donnée individuelle.
 *
 * Écrit chaque nuit par meriz:daily-stats, lu par les pages Croissance et Usage.
 *
 * @property Carbon $day
 * @property int|null $active_day
 * @property int|null $active_week
 * @property int|null $active_month
 * @property int|null $docs_inheritance
 * @property int|null $docs_relative
 * @property int|null $docs_cif
 * @property int|null $docs_reviewed
 * @property int|null $exams_started
 * @property int|null $exercises_opened
 */
#[Fillable([
    'day', 'signups', 'signups_student', 'signups_teacher', 'verified_signups',
    'active_day', 'active_week', 'active_month', 'active_web', 'active_desktop',
    'documents_created', 'submissions',
    'docs_inheritance', 'docs_relative', 'docs_cif', 'docs_reviewed', 'exams_started', 'exercises_opened',
])]
class DailyStat extends Model
{
    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d'];
    }
}
