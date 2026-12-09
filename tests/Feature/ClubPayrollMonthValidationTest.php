<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubPayrollSnapshot;
use App\Models\CourseType;
use App\Models\Lesson;
use App\Models\Teacher;
use App\Models\User;
use App\Services\CommissionCalculationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Mois de paie validé par le club (Q378 = b, 09/12/2026) : instantané figé en base, relu tel
 * quel, comparé au calcul du jour, dévalidable avec motif (historique conservé).
 *
 * Données fictives uniquement. Mois de référence : novembre 2025 (mois terminé).
 */
class ClubPayrollMonthValidationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = ['confirmation_method' => 'password', 'password' => 'password'];

    private User $clubUser;

    private Club $club;

    private Teacher $teacher;

    private CourseType $courseType;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->clubUser, $this->club] = $this->clubWithAdmin('Club fictif A');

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

    /**
     * @return array{0: User, 1: Club}
     */
    private function clubWithAdmin(string $name, bool $isAdmin = true): array
    {
        $user = User::factory()->create(['role' => 'club']);
        $club = Club::factory()->create(['name' => $name]);
        $club->users()->attach($user->id, ['is_admin' => $isAdmin, 'role' => $isAdmin ? 'admin' : 'member']);

        return [$user, $club];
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

    private function asClub(?User $user = null): self
    {
        return $this->actingAs($user ?? $this->clubUser, 'sanctum');
    }

    private function validateNovember(array $confirmation = self::PASSWORD, ?User $user = null)
    {
        return $this->asClub($user)->postJson('/api/club/payroll/reports/2025/11/validate', $confirmation);
    }

    private function changeHourlyRate(float $rate): void
    {
        $this->club->teachers()->updateExistingPivot($this->teacher->id, ['hourly_rate' => $rate]);
    }

    #[Test]
    public function un_tarif_change_apres_validation_ne_change_pas_le_mois_valide(): void
    {
        // 1 h à 30 €/h = 30 €.
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');

        $this->validateNovember()
            ->assertStatus(201)
            ->assertJsonPath('data.validation.status', 'validated')
            ->assertJsonPath('data.validation.total_a_payer', 30)
            ->assertJsonPath('data.validation.calculation_version', CommissionCalculationService::CALCULATION_VERSION);

        // Après la validation : nouveau tarif et nouveau cours attribué dans le mois.
        $this->changeHourlyRate(50.00);
        $this->lesson('2025-11-12 10:00:00', '2025-11-12 11:00:00');

        $details = $this->asClub()->getJson('/api/club/payroll/reports/2025/11')->assertOk();
        $this->assertSame('snapshot', $details->json('data.source'));
        $this->assertEquals(30.0, $details->json('data.statistics.total_a_payer'));
        $this->assertEquals(30.0, $details->json('data.report.'.$this->teacher->id.'.total_a_payer'));
        $this->assertNotNull($details->json('data.validation.validated_at'));
        $this->assertNotEmpty($details->json('data.validation.validated_by_name'));

        $list = collect($this->asClub()->getJson('/api/club/payroll/reports')->assertOk()->json('data'));
        $november = $list->first(fn ($r) => $r['year'] === 2025 && $r['month'] === 11);
        $this->assertSame('snapshot', $november['source']);
        $this->assertEquals(30.0, $november['statistics']['total_a_payer']);

        $lines = $this->asClub()->getJson('/api/club/payroll/reports/2025/11/lines')->assertOk();
        $this->assertCount(1, $lines->json('data.lines_by_teacher.'.$this->teacher->id));

        $payments = $this->asClub()
            ->getJson("/api/club/payroll/reports/2025/11/teachers/{$this->teacher->id}/payments")
            ->assertOk();
        $this->assertTrue($payments->json('data.read_only'));
        $this->assertEquals(30.0, $payments->json('data.totals.total_a_payer'));
        $this->assertCount(1, $payments->json('data.lessons'));

        $csv = $this->asClub()->get('/api/club/payroll/export/2025/11/csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('30,00', $csv);
        $this->assertStringNotContainsString('100,00', $csv);

        // « Générer » sur un mois validé renvoie l'instantané, sans recalcul.
        $this->asClub()->postJson('/api/club/payroll/generate', ['year' => 2025, 'month' => 11])
            ->assertOk()
            ->assertJsonPath('data.source', 'snapshot')
            ->assertJsonPath('data.statistics.total_a_payer', 30);
    }

    #[Test]
    public function l_ecart_avec_le_calcul_du_jour_est_visible_par_enseignant_sans_rien_modifier(): void
    {
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');
        $this->validateNovember()->assertStatus(201);

        $this->changeHourlyRate(50.00);

        $comparison = $this->asClub()->getJson('/api/club/payroll/reports/2025/11/comparison')->assertOk();
        $this->assertEquals(30.0, $comparison->json('data.total_valide'));
        $this->assertEquals(50.0, $comparison->json('data.total_actuel'));
        $this->assertEquals(20.0, $comparison->json('data.ecart_total'));
        $this->assertTrue($comparison->json('data.has_differences'));
        $row = $comparison->json('data.teachers.0');
        $this->assertSame($this->teacher->id, $row['enseignant_id']);
        $this->assertEquals(30.0, $row['total_valide']);
        $this->assertEquals(50.0, $row['total_actuel']);
        $this->assertEquals(20.0, $row['ecart']);

        // Rien n'a bougé : l'instantané reste celui de la validation.
        $this->assertSame(1, ClubPayrollSnapshot::count());
        $this->asClub()->getJson('/api/club/payroll/reports/2025/11')
            ->assertJsonPath('data.statistics.total_a_payer', 30);

        // Sans changement, aucun écart.
        $this->changeHourlyRate(30.00);
        $this->asClub()->getJson('/api/club/payroll/reports/2025/11/comparison')
            ->assertJsonPath('data.has_differences', false)
            ->assertJsonPath('data.ecart_total', 0);
    }

    #[Test]
    public function devalidation_avec_motif_puis_revalidation_conserve_l_historique(): void
    {
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');
        $this->validateNovember()->assertStatus(201);
        $this->changeHourlyRate(50.00);

        // Motif obligatoire.
        $this->asClub()->postJson('/api/club/payroll/reports/2025/11/unvalidate', self::PASSWORD)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        $this->asClub()->postJson('/api/club/payroll/reports/2025/11/unvalidate', self::PASSWORD + [
            'reason' => 'Tarif de novembre corrigé après coup',
        ])
            ->assertOk()
            ->assertJsonPath('data.revoked.status', 'revoked')
            ->assertJsonPath('data.revoked.total_a_payer', 30)
            ->assertJsonPath('data.revoked.revocation_reason', 'Tarif de novembre corrigé après coup');

        // Le mois redevient calculé avec les données du jour.
        $details = $this->asClub()->getJson('/api/club/payroll/reports/2025/11')->assertOk();
        $this->assertSame('live', $details->json('data.source'));
        $this->assertNull($details->json('data.validation'));
        $this->assertEquals(50.0, $details->json('data.statistics.total_a_payer'));
        $this->assertCount(1, $details->json('data.validation_history'));

        // Revalidation : nouvel instantané, l'ancien reste en historique.
        $this->validateNovember()->assertStatus(201)->assertJsonPath('data.validation.total_a_payer', 50);

        $this->assertSame(2, ClubPayrollSnapshot::where('club_id', $this->club->id)->count());
        $revoked = ClubPayrollSnapshot::whereNull('is_current')->sole();
        $this->assertEquals(30.0, $revoked->total_a_payer);
        $this->assertSame($this->clubUser->id, $revoked->revoked_by_user_id);
        $this->assertNotNull($revoked->revoked_at);
        $this->assertSame('password', $revoked->revocation_confirmation_method);
        $this->assertEquals(30.0, $revoked->payload['report'][$this->teacher->id]['total_a_payer']);

        $this->asClub()->getJson('/api/club/payroll/reports/2025/11')
            ->assertJsonPath('data.source', 'snapshot')
            ->assertJsonPath('data.statistics.total_a_payer', 50)
            ->assertJsonPath('data.validation_history.0.revocation_reason', 'Tarif de novembre corrigé après coup');

        // Un mois déjà validé ne se valide pas deux fois.
        $this->validateNovember()->assertStatus(409)->assertJsonPath('data.code', 'PAYROLL_MONTH_ALREADY_VALIDATED');
    }

    #[Test]
    public function la_validation_est_cloisonnee_par_club(): void
    {
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');
        $this->validateNovember()->assertStatus(201);

        [$otherAdmin] = $this->clubWithAdmin('Club fictif B');

        // L'autre club ne voit ni l'instantané ni la validation du club A.
        $this->asClub($otherAdmin)->getJson('/api/club/payroll/reports/2025/11')
            ->assertOk()
            ->assertJsonPath('data.source', 'live')
            ->assertJsonPath('data.validation', null)
            ->assertJsonPath('data.statistics.total_a_payer', 0);
        $this->asClub($otherAdmin)->getJson('/api/club/payroll/reports/2025/11/comparison')->assertStatus(404);
        $this->asClub($otherAdmin)->postJson('/api/club/payroll/reports/2025/11/unvalidate', self::PASSWORD + [
            'reason' => 'Tentative depuis un autre club',
        ])->assertStatus(404);
        $this->asClub($otherAdmin)
            ->getJson("/api/club/payroll/reports/2025/11/teachers/{$this->teacher->id}/payments")
            ->assertOk()
            ->assertJsonPath('data.read_only', false)
            ->assertJsonCount(0, 'data.lessons');

        // Il valide son propre mois sans conflit avec celui du club A.
        $this->validateNovember(self::PASSWORD, $otherAdmin)->assertStatus(201);
        $this->assertSame(2, ClubPayrollSnapshot::where('is_current', true)->count());
        $this->assertSame(1, ClubPayrollSnapshot::where('club_id', $this->club->id)->count());

        // Membre du club sans droit d'administration : refusé.
        [$member] = $this->clubWithAdmin('Club fictif C', false);
        $this->club->users()->attach($member->id, ['is_admin' => false, 'role' => 'member']);
        $this->asClub($member)->postJson('/api/club/payroll/reports/2025/10/validate', self::PASSWORD)->assertStatus(403);
    }

    #[Test]
    public function le_mois_en_cours_et_les_mois_futurs_ne_sont_pas_validables(): void
    {
        $now = Carbon::now(config('app.timezone'));
        $next = $now->copy()->startOfMonth()->addMonth();

        $this->asClub()->postJson("/api/club/payroll/reports/{$now->year}/{$now->month}/validate", self::PASSWORD)
            ->assertStatus(422)
            ->assertJsonPath('data.code', 'PAYROLL_MONTH_NOT_VALIDATABLE');
        $this->asClub()->postJson("/api/club/payroll/reports/{$next->year}/{$next->month}/validate", self::PASSWORD)
            ->assertStatus(422);

        $this->assertSame(0, ClubPayrollSnapshot::count());
        $this->asClub()->getJson("/api/club/payroll/reports/{$now->year}/{$now->month}")
            ->assertJsonPath('data.validatable', false);
        $this->asClub()->getJson('/api/club/payroll/reports/2025/11')
            ->assertJsonPath('data.validatable', true);
    }

    #[Test]
    public function la_confirmation_forte_est_exigee(): void
    {
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');

        $this->validateNovember([])->assertStatus(422)->assertJsonValidationErrors(['confirmation_method']);
        $this->validateNovember(['confirmation_method' => 'password', 'password' => 'mauvais'])
            ->assertStatus(422)
            ->assertJsonPath('data.code', 'PAYROLL_CONFIRMATION_INVALID');
        $this->validateNovember(['confirmation_method' => 'totp', 'code' => '000000'])
            ->assertStatus(422)
            ->assertJsonPath('data.code', 'PAYROLL_CONFIRMATION_INVALID');
        $this->assertSame(0, ClubPayrollSnapshot::count());

        // Code 2FA valide : accepté, puis refusé s'il est rejoué pour dévalider.
        $code = app(Google2FA::class)->getCurrentOtp($this->clubUser->two_factor_secret);
        $this->validateNovember(['confirmation_method' => 'totp', 'code' => $code])->assertStatus(201);
        $this->assertSame('totp', ClubPayrollSnapshot::sole()->validation_confirmation_method);

        $this->asClub()->postJson('/api/club/payroll/reports/2025/11/unvalidate', [
            'confirmation_method' => 'totp',
            'code' => $code,
            'reason' => 'Rejeu du même code',
        ])->assertStatus(422)->assertJsonPath('data.code', 'PAYROLL_CONFIRMATION_INVALID');
        $this->assertTrue(ClubPayrollSnapshot::sole()->is_current);
    }

    #[Test]
    public function les_ecritures_de_paie_qui_toucheraient_un_mois_valide_sont_refusees(): void
    {
        $november = $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');
        $october = $this->lesson('2025-10-20 10:00:00', '2025-10-20 11:00:00');
        $this->validateNovember()->assertStatus(201);

        $url = "/api/club/payroll/reports/2025/11/teachers/{$this->teacher->id}/payments";
        $this->asClub()->putJson($url, ['updates' => [['id' => $november->id, 'type' => 'lesson', 'action' => 'unpaid', 'non_paiement_reason' => 'x']]])
            ->assertStatus(409)
            ->assertJsonPath('data.code', 'PAYROLL_MONTH_VALIDATED');
        $this->asClub()->postJson('/api/club/payroll/reports/2025/11/reload', ['reset_manual_changes' => true])
            ->assertStatus(409);

        // Depuis octobre (ouvert) : reporter vers novembre (validé) est refusé…
        $octoberUrl = "/api/club/payroll/reports/2025/10/teachers/{$this->teacher->id}/payments";
        $this->asClub()->putJson($octoberUrl, ['updates' => [['id' => $october->id, 'type' => 'lesson', 'action' => 'defer']]])
            ->assertStatus(409)
            ->assertJsonPath('data.month', 11);
        // … comme sortir un cours de novembre en passant par octobre.
        $this->asClub()->putJson($octoberUrl, ['updates' => [['id' => $november->id, 'type' => 'lesson', 'action' => 'validate']]])
            ->assertStatus(409);
        $this->assertNull($october->fresh()->date_paiement);
        $this->assertNull($november->fresh()->date_paiement);

        // Une écriture qui reste dans octobre passe.
        $this->asClub()->putJson($octoberUrl, ['updates' => [['id' => $october->id, 'type' => 'lesson', 'action' => 'validate']]])
            ->assertOk();
        $this->assertSame('2025-10-31', $october->fresh()->date_paiement->format('Y-m-d'));
    }

    #[Test]
    public function les_commandes_lisent_l_instantane_d_un_mois_valide(): void
    {
        $this->lesson('2025-11-10 10:00:00', '2025-11-10 11:00:00');
        $this->validateNovember()->assertStatus(201);
        $this->changeHourlyRate(50.00);

        Artisan::call('payroll:generate', ['--year' => 2025, '--month' => 11, '--club' => $this->club->id, '--output' => 'csv']);
        $output = Artisan::output();
        $this->assertStringContainsString('Mois validé le', $output);
        $this->assertStringContainsString(',30.00', $output);

        Artisan::call('payroll:generate', ['--year' => 2025, '--month' => 11, '--club' => $this->club->id, '--output' => 'csv', '--recalcul' => true]);
        $this->assertStringContainsString(',50.00', Artisan::output());

        Artisan::call('payroll:diagnose', ['year' => 2025, 'month' => 11, '--club' => $this->club->id]);
        $output = Artisan::output();
        $this->assertStringContainsString('Mois validé le', $output);
        $this->assertStringContainsString('total 30.00', $output);
        $this->assertStringContainsString('écart +20.00', $output);
    }
}
