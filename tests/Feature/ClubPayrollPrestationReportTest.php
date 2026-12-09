<?php

namespace Tests\Feature;

use App\Mail\TeacherPrestationReportMail;
use App\Models\Club;
use App\Models\ClubPayrollReportSend;
use App\Models\CourseType;
use App\Models\Lesson;
use App\Models\LessonReplacement;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ClubPayrollSnapshotService;
use App\Services\TeacherPrestationReportXlsx;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Rapport de prestations à contrôler, par enseignant et par mois (fichier xlsx), téléchargement
 * par le club, envoi par e-mail avec journal, espace enseignant.
 *
 * Données fictives uniquement. Mois de référence : novembre 2025 (mois terminé).
 */
class ClubPayrollPrestationReportTest extends TestCase
{
    use RefreshDatabase;

    private User $clubUser;

    private Club $club;

    private Teacher $teacher;

    private User $teacherUser;

    private CourseType $courseType;

    private Student $student;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        [$this->clubUser, $this->club] = $this->clubWithAdmin('Club Fictif A', 'contact@club-a.example.test');
        [$this->teacher, $this->teacherUser] = $this->teacherInClub($this->club, 'Ens', 'Un', 'ens.un@example.test', 30.00);
        $this->courseType = CourseType::factory()->create(['name' => 'Cours particulier', 'duration_minutes' => 60, 'price' => 0]);
        $this->student = Student::factory()->create([
            'user_id' => User::factory()->create([
                'role' => 'student',
                'first_name' => 'Élève',
                'last_name' => 'Fictif',
                'email' => 'eleve.fictif@example.test',
                'phone' => '+32400000000',
            ])->id,
            'club_id' => $this->club->id,
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array{0: User, 1: Club}
     */
    private function clubWithAdmin(string $name, ?string $email = null, bool $isAdmin = true): array
    {
        $user = User::factory()->create(['role' => 'club']);
        $club = Club::factory()->create(['name' => $name] + ($email !== null ? ['email' => $email] : []));
        $club->users()->attach($user->id, ['is_admin' => $isAdmin, 'role' => $isAdmin ? 'admin' : 'member']);

        return [$user, $club];
    }

    /**
     * @return array{0: Teacher, 1: User}
     */
    private function teacherInClub(Club $club, string $first, string $last, string $email, float $rate): array
    {
        $user = User::factory()->create(['role' => 'teacher', 'first_name' => $first, 'last_name' => $last, 'email' => $email]);
        $teacher = Teacher::factory()->create(['user_id' => $user->id, 'hourly_rate' => 0]);
        $club->teachers()->attach($teacher->id, ['hourly_rate' => $rate, 'is_active' => true, 'joined_at' => now()]);

        return [$teacher, $user];
    }

    private function lesson(string $start, string $end, array $attrs = []): Lesson
    {
        return Lesson::factory()->create(array_merge([
            'club_id' => $this->club->id,
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'course_type_id' => $this->courseType->id,
            'start_time' => Carbon::parse($start),
            'end_time' => Carbon::parse($end),
            'status' => 'confirmed',
            'price' => 25.00,
            'montant' => null,
            'date_paiement' => null,
            'est_legacy' => false,
            'notes' => null,
        ], $attrs));
    }

    private function asUser(User $user): self
    {
        return $this->actingAs($user, 'sanctum');
    }

    private function load(string $binary): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'test_prestations_');
        file_put_contents($path, $binary);
        $this->tempFiles[] = $path;

        return IOFactory::load($path);
    }

    /** Valeurs de la colonne H (libellés des totaux) → colonne J (montant). */
    private function totalsByLabel(Spreadsheet $book): array
    {
        $sheet = $book->getSheetByName(TeacherPrestationReportXlsx::SHEET_TITLE);
        $totals = [];
        foreach ($sheet->getRowIterator() as $row) {
            $r = $row->getRowIndex();
            $label = (string) $sheet->getCell('H'.$r)->getValue();
            if ($r > TeacherPrestationReportXlsx::HEADER_ROW && $label !== '') {
                $totals[$label] = $sheet->getCell('J'.$r)->getValue();
            }
        }

        return $totals;
    }

    private function allText(Spreadsheet $book): string
    {
        $text = '';
        foreach ($book->getActiveSheet()->toArray(null, false, false) as $row) {
            $text .= implode('|', array_map('strval', $row))."\n";
        }

        return $text;
    }

