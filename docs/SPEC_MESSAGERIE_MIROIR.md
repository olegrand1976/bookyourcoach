# SPEC — Messagerie miroir : boîte e-mail commune du club (lots L1 à L4)

Demande d'Olivier du 2026-12-09 (Q416) : gérer dans activibe, en miroir, la boîte e-mail commune du club, sur le
modèle de la messagerie miroir de credits-management (Vantura, `docs/rewrite/SPEC_MESSAGERIE_MIROIR.md` de ce
dépôt-là). Réponse à Q416 : « OVH, boîte commune du club d'abord ». Questions ouvertes : Q422 (durée de conservation de
la copie), Q423 (fréquence de la synchro en production) ; les valeurs recommandées sont appliquées en attendant.
Lots 2 à 4 et notifications : demande d'Olivier du 2026-12-09 ; Q458 (canal de notification par défaut) répondue :
option a, pastille et cloche pour tous, e-mail désactivé par défaut (§K).

## A. Décision

- **Boîte commune du club, chez OVH, en IMAP** : une boîte par club pour commencer (par exemple `info@…` du club). Pas
  de boîte personnelle des moniteurs ni des responsables dans ce lot. Vantura passe par Microsoft Graph (Go) ; ici la
  boîte est une boîte OVH (MX Plan / Zimbra), lue en **IMAP sur SSL/TLS** (`ssl0.ovh.net:993`, autre nom documenté :
  `imap.mail.ovh.net:993`, identifiant = adresse complète ; source : guides OVHcloud « MX Plan — configurer un logiciel
  de messagerie »). Serveur, port et liste des serveurs acceptés sont réglables (`config/bookyourcoach.php`,
  section `mailbox`).
- **Boîtes OVH Email Pro** (constat du 09/12/2026 : info@activibe.be en est une) : elles sont hébergées sur des serveurs
  Exchange d'OVH, `pro1.mail.ovh.net`, `pro2.mail.ovh.net` ou `pro3.mail.ovh.net` (IMAP 993 SSL/TLS ; envoi SMTP 587
  STARTTLS pour L3), indiqué dans l'espace client OVH. Sur `ssl0.ovh.net`, le compte est refusé (« identifiant ou mot de
  passe refusé »). Les trois serveurs sont dans la liste acceptée par défaut.
- **La boîte reste la source de vérité du contenu.** activibe garde une copie en lecture de la boîte de réception
  (INBOX) et, à partir de L2, le métier que la boîte ne connaît pas (statut, attribution, rattachement à un élève ou à
  un cours).
- **Qui voit la boîte** : les responsables du club seulement (`club_user.role` owner, manager ou admin, ou
  `club_user.is_admin`), comme le demande Q416. Pas les moniteurs ni les élèves, ni un compte club simple membre.
- **Lot 1 en lecture seule** : rien n'est écrit dans la boîte par la synchro (lectures en `BODY.PEEK`). Ouvrir un
  e-mail le marque lu dans activibe seulement.
- **Lots 2 à 4** (§K) : le métier (statut, attribution, note, élève, cours) reste dans activibe ; seules des actions
  explicites d'un responsable écrivent dans la boîte : envoi (SMTP du même fournisseur + copie dans « Envoyés »),
  lu / non lu, archiver, déplacer, supprimer **vers la corbeille** (jamais de suppression définitive).

## B. Découpage

| Lot | Contenu |
| --- | --- |
| **L1** (livré) | Connexion de la boîte commune (test avant enregistrement, mot de passe chiffré, confirmation forte), synchro entrante incrémentale de INBOX (`mailbox:sync`, tâche planifiée en pause), boîte de réception en lecture sûre, pièces jointes à la demande |
| **L2** (livré, §K.1) | Métier : statut « À traiter / En cours / Traité », attribution à un responsable, note interne, rattachement à un élève (proposé par adresse connue) et à un cours ; filtres et compteurs |
| **L3** (livré, §K.2) | Répondre, répondre à tous, transférer, nouveau message **par la boîte** : SMTP du même fournisseur (Email Pro `proN:587` STARTTLS, MX Plan `ssl0.ovh.net:465`), mêmes identifiants, copie dans « Envoyés » (`APPEND`), fil conservé, signature du club, journal des envois |
| **L4** (livré, §K.3) | Actions miroir : lu / non lu dans la boîte (`STORE \Seen`), archiver, déplacer, supprimer vers la corbeille (`UID MOVE`) ; copie locale alignée |
| **Notifications** (livré, §K.4) | Pastille (menu, tableau de bord), cloche, e-mail au choix de chacun (jamais par défaut, immédiat regroupé, récapitulatif quotidien) |

