<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Réglage d'un responsable pour les nouveaux e-mails de la boîte commune de son club.
 * Sans ligne : valeurs par défaut (cloche oui, e-mail jamais ; Q458).
 */
class ClubMailboxNotificationSetting extends Model
{
    public const EMAIL_NEVER = 'never';

    public const EMAIL_IMMEDIATE = 'immediate';

    public const EMAIL_DAILY = 'daily';

    public const EMAIL_FREQUENCIES = [self::EMAIL_NEVER, self::EMAIL_IMMEDIATE, self::EMAIL_DAILY];

    protected $fillable = [
        'club_id',
        'user_id',
        'in_app',
        'email_frequency',
        'last_emailed_message_id',
        'last_emailed_at',
    ];

    protected $casts = [
        'club_id' => 'integer',
        'user_id' => 'integer',
        'in_app' => 'boolean',
        'last_emailed_message_id' => 'integer',
        'last_emailed_at' => 'datetime',
    ];

    /** Réglage du responsable, ou les valeurs par défaut (non enregistrées). */
    public static function for(int $clubId, int $userId): self
    {
        return self::query()->where('club_id', $clubId)->where('user_id', $userId)->first()
            ?? new self([
                'club_id' => $clubId,
                'user_id' => $userId,
                'in_app' => (bool) config('bookyourcoach.mailbox.notify_in_app_default', true),
                'email_frequency' => self::defaultEmailFrequency(),
                'last_emailed_message_id' => 0,
            ]);
    }

    public static function defaultEmailFrequency(): string
    {
        $value = (string) config('bookyourcoach.mailbox.notify_email_default', self::EMAIL_NEVER);

        return in_array($value, self::EMAIL_FREQUENCIES, true) ? $value : self::EMAIL_NEVER;
    }
}