    #[Test]
    public function le_fichier_reprend_les_lignes_et_le_total_de_l_ecran_paie(): void
    {
        // 10:00-11:00 et 11:30-12:00 à 30 €/h : 30 € + 15 € de cours, 30 min d'attente = 15 €.
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');
        $this->lesson('2025-11-10 11:30:00', '2025-11-10 12:00:00');

        $screen = $this->asUser($this->clubUser)->getJson('/api/club/payroll/reports/2025/11')->assertOk();
        $screenTotal = (float) $screen->json('data.report.'.$this->teacher->id.'.total_a_payer');
        $this->assertEquals(60.0, $screenTotal);

        $response = $this->asUser($this->clubUser)
            ->get("/api/club/payroll/reports/2025/11/prestations/{$this->teacher->id}/xlsx")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('prestations_2025-11_ens-un.xlsx', (string) $response->headers->get('Content-Disposition'));

        $book = $this->load($response->getContent());
        $sheet = $book->getSheetByName(TeacherPrestationReportXlsx::SHEET_TITLE);
        $this->assertNotNull($sheet);

        // En-tête
        $this->assertSame('Club Fictif A', $sheet->getCell('B2')->getValue());
        $this->assertSame('Ens Un', $sheet->getCell('B3')->getValue());
        $this->assertSame('Novembre 2025', $sheet->getCell('G2')->getValue());
        $this->assertSame('Provisoire (mois non validé)', $sheet->getCell('G3')->getValue());
        $this->assertSame(TeacherPrestationReportXlsx::COLUMNS, array_slice($sheet->rangeToArray('A6:K6')[0], 0, 11));

        // Lignes : cours, attente, cours (ordre chronologique, valeurs typées)
        $first = TeacherPrestationReportXlsx::HEADER_ROW + 1;
        $this->assertSame('10/11/2025', $sheet->getCell('A'.$first)->getFormattedValue());
        $this->assertSame('10:00', $sheet->getCell('B'.$first)->getFormattedValue());
        $this->assertSame('11:00', $sheet->getCell('C'.$first)->getFormattedValue());
        $this->assertEquals(60, $sheet->getCell('D'.$first)->getValue());
        $this->assertSame('Cours', $sheet->getCell('E'.$first)->getValue());
        $this->assertSame('Cours particulier', $sheet->getCell('F'.$first)->getValue());
        $this->assertSame('Élève Fictif', $sheet->getCell('G'.$first)->getValue());
        $this->assertEquals(30.0, $sheet->getCell('I'.$first)->getValue());
        $this->assertEquals(30.0, $sheet->getCell('J'.$first)->getValue());

        $this->assertSame('Attente entre cours', $sheet->getCell('E'.($first + 1))->getValue());
        $this->assertSame('11:00', $sheet->getCell('B'.($first + 1))->getFormattedValue());
        $this->assertSame('11:30', $sheet->getCell('C'.($first + 1))->getFormattedValue());
        $this->assertEquals(30, $sheet->getCell('D'.($first + 1))->getValue());
        $this->assertEquals(15.0, $sheet->getCell('J'.($first + 1))->getValue());
        $this->assertEquals(15.0, $sheet->getCell('J'.($first + 2))->getValue());

        // Totaux identiques à l'écran
        $totals = $this->totalsByLabel($book);
        $this->assertEquals($screenTotal, $totals['Total à payer']);
        $this->assertEquals(45.0, $totals['Cours (2)']);
        $this->assertEquals(15.0, $totals['Attente entre cours']);

        // Mise en forme : en-tête figé, A4 paysage, une page de large
        $this->assertSame('A7', $sheet->getFreezePane());
        $this->assertSame(PageSetup::ORIENTATION_LANDSCAPE, $sheet->getPageSetup()->getOrientation());
        $this->assertSame(PageSetup::PAPERSIZE_A4, $sheet->getPageSetup()->getPaperSize());
        $this->assertSame(1, $sheet->getPageSetup()->getFitToWidth());

        // Zone « À contrôler », aucune donnée de contact d'élève
        $text = $this->allText($book);
        $this->assertStringContainsString('À contrôler', $text);
        $this->assertStringContainsString('signalez-le au club Club Fictif A (contact@club-a.example.test)', $text);
        $this->assertStringNotContainsString('eleve.fictif@example.test', $text);
        $this->assertStringNotContainsString('+32400000000', $text);
    }

