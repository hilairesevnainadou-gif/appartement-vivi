<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Décision du 01/12/2026 : VIVI se rémunère en règle générale par une commission sur chaque retrait ;
 * l'abonnement devient une option que le propriétaire choisit s'il le souhaite.
 * Sans valeur enregistrée, config/vivi.php donne déjà « commission » : on ne corrige que la valeur
 * enregistrée dans Paramètres. Les propriétaires dont une formule est en cours la gardent jusqu'à son terme
 * (ModeleEconomique::modele) ; les exceptions de la fiche d'un propriétaire (users.modele_economique) ne changent pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('parametres')->where('cle', 'modele_defaut')->update(['valeur' => json_encode('commission'), 'updated_at' => now()]);
        Cache::forget('vivi.parametres');
    }

    public function down(): void
    {
        DB::table('parametres')->where('cle', 'modele_defaut')->update(['valeur' => json_encode('abonnement'), 'updated_at' => now()]);
        Cache::forget('vivi.parametres');
    }
};
