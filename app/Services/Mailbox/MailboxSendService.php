<?php

namespace App\Services\Mailbox;

use App\Models\Club;
use App\Models\ClubMailbox;
use App\Models\ClubMailboxMessage;
use App\Models\ClubMailboxSentMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Envoi par la boîte commune (lot 3) : nouveau message, réponse, réponse à tous,
 * transfert.
 *
 * - Depuis l'adresse de la boîte, par le serveur SMTP du même fournisseur (déduit du
 *   serveur IMAP, liste fermée), mêmes identifiants chiffrés.
 * - Fil conservé : Message-ID propre, In-Reply-To et References.
 * - Copie déposée dans « Envoyés » (APPEND, \Seen) : ni Exchange ni Zimbra ne la font
 *   pour un envoi SMTP authentifié.
 * - Corps assaini (éditeur minimal), signature du club, citation de l'original ajoutée
 *   côté serveur ; aucune mise en copie automatique.
 * - Journal : qui, quand, à qui, sujet ; jamais le corps. Rien de l'e-mail dans les journaux.
 */
class MailboxSendService
{
    public function __construct(
        private readonly SmtpGateway $smtp,
        private readonly ImapGateway $imap,
        private readonly MailboxFolderResolver $resolver,
        private readonly OutgoingMailSanitizer $outgoing,
        private readonly MailHtmlSanitizer $incoming,
        private readonly MailboxActionService $actions,
    ) {}

    /**
     * Destinataires et sujet proposés pour répondre, répondre à tous ou transférer. Jamais
     * l'adresse de la boîte elle-même ; aucun tiers ajouté.
     *
     * @return array{to: list<array{email: string, name: ?string}>, cc: list<array{email: string, name: ?string}>, subject: string}
     */
    public function draft(ClubMailbox $mailbox, ClubMailboxMessage $source, string $kind): array
    {
        $own = mb_strtolower($mailbox->email_address);
        $notOwn = fn (array $a) => isset($a['email']) && mb_strtolower((string) $a['email']) !== $own;

        $replyTo = $source->reply_to_addresses ?: ($source->from_email ? [['email' => $source->from_email, 'name' => $source->from_name]] : []);
        $to = [];
        $cc = [];

        if ($kind === ClubMailboxSentMessage::KIND_REPLY || $kind === ClubMailboxSentMessage::KIND_REPLY_ALL) {
            $to = array_values(array_filter($replyTo, $notOwn));
        }
        if ($kind === ClubMailboxSentMessage::KIND_REPLY_ALL) {
            $seen = array_map(fn ($a) => mb_strtolower($a['email']), $to);
            foreach (array_merge($source->to_addresses ?? [], $source->cc_addresses ?? []) as $address) {
                if ($notOwn($address) && ! in_array(mb_strtolower($address['email']), $seen, true)) {
                    $cc[] = ['email' => $address['email'], 'name' => $address['name'] ?? null];
                    $seen[] = mb_strtolower($address['email']);
                }
            }
        }

        return [
            'to' => array_map(fn ($a) => ['email' => (string) $a['email'], 'name' => $a['name'] ?? null], $to),
            'cc' => $cc,
            'subject' => $this->prefixedSubject((string) $source->subject, $kind),
        ];
    }

