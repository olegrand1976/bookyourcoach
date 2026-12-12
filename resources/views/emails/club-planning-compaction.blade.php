<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proposition de planning du {{ $targetDateLabel }}</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.5; color: #1f2937; max-width: 720px; margin: 0 auto; padding: 20px; }
        .header { background: linear-gradient(135deg, #059669 0%, #0d9488 100%); color: white; padding: 20px; border-radius: 10px; margin-bottom: 20px; }
        .header p { margin: 0; font-size: 14px; opacity: .9; }
        .header h1 { margin: 8px 0 0 0; font-size: 22px; }
        .notice { background: #fffbeb; border: 1px solid #f59e0b; border-radius: 10px; padding: 12px 14px; margin: 14px 0; }
        .money { width: 100%; border-collapse: collapse; margin: 16px 0; font-size: 14px; }
        .money td { padding: 6px 9px; border-bottom: 1px solid #e5e7eb; }
        .money td.n { text-align: right; white-space: nowrap; }
        .money tr.total td { font-weight: bold; background: #ecfdf5; color: #065f46; }
        .group { border: 1px solid #e5e7eb; border-radius: 10px; padding: 10px 12px; margin: 10px 0; }
        .group .head { font-weight: bold; margin-bottom: 6px; }
        .group .saving { color: #065f46; }
        table.rows { width: 100%; border-collapse: collapse; font-size: 13px; }
        table.rows th, table.rows td { text-align: left; padding: 5px 7px; border-bottom: 1px solid #f3f4f6; vertical-align: top; }
        table.rows th { color: #6b7280; font-weight: 600; }
        .muted { color: #6b7280; font-size: 12px; }
        .cta { display: inline-block; background: #059669; color: #fff !important; text-decoration: none; padding: 10px 16px; border-radius: 8px; font-weight: bold; }
        .footer { margin-top: 24px; font-size: 12px; color: #6b7280; }
    </style>
</head>
<body>
    @php
        $fmt = fn (float $v) => number_format($v, 2, ',', ' ').' €';
        $signed = fn (float $v) => ($v > 0 ? '+' : ($v < 0 ? '−' : '')).number_format(abs($v), 2, ',', ' ').' €';
        $dur = fn (int $m) => $m >= 60 ? intdiv($m, 60).' h '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT) : $m.' min';
        $saving = round($currentCost - $proposedCost, 2);
        $savedMinutes = max(0, $currentWaitMinutes - $proposedWaitMinutes);
        $changesCount = array_sum(array_map(fn ($g) => count($g['rows']), $groups));
    @endphp

    <div class="header">
        <p>{{ match ($kind) { 'first' => 'Proposition de planning', 'none' => 'Récapitulatif du planning', default => 'Proposition de planning — mise à jour' } }}</p>
        <h1>{{ $clubName }}</h1>
        <p style="margin-top:10px;font-size:15px;">Cours du {{ $targetDateLabel }}</p>
    </div>

    @if ($kind === 'none')
        @if ($tooComplex)
            <p>Nous avons vérifié le planning de ce jour ({{ $lessonsCount }} cours) : <strong>il est trop grand pour que
            le calcul aboutisse</strong> (trop de moniteurs ou de cours). Aucun changement n’est proposé.</p>
        @else
            <p>Nous avons vérifié le planning de ce jour ({{ $lessonsCount }} cours) : <strong>aucun changement de moniteur
            ne réduit l’attente payée</strong>. Il n’y a rien à faire.</p>
        @endif
        <table class="money">
            <tr><td>Attente payée entre deux cours</td><td class="n">{{ $dur($currentWaitMinutes) }}</td></tr>
            <tr><td>Coût des moniteurs prévu<br><span class="muted">cours + attente payée</span></td><td class="n">{{ $fmt($currentCost) }}</td></tr>
        </table>
        <p>Si le planning change d’ici le premier cours ({{ $firstLessonLabel }}) et qu’un changement devient possible,
        vous recevrez un nouvel e-mail.</p>
        @if ($pageUrl)
            <p><a class="cta" href="{{ $pageUrl }}">Voir la proposition du jour</a></p>
        @endif
    @elseif ($kind === 'withdrawn')
        <p>Le planning de ce jour a changé depuis notre dernier e-mail : <strong>plus aucun changement de moniteur ne réduit
        l’attente payée</strong>. Il n’y a rien à faire ; la proposition précédente n’est plus valable.</p>
    @else
        @if ($kind === 'update')
            <div class="notice">
                Le planning de ce jour a changé (cours ajouté, annulé, déplacé ou changement validé) : voici la proposition
                recalculée. <strong>Elle remplace la précédente.</strong>
            </div>
        @endif

        <p>En confiant {{ $changesCount > 1 ? 'ces '.$changesCount.' cours' : 'ce cours' }} à un autre moniteur déjà présent,
        <strong>aux mêmes heures</strong>, les moniteurs attendent moins entre leurs cours :
        <strong>{{ $dur($savedMinutes) }} d’attente payée en moins</strong> ({{ $dur($currentWaitMinutes) }} → {{ $dur($proposedWaitMinutes) }}).
        Aucun horaire d’élève ne change.</p>

        <table class="money">
            <tr><td>Chiffre d’affaires des cours du jour (payé par les élèves)</td><td class="n">{{ $fmt($revenueAmount) }} — inchangé</td></tr>
            <tr><td>Coût des moniteurs prévu<br><span class="muted">cours + attente payée entre deux cours ({{ $dur($currentWaitMinutes) }})</span></td><td class="n">{{ $fmt($currentCost) }}</td></tr>
            <tr><td>Coût des moniteurs avec tous les changements<br><span class="muted">attente payée ramenée à {{ $dur($proposedWaitMinutes) }}</span></td><td class="n">{{ $fmt($proposedCost) }}</td></tr>
            <tr class="total"><td>Effet sur la marge du club</td><td class="n">{{ $signed($saving) }}</td></tr>
        </table>
        <p class="muted">Montants à titre d’information, au tarif de chaque moniteur : la proposition ne tient compte que des minutes d’attente.</p>

        <p><strong>Changements proposés</strong> — chacun se valide ou se refuse séparément :</p>
        @foreach ($groups as $g)
            <div class="group">
                <div class="head">
                    @if (count($g['rows']) > 1)
                        Échange lié ({{ count($g['rows']) }} cours, à valider ensemble)
                    @else
                        {{ $g['rows'][0]['time'] }}
                    @endif
                    — <span class="saving">{{ $dur((int) $g['minutes']) }} d’attente en moins</span>
                    <span class="muted">({{ $signed((float) $g['saving']) }} sur le coût)</span>
                </div>
                <table class="rows">
                    <tr><th>Heure</th><th>Élève(s)</th><th>Moniteur prévu</th><th>Moniteur proposé</th></tr>
                    @foreach ($g['rows'] as $r)
                        <tr><td>{{ $r['time'] }}</td><td>{{ $r['students'] }}</td><td>{{ $r['from_teacher'] }}</td><td><strong>{{ $r['to_teacher'] }}</strong></td></tr>
                    @endforeach
                </table>
            </div>
        @endforeach
        <p class="muted">L’effet d’un changement est calculé s’il est validé seul ; validés ensemble : {{ $dur($savedMinutes) }} d’attente en moins.</p>

        @if ($teachers !== [])
            <p><strong>Effet pour les moniteurs</strong></p>
            <table class="rows">
                <tr><th>Moniteur</th><th>Prévu</th><th>Proposé</th></tr>
                @foreach ($teachers as $t)
                    <tr>
                        <td>{{ $t['name'] }}</td>
                        <td>{{ $t['before']['lessons'] > 0 ? $t['before']['lessons'].' cours, '.$t['before']['from'].'–'.$t['before']['to'].', attente '.$dur((int) $t['before']['wait_minutes']) : 'aucun cours' }}</td>
                        <td>{{ $t['after']['lessons'] > 0 ? $t['after']['lessons'].' cours, '.$t['after']['from'].'–'.$t['after']['to'].', attente '.$dur((int) $t['after']['wait_minutes']) : 'aucun cours' }}</td>
                    </tr>
                @endforeach
            </table>
        @endif

        <p style="margin-top:18px;">
            <strong>Rien n’est modifié sans votre accord.</strong> Validez les changements un par un sur la page de la
            proposition, au plus tard avant le premier cours ({{ $firstLessonLabel }}).
            @if ($remindersSent)
                Les rappels sont déjà partis : un changement validé maintenant est annoncé aussitôt aux moniteurs et aux élèves concernés.
            @else
                Validés avant les rappels de la veille (21:30), les changements y figurent directement ; validés après, les
                moniteurs et élèves concernés reçoivent un e-mail de modification.
            @endif
        </p>
        @if ($pageUrl)
            <p><a class="cta" href="{{ $pageUrl }}">Voir et valider les changements</a></p>
        @endif
    @endif

    <div class="footer">
        E-mail automatique : récapitulatif chaque soir à partir de 18:00 pour le lendemain, puis un nouvel e-mail
        seulement si un changement du planning modifie la proposition, jusqu’au premier cours. Montants calculés comme la paie des moniteurs
        (tarif horaire de chacun, attente entre deux cours payée). Nombre maximum de cours changés par jour : réglable sur la page de la proposition.
    </div>
</body>
</html>
