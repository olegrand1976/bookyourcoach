<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messagerie miroir, lots 3 et 4 : envoi par la boîte (signature du club, journal des
 * envois) et dossiers de la boîte retenus pour « Envoyés », « Corbeille » et « Archives ».
 * Voir docs/SPEC_MESSAGERIE_MIROIR.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('club_mailboxes', function (Blueprint $table) {
            // Signature ajoutée sous chaque message envoyé (HTML minimal, assaini).
            $table->text('signature_html')->nullable();
            // Dossiers de la boîte détectés (SPECIAL-USE ou nom connu), chemins IMAP bruts.
            $table->string('sent_folder', 255)->nullable();
            $table->string('trash_folder', 255)->nullable();
            $table->string('archive_folder', 255)->nullable();
        });

        // Journal des envois : qui, quand, quoi (sans le corps du message).
        Schema::create('club_mailbox_sent_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->foreignId('club_mailbox_id')->constrained('club_mailboxes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('source_message_id')->nullable()->constrained('club_mailbox_messages')->nullOnDelete();
            // new | reply | reply_all | forward
            $table->string('kind', 16);
            $table->string('message_id', 500)->nullable();
            $table->string('subject', 500)->nullable();
            $table->json('to_addresses')->nullable();
            $table->json('cc_addresses')->nullable();
            $table->unsignedSmallInteger('attachments_count')->default(0);
            $table->unsignedInteger('size')->nullable();
            // Copie déposée dans le dossier « Envoyés » de la boîte (APPEND).
            $table->boolean('copied_to_sent')->default(false);
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->index(['club_id', 'club_mailbox_id', 'sent_at'], 'club_mailbox_sent_list_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_mailbox_sent_messages');
        Schema::table('club_mailboxes', function (Blueprint $table) {
            $table->dropColumn(['signature_html', 'sent_folder', 'trash_folder', 'archive_folder']);
        });
    }
};
