<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal des rapports de prestations envoyés aux enseignants (écran « Paie » du club).
 *
 * Une ligne par envoi : qui l'a demandé, quand, à quelle adresse, pour quel mois, en quelle version
 * (provisoire ou validé, avec l'instantané lu), et le fichier joint tel qu'envoyé (base64), que
 * l'enseignant retrouve dans son espace. Un renvoi crée une nouvelle ligne : rien n'est écrasé.
 * Types portables MySQL / PostgreSQL / SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_payroll_report_sends', function (Blueprint $table) {
            $table->id();

            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');

            // provisional | validated (fixé à la génération du fichier).
            $table->string('version', 20);
            $table->foreignId('club_payroll_snapshot_id')->nullable()
                ->constrained('club_payroll_snapshots')->nullOnDelete();

            $table->string('recipient_email', 255);
            // Date avant laquelle l'enseignant signale une erreur (facultative, choisie par le club).
            $table->date('deadline')->nullable();

            // pending | sent | failed
            $table->string('status', 20)->default('pending');
            $table->text('error_message')->nullable();

            $table->decimal('total_a_payer', 12, 2)->nullable();
            $table->string('file_name', 255)->nullable();
            $table->longText('file_content')->nullable();

            $table->foreignId('sent_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sent_by_name', 255)->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamp('sent_at')->nullable();

            $table->timestamps();

            $table->index(['club_id', 'year', 'month']);
            $table->index(['teacher_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_payroll_report_sends');
    }
};
