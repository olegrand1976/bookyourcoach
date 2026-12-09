<?php

namespace Tests\Feature\Console;

use App\Mail\TeacherLessonReplacementInvitationMail;
use App\Mail\TeacherLessonReplacementValidationReminderMail;
use App\Models\Club;
use App\Models\CourseType;
use App\Models\Lesson;
use App\Models\LessonReplacement;
use App\Models\Location;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SendLessonReplacementValidationRemindersTest extends TestCase
{
    use RefreshDatabase;

    private const COMMAND = 'lesson-replacements:send-validation-reminders';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        // Mercredi 9 décembre 2026, 08:15 (heure de la relance planifiée).
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 8, 15, 0));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeClub(string $adminEmail): Club
    {
        $club = Club::factory()->create();
        $admin = User::factory()->create(['role' => 'club', 'status' => 'active', 'is_active' => true, 'email' => $adminEmail]);
        DB::table('club_user')->insert([
            'club_id' => $club->id,
            'user_id' => $admin->id,
            'role' => 'owner',
            'is_admin' => true,
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $club;
    }

    private function makeTeacher(string $email): Teacher
    {
        $user = User::factory()->create(['role' => 'teacher', 'status' => 'active', 'is_active' => true, 'email' => $email]);

        return Teacher::factory()->create(['user_id' => $user->id]);
    }

    private function makeReplacement(
        Club $club,
        Teacher $requester,
        Teacher $substitute,
        Carbon $start,
        string $status = 'pending',
        string $lessonStatus = 'confirmed',
        ?Student $student = null,
    ): LessonReplacement {
        $lesson = Lesson::factory()->create([
            'teacher_id' => $requester->id,
            'club_id' => $club->id,
            'student_id' => $student?->id ?? Student::factory()->create()->id,
            'course_type_id' => CourseType::factory()->create()->id,
            'location_id' => Location::factory()->create()->id,
            'start_time' => $start,
            'end_time' => $start->copy()->addHour(),
            'status' => $lessonStatus,
        ]);

        return LessonReplacement::factory()->create([
            'lesson_id' => $lesson->id,
            'original_teacher_id' => $requester->id,
            'replacement_teacher_id' => $substitute->id,
            'status' => $status,
            'responded_at' => null,
        ]);
    }

    private function daysAgo(int $days, int $hour = 18): Carbon
    {
        return now()->copy()->subDays($days)->setTime($hour, 0);
    }

    #[Test]
    public function le_lendemain_du_cours_les_deux_enseignants_de_l_echange_sont_relances(): void
    {
        $club = $this->makeClub('resp-a@example.test');
        $requester = $this->makeTeacher('demandeur@example.test');
        $substitute = $this->makeTeacher('remplacant@example.test');
        $replacement = $this->makeReplacement($club, $requester, $substitute, $this->daysAgo(1));

        $this->artisan(self::COMMAND)->assertSuccessful();

        Mail::assertSent(TeacherLessonReplacementValidationReminderMail::class, 2);
        foreach (['demandeur@example.test', 'remplacant@example.test'] as $to) {
            Mail::assertSent(TeacherLessonReplacementValidationReminderMail::class, function ($mail) use ($to) {
                return $mail->hasTo($to) && ! $mail->isFinal && ! $mail->hasCc('resp-a@example.test');
            });
        }

        $replacement->refresh();
        $this->assertSame(1, $replacement->validation_reminders_count);
        $this->assertNotNull($replacement->last_validation_reminder_at);
    }

    #[Test]
    public function pas_de_doublon_le_meme_jour(): void
    {
        $club = $this->makeClub('resp-a@example.test');
        $this->makeReplacement($club, $this->makeTeacher('d@example.test'), $this->makeTeacher('r@example.test'), $this->daysAgo(1));

        $this->artisan(self::COMMAND)->assertSuccessful();
        Carbon::setTestNow(now()->copy()->setTime(15, 0));
        $this->artisan(self::COMMAND)->assertSuccessful();

        Mail::assertSent(TeacherLessonReplacementValidationReminderMail::class, 2);
    }

    #[Test]
    public function rien_avant_le_lendemain_du_cours(): void
    {
        $club = $this->makeClub('resp-a@example.test');
        $requester = $this->makeTeacher('d@example.test');
        $substitute = $this->makeTeacher('r@example.test');
        // Cours à venir et cours de ce matin : pas encore de relance « validation ».
        $this->makeReplacement($club, $requester, $substitute, now()->copy()->addDays(2));
        $this->makeReplacement($club, $requester, $substitute, now()->copy()->setTime(7, 0));

        $this->artisan(self::COMMAND)->assertSuccessful();

        Mail::assertNotSent(TeacherLessonReplacementValidationReminderMail::class);
    }

    #[Test]
    public function rien_quand_la_reponse_est_definitive_ou_le_cours_annule(): void
    {
        $club = $this->makeClub('resp-a@example.test');
        $requester = $this->makeTeacher('d@example.test');
        $substitute = $this->makeTeacher('r@example.test');
        foreach (['accepted', 'rejected', 'cancelled'] as $status) {
            $this->makeReplacement($club, $requester, $substitute, $this->daysAgo(1), $status);
        }
        $this->makeReplacement($club, $requester, $substitute, $this->daysAgo(1), 'pending', 'cancelled');

        $this->artisan(self::COMMAND)->assertSuccessful();

        Mail::assertNotSent(TeacherLessonReplacementValidationReminderMail::class);
    }

    #[Test]
    public function calendrier_j1_j3_j7_puis_plus_rien_derniere_relance_avec_responsables_en_copie(): void
    {
        $club = $this->makeClub('resp-a@example.test');
        $replacement = $this->makeReplacement(
            $club,
            $this->makeTeacher('d@example.test'),
            $this->makeTeacher('r@example.test'),
            $this->daysAgo(1)
        );
        $start = now()->copy();

        $sentPerDay = [];
        foreach ([0, 1, 2, 3, 4, 5, 6, 7, 10] as $offset) {
            Carbon::setTestNow($start->copy()->addDays($offset));
            Mail::fake();
            $this->artisan(self::COMMAND)->assertSuccessful();
            $sentPerDay[$offset + 1] = Mail::sent(TeacherLessonReplacementValidationReminderMail::class)->count();
            if ($offset + 1 === 7) {
                Mail::assertSent(TeacherLessonReplacementValidationReminderMail::class, function ($mail) {
                    return $mail->isFinal && $mail->hasCc('resp-a@example.test');
                });
            }
        }

        // Clé = jours écoulés depuis le cours ; 2 e-mails (demandeur + remplaçant) par relance.
        $this->assertSame([1 => 2, 2 => 0, 3 => 2, 4 => 0, 5 => 0, 6 => 0, 7 => 2, 8 => 0, 11 => 0], $sentPerDay);
        $this->assertSame(3, $replacement->fresh()->validation_reminders_count);
    }

    #[Test]
    public function un_retard_est_rattrape_en_une_seule_relance(): void
    {
        $club = $this->makeClub('resp-a@example.test');
        $replacement = $this->makeReplacement(
            $club,
            $this->makeTeacher('d@example.test'),
            $this->makeTeacher('r@example.test'),
            $this->daysAgo(10)
        );

        $this->artisan(self::COMMAND)->assertSuccessful();
        Mail::assertSent(TeacherLessonReplacementValidationReminderMail::class, 2);
        Mail::assertSent(TeacherLessonReplacementValidationReminderMail::class, fn ($mail) => $mail->isFinal);
        $this->assertSame(3, $replacement->fresh()->validation_reminders_count);

        Carbon::setTestNow(now()->copy()->addDay());
        Mail::fake();
        $this->artisan(self::COMMAND)->assertSuccessful();
        Mail::assertNotSent(TeacherLessonReplacementValidationReminderMail::class);
    }

    #[Test]
    public function les_cours_trop_anciens_ne_sont_plus_relances(): void
    {
        $club = $this->makeClub('resp-a@example.test');
        $this->makeReplacement($club, $this->makeTeacher('d@example.test'), $this->makeTeacher('r@example.test'), $this->daysAgo(40));

        $this->artisan(self::COMMAND)->assertSuccessful();

        Mail::assertNotSent(TeacherLessonReplacementValidationReminderMail::class);
    }

    #[Test]
    public function un_seul_e_mail_par_enseignant_et_un_e_mail_par_club(): void
    {
        $clubA = $this->makeClub('resp-a@example.test');
        $clubB = $this->makeClub('resp-b@example.test');
        $requester = $this->makeTeacher('d@example.test');
        $substituteA = $this->makeTeacher('ra@example.test');
        $substituteB = $this->makeTeacher('rb@example.test');

        $a1 = $this->makeReplacement($clubA, $requester, $substituteA, $this->daysAgo(7, 10));
        $a2 = $this->makeReplacement($clubA, $requester, $substituteA, $this->daysAgo(7, 14));
        $b1 = $this->makeReplacement($clubB, $requester, $substituteB, $this->daysAgo(7, 10));

        $this->artisan(self::COMMAND)->assertSuccessful();

        // Demandeur : un e-mail club A (2 cours) + un e-mail club B ; remplaçants : un chacun.
        Mail::assertSent(TeacherLessonReplacementValidationReminderMail::class, 4);

        Mail::assertSent(TeacherLessonReplacementValidationReminderMail::class, function ($mail) use ($clubA, $a1, $a2) {
            $ids = $mail->items->map(fn ($i) => $i['replacement']->id)->sort()->values()->all();

            return $mail->hasTo('d@example.test')
                && $mail->club->is($clubA)
                && $ids === collect([$a1->id, $a2->id])->sort()->values()->all()
                && $mail->hasCc('resp-a@example.test')
                && ! $mail->hasCc('resp-b@example.test');
        });
        Mail::assertSent(TeacherLessonReplacementValidationReminderMail::class, function ($mail) use ($clubB, $b1) {
            return $mail->hasTo('d@example.test')
                && $mail->club->is($clubB)
                && $mail->items->map(fn ($i) => $i['replacement']->id)->all() === [$b1->id]
                && $mail->hasCc('resp-b@example.test')
                && ! $mail->hasCc('resp-a@example.test');
        });
        Mail::assertSent(TeacherLessonReplacementValidationReminderMail::class, function ($mail) use ($clubA) {
            return $mail->hasTo('ra@example.test') && $mail->club->is($clubA) && $mail->items->count() === 2;
        });
        Mail::assertNotSent(TeacherLessonReplacementValidationReminderMail::class, function ($mail) use ($clubA) {
            return $mail->hasTo('rb@example.test') && $mail->club->is($clubA);
        });
    }

    #[Test]
    public function le_dry_run_n_envoie_ni_n_enregistre_rien(): void
    {
        $club = $this->makeClub('resp-a@example.test');
        $replacement = $this->makeReplacement($club, $this->makeTeacher('d@example.test'), $this->makeTeacher('r@example.test'), $this->daysAgo(1));

        $this->artisan(self::COMMAND, ['--dry-run' => true])
            ->expectsOutputToContain('[dry-run] Demandes à relancer : 1')
            ->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame(0, (int) $replacement->fresh()->validation_reminders_count);
    }

    #[Test]
    public function le_message_explique_l_enjeu_paie_et_ne_montre_pas_l_eleve(): void
    {
        $club = $this->makeClub('resp-a@example.test');
        $studentUser = User::factory()->create(['name' => 'Eleve Confidentiel']);
        $student = Student::factory()->create(['user_id' => $studentUser->id]);
        $this->makeReplacement($club, $this->makeTeacher('d@example.test'), $this->makeTeacher('r@example.test'), $this->daysAgo(1), 'pending', 'confirmed', $student);

        $this->artisan(self::COMMAND)->assertSuccessful();

        Mail::assertSent(TeacherLessonReplacementValidationReminderMail::class, function ($mail) {
            $html = $mail->render();

            return str_contains($html, 'le calcul de votre paie en sera ralenti')
                && str_contains($html, 'teacher%2Fdashboard%23remplacements-a-valider')
                && ! str_contains($html, 'Eleve Confidentiel')
                && ($mail->hasTo('r@example.test')
                    ? str_contains($html, 'Acceptez si vous avez donné ce cours')
                    : str_contains($html, 'supprimez la demande'));
        });
    }

    #[Test]
    public function l_invitation_au_lancement_met_le_demandeur_en_copie_et_parle_de_la_paie(): void
    {
        $club = $this->makeClub('resp-a@example.test');
        $requester = $this->makeTeacher('d@example.test');
        $substitute = $this->makeTeacher('r@example.test');
        $replacement = $this->makeReplacement($club, $requester, $substitute, now()->copy()->addDays(3));

        app(NotificationService::class)->mailClubAdminsReplacementRequestDigest(
            $club,
            $requester->load('user'),
            $substitute->load('user'),
            'Motif',
            null,
            collect([$replacement->lesson])
        );

        Mail::assertSent(TeacherLessonReplacementInvitationMail::class, function ($mail) {
            return $mail->hasTo('r@example.test')
                && $mail->hasCc('d@example.test')
                && $mail->hasCc('resp-a@example.test')
                && str_contains($mail->render(), 'le calcul de votre paie en sera ralenti');
        });
    }
}
