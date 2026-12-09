<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messagerie miroir, lot 1 (lecture) : boîte e-mail commune du club et copie de sa
 * boîte de réception. Voir docs/SPEC_MESSAGERIE_MIROIR.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_mailboxes', function (Blueprint $table) {
            $table->id();
            // Une boîte commune par club pour le lot 1.
            $table->foreignId('club_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('email_address', 320);
            $table->string('imap_host', 255);
            $table->unsignedSmallInteger('imap_port')->default(993);
            $table->string('imap_encryption', 16)->default('ssl');
            $table->string('username', 320);
            // Chiffré par l'application (Crypt, APP_KEY) : jamais renvoyé ni journalisé.
            $table->text('password');
            $table->string('status', 32)->default('never_synced');
            $table->string('last_error', 500)->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            // Curseur de la synchro incrémentale (dossier INBOX).
            $table->unsignedBigInteger('uid_validity')->nullable();
            $table->unsignedBigInteger('last_uid')->default(0);
            $table->timestamp('sync_since')->nullable();
            $table->foreignId('connected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();
        });

        Schema::create('club_mailbox_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->foreignId('club_mailbox_id')->constrained('club_mailboxes')->cascadeOnDelete();
            $table->string('folder', 64)->default('INBOX');
            $table->unsignedBigInteger('uid_validity');
            $table->unsignedBigInteger('uid');
            $table->string('message_id', 500)->nullable();
            $table->string('subject', 500)->nullable();
            $table->string('from_email', 320)->nullable();
            $table->string('from_name', 255)->nullable();
            $table->json('to_addresses')->nullable();
            $table->json('cc_addresses')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->string('snippet', 255)->nullable();
            $table->mediumText('body_text')->nullable();
            // HTML déjà assaini à l'enregistrement (et de nouveau à la lecture).
            $table->mediumText('body_html')->nullable();
            $table->boolean('body_truncated')->default(false);
            $table->json('attachments')->nullable();
            $table->unsignedInteger('size')->nullable();
            // État local (activibe) : ouvrir un e-mail ne le marque pas lu dans la boîte.
            $table->timestamp('read_at')->nullable();
            $table->foreignId('read_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['club_mailbox_id', 'uid_validity', 'uid'], 'club_mailbox_messages_uid_unique');
            $table->index(['club_id', 'club_mailbox_id', 'received_at'], 'club_mailbox_messages_list_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_mailbox_messages');
        Schema::dropIfExists('club_mailboxes');
    }
};
