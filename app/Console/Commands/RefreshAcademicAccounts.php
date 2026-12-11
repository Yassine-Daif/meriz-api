<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AcademicEmailChecker;
use Illuminate\Console\Command;

/**
 * Marque scolaires les comptes dont le domaine vient d'entrer dans la liste.
 *
 * Ne fait que monter : un compte déjà scolaire le reste, et le rôle ne
 * change pas. Passer prof reste une demande de l'utilisateur. Sans
 * --apply, la commande compte et n'écrit rien. Elle affiche des domaines
 * et des nombres, jamais une adresse.
 */
class RefreshAcademicAccounts extends Command
{
    protected $signature = 'academic:refresh {--apply : écrire le marquage (sinon, simulation)}';

    protected $description = 'Marque scolaires les comptes reconnus par la liste des domaines à jour';

    public function handle(AcademicEmailChecker $checker): int
    {
        $apply = (bool) $this->option('apply');
        $byDomain = [];

        User::query()
            ->whereNull('anonymized_at')
            ->where('is_academic', false)
            ->select(['id', 'email'])
            ->chunkById(500, function ($users) use ($checker, $apply, &$byDomain) {
                $ids = [];
                foreach ($users as $user) {
                    if ($checker->isAcademic($user->email)) {
                        $domain = (string) AcademicEmailChecker::domainOf($user->email);
                        $byDomain[$domain] = ($byDomain[$domain] ?? 0) + 1;
                        $ids[] = $user->id;
                    }
                }
                if ($apply && $ids !== []) {
                    User::query()->whereIn('id', $ids)->update(['is_academic' => true]);
                }
            });

        arsort($byDomain);
        $this->table(['Domaine', 'Comptes'], collect($byDomain)->map(fn ($count, $domain) => [$domain, $count])->values()->all());
        $total = array_sum($byDomain);
        $this->info($apply
            ? "{$total} compte(s) marqué(s) scolaire(s)."
            : "{$total} compte(s) à marquer. Rien n'est écrit : relancer avec --apply.");

        return self::SUCCESS;
    }
}
