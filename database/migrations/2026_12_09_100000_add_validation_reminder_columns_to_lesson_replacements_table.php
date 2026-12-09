<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Relances « réponse définitive à valider » (cours passé, demande de remplacement toujours en attente).
 * Voir App\Services\LessonReplacementValidationReminderService.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lesson_replacements')) {
            return;
        }

        Schema::table('lesson_replacements', function (Blueprint $table) {
            if (! Schema::hasColumn('lesson_replacements', 'validation_reminders_count')) {
                $table->unsignedTinyInteger('validation_reminders_count')->default(0);
            }
            if (! Schema::hasColumn('lesson_replacements', 'last_validation_reminder_at')) {
                $table->timestamp('last_validation_reminder_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('lesson_replacements')) {
            return;
        }

        Schema::table('lesson_replacements', function (Blueprint $table) {
            if (Schema::hasColumn('lesson_replacements', 'last_validation_reminder_at')) {
                $table->dropColumn('last_validation_reminder_at');
            }
            if (Schema::hasColumn('lesson_replacements', 'validation_reminders_count')) {
                $table->dropColumn('validation_reminders_count');
            }
        });
    }
};
