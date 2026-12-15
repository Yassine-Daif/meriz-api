<?php

namespace App\Http\Controllers;

use App\Models\Sponsor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * L'annonce du moment, lue sans compte par meriz.fr et l'appli.
 *
 * Aucun cookie, aucune donnée de visiteur : seulement deux totaux par jour,
 * les affichages (show) et les clics (go).
 */
class SponsorController extends Controller
{
    public function show(): JsonResponse
    {
        $sponsor = Sponsor::query()->active()->orderBy('starts_on')->first();

        if (! $sponsor) {
            return response()->json(['sponsor' => null]);
        }

        $sponsor->record('views');

        return response()->json(['sponsor' => [
            'id' => $sponsor->id,
            'advertiser' => $sponsor->advertiser,
            'title' => $sponsor->title,
            'text' => $sponsor->text,
            'image_url' => $sponsor->image_path ? url("/api/sponsor/{$sponsor->id}/image") : null,
            'click_url' => url("/api/sponsor/{$sponsor->id}/go"),
        ]]);
    }

    public function image(Sponsor $sponsor): Response
    {
        $disk = Storage::disk(Sponsor::IMAGE_DISK);
        abort_unless($sponsor->image_path && $disk->exists($sponsor->image_path), 404);

        return $disk->response($sponsor->image_path, null, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function go(Sponsor $sponsor): RedirectResponse
    {
        $sponsor->record('clicks');

        return redirect()->away($sponsor->url);
    }
}
