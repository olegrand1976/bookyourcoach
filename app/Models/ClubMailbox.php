<?php

namespace App\Models;

use App\Services\Mailbox\ImapCredentials;
use App\Services\Mailbox\SmtpCredentials;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Boîte e-mail commune d'un club (messagerie miroir, lot 1 : lecture).
 *
 * Le mot de passe IMAP est chiffré par l'application (cast « encrypted ») et caché
 * de toute sérialisation : il ne sort que vers le serveur IMAP, par credentials().
 */
class ClubMailbox extends Model
{
    public const STATUS_NEVER_SYNCED = 'never_synced';

    public const STATUS_CONNECTED = 'connected';

    public const STATUS_ERROR = 'error';

    protected $fillable = [
        'club_id',
        'email_address',
        'imap_host',
        'imap_port',
        'imap_encryption',
        'username',
        'password',
        'status',
        'last_error',
        'last_error_at',
        'last_synced_at',
        'uid_validity',
        'last_uid',
        'sync_since',
        'connected_by_user_id',
        'connected_at',
        'signature_html',
        'sent_folder',
        'trash_folder',
        'archive_folder',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'club_id' => 'integer',
        'imap_port' => 'integer',
        'password' => 'encrypted',
        'last_error_at' => 'datetime',
        'last_synced_at' => 'datetime',
        'uid_validity' => 'integer',
        'last_uid' => 'integer',
        'sync_since' => 'datetime',
        'connected_by_user_id' => 'integer',
        'connected_at' => 'datetime',
    ];

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ClubMailboxMessage::class);
    }

    public function sentMessages(): HasMany
    {
        return $this->hasMany(ClubMailboxSentMessage::class);
    }

    /**
     * Serveur d'envoi du même fournisseur, déduit du serveur IMAP (liste fermée,
     * bookyourcoach.mailbox.smtp_servers), mêmes identifiants. Null : envoi impossible.
     */
    public function smtpCredentials(): ?SmtpCredentials
    {
        $server = config('bookyourcoach.mailbox.smtp_servers', [])[strtolower((string) $this->imap_host)] ?? null;
        if (! is_array($server) || empty($server['host']) || empty($server['port'])) {
            return null;
        }

        return new SmtpCredentials(
            host: (string) $server['host'],
            port: (int) $server['port'],
            encryption: ($server['encryption'] ?? 'ssl') === SmtpCredentials::STARTTLS ? SmtpCredentials::STARTTLS : SmtpCredentials::SSL,
            username: $this->username,
            password: (string) $this->password,
        );
    }

    public function credentials(): ImapCredentials
    {
        return new ImapCredentials(
            host: $this->imap_host,
            port: $this->imap_port,
            encryption: $this->imap_encryption ?: 'ssl',
            username: $this->username,
            password: (string) $this->password,
        );
    }
}
