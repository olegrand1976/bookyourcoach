<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proposition de planning de la veille (Q593, Q594) : échanges de moniteurs à heure égale pour réduire l'attente payée.
 * Le plafond de changements par jour est réglé par le club (0 = pas de proposition).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('clubs', 'planning_compaction_max_changes')) {
            Schema::table('clubs', function (Blueprint $table) {
                $table->unsignedTinyInteger('planning_compaction_max_changes')->default(3);
            });
        }

        if (! Schema::hasTable('planning_compaction_proposals')) {
            Schema::create('planning_compaction_proposals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('club_id')->constrained()->cascadeOnDelete();
                $table->date('lesson_date');
                // proposed | no_gain | too_complex — recalculée sur le planning actuel à chaque passage
                $table->string('status', 32);
                $table->unsignedTinyInteger('max_changes');
                $table->unsignedInteger('lessons_count')->default(0);
                // Chiffre d'affaires des cours du jour (inchangé par la proposition) et coût des moniteurs avant / après
                $table->decimal('revenue_amount', 10, 2)->default(0);
                $table->decimal('current_lessons_pay_amount', 10, 2)->default(0);
                $table->unsignedInteger('current_gap_minutes')->default(0);
                $table->decimal('current_gap_amount', 10, 2)->default(0);
                $table->decimal('proposed_lessons_pay_amount', 10, 2)->default(0);
                $table->unsignedInteger('proposed_gap_minutes')->default(0);
                $table->decimal('proposed_gap_amount', 10, 2)->default(0);
                // Changements en attente : [{lesson_id, start_time, end_time, from_teacher_id, to_teacher_id, group, group_*}]
                $table->json('reassignments');
                // Effet par moniteur avant / après : [{teacher_id, before, after}]
                $table->json('teacher_effects')->nullable();
                // Décisions du club, conservées d'un recalcul à l'autre
                $table->json('rejected_lesson_ids')->nullable();
                $table->json('applied_lesson_ids')->nullable();
                $table->timestamp('computed_at')->nullable();
                // Dernière proposition envoyée par e-mail : un nouvel e-mail seulement si elle change
                $table->string('mailed_fingerprint', 64)->nullable();
                $table->unsignedSmallInteger('mail_count')->default(0);
                $table->timestamp('mailed_at')->nullable();
                $table->timestamp('applied_at')->nullable();
                $table->foreignId('applied_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['club_id', 'lesson_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('planning_compaction_proposals');

        if (Schema::hasColumn('clubs', 'planning_compaction_max_changes')) {
            Schema::table('clubs', function (Blueprint $table) {
                $table->dropColumn('planning_compaction_max_changes');
            });
        }
    }
};