    #[Test]
    public function un_mois_valide_est_lu_depuis_l_instantane(): void
    {
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');
        app(ClubPayrollSnapshotService::class)->validate($this->club->id, 2025, 11, $this->clubUser, 'totp');

        // Après validation : tarif changé et nouveau cours. Le fichier garde le mois figé (30 €).
        $this->club->teachers()->updateExistingPivot($this->teacher->id, ['hourly_rate' => 50.00]);
        $this->lesson('2025-11-12 10:00:00', '2025-11-12 11:00:00');

        $binary = $this->asUser($this->clubUser)
            ->get("/api/club/payroll/reports/2025/11/prestations/{$this->teacher->id}/xlsx")
            ->assertOk()
            ->getContent();
        $book = $this->load($binary);
        $sheet = $book->getActiveSheet();

        $this->assertStringStartsWith('Validé le ', (string) $sheet->getCell('G3')->getValue());
        $this->assertEquals(30.0, $this->totalsByLabel($book)['Total à payer']);
        $this->assertEquals(30.0, $sheet->getCell('I'.(TeacherPrestationReportXlsx::HEADER_ROW + 1))->getValue());
        $this->assertSame('', (string) $sheet->getCell('E'.(TeacherPrestationReportXlsx::HEADER_ROW + 2))->getValue());
    }

    #[Test]
    public function remplacement_et_cours_non_paye_apparaissent_dans_le_fichier(): void
    {
        [$original] = $this->teacherInClub($this->club, 'Ens', 'Deux', 'ens.deux@example.test', 30.00);
        $replaced = $this->lesson('2025-11-14 09:00:00', '2025-11-14 10:00:00');
        LessonReplacement::factory()->create([
            'lesson_id' => $replaced->id,
            'original_teacher_id' => $original->id,
            'replacement_teacher_id' => $this->teacher->id,
            'status' => 'accepted',
        ]);
        $this->lesson('2025-11-20 09:00:00', '2025-11-20 10:00:00', ['notes' => '[NON PAYÉ] Cours d\'essai offert']);

        $book = $this->load($this->asUser($this->clubUser)
            ->get("/api/club/payroll/reports/2025/11/prestations/{$this->teacher->id}/xlsx")
            ->assertOk()
            ->getContent());
        $text = $this->allText($book);

        $this->assertStringContainsString('Remplacement de Ens Deux', $text);
        $this->assertStringContainsString('Cours non comptés dans la paie', $text);
        $this->assertStringContainsString('Cours d\'essai offert', $text);
        $this->assertEquals(30.0, $this->totalsByLabel($book)['Total à payer']);
    }

