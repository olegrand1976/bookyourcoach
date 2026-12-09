<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mois de paie validés par le club (décision Q378 = b du 09/12/2026) : instantané du rapport
 * figé en base, relu tel quel ensuite au lieu d'être recalculé.
 *
 * Une ligne par validation. La dévalidation ne supprime rien : la ligne passe en historique
 * (is_current = NULL) avec qui, quand et pourquoi. L'unicité (club_id, year, month, is_current)
 * ne garde qu'un instantané en vigueur par mois (true) et autorise autant d'historiques
 * que nécessaire (NULL est distinct de NULL dans un index unique, MySQL comme SQLite).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_payroll_snapshots', function (Blueprint $table) {
            $table->id();

            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            // true = instantané en vigueur ; NULL = dévalidé (historique).
            $table->boolean('is_current')->nullable();

            // Version des règles de calcul au moment de la validation.
            $table->string('calculation_version', 32);

            $table->unsignedInteger('teachers_count')->default(0);
            $table->decimal('total_commissions_dcl', 12, 2)->default(0);
            $table->decimal('total_commissions_ndcl', 12, 2)->default(0);
            $table->decimal('total_a_payer', 12, 2)->default(0);

            // Statistiques de la liste des mois (lues sans charger le détail).
            $table->json('statistics');
            // Détail figé : rapport par enseignant, lignes, abonnements sans enseignant (A8),
            // paiements par enseignant (fenêtre « Modifier les paiements »).
            $table->json('payload');

            $table->foreignId('validated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('validated_by_name', 255)->nullable();
            $table->timestamp('validated_at')->useCurrent();
            // password | totp
            $table->string('validation_confirmation_method', 20);

            $table->foreignId('revoked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoked_by_name', 255)->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->string('revocation_confirmation_method', 20)->nullable();

            $table->timestamps();

            $table->unique(['club_id', 'year', 'month', 'is_current'], 'club_payroll_snapshots_current_unique');
            $table->index(['club_id', 'year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_payroll_snapshots');
    }
};
