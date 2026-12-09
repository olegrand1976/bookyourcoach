<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubClosureDay;
use App\Models\CourseType;
use App\Models\Lesson;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\SubscriptionInstance;
use App\Models\Teacher;
use App\Models\User;
use App\Services\CommissionCalculationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Contrôle de la paie club du 2026-12-09 (docs/CONTROLE_PAIE_CLUB_2026-12-09.md).
 *
 * Chaque test reproduit une anomalie constatée avant correction (numérotation du document).
 * Données fictives uniquement.
 */
class ClubPayrollControlTest extends TestCase
{
    use RefreshDatabase;

    private User $clubUser;

    private Club $club;

    private Teacher $teacher;

    private CourseType $courseType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clubUser = User::factory()->create(['role' => 'club']);
        $this->club = Club::factory()->create(['name' => 'Club fictif']);
        $this->club->users()->attach($this->clubUser->id, ['is_admin' => true, 'role' => 'admin']);

        $this->teacher = Teacher::factory()->create([
            'user_id' => User::factory()->create(['role' => 'teacher', 'first_name' => 'Ens', 'last_name' => 'Un'])->id,
            'hourly_rate' => 0,
        ]);
        $this->club->teachers()->attach($this->teacher->id, [
            'hourly_rate' => 30.00,
            'is_active' => true,
            'joined_at' => now(),
        ]);

