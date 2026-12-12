<?php

namespace Tests\Feature\Api;

use App\Mail\ClubPlanningCompactionMail;
use App\Mail\StudentEveReminderMail;
use App\Mail\TeacherEveReminderMail;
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
 * Proposition de planning (Q593, Q594, demandes du 12/12) : changements de moniteur à heure égale qui réduisent les
 * minutes d'attente payée (sans regarder les tarifs), plafond du club, validation changement par changement, impact
 * financier pour information, e-mail à chaque changement jusqu'au premier cours. Données fictives.
 *
 * Scénario de base : Alice 24 €/h (8 € le cours de 20 min) donne 09:00 et 09:40 ; Bruno 18 €/h (6 €) donne 09:20 et
 * 10:00. Attente : 40 min (20 chacun) ; coût prévu : cours 28 € + attente 14 € = 42 € ; chiffre d'affaires 72 €.
 * Un seul changement supprime toute attente (09:40 passe à Bruno, ou 09:20 passe à Alice : même nombre de minutes).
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
    public function propose_le_changement_qui_supprime_l_attente_sans_toucher_aux_horaires(): void
    {
        $this->scenario();

        $r = app(PlanningCompactionService::class)->compute($this->club, self::DAY, 3);

        $this->assertSame(PlanningCompactionProposal::STATUS_PROPOSED, $r['status']);
        $this->assertSame(72.0, $r['revenue_amount']);
        $this->assertSame(40, $r['current']['wait_minutes']);
        $this->assertSame(14.0, $r['current']['wait_amount']);
        $this->assertSame(42.0, $r['current']['total_amount']);
        $this->assertSame(0, $r['proposed']['wait_minutes']);
        $this->assertCount(1, $r['changes'], 'un seul cours change : à attente égale, les autres gardent leur moniteur');
        $c = $r['changes'][0];
        $moved = Lesson::findOrFail($c['lesson_id']);
        $this->assertSame((int) $moved->teacher_id, $c['from_teacher_id']);
        $this->assertNotSame($c['from_teacher_id'], $c['to_teacher_id']);
        $this->assertSame(-40, $c['group_wait_minutes_delta']);
        $this->assertSame($moved->start_time->format('Y-m-d H:i:s'), $c['start_time'], 'l’horaire ne change pas');
    }

    #[Test]
    public function respecte_le_plafond_de_changements_du_club(): void
    {
        $this->scenario();
        $this->lesson('10:20', $this->bruno);
        $this->lesson('10:00', $this->alice);

        $service = app(PlanningCompactionService::class);
        $this->assertLessThanOrEqual(1, count($service->compute($this->club, self::DAY, 1)['changes']));
        $this->assertSame(PlanningCompactionProposal::STATUS_NO_GAIN, $service->compute($this->club, self::DAY, 0)['status']);
    }

    #[Test]
    public function le_tarif_des_moniteurs_n_entre_pas_dans_le_choix_mais_l_effet_sur_le_cout_est_affiche(): void
    {
        // Bruno (18 €/h) attend 20 min entre 10:00 et 10:20. La seule façon de supprimer cette attente : confier son cours
        // d'une heure de 10:20 à Carla (60 €/h). Proposé quand même (on compte des minutes) ; coût affiché : +36 €.
        $carla = $this->makeTeacher('Carla Moniteur', 'carla@test.com', 60.00);
        $other = CourseType::create(['name' => 'Autre', 'duration_minutes' => 20, 'price' => 18.00]);
        $this->lesson('09:00', $this->bruno, null, 60);
        $this->lesson('10:20', $this->bruno, null, 60);
        $this->lesson('09:40', $carla);
        $this->lesson('10:00', $carla, $other);

        $r = app(PlanningCompactionService::class)->compute($this->club, self::DAY, 3);

        $this->assertSame(PlanningCompactionProposal::STATUS_PROPOSED, $r['status']);
        $this->assertCount(1, $r['changes']);
        $this->assertSame($carla->id, $r['changes'][0]['to_teacher_id']);
        $this->assertSame(self::DAY.' 10:20:00', $r['changes'][0]['start_time']);
        $this->assertSame(-20, $r['changes'][0]['group_wait_minutes_delta']);
        $this->assertSame(-3600, $r['changes'][0]['group_saving_cents'], 'effet sur le coût, pour information');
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
    public function la_page_donne_l_impact_et_chaque_changement_se_valide_seul(): void
    {
        // Deux paires indépendantes (types de cours différents) : deux changements validables séparément.
        $this->scenario();
        $other = CourseType::create(['name' => 'Autre', 'duration_minutes' => 20, 'price' => 18.00]);
        $carla = $this->makeTeacher('Carla Moniteur', 'carla@test.com', 24.00);
        $david = $this->makeTeacher('David Moniteur', 'david@test.com', 18.00);
        $this->lesson('09:00', $carla, $other);
        $this->lesson('09:20', $david, $other);
        $this->lesson('09:40', $carla, $other);
        $this->lesson('10:00', $david, $other);

        $show = $this->getJson('/api/club/planning-proposals/'.self::DAY)->assertOk();
        $this->assertSame(144.0, (float) $show->json('data.revenue_amount'));
        $this->assertSame(84.0, (float) $show->json('data.current.total_amount'));
        $this->assertSame(60.0, (float) $show->json('data.current.margin_amount'));
        $this->assertSame(80, $show->json('data.current.wait_minutes'));
        $this->assertSame(0, $show->json('data.proposed.wait_minutes'));
        $this->assertSame(80, $show->json('data.saving_minutes'));
        $this->assertEqualsWithDelta(
            (float) $show->json('data.current.total_amount') - (float) $show->json('data.proposed.total_amount'),
            (float) $show->json('data.saving_amount'), 0.001);
        $groups = $show->json('data.groups');
        $this->assertCount(2, $groups);
        $this->assertSame(-40, $groups[0]['wait_minutes_delta']);
        $this->assertTrue($groups[0]['can_apply']);
        $this->assertNotEmpty($show->json('data.teachers'));

        $first = PlanningCompactionProposal::firstOrFail()->reassignments;
        $change = collect($first)->firstWhere('group', $groups[0]['id']);
        $other = collect($first)->firstWhere('group', $groups[1]['id']);
        $applied = $this->postJson('/api/club/planning-proposals/'.self::DAY.'/apply', ['groups' => [$groups[0]['id']]])
            ->assertOk();

        $this->assertSame($change['to_teacher_id'], (int) Lesson::findOrFail($change['lesson_id'])->teacher_id);
        $this->assertSame($other['from_teacher_id'], (int) Lesson::findOrFail($other['lesson_id'])->teacher_id,
            'l’autre changement attend sa propre validation');
        $this->assertSame(1, $applied->json('data.applied_count'));
        $this->assertCount(1, $applied->json('data.groups'), 'proposition recalculée sur le planning à jour');
        $this->assertSame(40, $applied->json('data.current.wait_minutes'), 'le changement validé est acquis');

        $log = LessonActionLog::where('lesson_id', $change['lesson_id'])->where('action', LessonActionLog::ACTION_UPDATED)->latest('id')->first();
        $this->assertSame('planning_compaction', $log?->meta['source'] ?? null);
        $this->assertSame($change['from_teacher_id'], $log->meta['old_teacher_id'] ?? null);
        $this->assertDatabaseHas('lesson_movement_histories', ['lesson_id' => $change['lesson_id'], 'new_teacher_id' => $change['to_teacher_id']]);
    }

    #[Test]
    public function un_changement_refuse_n_est_plus_propose_ce_jour_la(): void
    {
        $this->scenario();
        $group = $this->getJson('/api/club/planning-proposals/'.self::DAY)->json('data.groups.0.id');
        [$moved, $before] = $this->proposedChange();

        $res = $this->postJson('/api/club/planning-proposals/'.self::DAY.'/reject', ['group' => $group])->assertOk();

        $this->assertSame($before, (int) $moved->fresh()->teacher_id);
        $this->assertSame(1, $res->json('data.rejected_count'));
        $lessons = collect($res->json('data.groups'))->flatMap(fn ($g) => array_column($g['changes'], 'lesson_id'));
        $this->assertNotContains($moved->id, $lessons->all());
        $this->getJson('/api/club/planning-proposals/'.self::DAY)->assertOk();
        $this->assertSame([$moved->id], PlanningCompactionProposal::firstOrFail()->rejected_lesson_ids);
    }

    #[Test]
    public function refuse_de_valider_si_le_planning_a_change_depuis_l_affichage(): void
    {
        $this->scenario();
        $group = $this->getJson('/api/club/planning-proposals/'.self::DAY)->json('data.groups.0.id');
        [$moved, $before] = $this->proposedChange();

        $moved->forceFill(['start_time' => Carbon::parse(self::DAY.' 10:40'), 'end_time' => Carbon::parse(self::DAY.' 11:00')])->save();

        $this->postJson('/api/club/planning-proposals/'.self::DAY.'/apply', ['groups' => [$group]])->assertStatus(409);
        $this->assertSame($before, (int) $moved->fresh()->teacher_id);
    }

    #[Test]
    public function un_cours_commence_ne_change_plus_de_moniteur(): void
    {
        $this->scenario();
        $group = $this->getJson('/api/club/planning-proposals/'.self::DAY)->json('data.groups.0.id');
        [$moved, $before] = $this->proposedChange();

        Carbon::setTestNow(Carbon::parse(self::DAY.' 09:45'));

        $this->postJson('/api/club/planning-proposals/'.self::DAY.'/apply', ['groups' => [$group]])->assertStatus(422);
        $this->assertSame($before, (int) $moved->fresh()->teacher_id);
    }

    #[Test]
    public function valide_apres_les_rappels_de_la_veille_les_personnes_concernees_recoivent_la_modification(): void
    {
        Mail::fake();
        $this->scenario();

        // Avant 21:30 : les rappels du soir porteront déjà le bon moniteur, aucun e-mail de modification.
        $group = $this->getJson('/api/club/planning-proposals/'.self::DAY)->json('data.groups.0.id');
        $this->postJson('/api/club/planning-proposals/'.self::DAY.'/apply', ['groups' => [$group]])->assertOk();
        Mail::assertNothingSent();

        // Après 21:30 : moniteurs (ancien et nouveau) et élève concerné reçoivent leur programme à jour.
        // Retour au planning de départ, puis même validation à 22:00.
        Lesson::query()->orderBy('id')->get()->each(function (Lesson $l, int $i) {
            $l->forceFill(['teacher_id' => $i % 2 === 0 ? $this->alice->id : $this->bruno->id])->save();
        });
        PlanningCompactionProposal::query()->delete();
        Carbon::setTestNow(Carbon::parse('2026-11-13 22:00:00'));
        $group = $this->getJson('/api/club/planning-proposals/'.self::DAY)->json('data.groups.0.id');
        $this->postJson('/api/club/planning-proposals/'.self::DAY.'/apply', ['groups' => [$group]])
            ->assertOk()
            ->assertJsonPath('message', fn ($m) => str_contains((string) $m, 'programme à jour'));

        Mail::assertSent(TeacherEveReminderMail::class, fn ($m) => $m->updated);
        Mail::assertSent(TeacherEveReminderMail::class, 2);
        Mail::assertSent(StudentEveReminderMail::class, 1);
        Mail::assertSent(StudentEveReminderMail::class, fn ($m) => $m->updated);
    }

    #[Test]
    public function le_plafond_se_regle_depuis_la_page_et_zero_coupe_les_propositions(): void
    {
        $this->scenario();

        $this->postJson('/api/club/planning-proposals/'.self::DAY.'/recompute', ['max_changes' => 0])
            ->assertOk()
            ->assertJsonPath('data.status', 'no_gain')
            ->assertJsonPath('data.groups', [])
            ->assertJsonPath('max_changes', 0);
        $this->assertSame(0, (int) $this->club->fresh()->planning_compaction_max_changes);
    }

    #[Test]
    public function un_autre_club_ne_voit_ni_ne_valide_la_proposition(): void
    {
        [$late] = $this->scenario();
        $group = $this->getJson('/api/club/planning-proposals/'.self::DAY)->json('data.groups.0.id');

        $this->actingAsClub();

        $this->getJson('/api/club/planning-proposals/'.self::DAY)->assertOk()
            ->assertJsonPath('data.status', 'no_gain')
            ->assertJsonPath('data.lessons_count', 0);
        $this->postJson('/api/club/planning-proposals/'.self::DAY.'/apply', ['groups' => [$group]])->assertStatus(409);
        $this->postJson('/api/club/planning-proposals/'.self::DAY.'/reject', ['group' => $group])->assertStatus(409);
        $this->assertSame($this->alice->id, (int) $late->fresh()->teacher_id);
    }

    #[Test]
    public function un_email_a_chaque_changement_de_la_proposition_jusqu_au_premier_cours(): void
    {
        Mail::fake();
        [$late] = $this->scenario();

        // Avant 18:00 la veille : rien pour demain.
        Carbon::setTestNow(Carbon::parse('2026-11-13 17:45:00'));
        $this->artisan('planning:propose-compaction')->assertSuccessful();
        Mail::assertNothingSent();

        Carbon::setTestNow(Carbon::parse(self::NOW));
        $this->artisan('planning:propose-compaction', ['--dry-run' => true])->assertSuccessful();
        Mail::assertNothingSent();
        $this->assertSame(0, PlanningCompactionProposal::count());

        // 18:00 : premier e-mail ; 18:15 sans changement : rien.
        $this->artisan('planning:propose-compaction')->assertSuccessful();
        $this->artisan('planning:propose-compaction')->assertSuccessful();
        Mail::assertSent(ClubPlanningCompactionMail::class, 1);
        Mail::assertSent(ClubPlanningCompactionMail::class, fn ($m) => $m->kind === ClubPlanningCompactionMail::KIND_FIRST
            && $m->revenueAmount === 72.0 && $m->currentCost === 42.0
            && $m->currentWaitMinutes === 40 && $m->proposedWaitMinutes === 0);
        $this->assertSame($this->alice->id, (int) $late->fresh()->teacher_id, 'rien n’est modifié sans validation');

        // 19:30 : un cours s'ajoute et la proposition change → mise à jour.
        Carbon::setTestNow(Carbon::parse('2026-11-13 19:30:00'));
        $this->lesson('10:40', $this->alice);
        $this->artisan('planning:propose-compaction')->assertSuccessful();
        Mail::assertSent(ClubPlanningCompactionMail::class, 2);
        Mail::assertSent(ClubPlanningCompactionMail::class, fn ($m) => $m->kind === ClubPlanningCompactionMail::KIND_UPDATE);

        // Le lendemain 07:00 : plus rien à gagner (cours annulés) → e-mail « plus de changement proposé ».
        Carbon::setTestNow(Carbon::parse(self::DAY.' 07:00:00'));
        Lesson::query()->where('teacher_id', $this->bruno->id)->update(['status' => 'cancelled']);
        $this->artisan('planning:propose-compaction')->assertSuccessful();
        Mail::assertSent(ClubPlanningCompactionMail::class, 3);
        Mail::assertSent(ClubPlanningCompactionMail::class, fn ($m) => $m->kind === ClubPlanningCompactionMail::KIND_WITHDRAWN);

        // Après le premier cours : plus aucun e-mail, même si le planning change.
        Lesson::query()->where('teacher_id', $this->bruno->id)->update(['status' => 'confirmed']);
        Carbon::setTestNow(Carbon::parse(self::DAY.' 09:05:00'));
        $this->artisan('planning:propose-compaction')->assertSuccessful();
        Mail::assertSent(ClubPlanningCompactionMail::class, 3);
        $this->assertSame(3, PlanningCompactionProposal::firstOrFail()->mail_count);
    }

    #[Test]
    public function recapitulatif_chaque_soir_puis_controle_seulement_si_le_planning_change(): void
    {
        Mail::fake();
        config(['app.frontend_url' => 'https://exemple.test']);
        // Rien à gagner : Alice enchaîne ses deux cours, Bruno aussi.
        $this->lesson('09:00', $this->alice);
        $this->lesson('09:20', $this->alice);
        $this->lesson('10:00', $this->bruno);
        $this->lesson('10:20', $this->bruno);

        // 18:00 : récapitulatif « aucun changement à proposer », avec l'attente actuelle.
        Carbon::setTestNow(Carbon::parse(self::NOW));
        $this->artisan('planning:propose-compaction')->assertSuccessful();
        Mail::assertSent(ClubPlanningCompactionMail::class, 1);
        Mail::assertSent(ClubPlanningCompactionMail::class, function (ClubPlanningCompactionMail $m) {
            $this->assertSame(ClubPlanningCompactionMail::KIND_NONE, $m->kind);
            $this->assertStringContainsString('aucun changement à proposer', $m->envelope()->subject);
            $html = $m->render();
            $this->assertStringContainsString('aucun changement de moniteur', $html);
            $this->assertStringContainsString('4 cours', $html);
            $this->assertStringContainsString('Récapitulatif du planning', $html);

            return true;
        });
        $proposal = PlanningCompactionProposal::firstOrFail();
        $this->assertNotNull($proposal->recap_sent_at);
        $this->assertSame('', $proposal->mailed_fingerprint);
        $computedAt = $proposal->computed_at->toDateTimeString();

        // 18:15 et 20:00, planning inchangé : aucun calcul, aucun e-mail.
        foreach (['2026-11-13 18:15:00', '2026-11-13 20:00:00'] as $t) {
            Carbon::setTestNow(Carbon::parse($t));
            $this->artisan('planning:propose-compaction')->assertSuccessful();
        }
        Mail::assertSent(ClubPlanningCompactionMail::class, 1);
        $this->assertSame($computedAt, $proposal->fresh()->computed_at->toDateTimeString(), 'pas de recalcul');

        // 20:15 : un cours s'ajoute sans rien changer à la proposition → recalcul, pas d'e-mail.
        Carbon::setTestNow(Carbon::parse('2026-11-13 20:15:00'));
        $this->lesson('10:40', $this->bruno);
        $this->artisan('planning:propose-compaction')->assertSuccessful();
        Mail::assertSent(ClubPlanningCompactionMail::class, 1);
        $this->assertSame('2026-11-13 20:15:00', $proposal->fresh()->computed_at->toDateTimeString(), 'recalculé');

        // 20:30 : un cours d'Alice à 11:00 crée une attente qu'un changement supprime → e-mail de proposition.
        Carbon::setTestNow(Carbon::parse('2026-11-13 20:30:00'));
        $this->lesson('11:00', $this->alice);
        $this->artisan('planning:propose-compaction')->assertSuccessful();
        Mail::assertSent(ClubPlanningCompactionMail::class, 2);
        Mail::assertSent(ClubPlanningCompactionMail::class, fn ($m) => $m->kind === ClubPlanningCompactionMail::KIND_FIRST);
        $this->assertSame(2, $proposal->fresh()->mail_count);

        // Le récapitulatif ne part qu'une fois par jour : 21:00, planning inchangé → rien.
        Carbon::setTestNow(Carbon::parse('2026-11-13 21:00:00'));
        $this->artisan('planning:propose-compaction')->assertSuccessful();
        Mail::assertSent(ClubPlanningCompactionMail::class, 2);

        // --force : recalcul et renvoi même sans changement.
        $this->artisan('planning:propose-compaction', ['--force' => true])->assertSuccessful();
        Mail::assertSent(ClubPlanningCompactionMail::class, 3);
    }

    #[Test]
    public function le_contenu_de_l_email_donne_l_attente_en_moins_le_chiffre_d_affaires_et_le_lien_de_validation(): void
    {
        $this->scenario();
        config(['app.frontend_url' => 'https://exemple.test']);
        Mail::fake();

        $this->artisan('planning:propose-compaction')->assertSuccessful();

        Mail::assertSent(ClubPlanningCompactionMail::class, function (ClubPlanningCompactionMail $m) {
            $html = $m->render();
            $this->assertStringContainsString('40 min d’attente payée en moins', $m->envelope()->subject);
            $this->assertStringContainsString('40 min d’attente payée en moins', $html);
            $this->assertStringContainsString('40 min → 0 min', $html);
            $this->assertStringContainsString('72,00 € — inchangé', $html);
            $this->assertStringContainsString('42,00 €', $html);
            $this->assertStringContainsString('ne tient compte que des minutes d’attente', $html);
            $this->assertStringContainsString('https://exemple.test/club/proposition-planning?date='.self::DAY, $html);
            $this->assertStringContainsString('Rien n’est modifié sans votre accord', $html);
            $this->assertStringContainsString('avant le premier cours (09:00)', $html);

            return true;
        });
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
        $this->assertSame(160, $r['current']['wait_minutes']);
        $this->assertSame(62.35, $r['current']['wait_amount']);
        $this->assertSame(PlanningCompactionProposal::STATUS_PROPOSED, $r['status']);
        $this->assertLessThanOrEqual(100, $r['proposed']['wait_minutes'], 'au moins aussi bien que la simulation de référence');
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

    /**
     * Premier cours de la proposition enregistrée et son moniteur actuel.
     *
     * @return array{0: Lesson, 1: int}
     */
    private function proposedChange(): array
    {
        $c = PlanningCompactionProposal::firstOrFail()->reassignments[0];

        return [Lesson::findOrFail($c['lesson_id']), (int) $c['from_teacher_id']];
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

    private function lesson(string $time, Teacher $teacher, ?CourseType $type = null, int $minutes = 20): Lesson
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
            'end_time' => $begin->copy()->addMinutes($minutes),
            'status' => 'confirmed',
            'price' => 18.00,
        ]);
    }
}
