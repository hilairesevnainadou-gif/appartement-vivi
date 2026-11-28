<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agents d'assistance : l'administrateur désigne les membres de l'équipe qui répondent ; une demande transmise
 * à l'équipe est attribuée automatiquement à un agent en ligne (actif dans l'administration depuis moins de 5 minutes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('agent_assistance')->default(false)->after('actif');
            $table->boolean('assistance_disponible')->default(true)->after('agent_assistance');   // l'agent peut se mettre en pause
            $table->timestamp('vu_admin_le')->nullable()->after('assistance_disponible');          // dernière activité dans l'administration
        });

        Schema::table('conversations_assistance', function (Blueprint $table) {
            $table->timestamp('attribuee_le')->nullable()->after('agent_id');
            $table->index(['agent_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::table('conversations_assistance', function (Blueprint $table) {
            $table->dropIndex(['agent_id', 'statut']);
            $table->dropColumn('attribuee_le');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['agent_assistance', 'assistance_disponible', 'vu_admin_le']);
        });
    }
};
