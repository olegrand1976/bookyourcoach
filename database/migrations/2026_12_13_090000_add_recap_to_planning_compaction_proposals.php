<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Récapitulatif du soir de la proposition de planning : envoyé chaque soir pour le lendemain (même sans changement à
 * proposer) ; ensuite, le calcul ne se refait que si le planning du jour a changé depuis le dernier contrôle.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planning_compaction_proposals', function (Blueprint $table) {
            $table->timestamp('recap_sent_at')->nullable()->after('mailed_at');
            $table->string('checked_planning_fingerprint', 64)->nullable()->after('recap_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('planning_compaction_proposals', function (Blueprint $table) {
            $table->dropColumn(['recap_sent_at', 'checked_planning_fingerprint']);
        });
    }
};
