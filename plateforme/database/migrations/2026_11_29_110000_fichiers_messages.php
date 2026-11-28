<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fichier joint aux messages d'assistance et de la messagerie interne (disque privé, voir App\Support\PieceJointe). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['messages_assistance', 'messages_internes'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('fichier_chemin')->nullable()->after('texte');
                $t->string('fichier_nom', 150)->nullable()->after('fichier_chemin');
                $t->string('fichier_type', 120)->nullable()->after('fichier_nom');
                $t->unsignedInteger('fichier_taille')->nullable()->after('fichier_type');
            });
        }
    }

    public function down(): void
    {
        foreach (['messages_assistance', 'messages_internes'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['fichier_chemin', 'fichier_nom', 'fichier_type', 'fichier_taille']));
        }
    }
};
