<?php

namespace Tests\Feature\Api;

use App\Models\Club;
use App\Models\CourseType;
use App\Models\Lesson;
use App\Models\Location;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Élèves et parents qui n'arrivaient pas à annuler un cours :
 * - délai d'annulation du club/abonnement ≠ 8 h (l'écran supposait 8 h et n'envoyait pas la raison) ;
 * - foyer : élève envoyé hors foyer (élève principal d'un cours collectif) ou absent (appli mobile).
 */
class StudentLessonCancellationHouseholdDeadlineTest extends TestCase
{
    private function lessonFor(Student $student, Club $club, int $hoursFromNow): Lesson
    {
        $start = Carbon::now()->addHours($hoursFromNow)->addMinutes(5);

        return Lesson::factory()
            ->forClub($club)
            ->forTeacher(Teacher::factory()->create())
            ->forStudent($student)
            ->create([
                'status' => 'confirmed',
                'start_time' => $start,
                'end_time' => $start->copy()->addHour(),
                'course_type_id' => CourseType::factory()->create()->id,
                'location_id' => Location::factory()->create()->id,
            ]);
    }

    #[Test]
    public function policy_uses_club_deadline_instead_of_eight_hours(): void
    {
        $user = $this->actingAsStudent();
        $club = Club::factory()->create(['default_cancellation_deadline_hours' => 24]);
        $lesson = $this->lessonFor($user->student, $club, 10);

        $response = $this->getJson("/api/student/bookings/{$lesson->id}/cancellation-policy");

        $response->assertOk()->assertJson([
            'success' => true,
            'data' => [
                'can_cancel' => true,
                'cancellation_deadline_hours' => 24,
                'is_late' => true,
                'is_collective_withdrawal' => false,
                'student_id' => $user->student->id,
            ],
        ]);
    }

    #[Test]
    public function policy_does_not_ask_reason_when_club_deadline_is_shorter_than_eight_hours(): void
    {
        $user = $this->actingAsStudent();
        $club = Club::factory()->create(['default_cancellation_deadline_hours' => 4]);
        $lesson = $this->lessonFor($user->student, $club, 6);

        $this->getJson("/api/student/bookings/{$lesson->id}/cancellation-policy")
            ->assertOk()
            ->assertJsonPath('data.cancellation_deadline_hours', 4)
            ->assertJsonPath('data.is_late', false);

        $this->putJson("/api/student/bookings/{$lesson->id}/cancel", ['reason' => ''])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame('cancelled', $lesson->fresh()->status);
    }

    #[Test]
    public function late_cancel_without_reason_returns_clear_message_with_real_deadline(): void
    {
        // Écran d'avant : 10 h avant le cours = « plus de 8 h », aucune raison envoyée ;
        // le club exige 24 h → 422 « The cancellation reason field is required. » incompréhensible.
        $user = $this->actingAsStudent();
        $club = Club::factory()->create(['default_cancellation_deadline_hours' => 24]);
        $lesson = $this->lessonFor($user->student, $club, 10);

        $response = $this->putJson("/api/student/bookings/{$lesson->id}/cancel", [
            'reason' => '',
            'active_student_id' => $user->student->id,
        ]);

        $response->assertStatus(422)->assertJson([
            'success' => false,
            'code' => 'late_cancellation_reason_required',
            'cancellation_deadline_hours' => 24,
        ]);
        $this->assertStringContainsString('24 h', $response->json('message'));
        $this->assertSame('confirmed', $lesson->fresh()->status);

        $this->putJson("/api/student/bookings/{$lesson->id}/cancel", [
            'cancellation_reason' => 'other',
            'active_student_id' => $user->student->id,
        ])->assertOk();
        $lesson->refresh();
        $this->assertSame('cancelled', $lesson->status);
        $this->assertTrue((bool) $lesson->cancellation_count_in_subscription);
    }

    #[Test]
    public function parent_cancels_child_participation_when_main_student_is_outside_household(): void
    {
        // Compte parent : fiche par défaut A + enfant B sur le même compte. Cours collectif dont
        // l'élève principal X est hors foyer ; tableau de bord/liste envoyaient active_student_id = X.
        $user = $this->actingAsStudent();
        $childB = Student::factory()->create(['user_id' => $user->id]);
        $outsider = Student::factory()->create([
            'user_id' => User::factory()->create(['role' => 'student'])->id,
        ]);
        $club = Club::factory()->create();
        $lesson = $this->lessonFor($outsider, $club, 30);
        $lesson->students()->syncWithoutDetaching([$outsider->id, $childB->id]);

        $response = $this->putJson("/api/student/bookings/{$lesson->id}/cancel", [
            'reason' => '',
            'active_student_id' => $outsider->id,
        ]);

        $response->assertOk()->assertJson(['success' => true]);
        $lesson->refresh();
        $this->assertSame('confirmed', $lesson->status, 'Le cours reste maintenu pour l\'autre participant');
        $this->assertFalse($lesson->students()->where('students.id', $childB->id)->exists());
        $this->assertSame((int) $outsider->id, (int) $lesson->student_id);
    }

    #[Test]
    public function parent_cancels_second_child_lesson_without_active_student_id(): void
    {
        // Appli mobile : aucune fiche envoyée → avant, fiche par défaut A → 404 sur le cours de B.
        $user = $this->actingAsStudent();
        $childB = Student::factory()->create(['user_id' => $user->id]);
        $lesson = $this->lessonFor($childB, Club::factory()->create(), 30);

        $this->putJson("/api/student/bookings/{$lesson->id}/cancel")
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame('cancelled', $lesson->fresh()->status);
    }

    #[Test]
    public function merged_account_cancels_lesson_of_other_household_account(): void
    {
        $root = User::factory()->create(['role' => 'student', 'status' => 'active', 'is_active' => true]);
        Student::factory()->create(['user_id' => $root->id]);
        $merged = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'is_active' => true,
            'household_root_id' => $root->id,
        ]);
        $mergedStudent = Student::factory()->create(['user_id' => $merged->id]);
        Sanctum::actingAs($root);

        $lesson = $this->lessonFor($mergedStudent, Club::factory()->create(), 30);

        $this->putJson("/api/student/bookings/{$lesson->id}/cancel", ['reason' => ''])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame('cancelled', $lesson->fresh()->status);
    }

    #[Test]
    public function lesson_outside_household_returns_french_404(): void
    {
        $this->actingAsStudent();
        $outsider = Student::factory()->create([
            'user_id' => User::factory()->create(['role' => 'student'])->id,
        ]);
        $lesson = $this->lessonFor($outsider, Club::factory()->create(), 30);

        $this->getJson("/api/student/bookings/{$lesson->id}/cancellation-policy")->assertStatus(404);
        $response = $this->putJson("/api/student/bookings/{$lesson->id}/cancel");
        $response->assertStatus(404)->assertJson(['success' => false]);
        $this->assertStringContainsString('Ce cours ne figure plus parmi vos cours', $response->json('message'));
        $this->assertSame('confirmed', $lesson->fresh()->status);
    }

    #[Test]
    public function policy_explains_refusal_for_started_lesson(): void
    {
        $user = $this->actingAsStudent();
        $lesson = $this->lessonFor($user->student, Club::factory()->create(), -2);

        $this->getJson("/api/student/bookings/{$lesson->id}/cancellation-policy")
            ->assertOk()
            ->assertJsonPath('data.can_cancel', false)
            ->assertJsonPath('data.refusal_message', 'Impossible d\'annuler un cours qui a déjà commencé.');
    }
}