## C. Lot 1 — ce qui est livré

### Connexion (écran « Réglages de la boîte e-mail », `/club/mailbox/settings`)

- Champs : adresse, serveur IMAP (liste fermée, défaut `ssl0.ovh.net`), port (993), identifiant (vide = l'adresse),
  mot de passe de la boîte.
- **Confirmation forte** pour connecter et pour déconnecter : mot de passe du compte activibe ou code courant de
  l'application 2FA (codes de récupération refusés), comme les congés du club. Plafond : 15 demandes par 10 minutes.
- **Test avant enregistrement** : connexion, authentification et lecture de l'état de INBOX ; en cas d'échec, rien
  n'est enregistré et le motif s'affiche (« Identifiant ou mot de passe refusé par le serveur de la boîte »,
  « Serveur de la boîte injoignable… »).
- Même boîte (adresse, serveur, identifiant) avec un nouveau mot de passe : la copie et le curseur sont gardés.
  Autre boîte : l'ancienne copie est effacée.
- **Déconnecter** efface la copie (e-mails, curseur, mot de passe) ; les e-mails restent dans la boîte.
- État affiché : « Connectée », « Erreur » (avec le dernier message d'erreur lisible et sa date), « Jamais
  synchronisée » ; date de la dernière synchro ; nombre d'e-mails copiés.

### Synchro entrante (`php artisan mailbox:sync [--club=ID] [--dry-run]`)

- Dossier **INBOX** seulement. Première synchro : e-mails reçus depuis **30 jours** (`initial_days`).
- **Incrémentale par UID** : curseur `(UIDVALIDITY, dernier UID copié)` ; chaque passage demande `UID SEARCH UID
  n+1:* SINCE <date de départ>` puis lit les nouveaux e-mails par paquets de 10 : en-têtes, drapeaux, taille et
  structure MIME (`BODYSTRUCTURE`), puis seulement les parties texte et HTML. Les pièces jointes sont **listées**
  (nom, type, taille, numéro de partie MIME), leur contenu n'est pas lu.
- **Idempotente** : clé unique `(boîte, UIDVALIDITY, UID)` ; le curseur avance dans la même transaction que les e-mails
  copiés. Un passage interrompu reprend sans doublon.
- **Plafond par passage** : 100 e-mails (`max_messages_per_pass`), la suite au passage suivant (job court, mémoire
  bornée, première synchro étalée).
- **Verrou anti-chevauchement** par boîte (`Cache::lock`, 10 min, magasin de cache partagé entre l'API et les jobs :
  Redis ou base, comme pour l'anti-rejeu 2FA) : un passage qui démarre pendant le précédent saute la boîte. La déconnexion attend le verrou 5 s au plus ; un passage en cours s'arrête de lui-même s'il constate que la
  boîte a été déconnectée.
- **Miroir des suppressions** : un e-mail supprimé ou déplacé hors de INBOX dans la boîte disparaît de la copie au
  passage suivant (comparaison des UID copiés avec `UID SEARCH UID <plus petit>:*`).
- **Conservation** : copie purgée au-delà de 90 jours (`retention_days`, Q422) ; l'e-mail reste dans la boîte.
- `--dry-run` : se connecte et compte (à copier, restants, à retirer, à purger) sans rien écrire, ni l'état de la boîte.
- Échec (mot de passe changé, serveur injoignable) : état « Erreur » + message lisible pour le club ; journal sans
  donnée d'e-mail (identifiants de club et de boîte, type d'erreur, classe de l'exception).
- Bouton « Synchroniser » de l'écran : un passage immédiat (même service, même verrou ; 4 par minute au plus).

### Boîte de réception (`/club/mailbox`, menu club « Boîte e-mail »)

- Liste : expéditeur, sujet, début du message, date (heure de Bruxelles), trombone, non lu en gras ; 25 par page, plus
  récents d'abord ; recherche dans le sujet, l'expéditeur et le début du message ; « Non lus seulement ».
- **Non lu = état local** : à la première copie, l'état de la boîte (`\Seen`) ; ensuite celui d'activibe. Ouvrir un
  e-mail le marque lu dans activibe (`read_at`, `read_by_user_id`), jamais dans la boîte (L4).
- **Lecture sûre** :
  - HTML **assaini côté serveur** à l'enregistrement **et de nouveau à la lecture** (`symfony/html-sanitizer`, liste
    blanche W3C) : scripts, gestionnaires `on*`, formulaires, cadres, objets, `<style>`, liens `javascript:`/`data:`,
    images intégrées `cid:` retirés ; liens forcés en `target=_blank rel="noopener noreferrer nofollow"`.
  - Affichage dans un **cadre isolé** (`iframe srcdoc`, `sandbox` sans `allow-scripts` ni `allow-same-origin`), avec
    une règle de sécurité propre au document (`default-src 'none'`) : aucun script, aucune requête.
  - **Images distantes bloquées** (pixels de suivi) jusqu'à « Afficher les images » (`img-src https: data:` à ce
    moment-là seulement). E-mail sans HTML : texte brut échappé.
- **Pièces jointes à la demande** : lues dans la boîte au moment du téléchargement (numéro de partie MIME pris dans la
  copie, jamais dans la requête), 25 Mo au plus, `Content-Disposition: attachment`, `application/octet-stream`,
  `nosniff`, `no-store`. Jamais stockées. E-mail retiré de la boîte entre-temps : 404 « Cet e-mail n'est plus dans la
  boîte » et la copie suit.

### API (groupe `club` : `auth:sanctum`, `2fa`, `club`, puis responsables du club seulement → sinon 403)

| Méthode | Route | Rôle |
| --- | --- | --- |
| GET | `/api/club/mailbox` | Boîte du club (sans mot de passe) et réglages par défaut |
| POST | `/api/club/mailbox` | Connecter (test puis enregistrement) ; confirmation forte |
| POST | `/api/club/mailbox/disconnect` | Déconnecter et effacer la copie ; confirmation forte |
| POST | `/api/club/mailbox/sync` | Passage de synchro immédiat |
| GET | `/api/club/mailbox/messages?page=&q=&unread=1` | Liste |
| GET | `/api/club/mailbox/messages/{id}` | E-mail ouvert (marque lu localement) |
| GET | `/api/club/mailbox/messages/{id}/attachments/{rang}` | Pièce jointe lue dans la boîte |

## D. Modèle de données (migration `2026_12_09_120000_create_club_mailboxes_tables`)

- `club_mailboxes` : `club_id` (unique : une boîte par club en L1), `email_address`, `imap_host`, `imap_port`,
  `imap_encryption` (ssl), `username`, `password` (**chiffré** par `Crypt`, cast `encrypted`, caché de toute
  sérialisation), `status` (`never_synced` | `connected` | `error`), `last_error` (message lisible, sans donnée du
  serveur), `last_error_at`, `last_synced_at`, `uid_validity`, `last_uid`, `sync_since` (date de départ de la copie),
  `connected_by_user_id`, `connected_at`.
- `club_mailbox_messages` : `club_id`, `club_mailbox_id` (cascade), `folder` (INBOX), `uid_validity`, `uid`,
  `message_id`, `subject`, `from_email`, `from_name`, `to_addresses` et `cc_addresses` (JSON, 50 au plus),
  `received_at` (en-tête `Date`, ramené au fuseau de l'application ; date future → heure de la synchro), `snippet`
  (255), `body_text` et `body_html` (1 Mo au plus chacun, `body_truncated` sinon ; HTML déjà assaini), `attachments`
  (JSON : partie, nom, type, taille), `size`, `read_at`, `read_by_user_id`. Unique `(club_mailbox_id, uid_validity,
  uid)`, index `(club_id, club_mailbox_id, received_at)`.
- Cloisonnement : chaque lecture filtre `club_id` **et** la boîte du club de l'utilisateur ; un identifiant d'e-mail
  d'un autre club répond 404.
- Ajouts des lots 2 à 4 : voir §K.5.

## E. Sécurité

- Mot de passe de la boîte : chiffré avec `APP_KEY` (AES-256 de Laravel) ; jamais renvoyé par l'API (champ absent des
  ressources, `$hidden` du modèle), jamais journalisé (objet `ImapCredentials` masqué dans `var_dump`, non
  sérialisable, paramètres `#[SensitiveParameter]`, `dontFlash`), jamais dans un message d'erreur (messages fixes ;
  la bibliothèque masque aussi `LOGIN` dans ses propres erreurs). Le journal du protocole IMAP est coupé (`debug`
  false) : il contiendrait les e-mails. Rotation de `APP_KEY` = ressaisir le mot de passe de la boîte.