    /**
     * @param  array{kind: string, to: list<string>, cc: list<string>, subject: string, body_html: ?string, quote: bool, include_attachments: bool, mark_done: bool}  $input
     * @param  list<UploadedFile>  $uploads
     *
     * @throws MailboxSendException|SmtpException|ImapException
     */
    public function send(Club $club, ClubMailbox $mailbox, User $user, ?ClubMailboxMessage $source, array $input, array $uploads = []): ClubMailboxSentMessage
    {
        $kind = $input['kind'];
        $smtp = $mailbox->smtpCredentials();
        if ($smtp === null) {
            throw new MailboxSendException('L\'envoi n\'est pas prévu pour le serveur de cette boîte ('.$mailbox->imap_host.').');
        }
        if ($kind !== ClubMailboxSentMessage::KIND_NEW && $source === null) {
            throw new MailboxSendException('E-mail d\'origine introuvable.', 404);
        }
        if ($source !== null && $source->uid_validity !== $mailbox->uid_validity) {
            throw new MailboxSendException('Cet e-mail n\'est plus dans la boîte.', 404);
        }

        $to = $this->addresses($input['to'] ?? []);
        $cc = $this->addresses($input['cc'] ?? []);
        if ($to === []) {
            throw new MailboxSendException('Indiquez au moins un destinataire.', 422);
        }
        $max = max(1, (int) config('bookyourcoach.mailbox.send_max_recipients', 30));
        if (count($to) + count($cc) > $max) {
            throw new MailboxSendException("{$max} destinataires au plus par message.", 422);
        }

        // Pièces de l'original (transfert) : lues dans la boîte au moment de l'envoi.
        $forwarded = [];
        if ($kind === ClubMailboxSentMessage::KIND_FORWARD && $source !== null && ($input['include_attachments'] ?? true)) {
            $forwarded = $this->originalAttachments($mailbox, $source);
        }
        $this->assertSizes($uploads, $forwarded);

        $email = $this->build($club, $mailbox, $source, $kind, $to, $cc, (string) $input['subject'], $input['body_html'] ?? null, (bool) ($input['quote'] ?? true));
        foreach ($forwarded as $attachment) {
            $email->attach($attachment['content'], $attachment['name'], $attachment['type']);
        }
        foreach ($uploads as $upload) {
            $email->attach((string) file_get_contents($upload->getRealPath()), $this->fileName($upload->getClientOriginalName()), $upload->getMimeType() ?: 'application/octet-stream');
        }

        $raw = $this->smtp->send($smtp, $email);
        $messageId = (string) $email->getHeaders()->get('Message-ID')?->getBodyAsString();

        // Après l'envoi : copie dans « Envoyés » et \Answered sur l'original. Un échec ici ne
        // défait pas l'envoi ; il est signalé au club (copied_to_sent = false).
        $copied = $this->afterSend($mailbox, $source, $kind, $raw);

        $sent = ClubMailboxSentMessage::create([
            'club_id' => $club->id,
            'club_mailbox_id' => $mailbox->id,
            'user_id' => $user->id,
            'source_message_id' => $source?->id,
            'kind' => $kind,
            'message_id' => mb_substr($messageId, 0, 500),
            'subject' => mb_substr((string) $email->getSubject(), 0, 500),
            'to_addresses' => array_map(fn (Address $a) => ['email' => $a->getAddress(), 'name' => $a->getName() ?: null], $to),
            'cc_addresses' => array_map(fn (Address $a) => ['email' => $a->getAddress(), 'name' => $a->getName() ?: null], $cc),
            'attachments_count' => count($uploads) + count($forwarded),
            'size' => strlen($raw),
            'copied_to_sent' => $copied,
            'sent_at' => now(),
        ]);

        if ($source !== null && in_array($kind, [ClubMailboxSentMessage::KIND_REPLY, ClubMailboxSentMessage::KIND_REPLY_ALL], true)) {
            $source->forceFill(['answered_at' => now(), 'answered_by_user_id' => $user->id]);
            if ($source->read_at === null) {
                $source->forceFill(['read_at' => now(), 'read_by_user_id' => $user->id]);
            }
        }
        if ($source !== null && ($input['mark_done'] ?? false) && $source->status !== ClubMailboxMessage::STATUS_DONE) {
            $source->forceFill([
                'status' => ClubMailboxMessage::STATUS_DONE,
                'status_changed_at' => now(),
                'status_changed_by_user_id' => $user->id,
            ]);
        }
        $source?->save();

        Log::info('Boîte e-mail du club : message envoyé', [
            'club_id' => $club->id,
            'club_mailbox_id' => $mailbox->id,
            'user_id' => $user->id,
            'kind' => $kind,
            'recipients' => count($to) + count($cc),
            'attachments' => $sent->attachments_count,
            'copied_to_sent' => $copied,
        ]);

        return $sent;
    }

