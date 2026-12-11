<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Models\Lesson;
use App\Models\Teacher;
use App\Models\Student;
use App\Models\CourseType;
use App\Models\Location;
use App\Models\Club;
use App\Models\Subscription;
use App\Models\SubscriptionInstance;
use App\Models\SubscriptionRecurringSlot;
use App\Models\SubscriptionTemplate;
use Carbon\Carbon;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

class LessonFutureLessonsUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected $club;
    protected $teacher;
    protected $student;
    protected $courseType;
    protected $location;
    protected $subscriptionInstance;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Créer le club et l'utilisateur
        $user = $this->actingAsClub();
        $this->club = Club::find($user->club_id);
        
        // Créer les entités nécessaires
        $this->teacher = Teacher::factory()->create();
        $this->teacher->clubs()->attach($this->club->id, [
            'is_active' => true,
            'joined_at' => now(),
        ]);
        $this->student = Student::factory()->create(['club_id' => $this->club->id]);
        $this->courseType = CourseType::factory()->create();
        $this->location = Location::factory()->create();

        $template = SubscriptionTemplate::create([
            'club_id' => $this->club->id,
            'model_number' => 'TEST001',
            'total_lessons' => 20,
            'validity_months' => 12,
            'price' => 200.00,
            'is_active' => true,
        ]);
        $template->courseTypes()->attach($this->courseType->id);

        $subscription = Subscription::create([
            'club_id' => $this->club->id,
            'subscription_template_id' => $template->id,
            'subscription_number' => 'SUB-TEST-FUTURE-' . uniqid(),
        ]);

        $this->subscriptionInstance = SubscriptionInstance::create([
            'subscription_id' => $subscription->id,
            'status' => 'active',
            'lessons_used' => 0,
            'started_at' => now()->subDays(30),
            'expires_at' => now()->addMonths(6),
        ]);
        $this->subscriptionInstance->students()->attach($this->student->id);
    }

    /** @test */
    public function it_can_update_single_lesson_without_affecting_future_lessons()
    {
        // Créer plusieurs cours liés à l'abonnement
        $baseDate = Carbon::parse('2025-12-01 10:00:00');
        
        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek());
        $lesson3 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(2));
        
        // Mettre à jour uniquement le premier cours
        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => '2025-12-01 14:00:00',
            'update_scope' => 'single'
        ]);
        
        $response->assertStatus(200);
        
        // Vérifier que seul le premier cours a été modifié
        $lesson1->refresh();
        $lesson2->refresh();
        $lesson3->refresh();
        
        $this->assertEquals('2025-12-01 14:00:00', $lesson1->start_time);
        $this->assertEquals('2025-12-08 10:00:00', $lesson2->start_time);
        $this->assertEquals('2025-12-15 10:00:00', $lesson3->start_time);
    }

    /** @test */
    public function it_can_update_all_future_lessons_with_time_offset()
    {
        // Créer plusieurs cours liés à l'abonnement
        $baseDate = Carbon::parse('2025-12-01 10:00:00');
        
        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek());
        $lesson3 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(2));
        
        // Mettre à jour le premier cours avec décalage horaire (+2 heures)
        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => '2025-12-01 12:00:00', // +2h
            'update_scope' => 'all_future'
        ]);
        
        $response->assertStatus(200);
        
        // Vérifier que tous les cours ont été décalés de +2h
        $lesson1->refresh();
        $lesson2->refresh();
        $lesson3->refresh();
        
        $this->assertEquals('2025-12-01 12:00:00', $lesson1->start_time);
        $this->assertEquals('2025-12-08 12:00:00', $lesson2->start_time);
        $this->assertEquals('2025-12-15 12:00:00', $lesson3->start_time);
    }

    /** @test */
    public function it_can_update_all_future_lessons_with_date_offset()
    {
        // Créer plusieurs cours liés à l'abonnement (tous les samedis)
        $baseDate = Carbon::parse('2025-12-06 10:00:00'); // Samedi
        
        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek());
        $lesson3 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(2));
        
        // Décaler le premier cours d'un jour (samedi -> dimanche)
        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => '2025-12-07 10:00:00', // +1 jour
            'update_scope' => 'all_future'
        ]);
        
        $response->assertStatus(200);
        
        // Vérifier que tous les cours ont été décalés de +1 jour
        $lesson1->refresh();
        $lesson2->refresh();
        $lesson3->refresh();
        
        $this->assertEquals('2025-12-07 10:00:00', $lesson1->start_time);
        $this->assertEquals('2025-12-14 10:00:00', $lesson2->start_time);
        $this->assertEquals('2025-12-21 10:00:00', $lesson3->start_time);
    }

    /** @test */
    public function it_can_update_all_future_lessons_with_both_date_and_time_offset()
    {
        // Créer plusieurs cours liés à l'abonnement
        $baseDate = Carbon::parse('2025-12-06 08:00:00'); // Samedi 8h
        
        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek());
        $lesson3 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(2));
        
        // Décaler le premier cours de +1 jour et +2h40
        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => '2025-12-07 10:40:00', // +1 jour, +2h40
            'update_scope' => 'all_future'
        ]);
        
        $response->assertStatus(200);
        
        // Vérifier que tous les cours ont été décalés de +1 jour et +2h40
        $lesson1->refresh();
        $lesson2->refresh();
        $lesson3->refresh();
        
        $this->assertEquals('2025-12-07 10:40:00', $lesson1->start_time);
        $this->assertEquals('2025-12-14 10:40:00', $lesson2->start_time);
        $this->assertEquals('2025-12-21 10:40:00', $lesson3->start_time);
    }

    /** @test */
    public function it_can_update_all_future_lessons_with_negative_time_offset()
    {
        // Créer plusieurs cours liés à l'abonnement
        $baseDate = Carbon::parse('2025-12-01 14:00:00');
        
        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek());
        $lesson3 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(2));
        
        // Décaler le premier cours de -2 heures
        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => '2025-12-01 12:00:00', // -2h
            'update_scope' => 'all_future'
        ]);
        
        $response->assertStatus(200);
        
        // Vérifier que tous les cours ont été décalés de -2h
        $lesson1->refresh();
        $lesson2->refresh();
        $lesson3->refresh();
        
        $this->assertEquals('2025-12-01 12:00:00', $lesson1->start_time);
        $this->assertEquals('2025-12-08 12:00:00', $lesson2->start_time);
        $this->assertEquals('2025-12-15 12:00:00', $lesson3->start_time);
    }

    /** @test */
    public function it_does_not_update_cancelled_lessons()
    {
        // Créer plusieurs cours liés à l'abonnement
        $baseDate = Carbon::parse('2025-12-01 10:00:00');
        
        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek(), 'cancelled');
        $lesson3 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(2));
        
        // Mettre à jour avec décalage
        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => '2025-12-01 12:00:00',
            'update_scope' => 'all_future'
        ]);
        
        $response->assertStatus(200);
        
        // Vérifier que le cours annulé n'a pas été modifié
        $lesson1->refresh();
        $lesson2->refresh();
        $lesson3->refresh();
        
        $this->assertEquals('2025-12-01 12:00:00', $lesson1->start_time);
        $this->assertEquals('2025-12-08 10:00:00', $lesson2->start_time); // Non modifié
        $this->assertEquals('2025-12-15 12:00:00', $lesson3->start_time);
    }

    /** @test */
    public function it_returns_count_of_updated_future_lessons()
    {
        // Créer plusieurs cours liés à l'abonnement
        $baseDate = Carbon::parse('2025-12-01 10:00:00');
        
        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek());
        $lesson3 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(2));
        
        // Mettre à jour avec all_future
        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => '2025-12-01 12:00:00',
            'update_scope' => 'all_future'
        ]);
        
        $response->assertStatus(200);
        
        // Vérifier que le message contient le nombre de cours mis à jour
        $this->assertStringContainsString('2 cours futur(s)', $response->json('message'));
    }

    /** @test */
    public function it_updates_end_time_correctly_for_future_lessons()
    {
        // Créer plusieurs cours liés à l'abonnement
        $baseDate = Carbon::parse('2025-12-01 10:00:00');
        
        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek());
        
        // Mettre à jour avec décalage et durée explicite
        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => '2025-12-01 12:00:00',
            'duration' => 60,
            'update_scope' => 'all_future'
        ]);
        
        $response->assertStatus(200);
        
        // Vérifier que end_time est correctement calculé (start_time + duration)
        $lesson1->refresh();
        $lesson2->refresh();
        
        // Vérifier que end_time est après start_time (durée positive)
        $lesson1EndTime = Carbon::parse($lesson1->end_time);
        $lesson1StartTime = Carbon::parse($lesson1->start_time);
        $this->assertTrue($lesson1EndTime->gt($lesson1StartTime), 'end_time should be after start_time for lesson1');
        
        $lesson2EndTime = Carbon::parse($lesson2->end_time);
        $lesson2StartTime = Carbon::parse($lesson2->start_time);
        $this->assertTrue($lesson2EndTime->gt($lesson2StartTime), 'end_time should be after start_time for lesson2');
    }

    /** @test */
    public function it_updates_future_lessons_with_exact_time_replacement()
    {
        // Créer plusieurs cours liés à l'abonnement (tous les samedis à 10:20)
        $baseDate = Carbon::parse('2025-11-01 10:20:00'); // Samedi
        
        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek()); // 08/11/2025 10:20
        $lesson3 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(2)); // 15/11/2025 10:20
        $lesson4 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(3)); // 22/11/2025 10:20
        
        // Mettre à jour le premier cours : changer l'heure de 10:20 à 10:40 (même jour)
        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => '2025-11-01 10:40:00', // Même jour, heure changée
            'update_scope' => 'all_future'
        ]);
        
        $response->assertStatus(200);
        
        // Vérifier que tous les cours futurs ont maintenant l'heure 10:40 (dates préservées)
        $lesson1->refresh();
        $lesson2->refresh();
        $lesson3->refresh();
        $lesson4->refresh();
        
        $this->assertEquals('2025-11-01 10:40:00', $lesson1->start_time);
        $this->assertEquals('2025-11-08 10:40:00', $lesson2->start_time); // Date préservée, heure changée
        $this->assertEquals('2025-11-15 10:40:00', $lesson3->start_time); // Date préservée, heure changée
        $this->assertEquals('2025-11-22 10:40:00', $lesson4->start_time); // Date préservée, heure changée
    }

    /** @test */
    public function it_updates_future_lessons_with_date_and_time_change()
    {
        // Créer plusieurs cours liés à l'abonnement (tous les samedis à 10:20)
        $baseDate = Carbon::parse('2025-11-01 10:20:00'); // Samedi
        
        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek()); // 08/11/2025 10:20
        $lesson3 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(2)); // 15/11/2025 10:20
        
        // Mettre à jour le premier cours : changer le jour ET l'heure (samedi 10:20 -> dimanche 14:30)
        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => '2025-11-02 14:30:00', // Dimanche suivant, nouvelle heure
            'update_scope' => 'all_future'
        ]);
        
        $response->assertStatus(200);
        
        // Vérifier que tous les cours futurs ont maintenant l'heure 14:30
        // Les dates doivent être décalées d'un jour (samedi -> dimanche)
        $lesson1->refresh();
        $lesson2->refresh();
        $lesson3->refresh();
        
        $this->assertEquals('2025-11-02 14:30:00', $lesson1->start_time);
        $this->assertEquals('2025-11-09 14:30:00', $lesson2->start_time); // Date décalée d'un jour, heure changée
        $this->assertEquals('2025-11-16 14:30:00', $lesson3->start_time); // Date décalée d'un jour, heure changée
    }

    /** @test */
    public function it_moves_all_future_lessons_when_only_time_changes(): void
    {
        $baseDate = Carbon::parse('2025-12-01 18:00:00');

        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek());
        $lesson3 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(2));

        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => '2025-12-01 14:20:00',
            'update_scope' => 'all_future',
        ]);

        $response->assertStatus(200);

        $lesson1->refresh();
        $lesson2->refresh();
        $lesson3->refresh();

        $this->assertEquals('2025-12-01 14:20:00', $lesson1->start_time);
        $this->assertEquals('2025-12-08 14:20:00', $lesson2->start_time);
        $this->assertEquals('2025-12-15 14:20:00', $lesson3->start_time);
    }

    /** @test */
    public function it_relocates_subscription_recurring_slot_on_all_future_time_change(): void
    {
        $baseDate = Carbon::parse('2025-12-01 18:00:00');

        $lesson1 = $this->createLessonForSubscription($baseDate);
        $this->createLessonForSubscription($baseDate->copy()->addWeek());

        $recurringSlot = SubscriptionRecurringSlot::create([
            'subscription_instance_id' => $this->subscriptionInstance->id,
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'day_of_week' => $baseDate->dayOfWeek,
            'start_time' => '18:00:00',
            'end_time' => '19:00:00',
            'recurring_interval' => 1,
            'start_date' => $baseDate->copy()->startOfDay(),
            'end_date' => $baseDate->copy()->addMonths(6),
            'status' => 'active',
        ]);

        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => '2025-12-01 14:20:00',
            'update_scope' => 'all_future',
        ]);

        $response->assertStatus(200);

        $recurringSlot->refresh();
        $this->assertEquals('14:20:00', $recurringSlot->start_time);
        $this->assertEquals('15:20:00', $recurringSlot->end_time);
        $this->assertEquals('active', $recurringSlot->status);

        $oldSlotStillActive = SubscriptionRecurringSlot::where('subscription_instance_id', $this->subscriptionInstance->id)
            ->where('student_id', $this->student->id)
            ->where('start_time', '18:00:00')
            ->where('status', 'active')
            ->exists();

        $this->assertFalse($oldSlotStillActive);
    }

    /** @test */
    public function it_releases_old_slot_when_recurring_interval_changes(): void
    {
        $baseDate = Carbon::parse('2026-12-07 10:00:00'); // lundi futur

        $lesson1 = $this->createLessonForSubscription($baseDate);
        $this->createLessonForSubscription($baseDate->copy()->addWeek());

        $oldSlot = SubscriptionRecurringSlot::create([
            'subscription_instance_id' => $this->subscriptionInstance->id,
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'day_of_week' => $baseDate->dayOfWeek,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'recurring_interval' => 1,
            'start_date' => $baseDate->copy()->startOfDay(),
            'end_date' => $baseDate->copy()->addMonths(6),
            'status' => 'active',
        ]);

        $newStart = $baseDate->copy()->setTime(14, 30, 0);

        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => $newStart->format('Y-m-d H:i:s'),
            'duration' => 60,
            'update_scope' => 'all_future',
            'recurring_interval' => 2,
        ]);

        $response->assertStatus(200);

        $oldSlot->refresh();
        $this->assertEquals('cancelled', $oldSlot->status);

        $activeAtOldTime = SubscriptionRecurringSlot::where('subscription_instance_id', $this->subscriptionInstance->id)
            ->where('student_id', $this->student->id)
            ->where('start_time', '10:00:00')
            ->where('status', 'active')
            ->exists();

        $this->assertFalse($activeAtOldTime);

        $activeAtNewTime = SubscriptionRecurringSlot::where('subscription_instance_id', $this->subscriptionInstance->id)
            ->where('student_id', $this->student->id)
            ->where('start_time', '14:30:00')
            ->where('status', 'active')
            ->exists();

        $this->assertTrue($activeAtNewTime);
    }

    /** @test */
    public function it_does_not_soft_delete_futures_when_recurring_interval_unchanged(): void
    {
        $baseDate = Carbon::parse('2025-12-01 10:00:00');

        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek());
        $lesson3 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(2));

        SubscriptionRecurringSlot::create([
            'subscription_instance_id' => $this->subscriptionInstance->id,
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'day_of_week' => $baseDate->dayOfWeek,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'recurring_interval' => 1,
            'start_date' => $baseDate->copy()->startOfDay(),
            'end_date' => $baseDate->copy()->addMonths(6),
            'status' => 'active',
        ]);

        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => '2025-12-01 14:00:00',
            'duration' => 60,
            'update_scope' => 'all_future',
            'recurring_interval' => 1, // identique à la série
        ]);

        $response->assertStatus(200);

        $this->assertNull($lesson2->fresh()->deleted_at);
        $this->assertNull($lesson3->fresh()->deleted_at);
        $this->assertEquals('2025-12-08 14:00:00', $lesson2->fresh()->start_time);
        $this->assertEquals('2025-12-15 14:00:00', $lesson3->fresh()->start_time);

        $activeSlot = SubscriptionRecurringSlot::where('subscription_instance_id', $this->subscriptionInstance->id)
            ->where('status', 'active')
            ->where('start_time', '14:00:00')
            ->first();
        $this->assertNotNull($activeSlot);
        $this->assertEquals(1, $activeSlot->recurring_interval);
    }

    /** @test */
    public function it_syncs_recurring_slot_teacher_on_all_future_teacher_only_change(): void
    {
        $baseDate = Carbon::parse('2025-12-01 10:00:00');
        $newTeacher = Teacher::factory()->create(['club_id' => $this->club->id]);

        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek());

        $slot = SubscriptionRecurringSlot::create([
            'subscription_instance_id' => $this->subscriptionInstance->id,
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'day_of_week' => $baseDate->dayOfWeek,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'recurring_interval' => 1,
            'start_date' => $baseDate->copy()->startOfDay(),
            'end_date' => $baseDate->copy()->addMonths(6),
            'status' => 'active',
        ]);

        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => $baseDate->format('Y-m-d H:i:s'),
            'teacher_id' => $newTeacher->id,
            'update_scope' => 'all_future',
        ]);

        $response->assertStatus(200);

        $this->assertEquals($newTeacher->id, $lesson1->fresh()->teacher_id);
        $this->assertEquals($newTeacher->id, $lesson2->fresh()->teacher_id);
        $this->assertEquals($newTeacher->id, $slot->fresh()->teacher_id);
        $this->assertEquals('active', $slot->fresh()->status);
        $this->assertEquals('10:00:00', $slot->fresh()->start_time);
    }

    /** @test */
    public function it_preserves_future_teacher_exceptions_on_all_future_teacher_change(): void
    {
        $baseDate = Carbon::parse('2025-12-01 10:00:00');
        $newTeacher = Teacher::factory()->create();
        $newTeacher->clubs()->attach($this->club->id, [
            'is_active' => true,
            'joined_at' => now(),
        ]);
        $exceptionTeacher = Teacher::factory()->create();
        $exceptionTeacher->clubs()->attach($this->club->id, [
            'is_active' => true,
            'joined_at' => now(),
        ]);

        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek());
        $lesson3 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(2));
        $lesson2->update(['teacher_id' => $exceptionTeacher->id]);

        SubscriptionRecurringSlot::create([
            'subscription_instance_id' => $this->subscriptionInstance->id,
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'day_of_week' => $baseDate->dayOfWeek,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'recurring_interval' => 1,
            'start_date' => $baseDate->copy()->startOfDay(),
            'end_date' => $baseDate->copy()->addMonths(6),
            'status' => 'active',
        ]);

        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => $baseDate->format('Y-m-d H:i:s'),
            'teacher_id' => $newTeacher->id,
            'update_scope' => 'all_future',
        ]);

        $response->assertStatus(200);
        $this->assertEquals($newTeacher->id, $lesson1->fresh()->teacher_id);
        $this->assertEquals($exceptionTeacher->id, $lesson2->fresh()->teacher_id);
        $this->assertEquals($newTeacher->id, $lesson3->fresh()->teacher_id);
        $this->assertSame(1, $response->json('skipped_future_lessons_count'));
        $this->assertSame($lesson2->id, $response->json('skipped_future_lessons.0.id'));
        $this->assertDatabaseHas('lesson_movement_histories', [
            'lesson_id' => $lesson2->id,
            'event' => 'teacher_exception_skipped',
        ]);
    }

    /** @test */
    public function it_can_force_teacher_on_exceptions_with_all_future(): void
    {
        $baseDate = Carbon::parse('2025-12-01 10:00:00');
        $newTeacher = Teacher::factory()->create();
        $newTeacher->clubs()->attach($this->club->id, [
            'is_active' => true,
            'joined_at' => now(),
        ]);
        $exceptionTeacher = Teacher::factory()->create();
        $exceptionTeacher->clubs()->attach($this->club->id, [
            'is_active' => true,
            'joined_at' => now(),
        ]);

        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek());
        $lesson2->update(['teacher_id' => $exceptionTeacher->id]);

        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => $baseDate->format('Y-m-d H:i:s'),
            'teacher_id' => $newTeacher->id,
            'update_scope' => 'all_future',
            'force_teacher_on_exceptions' => true,
        ]);

        $response->assertStatus(200);
        $this->assertEquals($newTeacher->id, $lesson1->fresh()->teacher_id);
        $this->assertEquals($newTeacher->id, $lesson2->fresh()->teacher_id);
        $this->assertSame(0, $response->json('skipped_future_lessons_count'));
    }

    /**
     * Incident du 11/12/2026 : la série avait basculé sur le carnet suivant de l'élève. « Tous les cours
     * futurs » ne changeait le moniteur que sur le carnet du cours modifié : la série et les cours du
     * carnet suivant gardaient l'ancien moniteur.
     *
     * @test
     */
    public function it_syncs_teacher_on_series_and_lessons_of_the_next_subscription_on_all_future_change(): void
    {
        $baseDate = Carbon::parse('2025-12-01 10:00:00');
        $newTeacher = Teacher::factory()->create(['club_id' => $this->club->id]);

        $lesson1 = $this->createLessonForSubscription($baseDate);
        $lesson2 = $this->createLessonForSubscription($baseDate->copy()->addWeek());

        $nextTemplate = SubscriptionTemplate::create([
            'club_id' => $this->club->id,
            'model_number' => 'TEST-NEXT',
            'total_lessons' => 20,
            'validity_months' => 12,
            'price' => 200.00,
            'is_active' => true,
        ]);
        $nextTemplate->courseTypes()->attach($this->courseType->id);
        $nextInstance = SubscriptionInstance::create([
            'subscription_id' => Subscription::create([
                'club_id' => $this->club->id,
                'subscription_template_id' => $nextTemplate->id,
                'subscription_number' => 'SUB-TEST-NEXT-'.uniqid(),
            ])->id,
            'status' => 'active',
            'lessons_used' => 0,
            'started_at' => $baseDate->copy()->addWeeks(2)->startOfDay(),
            'expires_at' => $baseDate->copy()->addMonths(6),
        ]);
        $nextInstance->students()->attach($this->student->id);

        $lesson3 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(2));
        $lesson4 = $this->createLessonForSubscription($baseDate->copy()->addWeeks(3));
        foreach ([$lesson3, $lesson4] as $l) {
            $l->subscriptionInstances()->sync([$nextInstance->id]);
        }

        $seriesFields = [
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'day_of_week' => $baseDate->dayOfWeek,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'recurring_interval' => 1,
            'status' => 'active',
        ];
        // La série a basculé sur le carnet suivant
        $slot = SubscriptionRecurringSlot::create($seriesFields + [
            'subscription_instance_id' => $nextInstance->id,
            'start_date' => $baseDate->copy()->subMonths(6)->startOfDay(),
            'end_date' => $baseDate->copy()->addMonths(6),
        ]);
        // Ancienne série terminée avant le cours modifié : n'est plus « la » série du créneau
        $endedSlot = SubscriptionRecurringSlot::create($seriesFields + [
            'subscription_instance_id' => $nextInstance->id,
            'start_date' => $baseDate->copy()->subMonths(9)->startOfDay(),
            'end_date' => $baseDate->copy()->subMonths(3),
        ]);

        $response = $this->putJson("/api/lessons/{$lesson1->id}", [
            'start_time' => $baseDate->format('Y-m-d H:i:s'),
            'teacher_id' => $newTeacher->id,
            'update_scope' => 'all_future',
        ]);

        $response->assertStatus(200);

        foreach ([$lesson1, $lesson2, $lesson3, $lesson4] as $l) {
            $this->assertEquals($newTeacher->id, $l->fresh()->teacher_id, "cours #{$l->id}");
        }
        $this->assertEquals($newTeacher->id, $slot->fresh()->teacher_id);
        $this->assertEquals($this->teacher->id, $endedSlot->fresh()->teacher_id);
        // Les cours restent sur leur carnet
        $this->assertTrue($nextInstance->lessons()->where('lessons.id', $lesson4->id)->exists());
    }

    /**
     * Helper pour créer un cours lié à l'abonnement
     */
    protected function createLessonForSubscription(Carbon $startTime, string $status = 'confirmed'): Lesson
    {
        $lesson = Lesson::factory()->create([
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'course_type_id' => $this->courseType->id,
            'location_id' => $this->location->id,
            'club_id' => $this->club->id,
            'start_time' => $startTime->format('Y-m-d H:i:s'),
            'end_time' => $startTime->copy()->addMinutes(60)->format('Y-m-d H:i:s'),
            'status' => $status
        ]);
        
        // Lier le cours à l'instance d'abonnement
        $lesson->subscriptionInstances()->attach($this->subscriptionInstance->id);
        
        return $lesson;
    }
}