- **Liste fermée de serveurs et de ports** (`MAILBOX_ALLOWED_IMAP_HOSTS`, `MAILBOX_ALLOWED_IMAP_PORTS`, défaut OVH et
  993) : l'écran ne peut pas servir à faire sonder une autre machine (réseau interne, métadonnées du cloud).
- Certificat TLS du serveur vérifié (`validate_cert`). IMAP en SSL/TLS seulement. SMTP (L3) : SSL/TLS (465) ou
  STARTTLS **obligatoire** (587, refus si le serveur ne le propose pas), jamais en clair.
- Confirmation forte (mot de passe ou 2FA) pour connecter et déconnecter, plafonds de fréquence sur la connexion, la
  synchro immédiate et les pièces jointes.
- Contenu reçu = donnée non fiable : HTML assaini deux fois, cadre isolé sans script, règle de sécurité du document,
  pièces jamais rendues dans le navigateur. Aucun traitement automatique du contenu (pas d'IA).

## F. Bibliothèque IMAP

- L'image de production (`Dockerfile.cloudrun.api`) et celle des tests sont en **PHP 8.3** ; l'extension `ext-imap`
  n'y est pas installée et a été retirée du cœur de PHP en 8.4 (déplacée vers PECL, plus maintenue). Il faut donc un
  client IMAP en PHP pur.
- Choix : **`directorytree/imapengine`** (MIT, PHP ≥ 8.2, sockets PHP, sans `ext-imap`) : publications très régulières
  (v1.27.1 du 2026-12-04), analyse MIME par `zbateson/mail-mime-parser`, lecture partielle des parties (`BODY.PEEK[n]`)
  qui évite de télécharger les pièces jointes à la synchro, recherche par UID, `STATUS` (UIDVALIDITY), et un flux IMAP
  simulé (`FakeStream`) qui permet de tester l'adaptateur sans réseau.
- Écartée : `webklex/php-imap` (aussi sans `ext-imap`), dernière version 6.2.0 d'avril 2025 : moins suivie, et lit le
  message entier pour en extraire les pièces jointes.
- La bibliothèque est derrière une interface (`App\Services\Mailbox\ImapGateway` / `ImapSession`) : changer de
  bibliothèque ne touche que `ImapEngineGateway` / `ImapEngineSession`. Les tests utilisent un faux serveur
  (`tests/Fakes/FakeImapGateway`).
- HTML : `symfony/html-sanitizer` (7.4, même famille que les composants Symfony déjà présents).

## G. Planification et coût

- Tâche `bookyourcoach-cron-mailbox-sync` (`artisan mailbox:sync`) ajoutée à `infra/gcp/setup-scheduler-jobs.sh`,
  **créée en pause**, toutes les **5 minutes de 7 h à 21 h 55** (heure de Bruxelles) en attendant Q423. Pas d'entrée
  dans `routes/console.php` : la production ne lance pas `schedule:run`, et une entrée y démarrerait la synchro sur
  toute machine qui le fait.
- Coût : ~180 passages par jour ; un passage = démarrage du conteneur + une connexion IMAP courte (quelques secondes
  quand rien n'est nouveau). Avec la taille par défaut des Cloud Run Jobs (1 vCPU, 512 Mo) et ~20 s facturées par
  passage, environ 2 € par mois (moins dans la part gratuite) ; Cloud Scheduler : 0,10 $ par tâche et par mois au-delà
  des 3 gratuites. 15 minutes diviserait le coût par trois ; le bouton « Synchroniser » couvre l'immédiat.
- **IDLE non utilisé** : il faudrait une connexion IMAP ouverte en permanence (un processus toujours actif), ce que
  Cloud Run ne fait pas sans coût permanent ; le relevé périodique suffit pour une boîte de club.

## H. RGPD

- Traitement : copie de la boîte e-mail commune du club pour sa gestion (finalité : répondre aux parents, élèves,
  moniteurs, partenaires). Responsable : le club ; activibe (LL-IT) sous-traitant. Les e-mails peuvent contenir des
  données de mineurs et de santé (certificats médicaux) : accès limité aux responsables du club, copie limitée.
- **Durée de conservation de la copie : 90 jours** (Q422 en attente ; `MAILBOX_RETENTION_DAYS`), purge à chaque
  passage. Les pièces jointes ne sont jamais copiées.
- **Effacement à la déconnexion** : copie, curseur et mot de passe effacés immédiatement. Un e-mail supprimé ou déplacé
  dans la boîte disparaît aussi de la copie.
- Données hébergées en Europe (Cloud SQL de la production, `europe-west9`) ; aucun envoi à un service tiers (pas d'IA
  sur les e-mails en L1).
- **À faire** (Olivier) : ajouter ce traitement au **registre des traitements** (catégories : identité et coordonnées
  des correspondants, contenu des échanges, éventuellement données de santé ; destinataires : responsables du club ;
  durée : 90 jours ou la valeur retenue à Q422) et mentionner la boîte e-mail dans la politique de confidentialité du
  club si elle ne couvre pas déjà les échanges par e-mail.

## I. Limites IMAP et OVH

- **UIDVALIDITY** : si le serveur le change (boîte recréée, migration OVH), les UID n'ont plus de sens. La copie est
  alors effacée et refaite (30 jours) ; l'état « lu » local est repris par `Message-ID`.
- `SINCE` porte sur la date d'arrivée dans la boîte (pas l'en-tête `Date`) ; un e-mail ancien déplacé dans INBOX après
  la première synchro garde son ancienne date et n'est pas copié s'il est antérieur à la date de départ.
- Dossiers autres que INBOX (Envoyés, sous-dossiers) : non synchronisés ; « Envoyés » ne reçoit que la copie des
  messages partis d'activibe (L3).
- **Quota OVH** : la boîte garde sa propre limite (5 Go en MX Plan) ; la copie ne la consomme pas. Le nombre de
  connexions IMAP simultanées est limité par OVH : une seule connexion courte par passage, plus une par téléchargement.
- Messages très longs : corps tronqués à 1 Mo (signalé à l'écran) ; pièces au-delà de 25 Mo : à ouvrir dans la boîte.
- Images intégrées (`cid:`) non affichées en L1.

## J. Après déploiement (Olivier)

1. Ouvrir « Boîte e-mail » › « Réglages de la boîte » avec un compte responsable du club, saisir l'adresse de la boîte
   commune (par exemple `info@activibe.be`) et **son mot de passe** (jamais transmis ailleurs), confirmer par le mot de
   passe du compte ou un code 2FA.
2. « Synchroniser » une fois depuis l'écran, ou lancer le job à blanc :
   `gcloud run jobs execute bookyourcoach-cron-mailbox-sync --region=europe-west9 --args=artisan,mailbox:sync,--dry-run --wait`
   (après `./infra/gcp/setup-scheduler-jobs.sh`, qui crée le job et son déclencheur en pause).
3. Reprendre le déclencheur : `./infra/gcp/setup-scheduler-jobs.sh --resume mailbox-sync`.
4. Mettre à jour le registre des traitements (§H, et §K.6 pour les envois et les notifications).
5. Lots 2 à 4 : les migrations `2026_12_10_0900*` passent avec le déploiement (ajouts seulement ; `notifications.type`
   devient une chaîne). Rien à saisir : l'envoi reprend le mot de passe déjà enregistré ; le serveur SMTP est déduit du
   serveur IMAP. Faire un premier envoi d'essai vers une adresse à soi (« Nouveau message »), vérifier sa copie dans
   « Éléments envoyés » du webmail OVH, puis une suppression d'essai (elle doit arriver dans « Éléments supprimés »).
6. Signature : « Réglages de la boîte » › « Signature du club ».
7. Récapitulatif quotidien par e-mail : après `./infra/gcp/setup-scheduler-jobs.sh` (job `mailbox-digest`, 7 h 45,
   créé en pause), `./infra/gcp/setup-scheduler-jobs.sh --resume mailbox-digest` — utile seulement si des responsables
   choisissent ce réglage. Les e-mails immédiats partent avec la synchro (pas de job en plus).

## K. Lots 2 à 4 et notifications — ce qui est livré

### K.1 Métier (L2), dans activibe seulement

- **Statut** par e-mail : « À traiter » (défaut), « En cours », « Traité » (date et auteur gardés). Une réponse
  envoyée depuis activibe peut passer l'e-mail en « Traité » (case cochée par défaut).
- **Attribution** à un responsable du club (même liste que l'accès à la boîte) ; la personne reçoit une notification
  dans la cloche (pas quand elle se l'attribue elle-même).
- **Note interne** (2 000 caractères, jamais envoyée ni écrite dans la boîte).
- **Élève et cours** : proposition des élèves du club dont l'adresse (ou celle du foyer) est l'expéditeur, jamais de
  rattachement d'office ; recherche d'élève (nom, prénom, adresse, `whereLike`) et de cours (±60 jours autour
  d'aujourd'hui pour l'élève choisi) **cloisonnées par `club_id`** ; un élève ou un cours d'un autre club → 422.
- **Filtres** : statut (dont « à traiter ou en cours »), « pour moi », « personne », non lus, liés à un élève ou un
  cours ; **compteurs** (non lus, à traiter, en cours, traités, pour moi, liés) en une requête.
- UIDVALIDITY changé (copie refaite) : statut, attribution, note, élève et cours sont repris par `Message-ID`, comme
  l'état lu.

### K.2 Envoi par la boîte (L3)

- **Répondre, répondre à tous, transférer, nouveau message**, depuis l'adresse de la boîte. Destinataires proposés par
  le serveur : `Reply-To` sinon l'expéditeur ; « à tous » ajoute les autres destinataires et copies ; l'adresse de la
  boîte n'est jamais remise en destinataire ; **aucune copie automatique à un tiers**. Sujet « RE : » / « TR : ».
- **Serveur SMTP déduit du serveur IMAP** (liste fermée `mailbox.smtp_servers`, pas de saisie) :
  `pro1|pro2|pro3.mail.ovh.net` → même serveur, **587 STARTTLS** (Email Pro / Exchange) ; `ssl0.ovh.net` et
  `imap.mail.ovh.net` → `ssl0.ovh.net` / `smtp.mail.ovh.net`, **465 SSL** (MX Plan). Mêmes identifiants chiffrés que
  l'IMAP (source : guides OVHcloud « Email Pro — configurer » et « MX Plan — configurer »).
- **Fil conservé** : `In-Reply-To` = `Message-ID` de l'original, `References` = références de l'original + son
  `Message-ID` (50 au plus) ; transfert : `References` seulement. `Message-ID` généré par activibe, sur le domaine de la
  boîte.
- **Copie dans « Envoyés »** : ni Exchange ni Zimbra ne la font pour un envoi SMTP authentifié → `APPEND` du message
  exact envoyé, avec `\Seen`. Dossier trouvé (§K.3) par attribut `\Sent` sinon par nom ; introuvable ou refusé :
  l'envoi est fait quand même, le journal l'indique (« copie non déposée »). L'original reçoit `\Answered`.
- **Corps** : éditeur simple (gras, italique, souligné, listes, liens) ; HTML **assaini côté serveur**
  (`OutgoingMailSanitizer` : paragraphes, mise en forme simple, liens `http(s)`/`mailto` seulement) + partie texte ;
  **signature du club** (réglable, assainie de même) ; citation de l'original (réponse) ou bloc « Message transféré »
  (transfert, avec ses pièces jointes lues dans la boîte si la case est cochée).
- **Plafonds** : 30 destinataires, 10 pièces jointes, 10 Mo par pièce, 15 Mo par message (413 au-delà) ;
  10 envois par minute et par responsable, 300 par jour et par club (`throttle:club-mailbox-send`). Retours à la ligne
  refusés dans le sujet et les adresses (injection d'en-têtes).
- **Pas de confirmation forte pour envoyer** (session 2FA du responsable suffit) ; elle reste exigée pour connecter et
  déconnecter la boîte.
- **Journal des envois** (`club_mailbox_sent_messages`) : qui, quand, type, sujet, destinataires, nombre de pièces,
  copie déposée ou non. **Pas le corps** (il est dans « Envoyés » de la boîte). Affiché sous l'e-mail d'origine.
- Échecs lisibles : identifiants refusés, serveur injoignable, destinataire refusé ; journal applicatif sans donnée
  d'e-mail (compteurs seulement).

### K.3 Actions miroir (L4) — Exchange (Email Pro) et Zimbra (MX Plan)

- **Lu / non lu** : `UID STORE ±FLAGS.SILENT (\Seen)` dans la boîte, et `read_at` local. Ouvrir un e-mail reste local.
- **Archiver, déplacer, supprimer** : `UID MOVE` (RFC 6851) vers le dossier cible, puis la copie locale est retirée.
  **Supprimer = déplacer vers la corbeille**, jamais `\Deleted` + `EXPUNGE`, avec une confirmation à l'écran (« placé
  dans la corbeille de la boîte, récupérable depuis le webmail »). Serveur **sans MOVE** : action refusée (pas de
  repli COPY + EXPUNGE, qui risquerait d'effacer d'autres e-mails marqués). Exchange annonce MOVE depuis 2013 CU9 et
  UIDPLUS depuis 2010 SP1 ; Zimbra les deux.
- **Dossiers** (`MailboxFolderResolver`) : d'abord l'attribut SPECIAL-USE (`\Sent`, `\Trash`, `\Archive`, RFC 6154,
  fourni par Zimbra), puis le nom : « Sent Items » / « Éléments envoyés » / « Sent » / « Envoyés » ; « Deleted Items » /
  « Éléments supprimés » / « Trash » / « Corbeille » ; « Archive » / « Archives ». Exchange ne fournit pas toujours
  les attributs et nomme les dossiers **dans la langue de la boîte** ; le chemin brut (UTF-7 modifié,
  `&AMk-l&AOk-ments supprim&AOk-s`) est celui renvoyé au serveur. Les chemins trouvés sont retenus sur la boîte
  (`sent_folder`, `trash_folder`, `archive_folder`). Pas de corbeille trouvée : rien n'est supprimé (422).
- **Pas de boucle avec la synchro** : les déplacements prennent le verrou de la synchro (attente 5 s, sinon 409
  « synchronisation en cours ») ; l'e-mail déplacé n'est plus dans INBOX, le passage suivant ne le recopie pas et ne
  retire rien d'autre. E-mail déjà parti de la boîte : 404 et la copie suit.
- `APPEND` n'exige pas UIDPLUS (la réponse `APPENDUID` n'est pas utilisée).

### K.4 Notifications des nouveaux e-mails (Q458 = a)

- **Nouveau** = copié par un passage de synchro, non lu dans la boîte, reçu depuis moins d'un jour et après la connexion
  de la boîte (moins 1 h). La première copie (30 jours) et une copie refaite (UIDVALIDITY) ne notifient personne.
- **Pastille** (toujours) : « N non lus / à traiter » sur le lien « Boîte e-mail » du menu (point rouge sur le menu
  utilisateur) et sur le tableau de bord du club ; `GET /club/mailbox/counters` relu **toutes les 60 s** (un seul relevé
  partagé), arrêté pour un compte sans accès (403) ou après 3 erreurs.
- **Cloche** (par défaut oui, réglable) : **une** notification « N nouveaux e-mails » par responsable tant qu'elle
  n'est pas lue (mise à jour, pas de doublon) ; un clic ouvre la boîte. Ni expéditeur ni sujet dans la cloche.
- **E-mail** (par défaut **jamais**, réglable par chacun) : immédiat regroupé (au plus un toutes les 15 minutes,
  envoyé par la synchro) ou récapitulatif quotidien (`mailbox:notify-digest`, 7 h 45). Contenu : **expéditeur et sujet
  au plus** (20 lignes), lien vers activibe, jamais le corps ni les pièces. Anti-doublon par curseur (dernier e-mail
  signalé) ; un e-mail traité ou lu entre-temps n'est plus signalé. Changer de réglage repart des e-mails à venir.
- Destinataires : responsables du club ayant accès à la boîte (mêmes règles que `ClubMailboxAccess`), réglage
  personnel (`club_mailbox_notification_settings`).
- Cloche « un e-mail vous est attribué » (L2) : lien direct vers l'e-mail.

### K.5 Données (migrations `2026_12_10_090000`, `090100`, `090200`, constructeur de schéma, MySQL/PostgreSQL/SQLite)

- `club_mailbox_messages` : `status` (chaîne, défaut `todo`), `status_changed_at`, `status_changed_by_user_id`,
  `assigned_user_id`, `assigned_at`, `note`, `note_updated_at`, `note_updated_by_user_id`, `student_id`, `lesson_id`
  (clés étrangères `nullOnDelete`), `answered_at`, `answered_by_user_id`, `reply_to_addresses` (JSON),
  `references_header`.
- `club_mailboxes` : `signature_html`, `sent_folder`, `trash_folder`, `archive_folder`.
- `club_mailbox_sent_messages` (journal des envois, §K.2) et `club_mailbox_notification_settings` (`in_app`,
  `email_frequency` never | immediate | daily, curseur anti-doublon). Unique `(club_id, user_id)`.
- `notifications.type` : énumération → **chaîne** (64), validée par l'application (règle PostgreSQL du projet) ; la
  contrainte `notifications_type_check` est retirée d'abord sur PostgreSQL.

### K.6 RGPD et coût

- Journal des envois : métadonnées seulement (pas de corps), purgé avec la copie (90 jours, Q422) et à la déconnexion.
- Notifications par e-mail : expéditeur et sujet au plus, envoyées seulement à qui les a choisies ; la cloche n'en
  contient aucun. Registre des traitements : ajouter les envois depuis la boîte et les notifications.
- Aucun envoi à un service tiers autre que le fournisseur de la boîte (SMTP OVH) et le relais d'e-mails d'activibe pour
  les notifications choisies.
- Coût : envois et actions = connexions courtes à la demande ; e-mails immédiats faits par la synchro existante ;
  job `mailbox-digest` : 1 passage par jour (~0,10 $ par mois pour Cloud Scheduler au-delà des 3 tâches gratuites,
  exécution négligeable). Pastille : une requête légère par minute et par responsable connecté.

### K.7 API ajoutée (mêmes protections que §C)

| Méthode | Route | Rôle |
| --- | --- | --- |
| GET | `/api/club/mailbox/messages?status=&assigned=me\|none&linked=1` | Filtres (en plus de `q`, `unread`) + `counters` |
| PATCH | `/api/club/mailbox/messages/{id}` | Statut, attribution, note, élève, cours |
| GET | `/api/club/mailbox/counters` | Compteurs de la pastille |
| GET | `/api/club/mailbox/assignees`, `/link/students?q=`, `/link/lessons?student_id=` | Choix cloisonnés par club |
| GET | `/api/club/mailbox/messages/{id}/draft?kind=` | Destinataires et sujet proposés |
| POST | `/api/club/mailbox/send` (multipart) | Envoi par la boîte |
| GET | `/api/club/mailbox/sent` | Journal des envois |
| POST | `/api/club/mailbox/messages/{id}/seen\|archive\|trash\|move` | Actions miroir |
| GET | `/api/club/mailbox/folders` | Dossiers de la boîte et rôles trouvés |
| PUT | `/api/club/mailbox/signature` | Signature du club |
| GET, PUT | `/api/club/mailbox/notification-settings` | Mes notifications |

- `ForceJsonResponse` ne réécrit plus le `Content-Type` d'un envoi `multipart/form-data` (sinon les champs du
  formulaire étaient perdus pour l'envoi avec pièces jointes).