    /**
     * @param  list<Address>  $to
     * @param  list<Address>  $cc
     */
    private function build(Club $club, ClubMailbox $mailbox, ?ClubMailboxMessage $source, string $kind, array $to, array $cc, string $subject, ?string $bodyHtml, bool $quote): Email
    {
        $body = $this->outgoing->sanitize($bodyHtml);
        $signature = $this->outgoing->sanitize($mailbox->signature_html);
        $html = $body !== '' ? $body : '<p></p>';
        if ($signature !== '') {
            $html .= '<div>-- </div><div class="signature">'.$signature.'</div>';
        }
        if ($source !== null && $quote && $kind !== ClubMailboxSentMessage::KIND_NEW) {
            $html .= $kind === ClubMailboxSentMessage::KIND_FORWARD ? $this->forwardBlock($source) : $this->replyQuote($source);
        }

        $html = '<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>';

        $email = (new Email)
            ->from(new Address($mailbox->email_address, $this->headerSafe((string) $club->name)))
            ->to(...$to)
            ->subject($this->headerSafe($subject) ?: '(sans objet)')
            ->html($html)
            ->text(OutgoingMailSanitizer::toText($html));
        if ($cc !== []) {
            $email->cc(...$cc);
        }

        $domain = Str::after($mailbox->email_address, '@') ?: 'activibe.local';
        $headers = $email->getHeaders();
        $headers->addIdHeader('Message-ID', Str::uuid()->toString().'@'.$domain);

        if ($source !== null && $kind !== ClubMailboxSentMessage::KIND_NEW) {
            $parentId = $this->bareId($source->message_id);
            $references = array_values(array_filter(array_map(
                fn ($id) => $this->bareId($id),
                preg_split('/\s+/', (string) $source->references_header) ?: []
            )));
            if ($parentId !== null) {
                $references[] = $parentId;
            }
            $references = array_slice(array_values(array_unique($references)), -20);

            if ($parentId !== null && $kind !== ClubMailboxSentMessage::KIND_FORWARD) {
                $headers->addIdHeader('In-Reply-To', $parentId);
            }
            if ($references !== []) {
                $headers->addIdHeader('References', $references);
            }
        }

        return $email;
    }

    private function afterSend(ClubMailbox $mailbox, ?ClubMailboxMessage $source, string $kind, string $raw): bool
    {
        try {
            $session = $this->imap->open($mailbox->credentials());
        } catch (ImapException $e) {
            $this->logAfterSend($mailbox, $e);

            return false;
        }

        $copied = false;
        try {
            $folders = $session->folders();
            $this->actions->rememberRoles($mailbox, $folders);
            $sent = $this->resolver->resolve($folders, MailboxFolderResolver::SENT);
            if ($sent !== null) {
                $session->append($sent->path, $raw, ['\\Seen']);
                $copied = true;
            }

            if ($source !== null && $source->uid_validity === $mailbox->uid_validity
                && in_array($kind, [ClubMailboxSentMessage::KIND_REPLY, ClubMailboxSentMessage::KIND_REPLY_ALL], true)) {
                $session->markAnswered($source->uid);
            }
        } catch (ImapException $e) {
            $this->logAfterSend($mailbox, $e);
        } finally {
            $session->close();
        }

        return $copied;
    }

    /**
     * @return list<array{name: string, type: string, content: string}>
     */
    private function originalAttachments(ClubMailbox $mailbox, ClubMailboxMessage $source): array
    {
        $list = array_values(array_filter($source->attachments ?? [], fn ($a) => is_array($a) && isset($a['part'])));
        if ($list === []) {
            return [];
        }

        $session = $this->imap->open($mailbox->credentials());
        $out = [];
        try {
            foreach ($list as $info) {
                $content = $session->fetchAttachment($source->uid, (string) $info['part']);
                if ($content === null) {
                    throw new MailboxSendException('Cet e-mail n\'est plus dans la boîte : ses pièces jointes ne peuvent pas être transférées.', 404);
                }
                $out[] = [
                    'name' => $this->fileName((string) ($info['name'] ?? 'piece-jointe')),
                    'type' => (string) ($info['type'] ?? 'application/octet-stream'),
                    'content' => $content,
                ];
            }
        } finally {
            $session->close();
        }

        return $out;
    }

    /**
     * @param  list<UploadedFile>  $uploads
     * @param  list<array{content: string}>  $forwarded
     */
    private function assertSizes(array $uploads, array $forwarded): void
    {
        $maxCount = max(1, (int) config('bookyourcoach.mailbox.send_max_attachments', 10));
        if (count($uploads) + count($forwarded) > $maxCount) {
            throw new MailboxSendException("{$maxCount} pièces jointes au plus par message.", 422);
        }

        $total = 0;
        foreach ($uploads as $upload) {
            $total += (int) $upload->getSize();
        }
        foreach ($forwarded as $attachment) {
            $total += strlen($attachment['content']);
        }

        $max = (int) config('bookyourcoach.mailbox.send_total_max_bytes', 15 * 1024 * 1024);
        if ($total > $max) {
            throw new MailboxSendException('Pièces jointes trop lourdes : '.(int) round($max / 1048576).' Mo au plus par message.', 413);
        }
    }

