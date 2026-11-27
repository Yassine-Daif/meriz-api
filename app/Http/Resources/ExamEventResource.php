<?php

namespace App\Http\Resources;

use App\Models\ExamEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une ligne du journal d'examen, lue par le prof. La personne est rendue en
 * profil public, jamais avec son email de connexion.
 *
 * @mixin ExamEvent
 */
class ExamEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'source' => $this->source,
            'details' => $this->details,
            'occurred_at' => $this->occurred_at->toIso8601String(),
            'user' => new PublicProfileResource($this->user),
        ];
    }
}
