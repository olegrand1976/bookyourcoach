// Nouveautés affichées aux utilisateurs (clic sur le numéro de version, en haut de l'écran).
// Une entrée par version mise en production, la plus récente en tête, rédigée pour les utilisateurs : ce qui change
// pour eux, où, en mots simples, sans jargon technique ni donnée personnelle. Profils : tous, club, enseignant, eleve,
// admin. Le détail technique (numéros de PR) va dans CHANGELOG.md à la racine. Procédure : CLAUDE.md, section « Versions ».
import type { VersionNouveautes } from '~/utils/nouveautes'

export const NOUVEAUTES: VersionNouveautes[] = [
  {
    version: '2.3.3',
    date: '2026-12-21',
    changements: [
      {
        profil: 'tous',
        texte: 'Sécurité : après plusieurs mots de passe erronés, la connexion au compte est suspendue quelques minutes (de plus en plus longtemps en cas de répétition) et vous êtes prévenu par e-mail. « Mot de passe oublié » reste toujours possible.',
      },
      {
        profil: 'tous',
        texte: 'Sécurité : réinitialiser votre mot de passe déconnecte tous vos appareils.',
      },
      {
        profil: 'club',
        texte: 'Une connexion à un compte club depuis un nouvel appareil vous est signalée par e-mail.',
      },
      {
        profil: 'admin',
        texte: 'Une connexion à un compte administrateur depuis un nouvel appareil est signalée par e-mail au titulaire et au support.',
      },
    ],
  },
  {
    version: '2.3.2',
    date: '2026-12-20',
    changements: [
      {
        profil: 'admin',
        texte: 'Double authentification : pour un compte administrateur qui ne l’a pas encore activée, le lien d’activation est envoyé par e-mail à l’adresse du compte ; le mot de passe seul ne suffit plus pour la configurer.',
      },
      {
        profil: 'tous',
        texte: 'Sécurité renforcée à l’inscription et à la connexion : un compte désactivé ne peut plus se connecter.',
      },
      {
        profil: 'tous',
        texte: 'Sécurité : par précaution, vous devrez vous reconnecter au plus tard tous les 30 jours.',
      },
      {
        profil: 'enseignant',
        texte: 'Les cours que vous ajoutez sont toujours les vôtres et concernent les élèves de vos clubs ; les montants restent fixés par le club.',
      },
      {
        profil: 'eleve',
        texte: 'Un abonnement se renouvelle par le paiement en ligne ou auprès de votre club. Pour annuler un cours, utilisez le bouton d’annulation de votre espace.',
      },
    ],
  },
  {
    version: '2.3.1',
    date: '2026-12-12',
    changements: [
      {
        profil: 'club',
        texte: 'Proposition de planning : elle ne tient plus compte du tarif des moniteurs, seulement des minutes d’attente payée entre les cours. L’e-mail et la page indiquent d’abord le temps d’attente en moins ; les montants (chiffre d’affaires inchangé, coût des moniteurs) restent affichés pour information.',
      },
    ],
  },
  {
    version: '2.3.0',
    date: '2026-12-12',
    changements: [
      {
        profil: 'club',
        texte: 'Proposition de planning : dès 18 h la veille, vous recevez par e-mail les cours qui pourraient changer de moniteur, à la même heure, pour payer moins d’attente entre les cours. L’e-mail donne l’effet sur la journée : chiffre d’affaires inchangé, coût des moniteurs avant et après, et l’économie de chaque changement. Un nouvel e-mail arrive si le planning change, jusqu’au premier cours.',
      },
      {
        profil: 'club',
        texte: 'Rien n’est modifié sans votre accord : sur la page de la proposition, vous validez ou refusez chaque changement séparément, jusqu’au début du cours. Si les rappels sont déjà partis, le moniteur et l’élève concernés reçoivent leur programme à jour. Vous y choisissez aussi le nombre maximum de cours changés par jour (3 par défaut, 0 pour ne plus rien recevoir).',
      },
    ],
  },
  {
    version: '2.2.1',
    date: '2026-12-11',
    changements: [
      {
        profil: 'club',
        texte: 'Planning : « Réactiver le cours prévu » réactive bien le cours annulé par l’élève, même si son moniteur a changé entre-temps. Il ne crée plus de second cours à côté, et chaque cours créé depuis le planning apparaît dans l’historique.',
      },
      {
        profil: 'club',
        texte: 'Modifier un cours pour « tous les cours futurs » (moniteur ou horaire) s’applique aussi aux cours déjà prévus sur l’abonnement suivant de l’élève et à sa série.',
      },
      {
        profil: 'enseignant',
        texte: 'Tableau de bord : les cours tombant un jour de congé du club n’apparaissent plus dans vos prochains cours, et ne comptent plus dans vos statistiques ni dans vos revenus.',
      },
    ],
  },
  {
    version: '2.2.0',
    date: '2026-12-10',
    changements: [
      {
        profil: 'club',
        texte: 'Boîte e-mail : chaque message peut recevoir un statut (à traiter, en cours, traité), être attribué à un responsable, porter une note interne et être relié à un élève ou à un cours. Filtres et compteurs permettent de retrouver ce qui reste à faire.',
      },
      {
        profil: 'club',
        texte: 'Boîte e-mail : vous pouvez répondre, répondre à tous, transférer ou écrire un nouveau message depuis activibe, avec pièces jointes et la signature du club. Le message part de l’adresse du club et une copie est rangée dans les éléments envoyés de votre boîte.',
      },
      {
        profil: 'club',
        texte: 'Boîte e-mail : marquer comme lu ou non lu, archiver, déplacer ou supprimer un message s’applique aussi dans votre boîte. Un message supprimé va dans la corbeille de la boîte, il n’est jamais effacé définitivement.',
      },
      {
        profil: 'club',
        texte: 'Nouveaux e-mails : une pastille sur le menu « Boîte e-mail » et sur le tableau de bord indique les messages non lus et à traiter, et la cloche vous prévient de leur arrivée. Un e-mail de rappel (regroupé ou quotidien) peut être activé dans les réglages ; il ne reprend que l’expéditeur et le sujet.',
      },
    ],
  },
  {
    version: '2.1.0',
    date: '2026-12-09',
    changements: [
      {
        profil: 'tous',
        texte: 'Le numéro de version d’activibe s’affiche en haut de l’écran. Un clic ouvre cette liste des nouveautés ; un point rouge signale une version que vous n’avez pas encore consultée.',
      },
      {
        profil: 'club',
        texte: 'Paie : un mois terminé peut être validé (confirmation par mot de passe ou code de sécurité). Ses montants sont alors figés : un tarif modifié ensuite ou un remplacement accepté en retard ne les change plus. Vous pouvez comparer avec le calcul du jour et, si besoin, dévalider le mois en indiquant un motif.',
      },
      {
        profil: 'club',
        texte: 'Paie : plusieurs calculs corrigés — reports au mois suivant, total de la fenêtre « Modifier les paiements », attente entre deux cours qui se chevauchent, cours tombant un jour de fermeture du club, mois dont tous les cours sont sur abonnement.',
      },
      {
        profil: 'club',
        texte: 'Paie : un abonnement payé sans enseignant ni cours relié est signalé dans le mois concerné, avec un lien vers sa fiche, au lieu de passer inaperçu.',
      },
      {
        profil: 'club',
        texte: 'Boîte e-mail : la boîte e-mail commune du club peut être reliée à activibe (menu « Boîte e-mail », puis « Réglages de la boîte »). Les messages reçus s’y lisent ; rien n’est modifié ni supprimé dans votre boîte.',
      },
      {
        profil: 'club',
        texte: 'Paie : dans le rapport d’un mois, un fichier Excel de prestations par enseignant (cours, attentes, abonnements, totaux) se télécharge seul ou tous ensemble, et peut être envoyé par e-mail à chaque enseignant pour contrôle, avec une date limite si vous le souhaitez. Rien n’est envoyé sans votre confirmation.',
      },
      {
        profil: 'club',
        texte: 'Boîte e-mail : les boîtes OVH Email Pro sont acceptées (serveurs pro1, pro2 ou pro3.mail.ovh.net, indiqué dans votre espace client OVH).',
      },
      {
        profil: 'club',
        texte: 'Remplacements : les responsables du club sont mis en copie de la dernière relance quand un remplacement reste sans réponse une semaine après le cours.',
      },
      {
        profil: 'enseignant',
        texte: 'Remplacements : quand une demande reste sans réponse après le cours, vous et votre collègue recevez une relance par e-mail (le lendemain, puis 3 et 7 jours après) pour confirmer qui a donné le cours. Sans cette réponse, la paie ne peut pas être établie.',
      },
      {
        profil: 'enseignant',
        texte: 'Mes revenus : les rapports de prestations envoyés par votre club pour contrôle se retrouvent dans « Rapports de prestations reçus », tels que vous les avez reçus.',
      },
      {
        profil: 'enseignant',
        texte: 'Tableau de bord : un bandeau « Réponse à valider » liste les remplacements dont le cours a eu lieu et qui attendent encore une réponse, avec l’action à faire.',
      },
      {
        profil: 'enseignant',
        texte: 'Demande de remplacement : l’enseignant qui la lance est désormais en copie de l’invitation. Répondez dans activibe même si vous vous êtes déjà mis d’accord de vive voix.',
      },
      {
        profil: 'eleve',
        texte: 'Planning : le bouton « Annuler ce cours » s’affiche à nouveau sur les cours à venir, aussi sur téléphone.',
      },
      {
        profil: 'eleve',
        texte: 'Annulation : le délai indiqué est celui de votre abonnement ou de votre club. Après l’annulation, la confirmation s’affiche dans la fenêtre ; les boutons sont plus grands sur téléphone et les erreurs sont expliquées en clair.',
      },
      {
        profil: 'eleve',
        texte: 'Foyer : depuis un même compte, un parent peut annuler le cours de chacun de ses enfants.',
      },
    ],
  },
]
