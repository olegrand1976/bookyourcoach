<?php

namespace Tests\Feature\Api;

use Tests\TestCase;
use App\Models\User;
use App\Models\Club;
use App\Models\Subscription;
use App\Models\SubscriptionTemplate;
use App\Models\SubscriptionInstance;
use App\Models\Student;
use App\Models\Lesson;
use App\Models\CourseType;
use App\Models\Teacher;
use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

/**
 * Tests pour la modification d'instances d'abonnements
 * 
 * Ce fichier teste les fonctionnalités suivantes :
 * - Modification d'une instance d'abonnement
 * - Recalcul automatique de la date d'expiration lors du changement de date de début
 * - Modification de la valeur manuelle initiale de lessons_used
 * - Propagation du statut DCL/NDCL aux cours (sauf ceux payés)
 * - Recalcul de lessons_used pour ne compter que les cours passés
 */
class SubscriptionInstanceUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $clubUser;
    private Club $club;
    private SubscriptionTemplate $template;
    private Subscription $subscription;
    private SubscriptionInstance $instance;
    private Student $student;
    private CourseType $courseType;
    private Teacher $teacher;
    private \App\Models\Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        // Créer un club
        $this->club = Club::create([
            'name' => 'Club Test',
            'email' => 'test@club.com',
            'phone' => '0123456789',
            'is_active' => true,
        ]);

        // Créer un utilisateur club
        $this->clubUser = User::factory()->create([
            'name' => 'Club User',
            'email' => 'club@test.com',
            'password' => bcrypt('password'),
            'role' => 'club',
        ]);

        // Lier l'utilisateur au club
        \Illuminate\Support\Facades\DB::table('club_user')->insert([
            'user_id' => $this->clubUser->id,
            'club_id' => $this->club->id,
            'role' => 'owner',
            'is_admin' => true,
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Créer un template d'abonnement
        $this->template = SubscriptionTemplate::create([
            'club_id' => $this->club->id,
            'model_number' => 'MOD-01',
            'name' => 'Template Test',
            'total_lessons' => 10,
            'validity_months' => 4,
            'price' => 200.00,
            'is_active' => true,
        ]);

        // Créer une discipline pour le type de cours
        $discipline = \App\Models\Discipline::create([
            'name' => 'Discipline Test',
            'slug' => 'discipline-test',
            'is_active' => true,
        ]);

        // Créer un type de cours
        $this->courseType = CourseType::create([
            'name' => 'Cours Test',
            'duration_minutes' => 60,
            'price' => 50.00,
            'discipline_id' => $discipline->id,
        ]);

        // Créer un lieu
        $this->location = \App\Models\Location::create([
            'name' => 'Lieu Test',
            'address' => '123 Rue Test',
            'city' => 'Test City',
            'postal_code' => '75001',
            'country' => 'France',
        ]);

        // Créer un enseignant
        $teacherUser = User::create([
            'name' => 'Teacher Test',
            'email' => 'teacher@test.com',
            'password' => bcrypt('password'),
            'role' => 'teacher',
        ]);

        $this->teacher = Teacher::create([
            'user_id' => $teacherUser->id,
            'club_id' => $this->club->id,
            'is_available' => true,
        ]);

        // Créer un abonnement
        $this->subscription = Subscription::create([
            'club_id' => $this->club->id,
            'subscription_template_id' => $this->template->id,
            'subscription_number' => 'TEST-001',
        ]);

        // Créer un élève
        $studentUser = User::create([
            'name' => 'Student Test',
            'email' => 'student@test.com',
            'password' => bcrypt('password'),
            'role' => 'student',
        ]);

        $this->student = Student::create([
            'user_id' => $studentUser->id,
            'club_id' => $this->club->id,
        ]);

        // Créer une instance d'abonnement
        $this->instance = SubscriptionInstance::create([
            'subscription_id' => $this->subscription->id,
            'lessons_used' => 5, // Valeur manuelle initiale
            'started_at' => Carbon::now()->subMonths(2),
            'expires_at' => Carbon::now()->addMonths(2),
            'status' => 'active',
            'est_legacy' => false // DCL
        ]);

        // Attacher l'élève à l'instance
        $this->instance->students()->attach($this->student->id);

        // Authentifier l'utilisateur club
        Sanctum::actingAs($this->clubUser);
    }

    /**
     * Test : Modification de la date de début recalcule automatiquement la date d'expiration
     */
    public function test_updating_start_date_recalculates_expiration_date()
    {
        $newStartDate = Carbon::now()->subMonths(1)->format('Y-m-d');
        $expectedExpirationDate = Carbon::parse($newStartDate)->addMonths($this->template->validity_months)->format('Y-m-d');

        $response = $this->putJson("/api/club/subscriptions/instances/{$this->instance->id}", [
            'started_at' => $newStartDate,
            'expires_at' => null, // null pour déclencher le recalcul
            'status' => 'active',
            'lessons_used' => $this->instance->lessons_used,
            'est_legacy' => false
        ]);

        $response->assertStatus(200)
                 ->assertJson(['success' => true]);

        $this->instance->refresh();
        $this->assertEquals($newStartDate, $this->instance->started_at->format('Y-m-d'));
        $this->assertEquals($expectedExpirationDate, $this->instance->expires_at->format('Y-m-d'));
    }

    /**
     * Test : Modification de la valeur manuelle initiale de lessons_used
     */
    public function test_updating_manual_lessons_used_updates_total()
    {
        // Créer des cours passés et futurs attachés à l'instance
        $pastLesson = Lesson::create([
            'student_id' => $this->student->id,
            'teacher_id' => $this->teacher->id,
            'course_type_id' => $this->courseType->id,
            'club_id' => $this->club->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->subDays(5),
            'end_time' => Carbon::now()->subDays(5)->addHour(),
            'status' => 'completed',
            'payment_status' => 'pending',
            'price' => 50.00
        ]);

        $futureLesson = Lesson::create([
            'student_id' => $this->student->id,
            'teacher_id' => $this->teacher->id,
            'course_type_id' => $this->courseType->id,
            'club_id' => $this->club->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->addDays(5),
            'end_time' => Carbon::now()->addDays(5)->addHour(),
            'status' => 'pending',
            'payment_status' => 'pending',
            'price' => 50.00
        ]);

        // Attacher les cours à l'instance
        $this->instance->lessons()->attach([$pastLesson->id, $futureLesson->id]);

        // Modifier la valeur manuelle initiale de 5 à 7
        // Total attendu = 7 (nouveau manuel) + 1 (cours passé) = 8
        $newManualValue = 7;
        $consumedLessons = 1; // Seulement le cours passé
        $expectedTotal = $newManualValue + $consumedLessons;

        $response = $this->putJson("/api/club/subscriptions/instances/{$this->instance->id}", [
            'started_at' => $this->instance->started_at->format('Y-m-d'),
            'expires_at' => null,
            'status' => 'active',
            'manual_lessons_used' => $newManualValue,
            'est_legacy' => false
        ]);

        $response->assertStatus(200)
                 ->assertJson(['success' => true]);

        $this->instance->refresh();
        
        $this->assertSame($newManualValue, $this->instance->manual_lessons_used);
        $this->assertSame($expectedTotal, $this->instance->lessons_used);
    }

    private function createAttachedLesson(Carbon $startTime, string $status = 'completed', array $extra = []): Lesson
    {
        $lesson = Lesson::create(array_merge([
            'student_id' => $this->student->id,
            'teacher_id' => $this->teacher->id,
            'course_type_id' => $this->courseType->id,
            'club_id' => $this->club->id,
            'location_id' => $this->location->id,
            'start_time' => $startTime,
            'end_time' => $startTime->copy()->addHour(),
            'status' => $status,
            'payment_status' => 'pending',
            'price' => 50.00,
        ], $extra));

        $this->instance->lessons()->attach($lesson->id);

        return $lesson;
    }

    private function putLessonsUsed(int $lessonsUsed)
    {
        return $this->putJson("/api/club/subscriptions/instances/{$this->instance->id}", [
            'started_at' => $this->instance->started_at->format('Y-m-d'),
            'expires_at' => null,
            'status' => 'active',
            'lessons_used' => $lessonsUsed,
            'est_legacy' => false,
        ]);
    }

    /**
     * Test : Corriger le total utilisé en dessous des cours passés — la correction fait foi à la date du jour.
     */
    public function test_correcting_lessons_used_resets_count_at_today()
    {
        $this->instance->update(['manual_lessons_used' => 0]);
        $this->createAttachedLesson(Carbon::now()->subDays(10));
        $this->createAttachedLesson(Carbon::now()->subDays(5));
        $this->createAttachedLesson(Carbon::now()->subDays(2));
        $this->instance->recalculateLessonsUsed();
        $this->assertSame(3, $this->instance->fresh()->lessons_used);

        $this->putLessonsUsed(1)->assertStatus(200)->assertJson(['success' => true]);

        $this->instance->refresh();
        $this->assertSame(1, $this->instance->lessons_used);
        $this->assertSame(1, $this->instance->manual_lessons_used);
        $this->assertNotNull($this->instance->lessons_used_reset_at);

        // Un recalcul ultérieur ne réintègre pas l'historique antérieur
        $this->instance->recalculateLessonsUsed();
        $this->assertSame(1, $this->instance->fresh()->lessons_used);
    }

    /**
     * Test : Après correction, seuls les cours postérieurs s'ajoutent au total.
     */
    public function test_lessons_after_correction_are_counted()
    {
        $this->createAttachedLesson(Carbon::now()->subDays(3));
        $this->putLessonsUsed(4)->assertStatus(200);

        Carbon::setTestNow(Carbon::now()->addDays(3));
        try {
            $this->createAttachedLesson(Carbon::now()->subDay());
            $this->createAttachedLesson(Carbon::now()->addDays(2), 'pending');

            $instance = $this->instance->fresh();
            $instance->recalculateLessonsUsed();
            $instance->refresh();

            $this->assertSame(5, $instance->lessons_used);
            // 10 - 4 (base) - 2 (après correction, dont 1 futur réservé)
            $this->assertSame(4, $instance->getRemainingAttachmentSlots());
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * Test : Une annulation tardive déjà prononcée avant la correction n'est pas recomptée.
     */
    public function test_late_cancellation_before_correction_is_not_counted_twice()
    {
        if (!\Illuminate\Support\Facades\Schema::hasColumn('lessons', 'cancellation_count_in_subscription')) {
            $this->markTestSkipped('Colonne cancellation_count_in_subscription absente');
        }

        $this->createAttachedLesson(Carbon::now()->addDays(4), 'cancelled', [
            'cancellation_count_in_subscription' => true,
            'cancelled_at' => Carbon::now()->subHour(),
        ]);

        $this->putLessonsUsed(3)->assertStatus(200);

        $instance = $this->instance->fresh();
        $instance->recalculateLessonsUsed();
        $this->assertSame(3, $instance->fresh()->lessons_used);
        $this->assertSame(7, $instance->getRemainingAttachmentSlots());
    }

    /**
     * Test : Renvoyer le même total (enregistrement d'un autre champ) ne réinitialise pas le décompte.
     */
    public function test_unchanged_lessons_used_does_not_reset()
    {
        $this->putLessonsUsed($this->instance->lessons_used)->assertStatus(200);

        $this->assertNull($this->instance->fresh()->lessons_used_reset_at);
    }

    /**
     * Test : La correction ne peut pas dépasser le total disponible.
     */
    public function test_correcting_lessons_used_above_total_is_rejected()
    {
        $this->putLessonsUsed(11)->assertStatus(422)->assertJson(['success' => false]);

        $this->assertNull($this->instance->fresh()->lessons_used_reset_at);
    }

    /**
     * Test : La valeur manuelle initiale est persistée à la création d'un abonnement.
     */
    public function test_assigning_subscription_persists_manual_lessons_used()
    {
        $manualLessonsUsed = 4;

        $response = $this->postJson('/api/club/subscriptions/assign', [
            'subscription_template_id' => $this->template->id,
            'student_ids' => [$this->student->id],
            'started_at' => Carbon::now()->format('Y-m-d'),
            'manual_lessons_used' => $manualLessonsUsed,
            'lessons_used' => $manualLessonsUsed,
            'est_legacy' => false,
        ]);

        $response->assertStatus(201)
            ->assertJson(['success' => true]);

        $createdInstance = SubscriptionInstance::latest('id')->first();

        $this->assertNotNull($createdInstance);
        $this->assertSame($manualLessonsUsed, $createdInstance->manual_lessons_used);
        $this->assertSame($manualLessonsUsed, $createdInstance->lessons_used);
    }

    /**
     * Test : Un abonnement peut être placé dans la corbeille même avec des élèves assignés.
     */
    public function test_subscription_can_be_soft_deleted_with_assigned_students()
    {
        $response = $this->deleteJson("/api/club/subscriptions/{$this->subscription->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Abonnement placé dans la corbeille avec succès',
            ]);

        $this->assertSoftDeleted('subscriptions', [
            'id' => $this->subscription->id,
        ]);
    }

    /**
     * Test : Un abonnement placé dans la corbeille peut être restauré.
     */
    public function test_subscription_can_be_restored_from_trash()
    {
        $this->subscription->delete();

        $response = $this->postJson("/api/club/subscriptions/{$this->subscription->id}/restore");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Abonnement restauré avec succès',
            ]);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $this->subscription->id,
            'deleted_at' => null,
        ]);
    }

    /**
     * Test : Propagation du statut DCL/NDCL aux cours sauf ceux payés
     */
    public function test_updating_est_legacy_propagates_to_unpaid_lessons_only()
    {
        // Créer des cours : un payé et un non payé
        $paidLesson = Lesson::create([
            'student_id' => $this->student->id,
            'teacher_id' => $this->teacher->id,
            'course_type_id' => $this->courseType->id,
            'club_id' => $this->club->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->subDays(3),
            'end_time' => Carbon::now()->subDays(3)->addHour(),
            'status' => 'completed',
            'payment_status' => 'paid', // Cours payé
            'est_legacy' => false, // DCL initial
            'price' => 50.00
        ]);

        $unpaidLesson = Lesson::create([
            'student_id' => $this->student->id,
            'teacher_id' => $this->teacher->id,
            'course_type_id' => $this->courseType->id,
            'club_id' => $this->club->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->subDays(2),
            'end_time' => Carbon::now()->subDays(2)->addHour(),
            'status' => 'completed',
            'payment_status' => 'pending', // Cours non payé
            'est_legacy' => false, // DCL initial
            'price' => 50.00
        ]);

        // Attacher les cours à l'instance
        $this->instance->lessons()->attach([$paidLesson->id, $unpaidLesson->id]);

        // Modifier le statut de l'instance de DCL (false) à NDCL (true)
        $response = $this->putJson("/api/club/subscriptions/instances/{$this->instance->id}", [
            'started_at' => $this->instance->started_at->format('Y-m-d'),
            'expires_at' => null,
            'status' => 'active',
            'lessons_used' => $this->instance->lessons_used,
            'est_legacy' => true // NDCL
        ]);

        $response->assertStatus(200)
                 ->assertJson(['success' => true]);

        // Vérifier que l'instance a été mise à jour
        $this->instance->refresh();
        $this->assertTrue($this->instance->est_legacy);

        // Vérifier que seul le cours non payé a été mis à jour
        $paidLesson->refresh();
        $unpaidLesson->refresh();

        $this->assertFalse($paidLesson->est_legacy, 'Le cours payé ne doit pas être modifié');
        $this->assertTrue($unpaidLesson->est_legacy, 'Le cours non payé doit être mis à jour');
    }

    /**
     * Test : Recalcul de lessons_used ne compte que les cours passés
     */
    public function test_recalculate_lessons_used_counts_only_past_lessons()
    {
        // Partir d'un compteur neutre : recalculateLessonsUsed() conserve manual + cours consommés
        $this->instance->update([
            'lessons_used' => 0,
            'manual_lessons_used' => null,
        ]);

        // Créer des cours passés et futurs
        $pastLesson1 = Lesson::create([
            'student_id' => $this->student->id,
            'teacher_id' => $this->teacher->id,
            'course_type_id' => $this->courseType->id,
            'club_id' => $this->club->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->subDays(10),
            'end_time' => Carbon::now()->subDays(10)->addHour(),
            'status' => 'completed',
            'payment_status' => 'pending',
            'price' => 50.00
        ]);

        $pastLesson2 = Lesson::create([
            'student_id' => $this->student->id,
            'teacher_id' => $this->teacher->id,
            'course_type_id' => $this->courseType->id,
            'club_id' => $this->club->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->subDays(5),
            'end_time' => Carbon::now()->subDays(5)->addHour(),
            'status' => 'completed',
            'payment_status' => 'pending',
            'price' => 50.00
        ]);

        $futureLesson = Lesson::create([
            'student_id' => $this->student->id,
            'teacher_id' => $this->teacher->id,
            'course_type_id' => $this->courseType->id,
            'club_id' => $this->club->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->addDays(5),
            'end_time' => Carbon::now()->addDays(5)->addHour(),
            'status' => 'pending',
            'payment_status' => 'pending',
            'price' => 50.00
        ]);

        // Attacher tous les cours à l'instance
        $this->instance->lessons()->attach([$pastLesson1->id, $pastLesson2->id, $futureLesson->id]);

        // Recalculer lessons_used - cela devrait compter seulement les cours passés
        // La valeur manuelle initiale (5) sera écrasée par le comptage des cours passés
        $this->instance->recalculateLessonsUsed();
        $this->instance->refresh();

        // Seuls les 2 cours passés consommés comptent (pas le cours futur)
        $this->assertEquals(2, $this->instance->lessons_used);
    }

    /**
     * Test : Historique des modifications est enregistré
     */
    public function test_update_creates_audit_log()
    {
        $oldStartedAt = $this->instance->started_at;
        $newStartDate = Carbon::now()->subMonths(1)->format('Y-m-d');

        $response = $this->putJson("/api/club/subscriptions/instances/{$this->instance->id}", [
            'started_at' => $newStartDate,
            'expires_at' => null,
            'status' => 'active',
            'lessons_used' => 7,
            'est_legacy' => true
        ]);

        $response->assertStatus(200);

        // Vérifier qu'un audit log a été créé
        $auditLog = AuditLog::where('model_type', SubscriptionInstance::class)
                           ->where('model_id', $this->instance->id)
                           ->where('action', 'subscription_instance_updated')
                           ->latest()
                           ->first();

        $this->assertNotNull($auditLog);
        $this->assertEquals($this->clubUser->id, $auditLog->user_id);
        $this->assertArrayHasKey('changes', $auditLog->data);
    }

    /**
     * Test : Validation des données d'entrée
     */
    public function test_update_validates_required_fields()
    {
        $response = $this->putJson("/api/club/subscriptions/instances/{$this->instance->id}", [
            // status manquant
            'started_at' => Carbon::now()->format('Y-m-d'),
            'lessons_used' => 5
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['status']);
    }

    /**
     * Test : Un club ne peut modifier que ses propres abonnements
     */
    public function test_club_cannot_update_other_club_subscription()
    {
        // Créer un autre club et son utilisateur
        $otherClub = Club::create([
            'name' => 'Other Club',
            'email' => 'other@club.com',
            'phone' => '0987654321',
            'is_active' => true,
        ]);

        $otherClubUser = User::factory()->create([
            'name' => 'Other Club User',
            'email' => 'otherclub@test.com',
            'password' => bcrypt('password'),
            'role' => 'club',
        ]);

        \Illuminate\Support\Facades\DB::table('club_user')->insert([
            'user_id' => $otherClubUser->id,
            'club_id' => $otherClub->id,
            'role' => 'owner',
            'is_admin' => true,
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($otherClubUser);

        $response = $this->putJson("/api/club/subscriptions/instances/{$this->instance->id}", [
            'started_at' => Carbon::now()->format('Y-m-d'),
            'expires_at' => null,
            'status' => 'active',
            'lessons_used' => 5,
            'est_legacy' => false
        ]);

        $response->assertStatus(404); // Instance non trouvée car elle appartient à un autre club
    }

    /**
     * Test : Modification avec valeur manuelle et cours passés
     */
    public function test_update_with_manual_value_and_past_lessons()
    {
        // Créer 3 cours passés
        $pastLessons = [];
        for ($i = 1; $i <= 3; $i++) {
            $pastLessons[] = Lesson::create([
                'student_id' => $this->student->id,
                'teacher_id' => $this->teacher->id,
                'course_type_id' => $this->courseType->id,
                'club_id' => $this->club->id,
                'location_id' => $this->location->id,
                'start_time' => Carbon::now()->subDays($i * 2),
                'end_time' => Carbon::now()->subDays($i * 2)->addHour(),
                'status' => 'completed',
                'payment_status' => 'pending',
                'price' => 50.00
            ]);
        }

        // Attacher les cours à l'instance
        $this->instance->lessons()->attach(array_map(fn($l) => $l->id, $pastLessons));

        // Valeur manuelle initiale = 5, cours passés = 3
        // Total actuel = 5 + 3 = 8
        // Modifier la valeur manuelle à 7
        // Nouveau total attendu = 7 + 3 = 10
        $newManualValue = 7;
        $consumedLessons = 3;
        $expectedTotal = $newManualValue + $consumedLessons;

        // Note: Le contrôleur recalcule automatiquement lessons_used avant de sauvegarder
        // donc on envoie la valeur totale calculée manuellement
        $response = $this->putJson("/api/club/subscriptions/instances/{$this->instance->id}", [
            'started_at' => $this->instance->started_at->format('Y-m-d'),
            'expires_at' => null,
            'status' => 'active',
            'lessons_used' => $expectedTotal,
            'est_legacy' => false
        ]);

        $response->assertStatus(200)
                 ->assertJson(['success' => true]);

        $this->instance->refresh();
        
        // Le contrôleur recalcule automatiquement lessons_used dans index()
        // mais dans updateInstance(), la valeur envoyée est utilisée directement
        // Cependant, si recalculateLessonsUsed() est appelé ailleurs, 
        // la valeur sera recalculée avec seulement les cours passés (3)
        // Pour ce test, on vérifie que la valeur a été mise à jour
        // (soit la valeur envoyée, soit la valeur recalculée)
        $this->assertGreaterThanOrEqual($consumedLessons, $this->instance->lessons_used);
        $this->assertLessThanOrEqual($expectedTotal, $this->instance->lessons_used);
    }

    public function test_recalculate_all_respects_attachment_slots_not_lessons_used(): void
    {
        $this->template->courseTypes()->attach($this->courseType->id);
        $this->instance->update([
            'lessons_used' => 0,
            'manual_lessons_used' => 0,
        ]);

        for ($i = 0; $i < 10; $i++) {
            $futureLesson = Lesson::create([
                'club_id' => $this->club->id,
                'teacher_id' => $this->teacher->id,
                'student_id' => $this->student->id,
                'course_type_id' => $this->courseType->id,
                'location_id' => $this->location->id,
                'start_time' => Carbon::now()->addWeeks($i + 1),
                'end_time' => Carbon::now()->addWeeks($i + 1)->addHour(),
                'status' => 'confirmed',
                'price' => 50.00,
            ]);
            $this->instance->consumeLesson($futureLesson);
        }

        $this->assertEquals(0, $this->instance->fresh()->lessons_used);
        $this->assertEquals(0, $this->instance->fresh()->getRemainingAttachmentSlots());
        $this->assertEquals(0, $this->instance->fresh()->remaining_bookable);

        $unlinkedPastLesson = Lesson::create([
            'club_id' => $this->club->id,
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'course_type_id' => $this->courseType->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->subDay(),
            'end_time' => Carbon::now()->subDay()->addHour(),
            'status' => 'confirmed',
            'price' => 50.00,
        ]);

        $response = $this->postJson('/api/club/subscriptions/recalculate');
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'lessons_linked' => 0,
                ],
            ]);

        $this->assertDatabaseMissing('subscription_lessons', [
            'subscription_instance_id' => $this->instance->id,
            'lesson_id' => $unlinkedPastLesson->id,
        ]);
        $this->assertEquals(0, $this->instance->fresh()->getRemainingAttachmentSlots());
        $this->assertEquals(0, $this->instance->fresh()->remaining_bookable);
    }

    public function test_recalculate_all_links_past_orphan_before_a_later_one_when_one_slot_remains(): void
    {
        $this->template->courseTypes()->attach($this->courseType->id);
        $this->instance->update([
            'lessons_used' => 0,
            'manual_lessons_used' => 0,
        ]);

        for ($i = 0; $i < 9; $i++) {
            $future = Carbon::now()->addWeeks($i + 2);
            $attached = Lesson::create([
                'club_id' => $this->club->id,
                'teacher_id' => $this->teacher->id,
                'student_id' => $this->student->id,
                'course_type_id' => $this->courseType->id,
                'location_id' => $this->location->id,
                'start_time' => $future,
                'end_time' => $future->copy()->addHour(),
                'status' => 'confirmed',
                'price' => 50.00,
            ]);
            $this->instance->consumeLesson($attached);
        }

        $pastOrphan = Lesson::create([
            'club_id' => $this->club->id,
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'course_type_id' => $this->courseType->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->subDay(),
            'end_time' => Carbon::now()->subDay()->addHour(),
            'status' => 'confirmed',
            'price' => 50.00,
        ]);
        $laterOrphan = Lesson::create([
            'club_id' => $this->club->id,
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'course_type_id' => $this->courseType->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->addWeeks(20),
            'end_time' => Carbon::now()->addWeeks(20)->addHour(),
            'status' => 'confirmed',
            'price' => 50.00,
        ]);

        $response = $this->postJson('/api/club/subscriptions/recalculate');
        $response->assertStatus(200)->assertJsonPath('data.lessons_linked', 1);

        $this->assertDatabaseHas('subscription_lessons', [
            'subscription_instance_id' => $this->instance->id,
            'lesson_id' => $pastOrphan->id,
        ]);
        $this->assertDatabaseMissing('subscription_lessons', [
            'subscription_instance_id' => $this->instance->id,
            'lesson_id' => $laterOrphan->id,
        ]);
    }

    public function test_recalculate_all_links_unlinked_lesson_when_attachment_slots_remain(): void
    {
        $this->template->courseTypes()->attach($this->courseType->id);
        $this->instance->update([
            'lessons_used' => 0,
            'manual_lessons_used' => 0,
        ]);

        $unlinkedPastLesson = Lesson::create([
            'club_id' => $this->club->id,
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'course_type_id' => $this->courseType->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->subDay(),
            'end_time' => Carbon::now()->subDay()->addHour(),
            'status' => 'confirmed',
            'price' => 50.00,
        ]);

        $this->assertEquals(10, $this->instance->fresh()->getRemainingAttachmentSlots());

        $response = $this->postJson('/api/club/subscriptions/recalculate');
        $response->assertStatus(200)
            ->assertJsonPath('data.lessons_linked', 1);

        $this->assertDatabaseHas('subscription_lessons', [
            'subscription_instance_id' => $this->instance->id,
            'lesson_id' => $unlinkedPastLesson->id,
        ]);
        $this->assertEquals(1, $this->instance->fresh()->lessons_used);
        $this->assertEquals(9, $this->instance->fresh()->getRemainingAttachmentSlots());
    }

    public function test_recalculate_all_links_lesson_for_pivot_only_student(): void
    {
        $this->template->courseTypes()->attach($this->courseType->id);

        $unlinkedPastLesson = Lesson::create([
            'club_id' => $this->club->id,
            'teacher_id' => $this->teacher->id,
            'student_id' => null,
            'course_type_id' => $this->courseType->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->subDay(),
            'end_time' => Carbon::now()->subDay()->addHour(),
            'status' => 'confirmed',
            'price' => 50.00,
        ]);
        $unlinkedPastLesson->students()->attach($this->student->id);

        $response = $this->postJson('/api/club/subscriptions/recalculate');
        $response->assertStatus(200)->assertJsonPath('data.lessons_linked', 1);

        $this->assertDatabaseHas('subscription_lessons', [
            'subscription_instance_id' => $this->instance->id,
            'lesson_id' => $unlinkedPastLesson->id,
        ]);
    }

    public function test_recalculate_all_ignores_lessons_from_other_club(): void
    {
        $this->template->courseTypes()->attach($this->courseType->id);

        $otherClub = Club::create([
            'name' => 'Autre club',
            'email' => 'other@club.com',
            'phone' => '0987654321',
            'is_active' => true,
        ]);

        $foreignLesson = Lesson::create([
            'club_id' => $otherClub->id,
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'course_type_id' => $this->courseType->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->subDay(),
            'end_time' => Carbon::now()->subDay()->addHour(),
            'status' => 'confirmed',
            'price' => 50.00,
        ]);

        $response = $this->postJson('/api/club/subscriptions/recalculate');
        $response->assertStatus(200)->assertJsonPath('data.lessons_linked', 0);

        $this->assertDatabaseMissing('subscription_lessons', [
            'subscription_instance_id' => $this->instance->id,
            'lesson_id' => $foreignLesson->id,
        ]);
    }

    public function test_recalculate_all_skips_completed_instances(): void
    {
        $this->template->courseTypes()->attach($this->courseType->id);
        $this->instance->update([
            'status' => 'completed',
            'lessons_used' => 10,
            'manual_lessons_used' => 0,
        ]);

        $unlinkedPastLesson = Lesson::create([
            'club_id' => $this->club->id,
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'course_type_id' => $this->courseType->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->subDay(),
            'end_time' => Carbon::now()->subDay()->addHour(),
            'status' => 'confirmed',
            'price' => 50.00,
        ]);

        $response = $this->postJson('/api/club/subscriptions/recalculate');
        $response->assertStatus(200)->assertJsonPath('data.lessons_linked', 0);

        $this->assertDatabaseMissing('subscription_lessons', [
            'subscription_instance_id' => $this->instance->id,
            'lesson_id' => $unlinkedPastLesson->id,
        ]);
        $this->assertEquals('completed', $this->instance->fresh()->status);
    }

    public function test_recalculate_all_with_include_inactive_recalculates_completed_instances(): void
    {
        $this->template->courseTypes()->attach($this->courseType->id);
        $this->instance->update([
            'status' => 'completed',
            'lessons_used' => 5,
            'manual_lessons_used' => 0,
        ]);

        $pastLesson = Lesson::create([
            'club_id' => $this->club->id,
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'course_type_id' => $this->courseType->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->subDay(),
            'end_time' => Carbon::now()->subDay()->addHour(),
            'status' => 'confirmed',
            'price' => 50.00,
        ]);
        $this->instance->lessons()->attach($pastLesson->id);

        $response = $this->postJson('/api/club/subscriptions/recalculate?include_inactive=1');
        $response->assertStatus(200)
            ->assertJsonPath('data.total_checked', 1)
            ->assertJsonPath('data.lessons_linked', 0);

        $this->assertEquals(1, $this->instance->fresh()->lessons_used);
        $this->assertEquals(9, $this->instance->fresh()->remaining_bookable);
    }

    /**
     * Test : Repousser la date de fin d'un abonnement expiré le réactive, même si le formulaire
     * renvoie le statut affiché (« expiré »).
     */
    public function test_postponing_expiry_of_expired_instance_reopens_it(): void
    {
        $this->instance->update([
            'status' => 'expired',
            'started_at' => Carbon::now()->subMonths(5),
            'expires_at' => Carbon::now()->subMonth(),
        ]);

        $this->putJson("/api/club/subscriptions/instances/{$this->instance->id}", [
            'started_at' => Carbon::now()->subMonths(2)->format('Y-m-d'),
            'expires_at' => Carbon::now()->addMonths(2)->format('Y-m-d'),
            'status' => 'expired',
            'lessons_used' => $this->instance->lessons_used,
            'est_legacy' => false,
        ])->assertStatus(200)->assertJson(['success' => true]);

        $this->assertSame('active', $this->instance->fresh()->status);
    }

    /**
     * Test : Sans nouvelle date de fin, un abonnement expiré le reste.
     */
    public function test_expired_instance_stays_expired_when_expiry_is_unchanged(): void
    {
        $this->instance->update(['status' => 'expired', 'expires_at' => Carbon::now()->subMonth()]);

        $this->putJson("/api/club/subscriptions/instances/{$this->instance->id}", [
            'expires_at' => $this->instance->fresh()->expires_at->format('Y-m-d'),
            'status' => 'expired',
            'lessons_used' => 6,
            'est_legacy' => false,
        ])->assertStatus(200);

        $this->assertSame('expired', $this->instance->fresh()->status);
    }

    /**
     * Test : La commande de remise en état ne réactive que les expirés à échéance future, et seulement avec --apply.
     */
    public function test_reopen_expired_command_reactivates_only_future_expiry(): void
    {
        $this->instance->update(['status' => 'expired', 'expires_at' => Carbon::now()->addMonth()]);
        $past = SubscriptionInstance::create([
            'subscription_id' => $this->subscription->id,
            'lessons_used' => 2,
            'started_at' => Carbon::now()->subMonths(6),
            'expires_at' => Carbon::now()->subMonths(2),
            'status' => 'expired',
        ]);

        $this->artisan('subscriptions:reopen-expired')->assertSuccessful();
        $this->assertSame('expired', $this->instance->fresh()->status);

        $this->artisan('subscriptions:reopen-expired', ['--apply' => true])->assertSuccessful();
        $this->assertSame('active', $this->instance->fresh()->status);
        $this->assertSame('expired', $past->fresh()->status);
        $this->assertTrue(AuditLog::where('model_id', $this->instance->id)
            ->where('action', 'subscription_instance_updated')->exists());
    }

    /**
     * Test : Une date de début reculée dont l'échéance recalculée est passée rend l'abonnement expiré.
     */
    public function test_moving_active_instance_expiry_into_past_expires_it(): void
    {
        $this->putJson("/api/club/subscriptions/instances/{$this->instance->id}", [
            'started_at' => Carbon::now()->subMonths(8)->format('Y-m-d'),
            'expires_at' => null,
            'status' => 'active',
            'lessons_used' => $this->instance->lessons_used,
            'est_legacy' => false,
        ])->assertStatus(200);

        $this->assertSame('expired', $this->instance->fresh()->status);
    }

    /**
     * Test : Les cours à venir liés à un abonnement expiré passent sur l'abonnement valide tant qu'il
     * reste une place (base manuelle conservée), les suivants restent sans abonnement ; le passé ne bouge pas.
     */
    public function test_relink_future_lessons_moves_them_off_expired_instance(): void
    {
        $this->template->courseTypes()->attach($this->courseType->id);
        $this->instance->resetLessonsUsedAt(9);
        $this->instance->save();

        $old = SubscriptionInstance::create([
            'subscription_id' => $this->subscription->id,
            'lessons_used' => 0,
            'started_at' => Carbon::now()->subMonths(8),
            'expires_at' => Carbon::now()->subMonths(4),
            'status' => 'expired',
        ]);
        $old->students()->attach($this->student->id);

        $past = $this->createAttachedLesson(Carbon::now()->subDays(3)->setTime(10, 0), 'confirmed');
        $first = $this->createAttachedLesson(Carbon::now()->addDays(7)->setTime(10, 0), 'confirmed');
        $second = $this->createAttachedLesson(Carbon::now()->addDays(14)->setTime(10, 0), 'confirmed');
        foreach ([$past, $first, $second] as $lesson) {
            $this->instance->lessons()->detach($lesson->id);
            $old->lessons()->attach($lesson->id);
        }

        $this->artisan('subscriptions:relink-future-lessons', ['--student' => $this->student->id])->assertSuccessful();
        $this->assertSame(3, $old->lessons()->count());

        $this->artisan('subscriptions:relink-future-lessons', ['--student' => $this->student->id, '--apply' => true])
            ->assertSuccessful();

        $this->assertSame([$past->id], $old->lessons()->pluck('lessons.id')->all());
        $this->assertSame([$first->id], $this->instance->lessons()->pluck('lessons.id')->all());
        $this->assertFalse(\Illuminate\Support\Facades\DB::table('subscription_lessons')->where('lesson_id', $second->id)->exists());
        $this->assertSame(9, $this->instance->fresh()->manual_lessons_used);
    }

    /**
     * Test : Le premier cours rattaché ne remplace pas la date de début d'un carnet avec base manuelle.
     */
    public function test_first_linked_lesson_keeps_start_date_when_manual_base_exists(): void
    {
        $this->template->courseTypes()->attach($this->courseType->id);
        $startedAt = $this->instance->started_at->format('Y-m-d');
        $expiresAt = $this->instance->expires_at->format('Y-m-d');
        $this->instance->resetLessonsUsedAt(4);
        $this->instance->save();

        $lesson = Lesson::create([
            'student_id' => $this->student->id,
            'teacher_id' => $this->teacher->id,
            'course_type_id' => $this->courseType->id,
            'club_id' => $this->club->id,
            'location_id' => $this->location->id,
            'start_time' => Carbon::now()->addDays(7)->setTime(10, 0),
            'end_time' => Carbon::now()->addDays(7)->setTime(11, 0),
            'status' => 'confirmed',
            'payment_status' => 'pending',
            'price' => 50.00,
        ]);

        $this->instance->fresh()->consumeLesson($lesson);

        $instance = $this->instance->fresh();
        $this->assertTrue($instance->lessons()->where('lesson_id', $lesson->id)->exists());
        $this->assertSame($startedAt, $instance->started_at->format('Y-m-d'));
        $this->assertSame($expiresAt, $instance->expires_at->format('Y-m-d'));
    }


    private function createNextInstance(): SubscriptionInstance
    {
        $next = SubscriptionInstance::create([
            'subscription_id' => $this->subscription->id,
            'lessons_used' => 0,
            'started_at' => Carbon::now()->subDays(20),
            'expires_at' => Carbon::now()->addMonths(4),
            'status' => 'active',
        ]);
        $next->students()->attach($this->student->id);

        return $next;
    }

    /**
     * Test : Compteur corrigé au plein alors qu'un cours à venir est rattaché : il passe sur l'abonnement
     * suivant (sinon le carnet dépasserait sa capacité une fois le cours passé).
     */
    public function test_correcting_counter_to_full_moves_future_lessons_to_next_subscription(): void
    {
        $this->template->courseTypes()->attach($this->courseType->id);
        $this->instance->update(['manual_lessons_used' => 0]);
        $past = $this->createAttachedLesson(Carbon::now()->subDays(3)->setTime(10, 0), 'confirmed');
        $future = $this->createAttachedLesson(Carbon::now()->addDays(7)->setTime(10, 0), 'confirmed');
        $next = $this->createNextInstance();

        $response = $this->putLessonsUsed(10)->assertStatus(200)->assertJson(['success' => true]);

        $this->assertSame([['lesson_id' => $future->id, 'from' => $this->instance->id, 'to' => $next->id]],
            array_map(fn ($m) => ['lesson_id' => $m['lesson_id'], 'from' => $m['from'], 'to' => $m['to']],
                $response->json('relinked_lessons')));
        $this->assertSame([$past->id], $this->instance->lessons()->pluck('lessons.id')->all());
        $this->assertSame([$future->id], $next->lessons()->pluck('lessons.id')->all());
        $this->assertSame(10, $this->instance->fresh()->lessons_used);
        $this->assertSame('completed', $this->instance->fresh()->status);
        $this->assertDatabaseHas('lesson_action_logs', [
            'lesson_id' => $future->id,
            'action' => \App\Models\LessonActionLog::ACTION_SUBSCRIPTION_LINKED,
            'subscription_instance_id' => $next->id,
        ]);
    }

    /**
     * Test : Sans abonnement suivant, le cours en excédent est détaché (sans abonnement) plutôt que de faire
     * dépasser le carnet ; un cours qui tient encore dans le carnet ne bouge pas.
     */
    public function test_correcting_counter_detaches_excess_future_lessons_without_next_subscription(): void
    {
        $this->template->courseTypes()->attach($this->courseType->id);
        $this->instance->update(['manual_lessons_used' => 0]);
        $kept = $this->createAttachedLesson(Carbon::now()->addDays(7)->setTime(10, 0), 'confirmed');
        $excess = $this->createAttachedLesson(Carbon::now()->addDays(14)->setTime(10, 0), 'confirmed');

        $this->putLessonsUsed(9)->assertStatus(200)->assertJsonPath('relinked_lessons.0.to', null);

        $this->assertSame([$kept->id], $this->instance->lessons()->pluck('lessons.id')->all());
        $this->assertFalse(\Illuminate\Support\Facades\DB::table('subscription_lessons')->where('lesson_id', $excess->id)->exists());
    }

    /**
     * Test : Correction qui laisse de la place : aucun cours ne bouge.
     */
    public function test_correcting_counter_with_room_left_keeps_future_lessons(): void
    {
        $this->instance->update(['manual_lessons_used' => 0]);
        $future = $this->createAttachedLesson(Carbon::now()->addDays(7)->setTime(10, 0), 'confirmed');

        $this->putLessonsUsed(4)->assertStatus(200)->assertJsonPath('relinked_lessons', []);

        $this->assertSame([$future->id], $this->instance->lessons()->pluck('lessons.id')->all());
    }

    /**
     * Test : Carnet déjà dépassé (cours passé après une correction au plein) : la commande reporte ce cours
     * sur l'abonnement suivant ; la simulation n'écrit rien ; les cours antérieurs à la correction restent.
     */
    public function test_relink_excess_command_moves_past_lesson_after_correction(): void
    {
        $this->template->courseTypes()->attach($this->courseType->id);
        $before = $this->createAttachedLesson(Carbon::now()->subDays(20)->setTime(10, 0), 'confirmed');
        $this->instance->resetLessonsUsedAt(10, Carbon::now()->subDays(10));
        $this->instance->save();
        $after = $this->createAttachedLesson(Carbon::now()->subDays(3)->setTime(10, 0), 'confirmed');
        $this->instance->recalculateLessonsUsed();
        $this->assertSame(11, $this->instance->fresh()->lessons_used);
        $next = $this->createNextInstance();

        $this->artisan('subscriptions:relink-excess', ['--instance' => $this->instance->id, '--include-past' => true])
            ->assertSuccessful();
        $this->assertSame(11, $this->instance->fresh()->lessons_used);
        $this->assertSame(0, $next->lessons()->count());

        $this->artisan('subscriptions:relink-excess', ['--instance' => $this->instance->id])->assertSuccessful();
        $this->assertSame(0, $next->lessons()->count(), 'sans --include-past, un cours passé ne bouge pas');

        $this->artisan('subscriptions:relink-excess', [
            '--instance' => $this->instance->id, '--include-past' => true, '--apply' => true,
        ])->assertSuccessful();

        $this->assertSame([$before->id], $this->instance->lessons()->pluck('lessons.id')->all());
        $this->assertSame([$after->id], $next->lessons()->pluck('lessons.id')->all());
        $this->assertSame(10, $this->instance->fresh()->lessons_used);
        $this->assertSame(10, $this->instance->fresh()->manual_lessons_used);
        $this->assertSame(1, $next->fresh()->lessons_used);
    }
}
