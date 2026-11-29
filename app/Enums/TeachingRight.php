<?php

namespace App\Enums;

/**
 * Droits qu'un prof responsable accorde à un co-prof. Lire la classe n'en
 * fait pas partie : un co-prof voit tout.
 */
enum TeachingRight: string
{
    case Grade = 'grade';
    case Assign = 'assign';
    case Students = 'students';
    case Library = 'library';

    public function column(): string
    {
        return 'can_'.$this->value;
    }
}
