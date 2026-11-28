<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceWindow;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * L'état du service, lu par l'application toutes les quelques minutes :
 * la version minimale acceptée, et la maintenance en cours ou annoncée.
 *
 * Public et sans compte : l'écran de maintenance doit pouvoir le lire.
 * La route reste ouverte pendant `php artisan down` (voir bootstrap/app.php).
 */
class ServiceStatusController extends Controller
{
    public function __invoke(): JsonResponse
    {
        // Toute une classe peut lire en même temps : la base n'est lue
        // qu'une fois par demi-minute.
        $window = Cache::remember(MaintenanceWindow::CACHE_KEY, 30, function () {
            $upcoming = MaintenanceWindow::upcoming();

            return $upcoming === null ? null : [
                'message' => $upcoming->message,
                'starts_at' => $upcoming->starts_at->toIso8601String(),
                'ends_at' => $upcoming->ends_at?->toIso8601String(),
            ];
        });

        return response()->json([
            'minimum_version' => config('clients.minimum_version'),
            'legacy_clients_until' => config('clients.legacy_until'),
            'maintenance' => [
                // En cours seulement quand le serveur est vraiment fermé :
                // une fenêtre commencée sur un serveur ouvert reste une annonce.
                'active' => app()->isDownForMaintenance(),
                'message' => $window['message'] ?? null,
                'starts_at' => $window['starts_at'] ?? null,
                'ends_at' => $window['ends_at'] ?? null,
            ],
        ]);
    }
}