    #[Test]
    public function cloisonnement_entre_clubs_et_admin_requis(): void
    {
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');
        [$otherAdmin, $otherClub] = $this->clubWithAdmin('Club Fictif B');
        [$otherTeacher] = $this->teacherInClub($otherClub, 'Ens', 'Autre', 'ens.autre@example.test', 40.00);
        Lesson::factory()->create([
            'club_id' => $otherClub->id,
            'teacher_id' => $otherTeacher->id,
            'course_type_id' => $this->courseType->id,
            'start_time' => Carbon::parse('2025-11-10 10:00:00'),
            'end_time' => Carbon::parse('2025-11-10 11:00:00'),
            'status' => 'confirmed',
            'price' => 25,
            'est_legacy' => false,
        ]);

        // Le club B ne voit ni ne télécharge l'enseignant du club A.
        $this->asUser($otherAdmin)->get("/api/club/payroll/reports/2025/11/prestations/{$this->teacher->id}/xlsx")->assertNotFound();
        $ids = collect($this->asUser($otherAdmin)->getJson('/api/club/payroll/reports/2025/11/prestations')
            ->assertOk()->json('data.teachers'))->pluck('teacher_id')->all();
        $this->assertSame([$otherTeacher->id], $ids);
        $this->asUser($otherAdmin)->postJson('/api/club/payroll/reports/2025/11/prestations/send', ['teacher_ids' => [$this->teacher->id]])
            ->assertStatus(422)
            ->assertJsonPath('data.unknown_teacher_ids', [$this->teacher->id]);

        // Membre non admin du club A, enseignant : refusés.
        [$member] = $this->clubWithAdmin('Club Fictif C', null, false);
        $this->club->users()->attach($member->id, ['is_admin' => false, 'role' => 'member']);
        $this->asUser($member)->getJson('/api/club/payroll/reports/2025/11/prestations')->assertForbidden();
        $this->asUser($this->teacherUser)->getJson('/api/club/payroll/reports/2025/11/prestations')->assertForbidden();

        // Zip du club A : uniquement ses enseignants.
        $zipResponse = $this->asUser($this->clubUser)->get('/api/club/payroll/reports/2025/11/prestations/zip')->assertOk();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($zipResponse->baseResponse->getFile()->getPathname()));
        $this->assertSame(1, $zip->numFiles);
        $this->assertSame('prestations_2025-11_ens-un.xlsx', $zip->getNameIndex(0));
        $book = $this->load((string) $zip->getFromIndex(0));
        $zip->close();
        $this->assertEquals(30.0, $this->totalsByLabel($book)['Total à payer']);
    }

    #[Test]
    public function envoi_par_mail_avec_piece_jointe_journal_et_adresse_invalide_ecartee(): void
    {
        Mail::fake();
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');
        [$noMail] = $this->teacherInClub($this->club, 'Ens', 'Sans Adresse', 'adresse-invalide', 30.00);
        $this->lesson('2025-11-11 10:00:00', '2025-11-11 11:00:00', ['teacher_id' => $noMail->id]);

        $list = $this->asUser($this->clubUser)->getJson('/api/club/payroll/reports/2025/11/prestations')->assertOk();
        $this->assertSame('provisional', $list->json('data.version'));
        $rows = collect($list->json('data.teachers'))->keyBy('teacher_id');
        $this->assertTrue($rows[$this->teacher->id]['email_valid']);
        $this->assertFalse($rows[$noMail->id]['email_valid']);

        $response = $this->asUser($this->clubUser)
            ->postJson('/api/club/payroll/reports/2025/11/prestations/send', ['deadline' => now()->addDays(10)->toDateString()])
            ->assertOk()
            ->assertJsonPath('data.version', 'provisional')
            ->assertJsonPath('data.skipped.0.teacher_id', $noMail->id)
            ->assertJsonPath('data.sends.0.status', 'sent');

        Mail::assertSent(TeacherPrestationReportMail::class, 1);
        Mail::assertSent(TeacherPrestationReportMail::class, function (TeacherPrestationReportMail $mail) {
            $this->assertTrue($mail->hasTo('ens.un@example.test'));
            $this->assertTrue($mail->hasReplyTo('contact@club-a.example.test'));
            $this->assertSame('[Club Fictif A] Vos prestations de novembre 2025 à contrôler', $mail->envelope()->subject);
            $this->assertCount(1, $mail->attachments());
            $this->assertSame('prestations_2025-11_ens-un.xlsx', $mail->fileName);
            $this->assertEquals(30.0, $this->totalsByLabel($this->load($mail->fileBinary))['Total à payer']);
            $html = $mail->render();
            $this->assertStringContainsString('avant le '.now()->addDays(10)->format('d/m/Y'), $html);
            $this->assertStringContainsString('provisoire', $html);

            return true;
        });
        Mail::assertNotSent(TeacherPrestationReportMail::class, fn ($mail) => $mail->hasTo('adresse-invalide'));

        // Journal : qui, quand, à qui, mois, version, fichier conservé.
        $send = ClubPayrollReportSend::sole();
        $this->assertSame($this->teacher->id, $send->teacher_id);
        $this->assertSame('ens.un@example.test', $send->recipient_email);
        $this->assertSame('provisional', $send->version);
        $this->assertSame(ClubPayrollReportSend::STATUS_SENT, $send->status);
        $this->assertSame($this->clubUser->id, $send->sent_by_user_id);
        $this->assertNotNull($send->sent_at);
        $this->assertEquals(30.0, $send->total_a_payer);
        $this->assertNotEmpty($send->file_content);
        $this->assertArrayNotHasKey('file_content', $response->json('data.sends.0'));

        // « Envoyé le … » dans l'écran, puis renvoi : nouvel envoi, l'ancien reste au journal.
        $rows = collect($this->asUser($this->clubUser)->getJson('/api/club/payroll/reports/2025/11/prestations')->json('data.teachers'))->keyBy('teacher_id');
        $this->assertSame('sent', $rows[$this->teacher->id]['last_sent']['status']);
        $this->assertNull($rows[$noMail->id]['last_send']);

        $this->asUser($this->clubUser)
            ->postJson('/api/club/payroll/reports/2025/11/prestations/send', ['teacher_ids' => [$this->teacher->id]])
            ->assertOk()
            ->assertJsonPath('data.skipped', []);
        $this->assertSame(2, ClubPayrollReportSend::where('status', 'sent')->count());
        Mail::assertSent(TeacherPrestationReportMail::class, 2);
    }

    #[Test]
    public function envoi_d_un_mois_valide_et_du_mois_en_cours(): void
    {
        Mail::fake();
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');
        $snapshot = app(ClubPayrollSnapshotService::class)->validate($this->club->id, 2025, 11, $this->clubUser, 'totp');

        $this->asUser($this->clubUser)->postJson('/api/club/payroll/reports/2025/11/prestations/send')
            ->assertOk()
            ->assertJsonPath('data.version', 'validated');
        $send = ClubPayrollReportSend::sole();
        $this->assertSame('validated', $send->version);
        $this->assertSame($snapshot->id, $send->club_payroll_snapshot_id);

        // Mois en cours : permis, marqué provisoire (cours à venir compris).
        Carbon::setTestNow(Carbon::parse('2025-12-15 12:00:00'));
        $this->lesson('2025-12-20 10:00:00', '2025-12-20 11:00:00');
        $list = $this->asUser($this->clubUser)->getJson('/api/club/payroll/reports/2025/12/prestations')->assertOk();
        $this->assertTrue($list->json('data.is_current_month'));
        $this->asUser($this->clubUser)->postJson('/api/club/payroll/reports/2025/12/prestations/send')->assertOk();
        Mail::assertSent(TeacherPrestationReportMail::class, function (TeacherPrestationReportMail $mail) {
            if ($mail->periodLabel !== 'décembre 2025') {
                return false;
            }
            $this->assertTrue($mail->currentMonth);
            $sheet = $this->load($mail->fileBinary)->getActiveSheet();
            $this->assertSame('Provisoire (mois en cours)', $sheet->getCell('G3')->getValue());

            return true;
        });

        // Mois futur : refusé.
        $this->asUser($this->clubUser)->postJson('/api/club/payroll/reports/2026/1/prestations/send')->assertStatus(422);
    }

    #[Test]
    public function l_enseignant_retrouve_uniquement_ses_rapports_recus(): void
    {
        Mail::fake();
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');
        [$other, $otherUser] = $this->teacherInClub($this->club, 'Ens', 'Trois', 'ens.trois@example.test', 30.00);
        $this->lesson('2025-11-11 10:00:00', '2025-11-11 11:00:00', ['teacher_id' => $other->id]);
        $this->asUser($this->clubUser)->postJson('/api/club/payroll/reports/2025/11/prestations/send')->assertOk();

        $mine = ClubPayrollReportSend::where('teacher_id', $this->teacher->id)->sole();
        $theirs = ClubPayrollReportSend::where('teacher_id', $other->id)->sole();

        $list = $this->asUser($this->teacherUser)->getJson('/api/teacher/prestation-reports')->assertOk();
        $this->assertSame([$mine->id], collect($list->json('data'))->pluck('id')->all());
        $this->assertSame('Club Fictif A', $list->json('data.0.club_name'));
        $this->assertArrayNotHasKey('file_content', $list->json('data.0'));

        $binary = $this->asUser($this->teacherUser)
            ->get("/api/teacher/prestation-reports/{$mine->id}/download")
            ->assertOk()
            ->getContent();
        $this->assertSame(base64_decode($mine->file_content), $binary);
        $this->assertSame('Ens Un', $this->load($binary)->getActiveSheet()->getCell('B3')->getValue());

        $this->asUser($this->teacherUser)->get("/api/teacher/prestation-reports/{$theirs->id}/download")->assertNotFound();
        $this->asUser($otherUser)->get("/api/teacher/prestation-reports/{$mine->id}/download")->assertNotFound();
    }
}
