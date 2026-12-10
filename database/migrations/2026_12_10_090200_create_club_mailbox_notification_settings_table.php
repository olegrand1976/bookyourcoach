<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications des nouveaux e-mails de la boîte commune : réglage par responsable
 * (cloche, e-mail jamais / immédiat regroupé / récapitulatif quotidien) et curseur
 * anti-doublon. Ouvre aussi le type des notifications de la cloche (enum figé à 5
 * valeurs) : chaîne + règle côté application, comme le veut le chantier PostgreSQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_mailbox_notification_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('in_app')->default(true);
            // never | immediate | daily
            $table->string('email_frequency', 16)->default('never');
            // Plus grand identifiant d'e-mail copié déjà signalé par e-mail (anti-doublon).
            $table->unsignedBigInteger('last_emailed_message_id')->default(0);
            $table->timestamp('last_emailed_at')->nullable();
            $table->timestamps();

            $table->unique(['club_id', 'user_id'], 'club_mailbox_notification_settings_unique');
        });

        // notifications.type : enum → chaîne. Sur PostgreSQL, l'enum est une contrainte CHECK
        // (schéma de base du chantier PostgreSQL) que le changement de type ne retire pas.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE notifications DROP CONSTRAINT IF EXISTS notifications_type_check');
        }
        Schema::table('notifications', function (Blueprint $table) {
            $table->string('type', 64)->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_mailbox_notification_settings');
        // Le type des notifications reste une chaîne : revenir à l'enum effacerait les
        // notifications de la boîte e-mail.
    }
};
