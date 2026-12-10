<?php

namespace App\Http\Resources;

use App\Models\Lesson;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cours proposé au rattachement d'un e-mail (date, type, élève, moniteur).
 *
 * @mixin Lesson
 */
class ClubMailboxLessonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'start_time' => $this->start_time?->toIso8601String(),
            'status' => $this->status,
            'label' => self::label($this->resource),
        ];
    }

    public static function label(Lesson $lesson): string
    {
        $parts = [];
        if ($lesson->start_time) {
            $parts[] = $lesson->start_time->copy()->setTimezone('Europe/Brussels')->locale('fr')->isoFormat('ddd D MMM YYYY HH:mm');
        }
        if ($lesson->relationLoaded('courseType') && $lesson->courseType?->name) {
            $parts[] = $lesson->courseType->name;
        }
        if ($lesson->relationLoaded('student') && $lesson->student?->name) {
            $parts[] = $lesson->student->name;
        }
        if ($lesson->relationLoaded('teacher') && $lesson->teacher?->user?->name) {
            $parts[] = 'avec '.$lesson->teacher->user->name;
        }

        return implode(' · ', $parts);
    }
}
