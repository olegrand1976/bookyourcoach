<?php

namespace App\Services;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Fichier xlsx du rapport de prestations d'un enseignant ({@see TeacherPrestationReportService}).
 *
 * Feuille « Prestations » : en-tête (club, enseignant, mois, état, date de génération), une ligne par
 * cours, attente entre cours ou abonnement, totaux, cours non comptés et zone « À contrôler ».
 * Valeurs typées (dates, heures, euros) pour que l'enseignant puisse trier et additionner.
 * Impression : A4 paysage, une page de large, en-tête du tableau répété.
 */
class TeacherPrestationReportXlsx
{
    public const SHEET_TITLE = 'Prestations';

    /** Ligne des intitulés du tableau (figée à l'écran, répétée à l'impression). */
    public const HEADER_ROW = 6;

    public const COLUMNS = [
        'Date', 'Début', 'Fin', 'Durée (min)', 'Nature', 'Type de cours', 'Élève(s)',
        'Base de calcul', 'Tarif (€/h)', 'Montant (€)', 'Remarque',
    ];

    private const WIDTHS = [12, 8, 8, 11, 20, 22, 26, 40, 11, 13, 30];

    private const EURO = '#,##0.00 [$€-80C]';

    private const HOURS = '[h]" h "mm';

    /**
     * @param  ?Carbon  $deadline  date avant laquelle signaler une erreur (choisie par le club), facultative
     */
    public function render(array $data, ?Carbon $deadline = null): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()
            ->setCreator('Activibe')
            ->setTitle('Rapport de prestations — '.$data['teacher']['name'].' — '.$data['period']['label'])
            ->setSubject('Rapport de prestations à contrôler');
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::SHEET_TITLE);

        $this->header($sheet, $data, $deadline);
        $last = $this->table($sheet, $data);
        $row = $this->totals($sheet, $data, $last + 2);
        if ($data['not_counted'] !== []) {
            $row = $this->notCounted($sheet, $data['not_counted'], $row + 1);
        }
        $this->toCheck($sheet, $data, $deadline, $row + 1);

        foreach (self::WIDTHS as $i => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth($width);
        }
        $sheet->freezePane('A'.(self::HEADER_ROW + 1));

        $setup = $sheet->getPageSetup();
        $setup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd(self::HEADER_ROW, self::HEADER_ROW);
        $sheet->getPageMargins()->setLeft(0.4)->setRight(0.4)->setTop(0.5)->setBottom(0.6);
        $sheet->getHeaderFooter()->setOddFooter(
            '&L'.$this->escapeHeaderFooter($data['teacher']['name'].' — '.$data['period']['label']).'&RPage &P / &N'
        );
        $sheet->setSelectedCell('A1');

        $path = tempnam(sys_get_temp_dir(), 'prestations_');
        try {
            (new Xlsx($spreadsheet))->save($path);
            $binary = (string) file_get_contents($path);
        } finally {
            @unlink($path);
            $spreadsheet->disconnectWorksheets();
        }

        return $binary;
    }

    private function header(Worksheet $sheet, array $data, ?Carbon $deadline): void
    {
        $sheet->setCellValue('A1', 'Rapport de prestations à contrôler — '.$data['period']['label']);
        $sheet->mergeCells('A1:K1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $pairs = [
            ['A2', 'Club', 'B2', $data['club']['name']],
            ['A3', 'Enseignant', 'B3', $data['teacher']['name']],
            ['A4', 'Généré le', 'B4', $data['generated_at']->format('d/m/Y à H:i')],
            ['F2', 'Mois', 'G2', ucfirst($data['period']['label'])],
            ['F3', 'État', 'G3', $this->statusLabel($data)],
            ['F4', 'Erreur à signaler avant le', 'G4', $deadline ? $deadline->format('d/m/Y') : '—'],
        ];
        foreach ($pairs as [$labelCell, $label, $valueCell, $value]) {
            $sheet->setCellValue($labelCell, $label);
            $sheet->setCellValueExplicit($valueCell, $value, DataType::TYPE_STRING);
            $sheet->getStyle($labelCell)->getFont()->setBold(true);
        }
        $sheet->mergeCells('B2:D2');
        $sheet->mergeCells('B3:D3');
        $sheet->mergeCells('B4:D4');
        $sheet->mergeCells('G2:K2');
        $sheet->mergeCells('G3:K3');
        $sheet->mergeCells('G4:K4');
        $sheet->getStyle('G3')->getFont()->setBold(true)->getColor()->setARGB(
            $data['status'] === TeacherPrestationReportService::STATUS_VALIDATED ? 'FF047857' : 'FFB45309'
        );
    }

    private function table(Worksheet $sheet, array $data): int
    {
        $row = self::HEADER_ROW;
        foreach (self::COLUMNS as $i => $title) {
            $sheet->setCellValue([$i + 1, $row], $title);
        }
        $headerRange = 'A'.$row.':K'.$row;
        $sheet->getStyle($headerRange)->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle($headerRange)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF1E3A8A');
        $sheet->getStyle($headerRange)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $sheet->setAutoFilter($headerRange);

        if ($data['lines'] === []) {
            $sheet->setCellValue('A'.($row + 1), 'Aucune prestation ce mois-ci.');
            $sheet->mergeCells('A'.($row + 1).':K'.($row + 1));

            return $row + 1;
        }

        foreach ($data['lines'] as $line) {
            $row++;
            if ($line['date']) {
                $sheet->setCellValue('A'.$row, ExcelDate::PHPToExcel(Carbon::parse($line['date'])->startOfDay()));
            }
            if ($line['start']) {
                $sheet->setCellValue('B'.$row, $this->timeFraction($line['start']));
            }
            if ($line['end']) {
                $sheet->setCellValue('C'.$row, $this->timeFraction($line['end']));
            }
            if ($line['duration_minutes'] !== null) {
                $sheet->setCellValue('D'.$row, (int) $line['duration_minutes']);
            }
            $this->text($sheet, 'E'.$row, $line['nature']);
            $this->text($sheet, 'F'.$row, $line['course_type']);
            $this->text($sheet, 'G'.$row, $line['students']);
            $this->text($sheet, 'H'.$row, $line['basis_label']);
            if ($line['hourly_rate'] !== null) {
                $sheet->setCellValue('I'.$row, (float) $line['hourly_rate']);
            }
            $sheet->setCellValue('J'.$row, (float) $line['amount']);
            $this->text($sheet, 'K'.$row, $line['remark']);
            if ($line['nature'] !== 'Cours') {
                $sheet->getStyle('A'.$row.':K'.$row)->getFont()->setItalic(true);
            }
        }

        $first = self::HEADER_ROW + 1;
        $sheet->getStyle("A{$first}:A{$row}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $sheet->getStyle("B{$first}:C{$row}")->getNumberFormat()->setFormatCode('hh:mm');
        $sheet->getStyle("I{$first}:J{$row}")->getNumberFormat()->setFormatCode(self::EURO);
        $sheet->getStyle("A{$first}:K{$row}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        $sheet->getStyle("A{$first}:D{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A'.self::HEADER_ROW.":K{$row}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFD1D5DB');

        return $row;
    }

    private function totals(Worksheet $sheet, array $data, int $row): int
    {
        $t = $data['totals'];
        $sheet->setCellValue('H'.$row, 'Totaux du mois');
        $sheet->getStyle('H'.$row)->getFont()->setBold(true)->setSize(11);

        $rows = [
            ['Cours ('.$t['lessons_count'].')', $t['lessons_minutes'], $t['lessons_amount']],
            ['Attente entre cours', $t['waiting_minutes'], $t['waiting_amount']],
            ['Abonnements / carnets', null, $t['subscriptions_amount']],
        ];
        foreach ($rows as [$label, $minutes, $amount]) {
            $row++;
            $sheet->setCellValue('H'.$row, $label);
            if ($minutes !== null) {
                // Durée en heures (format [h]:mm) et en minutes, comme l'écran « Paie ».
                $sheet->setCellValue('I'.$row, $minutes / 1440);
                $sheet->getStyle('I'.$row)->getNumberFormat()->setFormatCode(self::HOURS);
                $sheet->setCellValue('K'.$row, $minutes.' min');
            }
            $sheet->setCellValue('J'.$row, (float) $amount);
        }
        $row++;
        $sheet->setCellValue('H'.$row, 'Total à payer');
        $sheet->setCellValue('J'.$row, (float) $t['total_a_payer']);
        $sheet->getStyle('H'.$row.':J'.$row)->getFont()->setBold(true);
        $sheet->getStyle('H'.$row.':K'.$row)->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM);
        $sheet->getStyle('J'.($row - 3).':J'.$row)->getNumberFormat()->setFormatCode(self::EURO);

        return $row + 1;
    }

    private function notCounted(Worksheet $sheet, array $rows, int $row): int
    {
        $sheet->setCellValue('A'.$row, 'Cours non comptés dans la paie');
        $sheet->getStyle('A'.$row)->getFont()->setBold(true)->setSize(11);
        $row++;
        foreach (['A' => 'Date', 'B' => 'Début', 'F' => 'Type de cours', 'G' => 'Élève(s)', 'H' => 'Motif'] as $col => $title) {
            $sheet->setCellValue($col.$row, $title);
        }
        $sheet->getStyle('A'.$row.':K'.$row)->getFont()->setBold(true);
        $sheet->getStyle('A'.$row.':K'.$row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF3F4F6');
        foreach ($rows as $item) {
            $row++;
            if ($item['date']) {
                $sheet->setCellValue('A'.$row, ExcelDate::PHPToExcel(Carbon::parse($item['date'])->startOfDay()));
                $sheet->getStyle('A'.$row)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            }
            if ($item['start']) {
                $sheet->setCellValue('B'.$row, $this->timeFraction($item['start']));
                $sheet->getStyle('B'.$row)->getNumberFormat()->setFormatCode('hh:mm');
            }
            $this->text($sheet, 'F'.$row, $item['course_type']);
            $this->text($sheet, 'G'.$row, $item['students']);
            $this->text($sheet, 'H'.$row, $item['reason']);
            $sheet->mergeCells('H'.$row.':K'.$row);
        }

        return $row + 1;
    }

    private function toCheck(Worksheet $sheet, array $data, ?Carbon $deadline, int $row): void
    {
        $sheet->setCellValue('A'.$row, 'À contrôler');
        $sheet->getStyle('A'.$row)->getFont()->setBold(true)->setSize(11);

        $paragraphs = [];
        if ($data['status'] === TeacherPrestationReportService::STATUS_PROVISIONAL) {
            $paragraphs[] = $data['is_current_month']
                ? 'Relevé provisoire : le mois est en cours. Les cours confirmés à venir du mois sont déjà comptés ; les montants peuvent encore changer.'
                : 'Relevé provisoire : le club n\'a pas encore validé ce mois. Les montants peuvent encore changer.';
        }
        $paragraphs[] = 'Merci de vérifier chaque ligne : date, heures de début et de fin, durée, type de cours, élève(s), tarif et montant, ainsi que les attentes entre cours.';
        $contact = $data['club']['email'] ? ' ('.$data['club']['email'].')' : '';
        $paragraphs[] = 'En cas d\'erreur ou d\'oubli, signalez-le au club '.$data['club']['name'].$contact
            .($deadline ? ' avant le '.$deadline->format('d/m/Y') : '')
            .', en indiquant la date et l\'heure du cours concerné et la correction attendue.';
        $paragraphs[] = 'Ce fichier est un relevé de contrôle : il ne vaut ni fiche de paie ni facture.';

        foreach ($paragraphs as $text) {
            $row++;
            $sheet->setCellValue('A'.$row, $text);
            $sheet->mergeCells('A'.$row.':K'.$row);
            $sheet->getStyle('A'.$row)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $sheet->getRowDimension($row)->setRowHeight(28);
        }
        $start = $row - count($paragraphs);
        $sheet->getStyle('A'.$start.':K'.$row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFEF3C7');
    }

    private function statusLabel(array $data): string
    {
        if ($data['status'] === TeacherPrestationReportService::STATUS_VALIDATED && $data['validated_at']) {
            return 'Validé le '.$data['validated_at']->format('d/m/Y à H:i');
        }

        return $data['is_current_month'] ? 'Provisoire (mois en cours)' : 'Provisoire (mois non validé)';
    }

    private function text(Worksheet $sheet, string $cell, ?string $value): void
    {
        if ($value !== null && $value !== '') {
            // Toujours du texte : un nom commençant par « = » ne doit jamais devenir une formule.
            $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
        }
    }

    private function timeFraction(string $hhmm): float
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [0, 0]);

        return ($h * 60 + $m) / 1440;
    }

    private function escapeHeaderFooter(string $text): string
    {
        return str_replace('&', '&&', $text);
    }
}