    private function replyQuote(ClubMailboxMessage $source): string
    {
        $date = $source->received_at?->copy()->setTimezone('Europe/Brussels')->locale('fr')->isoFormat('D MMMM YYYY [à] HH:mm');
        $who = e($source->from_name ? $source->from_name.' <'.$source->from_email.'>' : (string) $source->from_email);

        return '<p>'.($date ? 'Le '.e($date).', ' : '').$who.' a écrit :</p>'
            .'<blockquote style="margin:0 0 0 .8ex;border-left:1px solid #ccc;padding-left:1ex">'.$this->originalBody($source).'</blockquote>';
    }

    private function forwardBlock(ClubMailboxMessage $source): string
    {
        $date = $source->received_at?->copy()->setTimezone('Europe/Brussels')->locale('fr')->isoFormat('D MMMM YYYY [à] HH:mm');
        $list = fn (?array $addresses) => e(implode(', ', array_map(
            fn ($a) => ! empty($a['name']) ? $a['name'].' <'.$a['email'].'>' : (string) ($a['email'] ?? ''),
            $addresses ?? []
        )));

        return '<p>---------- Message transféré ----------<br>'
            .'De : '.e($source->from_name ? $source->from_name.' <'.$source->from_email.'>' : (string) $source->from_email).'<br>'
            .($date ? 'Date : '.e($date).'<br>' : '')
            .'Objet : '.e((string) $source->subject).'<br>'
            .'À : '.$list($source->to_addresses)
            .(! empty($source->cc_addresses) ? '<br>Cc : '.$list($source->cc_addresses) : '')
            .'</p>'.$this->originalBody($source);
    }

    private function originalBody(ClubMailboxMessage $source): string
    {
        $html = $this->incoming->sanitize($source->body_html);
        if ($html !== null) {
            return $html;
        }

        return nl2br(e((string) $source->body_text));
    }

    /**
     * @param  list<string>  $emails
     * @return list<Address>
     */
    private function addresses(array $emails): array
    {
        $out = [];
        $seen = [];
        foreach ($emails as $email) {
            $email = trim((string) $email);
            $key = mb_strtolower($email);
            if ($email === '' || isset($seen[$key])) {
                continue;
            }
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new MailboxSendException('Adresse e-mail invalide : '.$email, 422);
            }
            $seen[$key] = true;
            $out[] = new Address($email);
        }

        return $out;
    }

    private function prefixedSubject(string $subject, string $kind): string
    {
        $subject = trim($subject);
        if ($kind === ClubMailboxSentMessage::KIND_FORWARD) {
            return preg_match('/^(tr|fwd?)\s*:/i', $subject) ? $subject : 'TR : '.$subject;
        }
        if (in_array($kind, [ClubMailboxSentMessage::KIND_REPLY, ClubMailboxSentMessage::KIND_REPLY_ALL], true)) {
            return preg_match('/^re\s*:/i', $subject) ? $subject : 'RE : '.$subject;
        }

        return $subject;
    }

    private function bareId(?string $id): ?string
    {
        $id = trim((string) $id, " <>\t\r\n");

        return ($id === '' || preg_match('/[\s<>]/', $id) || ! str_contains($id, '@')) ? null : $id;
    }

    private function headerSafe(string $value): string
    {
        return trim(mb_substr(preg_replace('/[\r\n\x00-\x1F\x7F]+/u', ' ', $value) ?? '', 0, 500));
    }

    private function fileName(string $name): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $name) ?? '');

        return $name === '' ? 'piece-jointe' : mb_substr($name, 0, 200);
    }

    private function logAfterSend(ClubMailbox $mailbox, ImapException $e): void
    {
        Log::warning('Boîte e-mail du club : copie dans « Envoyés » ou drapeau \\Answered en échec', [
            'club_id' => $mailbox->club_id,
            'club_mailbox_id' => $mailbox->id,
            'kind' => $e->kind,
            'cause' => $e->getPrevious() ? $e->getPrevious()::class : null,
        ]);
    }
}