        $this->courseType = CourseType::factory()->create(['duration_minutes' => 60, 'price' => 0]);
    }

    private function lesson(string $start, string $end, array $attrs = []): Lesson
    {
        return Lesson::factory()->create(array_merge([
            'club_id' => $this->club->id,
            'teacher_id' => $this->teacher->id,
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

    private function subscriptionInstance(array $attrs = [], ?Club $club = null): SubscriptionInstance
    {
        $subscription = Subscription::create([
            'club_id' => ($club ?? $this->club)->id,
            'name' => 'Carnet fictif',
            'total_lessons' => 10,
            'price' => 200.00,
            'is_active' => true,
        ]);

        return SubscriptionInstance::create(array_merge([
            'subscription_id' => $subscription->id,
            'teacher_id' => $this->teacher->id,
            'montant' => 200.00,
            'est_legacy' => false,
            'date_paiement' => '2025-11-03',
            'started_at' => '2025-11-03',
            'status' => 'active',
        ], $attrs));
    }

    private function service(): CommissionCalculationService
    {
        return app(CommissionCalculationService::class);
    }

    /**
     * A1 — « Report mois suivant » : un cours de décembre réglé en décembre (créé à l'avance par la
     * récurrence) était soustrait du total de novembre ; un cours de novembre reporté en décembre
     * était soustrait deux fois (déjà absent du total à payer).
     */
    #[Test]
    public function a1_report_mois_suivant_ne_retire_pas_deux_fois_ni_les_cours_du_mois_suivant(): void
    {
        $this->travelTo(Carbon::parse('2025-11-01 08:00:00'));
        // Cours de novembre payé normalement : 1 h × 30 € = 30 €.
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');
        // Cours de novembre reporté en décembre (action « reporter ») : 1 h = 30 €.
        $this->lesson('2025-11-12 10:00:00', '2025-11-12 11:00:00', ['date_paiement' => '2025-12-31']);
        // Cours de décembre, créé en novembre (récurrence), validé en décembre : 1 h = 30 €.
        $this->lesson('2025-12-05 10:00:00', '2025-12-05 11:00:00', ['date_paiement' => '2025-12-31']);
        $this->travelBack();

        $response = $this->actingAs($this->clubUser, 'sanctum')->getJson('/api/club/payroll/reports/2025/11');
        $response->assertOk();
        $stats = $response->json('data.statistics');

        $this->assertEquals(30.0, $stats['total_a_payer'], 'seul le cours du 10/11 est payé en novembre');
        $this->assertEquals(-30.0, $stats['report_mois_suivant'], 'seul le cours du 12/11 est reporté');
        $this->assertEquals(30.0, $stats['total_paye'], 'le report est déjà hors du total : pas de seconde soustraction');
    }

    /**
     * A2 — Modale « Modifier les paiements » : totaux différents du rapport (cours sur abonnement
     * absents, prix du cours au lieu du tarif horaire, cours « non payé » dans le total, attente
     * entre cours absente).
     */
    #[Test]
    public function a2_modale_paiements_meme_total_que_le_rapport(): void
    {
        // Cours hors abonnement, 30 min, prix 25 € : tarif horaire → 15 €.
        $this->lesson('2025-11-10 09:00:00', '2025-11-10 09:30:00');
        // Cours sur abonnement, 1 h : 30 € (absent de la modale avant correction).
        $linked = $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00', ['price' => 20.00]);
        $instance = $this->subscriptionInstance();
        $instance->lessons()->attach($linked->id);
        // Cours NDCL, 1 h : 30 €.
        $this->lesson('2025-11-11 10:00:00', '2025-11-11 11:00:00', ['est_legacy' => true]);
        // Cours marqué non payé : listé mais hors total.
        $this->lesson('2025-11-12 10:00:00', '2025-11-12 11:00:00', ['notes' => '[NON PAYÉ] absent']);

        $report = $this->service()->generatePayrollReport(2025, 11, $this->club->id);
        $row = $report[$this->teacher->id];
        // 15 + 30 + 30 + attente 09:30→10:00 (15 €) = 90 €.
        $this->assertEquals(90.0, $row['total_a_payer']);

        $response = $this->actingAs($this->clubUser, 'sanctum')
            ->getJson("/api/club/payroll/reports/2025/11/teachers/{$this->teacher->id}/payments");
        $response->assertOk();
        $totals = $response->json('data.totals');

        $this->assertEquals($row['total_a_payer'], $totals['total_a_payer'], 'modale = rapport');
        $this->assertEquals($row['total_commissions_dcl'], $totals['total_commissions_dcl']);
        $this->assertEquals($row['total_commissions_ndcl'], $totals['total_commissions_ndcl']);
        $this->assertEquals(15.0, $totals['total_attente']);

        $lessons = collect($response->json('data.lessons'));
        $this->assertCount(4, $lessons, 'le cours sur abonnement est listé');
        $this->assertEquals(15.0, $lessons->firstWhere('date', '2025-11-10')['commission'], 'tarif horaire, pas le prix');
        $this->assertSame('NDCL', $lessons->firstWhere('date', '2025-11-11')['segment']);
    }

    /**
     * A3 — Attente entre cours : avec des cours qui se chevauchent, l'attente partait de la fin du
     * cours le plus court au lieu de la fin réelle d'occupation.
     */
    #[Test]
    public function a3_attente_calculee_depuis_la_fin_reelle_d_occupation(): void
    {
        $this->lesson('2025-11-20 10:00:00', '2025-11-20 12:00:00');
        $this->lesson('2025-11-20 10:30:00', '2025-11-20 11:00:00');
        $this->lesson('2025-11-20 12:30:00', '2025-11-20 13:00:00');

        $row = $this->service()->generatePayrollReport(2025, 11, $this->club->id)[$this->teacher->id];

        $this->assertSame(30, $row['total_duree_attente_minutes'], '12:00 → 12:30, pas 11:00 → 12:30');
        // Cours : 2 h + 0,5 h + 0,5 h = 3 h = 90 € ; attente 0,5 h = 15 €.
        $this->assertEquals(105.0, $row['total_a_payer']);
    }

    /**
     * A4 — Jour de congé club : un cours d'octobre (jour fermé) réglé en novembre échappait au filtre,
     * qui ne lisait que les fermetures du mois du rapport.
     */
    #[Test]
    public function a4_conge_club_exclu_meme_si_le_cours_est_regle_un_autre_mois(): void
    {
        ClubClosureDay::create(['club_id' => $this->club->id, 'closed_on' => '2025-10-15']);
        $this->lesson('2025-10-15 10:00:00', '2025-10-15 11:00:00', ['date_paiement' => '2025-11-30']);

        $report = $this->service()->generatePayrollReport(2025, 11, $this->club->id);

        $this->assertArrayNotHasKey($this->teacher->id, $report);
    }

    /**
     * Non-régression : tarif horaire défini, cours à 0 € (type de cours sans prix) → payé au tarif.
     */
    #[Test]
    public function cours_sans_prix_paye_au_tarif_horaire(): void
    {
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00', ['price' => 0]);

        $report = $this->service()->generatePayrollReport(2025, 11, $this->club->id);

        $this->assertArrayHasKey($this->teacher->id, $report);
        $this->assertEquals(30.0, $report[$this->teacher->id]['total_a_payer']);
        $this->assertSame(60, $report[$this->teacher->id]['total_duree_cours_minutes']);
    }

    /**
     * A5 — Liste des rapports : un mois dont tous les cours sont sur abonnement n'apparaissait pas.
     */
    #[Test]
    public function a5_liste_des_rapports_inclut_les_mois_de_cours_sur_abonnement(): void
    {
        $linked = $this->lesson('2025-09-10 10:00:00', '2025-09-10 11:00:00');
        $instance = $this->subscriptionInstance(['date_paiement' => '2025-08-20']);
        $instance->lessons()->attach($linked->id);

        $response = $this->actingAs($this->clubUser, 'sanctum')->getJson('/api/club/payroll/reports');
        $response->assertOk();

        $periods = collect($response->json('data'))->map(fn ($r) => $r['year'].'-'.$r['month'])->all();
        $this->assertContains('2025-9', $periods);
        $september = collect($response->json('data'))->first(fn ($r) => $r['year'] === 2025 && $r['month'] === 9);
        $this->assertEquals(30.0, $september['statistics']['total_a_payer']);
    }

    /**
     * Remplacement accepté : le cours (teacher_id réécrit) est payé au remplaçant, à son tarif.
     * Non-régression : ce point était déjà correct.
     */
    #[Test]
    public function remplacement_paye_au_remplacant_a_son_tarif(): void
    {
        $replacement = Teacher::factory()->create([
            'user_id' => User::factory()->create(['role' => 'teacher'])->id,
            'hourly_rate' => 0,
        ]);
        $this->club->teachers()->attach($replacement->id, ['hourly_rate' => 40.00, 'is_active' => true, 'joined_at' => now()]);

        $lesson = $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');
        // Effet de LessonReplacementController::respond (action accept).
        $lesson->teacher_id = $replacement->id;
        $lesson->save();

        $report = $this->service()->generatePayrollReport(2025, 11, $this->club->id);

        $this->assertArrayNotHasKey($this->teacher->id, $report);
        $this->assertEquals(40.0, $report[$replacement->id]['total_a_payer']);
    }

    /**
     * A6 — Commandes : payroll:generate et payroll:diagnose cumulaient tous les clubs, sans moyen de
     * retrouver le périmètre de l'écran du club.
     */
    #[Test]
    public function a6_commandes_limitees_a_un_club(): void
    {
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');

        $otherClub = Club::factory()->create(['name' => 'Autre club fictif']);
        $otherTeacher = Teacher::factory()->create([
            'user_id' => User::factory()->create(['role' => 'teacher'])->id,
            'hourly_rate' => 20.00,
        ]);
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00', [
            'club_id' => $otherClub->id,
            'teacher_id' => $otherTeacher->id,
        ]);

        $this->artisan('payroll:generate', ['--year' => 2025, '--month' => 11, '--club' => $this->club->id])
            ->expectsOutputToContain('enseignant_id_'.$this->teacher->id)
            ->doesntExpectOutputToContain('enseignant_id_'.$otherTeacher->id)
            ->assertExitCode(0);

        $this->artisan('payroll:diagnose', ['year' => 2025, 'month' => 11, '--club' => $this->club->id])
            ->expectsOutputToContain('club #'.$this->club->id)
            ->expectsOutputToContain('total 30.00')
            ->assertExitCode(0);
    }

    /**
     * A8 — Abonnement payé sans enseignant ni cours relié : payé à personne, et le club ne le voyait
     * pas. Décision du 09/12/2026 : le signaler au club, ne jamais attribuer d'enseignant
     * automatiquement.
     */
    #[Test]
    public function a8_abonnement_sans_enseignant_signale_au_club_et_paye_a_personne(): void
    {
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');

        $unassigned = $this->subscriptionInstance(['teacher_id' => null, 'montant' => 120.00, 'date_paiement' => '2025-11-04']);
        $student = Student::factory()->create([
            'user_id' => User::factory()->create(['role' => 'student', 'name' => 'Élève Fictif'])->id,
            'club_id' => $this->club->id,
        ]);
        $unassigned->students()->attach($student->id);

        // Non signalés : abonnement avec enseignant, abonnement sans enseignant mais avec un cours relié.
        $this->subscriptionInstance(['montant' => 80.00]);
        $withLesson = $this->subscriptionInstance(['teacher_id' => null, 'montant' => 90.00]);
        $withLesson->lessons()->attach($this->lesson('2025-11-12 10:00:00', '2025-11-12 11:00:00')->id);

        $response = $this->actingAs($this->clubUser, 'sanctum')->getJson('/api/club/payroll/reports/2025/11');
        $response->assertOk();

        $rows = $response->json('data.unassigned_subscriptions');
        $this->assertCount(1, $rows);
        $this->assertSame($unassigned->id, $rows[0]['subscription_instance_id']);
        $this->assertSame('Élève Fictif', $rows[0]['students']);
        $this->assertSame('2025-11-04', $rows[0]['date_paiement']);
        $this->assertEquals(120.0, $rows[0]['montant']);
        $this->assertStringStartsWith('Abonnement', $rows[0]['formule']);
        $this->assertSame(1, $response->json('data.statistics.abonnements_sans_enseignant'));
        $this->assertEquals(120.0, $response->json('data.statistics.montant_abonnements_sans_enseignant'));

        // Payé à personne : 30 € de cours + 30 € de cours relié + 80 € de carnet avec enseignant.
        $this->assertEquals(140.0, $response->json('data.statistics.total_a_payer'));

        // Indicateur sur la liste des mois.
        $list = $this->actingAs($this->clubUser, 'sanctum')->getJson('/api/club/payroll/reports');
        $list->assertOk();
        $november = collect($list->json('data'))->first(fn ($r) => $r['year'] === 2025 && $r['month'] === 11);
        $this->assertSame(1, $november['statistics']['abonnements_sans_enseignant']);

        // Rien n'est attribué automatiquement.
        $this->assertNull($unassigned->fresh()->teacher_id);
        $this->assertNull($withLesson->fresh()->teacher_id);

        $this->artisan('payroll:diagnose', ['year' => 2025, 'month' => 11, '--club' => $this->club->id])
            ->expectsOutputToContain('payés à personne')
            ->assertExitCode(0);
        $this->assertNull($unassigned->fresh()->teacher_id);
    }

    /**
     * A8 — Cloisonnement : un club ne voit jamais les abonnements sans enseignant d'un autre club.
     */
    #[Test]
    public function a8_abonnements_sans_enseignant_cloisonnes_par_club(): void
    {
        $otherClub = Club::factory()->create(['name' => 'Autre club fictif']);
        $otherClubUser = User::factory()->create(['role' => 'club']);
        $otherClub->users()->attach($otherClubUser->id, ['is_admin' => true, 'role' => 'admin']);

        $mine = $this->subscriptionInstance(['teacher_id' => null, 'montant' => 50.00]);
        $theirs = $this->subscriptionInstance(['teacher_id' => null, 'montant' => 70.00], $otherClub);

        $response = $this->actingAs($this->clubUser, 'sanctum')->getJson('/api/club/payroll/reports/2025/11');
        $response->assertOk();
        $this->assertSame([$mine->id], array_column($response->json('data.unassigned_subscriptions'), 'subscription_instance_id'));
        $this->assertEquals(50.0, $response->json('data.statistics.montant_abonnements_sans_enseignant'));

        $other = $this->actingAs($otherClubUser, 'sanctum')->getJson('/api/club/payroll/reports/2025/11');
        $other->assertOk();
        $this->assertSame([$theirs->id], array_column($other->json('data.unassigned_subscriptions'), 'subscription_instance_id'));
    }
}
