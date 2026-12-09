<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messagerie miroir, lot 2 (métier) : statut, attribution, note et rattachements d'un
 * e-mail, connus d'activibe seulement (la boîte ne les connaît pas). Plus les en-têtes
 * utiles à la réponse (lot 3) : Reply-To et References. Voir docs/SPEC_MESSAGERIE_MIROIR.md.
 *
 * Constructeur de schéma seulement (MySQL, PostgreSQL, SQLite).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('club_mailbox_messages', function (Blueprint $table) {
            // todo (à traiter) | in_progress (en cours) | done (traité) ; règle de validation côté API.
            $table->string('status', 16)->default('todo');
            $table->timestamp('status_changed_at')->nullable();
            $table->foreignId('status_changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('note_updated_at')->nullable();
            $table->foreignId('note_updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('lesson_id')->nullable()->constrained('lessons')->nullOnDelete();
            // Réponse envoyée depuis activibe (lot 3).
            $table->timestamp('answered_at')->nullable();
            $table->foreignId('answered_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            // En-têtes de fil, pour répondre (lot 3).
            $table->json('reply_to_addresses')->nullable();
            $table->text('references_header')->nullable();

            $table->index(['club_mailbox_id', 'status'], 'club_mailbox_messages_status_index');
            $table->index(['club_mailbox_id', 'assigned_user_id'], 'club_mailbox_messages_assigned_index');
        });
    }

    public function down(): void
    {
        Schema::table('club_mailbox_messages', function (Blueprint $table) {
            $table->dropIndex('club_mailbox_messages_status_index');
            $table->dropIndex('club_mailbox_messages_assigned_index');
            $table->dropConstrainedForeignId('status_changed_by_user_id');
            $table->dropConstrainedForeignId('assigned_user_id');
            $table->dropConstrainedForeignId('note_updated_by_user_id');
            $table->dropConstrainedForeignId('student_id');
            $table->dropConstrainedForeignId('lesson_id');
            $table->dropConstrainedForeignId('answered_by_user_id');
            $table->dropColumn([
                'status', 'status_changed_at', 'assigned_at', 'note', 'note_updated_at', 'answered_at',
                'reply_to_addresses', 'references_header',
            ]);
        });
    }
};
