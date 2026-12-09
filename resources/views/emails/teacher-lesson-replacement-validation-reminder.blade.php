<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Remplacement à valider</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 640px; margin: 0 auto; padding: 20px; }
        .banner { background: #fee2e2; border: 1px solid #ef4444; color: #991b1b; padding: 14px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; }
        .header { background: linear-gradient(135deg, #2563eb 0%, #7c3aed 100%); color: white; padding: 24px; border-radius: 10px; margin-bottom: 24px; }
        .content { background: #f9fafb; padding: 20px; border-radius: 10px; border: 1px solid #e5e7eb; }
        .cta { margin: 20px 0; padding: 14px 18px; background: #2563eb; color: #fff !important; text-decoration: none; border-radius: 8px; display: inline-block; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; font-size: 14px; }
        th, td { border: 1px solid #e5e7eb; padding: 8px 10px; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; }
        .footer { margin-top: 24px; font-size: 12px; color: #6b7280; text-align: center; }
        .muted { color: #6b7280; font-size: 13px; }
    </style>
</head>
<body>
    <div class="banner">
        <strong>Réponse définitive à valider.</strong>
        Sans validation, l’horaire réel du cours ne peut pas être établi et le calcul de votre paie en sera ralenti.
    </div>
    <div class="header">
        <h1 style="margin:0;font-size:20px;">{{ $isFinal ? 'Dernier rappel — remplacement à valider' : 'Remplacement à valider' }}</h1>
        <p style="margin:8px 0 0 0;opacity:.95;">{{ $clubName }}</p>
    </div>
    <div class="content">
        <p>Bonjour{{ $teacherName ? ' '.$teacherName : '' }},</p>
        <p>
            @if(count($rows) > 1)
                Les cours ci-dessous ont eu lieu, mais les demandes de remplacement n’ont pas reçu de réponse définitive dans activibe.
            @else
                Le cours ci-dessous a eu lieu, mais la demande de remplacement n’a pas reçu de réponse définitive dans activibe.
            @endif
        </p>
        <p><strong>Tant que la réponse n’est pas validée, on ne sait pas qui a donné le cours : l’horaire réel ne peut pas être établi et le calcul de votre paie en sera ralenti.</strong></p>
        <table>
            <thead>
                <tr>
                    <th>Date / heure</th>
                    <th>Type</th>
                    <th>Échange</th>
                    <th>À faire</th>
                </tr>
            </thead>
            <tbody>
                @foreach($rows as $row)
                    <tr>
                        <td>{{ $row['when'] }}</td>
                        <td>{{ $row['type'] }}</td>
                        <td>{{ $row['exchange'] }}</td>
                        <td>{{ $row['action'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if(!empty($teacherDashboardUrl))
            <p><a class="cta" href="{{ $teacherDashboardUrl }}">Valider dans mon espace enseignant</a></p>
        @endif
        @if($isFinal)
            <p class="muted">Ceci est le dernier rappel automatique. Le ou les responsables du club sont mis en copie pour régler la situation avec vous.</p>
        @else
            <p class="muted">Un rappel automatique est envoyé le lendemain du cours, puis 3 et 7 jours après, tant qu’aucune réponse définitive n’est donnée.</p>
        @endif
    </div>
    <div class="footer">
        Message automatique de relance — Activibe / BookYourCoach
    </div>
</body>
</html>
