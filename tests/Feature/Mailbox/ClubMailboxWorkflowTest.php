<?php

namespace Tests\Feature\Mailbox;

use App\Models\ClubMailboxMessage;
use App\Models\Lesson;
use App\Models\Notification;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Messagerie miroir, lot 2 : statut, attribution, note et rattachements d'un e-mail,
 * cloisonnés par club ; filtres et compteurs.
 */
class ClubMailboxWorkflowTest extends TestCase
{
    use MailboxTestHelpers;

    private const MAILBOX_SECRET = 'SecretBoiteDeTest-41!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeMailServers();
    }

    private function studentOfClub(int $clubId, string $email, string $firstName = 'Alex', string $lastName = 'Martin'): Student
    {
        $user = User::factory()->create(['role' => 'student', 'email' => $email]);
        $student = Student::factory()->create(['user_id' => $user->id, 'club_id' => $clubId, 'first_name' => $firstName, 'last_name' => $lastName]);
        DB::table('club_students')->insert([
            'club_id' => $clubId, 'student_id' => $student->id, 'is_active' => true,
            'joined_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $student;
    }

    #[Test]
    public function a_new_email_is_to_do_and_can_be_moved_through_the_statuses(): void
    {
        $user = $this->actingAsClub();
        $this->imap->deliver(1);
        $mailbox = $this->syncedMailbox($user->club_id);
        $message = $this->copiedMessage($mailbox, 1);
        $this->assertSame(ClubMailboxMessage::STATUS_TODO, $message->status);

        $this->patchJson("/api/club/mailbox/messages/{$message->id}", ['status' => 'in_progress', 'note' => '  Rappeler la maman demain  '])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.status_label', 'En cours')
            ->assertJsonPath('data.note', 'Rappeler la maman demain')
            ->assertJsonPath('data.has_note', true);

        $this->patchJson("/api/club/mailbox/messages/{$message->id}", ['status' => 'done'])
            ->assertOk()->assertJsonPath('data.status', 'done');
        $message->refresh();
        $this->assertSame($user->id, $message->status_changed_by_user_id);
        $this->assertSame('Rappeler la maman demain', $message->note, 'un champ absent ne change pas');

        $this->patchJson("/api/club/mailbox/messages/{$message->id}", ['status' => 'archive'])
            ->assertStatus(422)->assertJsonValidationErrors('status');

        // Rien n'est écrit dans la boîte : le métier reste dans activibe.
        $this->assertSame([], $this->imap->seenFlags);
        $this->assertSame([], $this->imap->moved);
    }

    #[Test]
    public function an_email_is_assigned_only_to_a_manager_of_the_same_club_who_is_notified(): void
    {
        $user = $this->actingAsClub();
        $colleague = $this->addManager($user->club_id);
        $outsider = $this->otherClubManager();
        $this->imap->deliver(1);
        $mailbox = $this->syncedMailbox($user->club_id);
        $message = $this->copiedMessage($mailbox, 1);

        $this->getJson('/api/club/mailbox/assignees')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['id' => $outsider->id]);

        $this->patchJson("/api/club/mailbox/messages/{$message->id}", ['assigned_user_id' => $outsider->id])
            ->assertStatus(422)->assertJsonValidationErrors('assigned_user_id');

        $this->patchJson("/api/club/mailbox/messages/{$message->id}", ['assigned_user_id' => $colleague->id])
            ->assertOk()->assertJsonPath('data.assigned_user.id', $colleague->id);

        $notification = Notification::query()->where('user_id', $colleague->id)->where('type', 'mailbox_assigned')->first();
        $this->assertNotNull($notification);
        $this->assertSame('/club/mailbox?message='.$message->id, $notification->data['url']);
        $this->assertStringNotContainsString('Sujet', $notification->message, 'aucun contenu d\'e-mail dans la cloche');

        // S'attribuer un e-mail à soi-même ne notifie personne.
        $this->patchJson("/api/club/mailbox/messages/{$message->id}", ['assigned_user_id' => $user->id])->assertOk();
        $this->assertSame(0, Notification::query()->where('user_id', $user->id)->count());

        $this->patchJson("/api/club/mailbox/messages/{$message->id}", ['assigned_user_id' => null])
            ->assertOk()->assertJsonPath('data.assigned_user', null);
    }

    #[Test]
    public function students_and_lessons_are_linked_and_searched_within_the_club_only(): void
    {
        $user = $this->actingAsClub();
        $student = $this->studentOfClub($user->club_id, 'parent.martin@example.test');
        $otherManager = $this->otherClubManager();
        $otherClubId = DB::table('club_user')->where('user_id', $otherManager->id)->value('club_id');
        $foreign = $this->studentOfClub($otherClubId, 'autre@example.test', 'Alex', 'Ailleurs');
        $lesson = Lesson::factory()->create(['club_id' => $user->club_id, 'student_id' => $student->id, 'start_time' => now()->addDays(3), 'end_time' => now()->addDays(3)->addHour()]);
        $foreignLesson = Lesson::factory()->create(['club_id' => $otherClubId, 'student_id' => $foreign->id, 'start_time' => now()->addDays(3), 'end_time' => now()->addDays(3)->addHour()]);

        $this->imap->deliver(1, from: 'parent.martin@example.test');
        $mailbox = $this->syncedMailbox($user->club_id);
        $message = $this->copiedMessage($mailbox, 1);

        // Proposition par adresse connue, jamais de rattachement d'office.
        $this->getJson("/api/club/mailbox/messages/{$message->id}")->assertOk()
            ->assertJsonPath('data.student', null)
            ->assertJsonPath('data.suggested_students.0.id', $student->id);

        $found = $this->getJson('/api/club/mailbox/link/students?q=Alex')->assertOk()->json('data');
        $this->assertSame([$student->id], array_column($found, 'id'));

        $this->patchJson("/api/club/mailbox/messages/{$message->id}", ['student_id' => $foreign->id])
            ->assertStatus(422)->assertJsonValidationErrors('student_id');
        $this->patchJson("/api/club/mailbox/messages/{$message->id}", ['lesson_id' => $foreignLesson->id])
            ->assertStatus(422)->assertJsonValidationErrors('lesson_id');

        $lessons = $this->getJson("/api/club/mailbox/link/lessons?student_id={$student->id}")->assertOk()->json('data');
        $this->assertSame([$lesson->id], array_column($lessons, 'id'));
        $this->assertSame([], $this->getJson("/api/club/mailbox/link/lessons?student_id={$foreign->id}")->json('data'));

        $this->patchJson("/api/club/mailbox/messages/{$message->id}", ['student_id' => $student->id, 'lesson_id' => $lesson->id])
            ->assertOk()
            ->assertJsonPath('data.student.id', $student->id)
            ->assertJsonPath('data.lesson.id', $lesson->id)
            ->assertJsonPath('data.lesson.label', fn ($label) => is_string($label) && $label !== '');

        $this->getJson('/api/club/mailbox/messages?linked=1')->assertOk()->assertJsonPath('data.total', 1);
    }

    #[Test]
    public function filters_and_counters_follow_status_assignment_and_reading(): void
    {
        $user = $this->actingAsClub();
        $colleague = $this->addManager($user->club_id);
        foreach ([1, 2, 3, 4] as $uid) {
            $this->imap->deliver($uid, subject: 'Sujet '.$uid);
        }
        $mailbox = $this->syncedMailbox($user->club_id);
        $m1 = $this->copiedMessage($mailbox, 1);
        $m2 = $this->copiedMessage($mailbox, 2);
        $m3 = $this->copiedMessage($mailbox, 3);

        $this->patchJson("/api/club/mailbox/messages/{$m1->id}", ['assigned_user_id' => $user->id])->assertOk();
        $this->patchJson("/api/club/mailbox/messages/{$m2->id}", ['assigned_user_id' => $colleague->id, 'status' => 'in_progress'])->assertOk();
        $this->patchJson("/api/club/mailbox/messages/{$m3->id}", ['status' => 'done', 'assigned_user_id' => $user->id])->assertOk();
        $this->getJson("/api/club/mailbox/messages/{$m1->id}")->assertOk();

        $counters = $this->getJson('/api/club/mailbox/counters')->assertOk()->json('data.counters');
        $this->assertSame(4, $counters['total']);
        $this->assertSame(3, $counters['unread']);
        $this->assertSame(2, $counters['todo']);
        $this->assertSame(1, $counters['in_progress']);
        $this->assertSame(1, $counters['done']);
        $this->assertSame(3, $counters['open']);
        $this->assertSame(1, $counters['assigned_to_me'], 'un e-mail traité ne compte plus');

        $this->getJson('/api/club/mailbox/messages?assigned=me')->assertOk()->assertJsonPath('data.total', 2);
        $this->getJson('/api/club/mailbox/messages?assigned=none')->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson('/api/club/mailbox/messages?status=open')->assertOk()->assertJsonPath('data.total', 3);
        $this->getJson('/api/club/mailbox/messages?status=done')->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson('/api/club/mailbox/messages?status=todo&unread=1')->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson('/api/club/mailbox/messages?q=Sujet%202')->assertOk()->assertJsonPath('data.total', 1);
    }

    #[Test]
    public function another_club_or_a_simple_member_cannot_read_or_change_the_workflow(): void
    {
        $owner = $this->actingAsClub();
        $this->imap->deliver(1);
        $mailbox = $this->syncedMailbox($owner->club_id);
        $message = $this->copiedMessage($mailbox, 1);

        $outsider = $this->otherClubManager();
        $this->mailboxFor((int) DB::table('club_user')->where('user_id', $outsider->id)->value('club_id'));
        Sanctum::actingAs($outsider);
        $this->patchJson("/api/club/mailbox/messages/{$message->id}", ['status' => 'done'])->assertNotFound();
        $this->getJson('/api/club/mailbox/link/students?q=Alex')->assertOk()->assertJsonCount(0, 'data');

        $member = $this->addManager($owner->club_id, 'member');
        Sanctum::actingAs($member);
        $this->patchJson("/api/club/mailbox/messages/{$message->id}", ['status' => 'done'])->assertForbidden();
        $this->getJson('/api/club/mailbox/counters')->assertForbidden();
        $this->getJson('/api/club/mailbox/assignees')->assertForbidden();

        $this->assertSame(ClubMailboxMessage::STATUS_TODO, $message->fresh()->status);
    }

    #[Test]
    public function the_workflow_survives_a_uidvalidity_change_by_message_id(): void
    {
        $user = $this->actingAsClub();
        $this->imap->deliver(1, messageId: '<stable-1@example.test>');
        $mailbox = $this->syncedMailbox($user->club_id);
        $message = $this->copiedMessage($mailbox, 1);
        $this->patchJson("/api/club/mailbox/messages/{$message->id}", ['status' => 'in_progress', 'note' => 'Suivi', 'assigned_user_id' => $user->id])->assertOk();

        $this->imap->uidValidity = 2000;
        $this->syncMailbox($mailbox);

        $copy = ClubMailboxMessage::query()->where('club_mailbox_id', $mailbox->id)->sole();
        $this->assertSame(2000, $copy->uid_validity);
        $this->assertSame('in_progress', $copy->status);
        $this->assertSame('Suivi', $copy->note);
        $this->assertSame($user->id, $copy->assigned_user_id);
        $this->assertSame(0, Notification::query()->where('type', 'mailbox_new_messages')->count(), 'une copie refaite n\'est pas « nouvelle »');
    }
}
