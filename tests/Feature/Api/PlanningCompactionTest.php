<?php

namespace Tests\Feature\Api;

use App\Mail\ClubPlanningCompactionMail;
use App\Models\Club;
use App\Models\ClubClosureDay;
use App\Models\CourseType;
use App\Models\Lesson;
use App\Models\LessonActionLog;
use App\Models\Location;
use App\Models\PlanningCompactionProposal;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\PlanningCompactionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Proposition de planning de la veille (Q593, Q594) : échanges de moniteurs à heure égale qui réduisent l'attente payée,
 * plafond de changements du club, application par le club avant les rappels de 21:30. Données fictives.
 */
class PlanningCompactionTest extends TestCase
{
    use RefreshDatabase;

    /** Vendredi 18:00 : la proposition porte sur le samedi 14/11/2026. */
    private const NOW = '2026-11-13 18:00:00';

    private const DAY = '2026-11-14';

    private User $clubUser;

    private Club $club;

    private CourseType $courseType;

    private Location $location;

    private Teacher $alice;

    private Teacher $bruno;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse(self::NOW));
        $this->clubUser = $this->actingAsClub();
        $this->club = $this->clubUser->getFirstClub();
        $this->club->forceFill(['is_active' => true, 'planning_compaction_max_changes' => 3])->save();
        $this->courseType = CourseType::create(['name' => 'Cours', 'duration_minutes' => 20, 'price' => 18.00]);
        $this->location = Location::create(['name' => 'Manège', 'address' => '1 rue', 'city' => 'Ville', 'postal_code' => '7000', 'country' => 'Belgique']);
        $this->alice = $this->makeTeacher('Alice Moniteur', 'alice@test.com', 24.00);
        $this->bruno = $this->makeTeacher('Bruno Moniteur', 'bruno@test.com', 18.00);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function propose_le_changement_de_moniteur_qui_supprime_l_attente_payee_sans_toucher_aux_horaires(): void
    {
        // Alice : 09:00 et 09:40 (20 min à 24 €/h = 8 €) ; Bruno : 09:20 et 10:00 (20 min à 18 €/h = 6 €).
        // Un seul changement suffit à supprimer toute attente (09:40 passe à Bruno, ou 09:20 passe à Alice).
        $this->scenario();

        $r = app(PlanningCompactionService::class)->compute($this->club, self::DAY, 3);

        $this->assertSame(PlanningCompactionProposal::STATUS_PROPOSED, $r['status']);
        $this->assertSame(40, $r['current']['minutes']);
        $this->assertSame(14.0, $r['current']['amount']);
        $this->assertSame(0, $r['proposed']['minutes']);
        $this->assertCount(1, $r['changes'], 'un seul cours change : à attente égale, les autres gardent leur moniteur');
        $moved = Lesson::findOrFail($r['changes'][0]['lesson_id']);
        $this->assertSame((int) $moved->teacher_id, $r['changes'][0]['from_teacher_id']);
        $this->assertNotSame($r['changes'][0]['from_teacher_id'], $r['changes'][0]['to_teacher_id']);
        $this->assertSame($moved->start_time->format('Y-m-d H:i:s'), $r['changes'][0]['start_time'], 'l’horaire ne change pas');
    }

    #[Test]
    public function respecte_le_plafond_de_changements_du_club(): void
    {
        // Gain complet : 2 changements (09:40 et 10:00 passent à Bruno). Avec un plafond de 1 : au plus 1 changement.
        $this->scenario();
        $this->lesson('10:20', $this->bruno);
        $this->lesson('10:00', $this->alice);

        $service = app(PlanningCompactionService::class);
        $this->assertLessThanOrEqual(1, count($service->compute($this->club, self::DAY, 1)['changes']));
        $this->assertSame(PlanningCompactionProposal::STATUS_NO_GAIN, $service->compute($this->club, self::DAY, 0)['status']);
    }

    #[Test]
    public function ne_confie_jamais_un_cours_a_un_moniteur_qui_ne_donne_pas_ce_type_de_cours_ce_jour_la(): void
    {
        $other = CourseType::create(['name' => 'Autre', 'duration_minutes' => 20, 'price' => 18.00]);
        $this->lesson('09:00', $this->alice);
        $this->lesson('09:20', $this->bruno, $other);
        $this->lesson('09:40', $this->alice);

        $r = app(PlanningCompactionService::class)->compute($this->club, self::DAY, 3);

        $this->assertSame(PlanningCompactionProposal::STATUS_NO_GAIN, $r['status']);
        $this->assertSame([], $r['changes']);
    }

    #[Test]
    public function aucun_calcul_un_jour_de_conge_du_club(): void
    {
        $this->scenario();
        ClubClosureDay::create(['club_id' => $this->club->id, 'closed_on' => self::DAY]);

        $r = app(PlanningCompactionService::class)->compute($this->club, self::DAY, 3);

        $this->assertSame(0, $r['lessons_count']);
        $this->assertSame(PlanningCompactionProposal::STATUS_NO_GAIN, $r['status']);
    }

    #[Test]
    public function le_club_voit_puis_applique_la_proposition_et_chaque_changement_est_trace(): void
    {
        $this->scenario();

        $show = $this->getJson('/api/club/planning-proposals/'.self::DAY)->assertOk();
        $this->assertSame('proposed', $show->json('data.status'));
        $this->assertSame(14.0, (float) $show->json('data.gain_amount'));
        $this->assertTrue($show->json('data.can_apply'));
        $proposal = PlanningCompactionProposal::firstOrFail();
        $change = $proposal->reassignments[0];
        $late = Lesson::findOrFail($change['lesson_id']);

        $this->postJson('/api/club/planning-proposals/'.self::DAY.'/apply')
            ->assertOk()
            ->assertJsonPath('data.status', 'applied');

        $this->assertSame($change['to_teacher_id'], (int) $late->fresh()->teacher_id);
        $this->assertSame($change['start_time'], $late->fresh()->start_time->format('Y-m-d H:i:s'), 'l’horaire ne change pas');
        $log = LessonActionLog::where('lesson_id', $late->id)->where('action', LessonActionLog::ACTION_UPDATED)->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('planning_compaction', $log->meta['source'] ?? null);
        $this->assertSame($change['from_teacher_id'], $log->meta['old_teacher_id'] ?? null);
        $this->assertDatabaseHas('lesson_movement_histories', ['lesson_id' => $late->id, 'new_teacher_id' => $change['to_teacher_id']]);
    }

    #[Test]
    public function refuse_d_appliquer_si_le_planning_a_change_depuis_la_proposition(): void
    {
        $this->scenario();
        $this->getJson('/api/club/planning-proposals/'.self::DAY)->assertOk();
        $late = Lesson::findOrFail(PlanningCompactionProposal::firstOrFail()->reassignments[0]['lesson_id']);
        $before = (int) $late->teacher_id;

        $late->forceFill(['start_time' => Carbon::parse(self::DAY.' 10:40'), 'end_time' => Carbon::parse(self::DAY.' 11:00')])->save();

        $this->postJson('/api/club/planning-proposals/'.self::DAY.'/apply')->assertStatus(409);
        $this->assertSame($before, (int) $late->fresh()->teacher_id);
    }

    #[Test]
    public function refuse_d_appliquer_apres_l_heure_limite_des_rappels(): void
    {
        $this->scenario();
        $this->getJson('/api/club/planning-proposals/'.self::DAY)->assertOk();
        $before = Lesson::orderBy('id')->pluck('teacher_id')->all();

        Carbon::setTestNow(Carbon::parse('2026-11-13 21:40:00'));

        $this->postJson('/api/club/planning-proposals/'.self::DAY.'/apply')->assertStatus(422);
        $this->assertSame($before, Lesson::orderBy('id')->pluck('teacher_id')->all());
    }

    #[Test]
    public function le_plafond_se_regle_depuis_la_proposition_et_zero_la_coupe(): void
    {
        $this->scenario();

        $this->postJson('/api/club/planning-proposals/'.self::DAY.'/recompute', ['max_changes' => 0])
            ->assertOk()
            ->assertJsonPath('data.status', 'no_gain')
            ->assertJsonPath('max_changes', 0);
        $this->assertSame(0, (int) $this->club->fresh()->planning_compaction_max_changes);
    }

    #[Test]
    public function un_autre_club_ne_voit_pas_la_proposition(): void
    {
        $this->scenario();
        app(PlanningCompactionService::class)->propose($this->club, self::DAY);

        $this->actingAsClub();

        $this->getJson('/api/club/planning-proposals/'.self::DAY)->assertOk()->assertJsonPath('data.status', 'no_gain');
        $this->postJson('/api/club/planning-proposals/'.self::DAY.'/apply')->assertStatus(422);
    }

    #[Test]
    public function la_commande_de_18h_envoie_la_proposition_aux_responsables_une_seule_fois(): void
    {
        Mail::fake();
        $this->scenario();

        $this->artisan('planning:propose-compaction', ['--dry-run' => true])->assertSuccessful();
        Mail::assertNothingSent();
        $this->assertSame(0, PlanningCompactionProposal::count());

        $this->artisan('planning:propose-compaction')->assertSuccessful();
        $this->artisan('planning:propose-compaction')->assertSuccessful();

        Mail::assertSent(ClubPlanningCompactionMail::class, 1);
        $proposal = PlanningCompactionProposal::where('club_id', $this->club->id)->first();
        $this->assertNotNull($proposal->mailed_at);
        $this->assertSame($this->alice->id, (int) Lesson::where('teacher_id', $this->alice->id)->value('teacher_id'), 'rien n’est modifié sans clic');
        $this->assertSame(2, Lesson::where('teacher_id', $this->alice->id)->count());
        $this->assertSame(2, Lesson::where('teacher_id', $this->bruno->id)->count());
    }

    #[Test]
    public function journee_reelle_anonymisee_de_38_cours_calcul_exact_et_rapide(): void
    {
        // Structure du samedi 19/12/2026 du club pilote (heures et tarifs seulement, aucun nom) : 38 cours, 5 moniteurs.
        $grid = [
            [24.00, ['08:40', '09:00', '09:20', '09:40', '10:00', '10:20', '11:20', '12:00']],
            [23.00, ['08:40', '09:00', '09:20', '09:40', '10:00', '10:20', '10:40', '11:00', '11:40', '12:00']],
            [23.00, ['08:40', '09:00', '09:20', '09:40', '10:20', '11:00', '11:20', '11:40', '12:00']],
            [23.00, ['08:40', '09:20', '09:40', '10:00', '10:20', '11:00', '11:20']],
            [23.00, ['11:00', '11:20', '11:40', '12:00']],
        ];
        foreach ($grid as $n => [$rate, $times]) {
            $teacher = $this->makeTeacher('Moniteur '.$n, "moniteur{$n}@test.com", $rate);
            foreach ($times as $time) {
                $this->lesson($time, $teacher);
            }
        }

        $t0 = microtime(true);
        $r = app(PlanningCompactionService::class)->compute($this->club, self::DAY, 3);
        $seconds = microtime(true) - $t0;

        // Mêmes minutes que la simulation de référence (calcul exact indépendant, 12/12/2026) ; montants arrondis au
        // centime par attente, comme la paie (7,67 € pour 20 min à 23 €/h), d'où 62,35 € et non 62,33 €.
        $this->assertSame(38, $r['lessons_count']);
        $this->assertSame(160, $r['current']['minutes']);
        $this->assertSame(62.35, $r['current']['amount']);
        $this->assertSame(PlanningCompactionProposal::STATUS_PROPOSED, $r['status']);
        $this->assertSame(100, $r['proposed']['minutes']);
        $this->assertEqualsWithDelta(38.33, $r['proposed']['amount'], 0.05);
        $this->assertLessThanOrEqual(3, count($r['changes']));
        $this->assertLessThan(20.0, $seconds, 'calcul trop lent pour la commande de 18:00');
        fwrite(STDERR, sprintf("\n[journée de 38 cours] %d changement(s), %.2f s\n", count($r['changes']), $seconds));
    }

    /**
     * @return array{0: Lesson}
     */
    private function scenario(): array
    {
        $this->lesson('09:00', $this->alice);
        $this->lesson('09:20', $this->bruno);
        $late = $this->lesson('09:40', $this->alice);
        $this->lesson('10:00', $this->bruno);

        return [$late];
    }

    private function makeTeacher(string $name, string $email, float $rate): Teacher
    {
        $user = User::create(['name' => $name, 'email' => $email, 'password' => bcrypt('password'), 'role' => 'teacher']);
        $teacher = Teacher::create(['user_id' => $user->id, 'club_id' => $this->club->id, 'is_available' => true]);
        DB::table('club_teachers')->insert([
            'club_id' => $this->club->id, 'teacher_id' => $teacher->id, 'is_active' => true, 'hourly_rate' => $rate,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $teacher;
    }

    private function lesson(string $time, Teacher $teacher, ?CourseType $type = null): Lesson
    {
        static $n = 0;
        $n++;
        $user = User::create(['name' => 'Élève '.$n, 'email' => "eleve{$n}-".uniqid().'@test.com', 'password' => bcrypt('password'), 'role' => 'student']);
        $student = Student::create(['user_id' => $user->id, 'club_id' => $this->club->id, 'first_name' => 'Élève', 'last_name' => (string) $n]);
        $begin = Carbon::parse(self::DAY.' '.$time);

        return Lesson::create([
            'club_id' => $this->club->id,
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'course_type_id' => ($type ?? $this->courseType)->id,
            'location_id' => $this->location->id,
            'start_time' => $begin,
            'end_time' => $begin->copy()->addMinutes(20),
            'status' => 'confirmed',
            'price' => 18.00,
        ]);
    }
}
