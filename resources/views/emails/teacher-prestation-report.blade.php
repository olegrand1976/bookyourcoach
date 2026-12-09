<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vos prestations à contrôler</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 640px; margin: 0 auto; padding: 20px; }
        .header { background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%); color: white; padding: 24px; border-radius: 10px; margin-bottom: 24px; }
        .content { background: #f9fafb; padding: 20px; border-radius: 10px; border: 1px solid #e5e7eb; }
        .footer { margin-top: 24px; font-size: 12px; color: #6b7280; text-align: center; }
        .muted { color: #6b7280; font-size: 13px; }
        .notice { background: #fef3c7; border: 1px solid #f59e0b; border-radius: 8px; padding: 12px 14px; margin: 16px 0; }
        .summary td { padding: 2px 12px 2px 0; }
        .cta { margin: 20px 0; padding: 14px 18px; background: #2563eb; color: #fff !important; text-decoration: none; border-radius: 8px; display: inline-block; font-weight: 600; }
    </style>
</head>
<body>
    <div class="header">
        <h1 style="margin:0;font-size:20px;">Vos prestations de {{ $periodLabel }} à contrôler</h1>
        <p style="margin:8px 0 0 0;opacity:.95;">{{ $clubName }}</p>
    </div>
    <div class="content">
        <p>Bonjour {{ $teacherName }},</p>
        <p>Le club <strong>{{ $clubName }}</strong> vous envoie le relevé de vos prestations de <strong>{{ $periodLabel }}</strong> (fichier Excel joint) : une ligne par cours, les attentes entre cours et le total du mois.</p>

        @if($validated)
            <p><strong>État :</strong> mois validé par le club{{ $validatedAtLabel ? ' le '.$validatedAtLabel : '' }}.</p>
        @elseif($currentMonth)
            <p><strong>État :</strong> provisoire — le mois est en cours : les cours confirmés à venir du mois sont déjà comptés et les montants peuvent encore changer.</p>
        @else
            <p><strong>État :</strong> provisoire — le club n'a pas encore validé ce mois : les montants peuvent encore changer.</p>
        @endif

        <table class="summary" role="presentation">
            <tr><td>Cours</td><td><strong>{{ $totals['lessons_count'] }}</strong> ({{ intdiv((int) $totals['lessons_minutes'], 60) }} h {{ str_pad((string) ((int) $totals['lessons_minutes'] % 60), 2, '0', STR_PAD_LEFT) }})</td></tr>
            @if(($totals['waiting_minutes'] ?? 0) > 0)
                <tr><td>Attente entre cours</td><td>{{ intdiv((int) $totals['waiting_minutes'], 60) }} h {{ str_pad((string) ((int) $totals['waiting_minutes'] % 60), 2, '0', STR_PAD_LEFT) }}</td></tr>
            @endif
            <tr><td>Total</td><td><strong>{{ number_format((float) $totals['total_a_payer'], 2, ',', ' ') }} €</strong></td></tr>
        </table>

        <div class="notice">
            <strong>Merci de contrôler ce relevé</strong> (dates, heures, durées, élèves, tarifs et montants) et de signaler toute erreur au club
            @if($deadlineLabel)
                <strong>avant le {{ $deadlineLabel }}</strong>
            @endif
            en indiquant la date et l'heure du cours concerné.
            @if($clubEmail)
                Il suffit de répondre à ce message ou d'écrire à {{ $clubEmail }}.
            @else
                Adressez-vous directement au responsable du club.
            @endif
        </div>

        @if(!empty($teacherSpaceUrl))
            <p style="margin-top:20px;"><a class="cta" href="{{ $teacherSpaceUrl }}">Retrouver mes relevés dans mon espace</a></p>
        @endif
        <p class="muted">Ce relevé est un document de contrôle : il ne vaut ni fiche de paie ni facture.</p>
    </div>
    <div class="footer">
        Message automatique — Activibe / BookYourCoach
    </div>
</body>
</html>
