<?php

namespace Tests\Unit\Support;

use App\Support\Sql;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Parité des fragments App\Support\Sql : mêmes valeurs attendues (celles de MySQL) sur SQLite, MySQL et PostgreSQL
 * (scripts/direct/ci.sh --db sqlite|mysql|pgsql, chantier docs/chantiers/MIGRATION_POSTGRESQL.md).
 */
class SqlTest extends TestCase
{
    private function valeur(string $expr, array $liaisons = []): mixed
    {
        return DB::selectOne("SELECT {$expr} AS v", $liaisons)->v;
    }

    private function vrai(string $condition, array $liaisons = []): bool
    {
        return (int) $this->valeur("CASE WHEN {$condition} THEN 1 ELSE 0 END", $liaisons) === 1;
    }

    /** Littéral date-heure typé pour le moteur (PostgreSQL ne devine pas le type d'un texte dans EXTRACT). */
    private function dateHeure(string $valeur): string
    {
        return Sql::estPostgres() ? "CAST('{$valeur}' AS timestamp)" : "'{$valeur}'";
    }

    #[Test]
    public function la_suite_tourne_sur_le_moteur_demande(): void
    {
        // Sans cette vérification, un forçage de SQLite (tests/CreatesApplication.php) passerait inaperçu.
        $this->assertSame(getenv('TEST_DB_CONNECTION') ?: 'sqlite', Sql::moteur());
    }

    public static function jours(): array
    {
        // date, DAYOFWEEK attendu (1 = dimanche), jour Carbon
        return [
            'dimanche' => ['2026-12-06 10:00:00', 1, 0],
            'lundi' => ['2026-12-07 10:00:00', 2, 1],
            'samedi' => ['2026-12-12 23:59:59', 7, 6],
        ];
    }

    #[Test]
    #[DataProvider('jours')]
    public function jour_de_semaine_comme_dayofweek(string $date, int $attendu, int $jourCarbon): void
    {
        $this->assertSame($attendu, (int) $this->valeur(Sql::jourSemaine($this->dateHeure($date))));
        $this->assertSame($attendu, Sql::jourSemaineDepuisCarbon($jourCarbon));
    }

    #[Test]
    public function heure_comparable_a_un_texte_hh_mm_ss(): void
    {
        $this->assertTrue($this->vrai(Sql::heure($this->dateHeure('2026-12-07 14:30:00')).' = ?', ['14:30:00']));
        $this->assertFalse($this->vrai(Sql::heure($this->dateHeure('2026-12-07 14:30:00')).' = ?', ['14:31:00']));
        // TIME(col) = TIME(?) avec une date-heure liée (ClubPlanningController).
        $this->assertTrue($this->vrai(
            Sql::heure($this->dateHeure('2026-12-07 14:30:00')).' = '.Sql::heure('?'),
            ['2026-01-01 14:30:00']
        ));
    }

    #[Test]
    public function date_annee_et_mois(): void
    {
        $dh = $this->dateHeure('2026-12-07 23:30:00');

        $this->assertTrue($this->vrai(Sql::date($dh).' = ?', ['2026-12-07']));
        $this->assertSame(2026, (int) $this->valeur(Sql::annee($dh)));
        $this->assertSame(12, (int) $this->valeur(Sql::mois($dh)));
    }

    #[Test]
    public function duree_en_secondes_entre_deux_heures(): void
    {
        $this->assertSame(5400, (int) $this->valeur(Sql::dureeSecondes("'10:30:00'", "'09:00:00'")));
        $this->assertSame(-3600, (int) $this->valeur(Sql::dureeSecondes("'08:00:00'", "'09:00:00'")));
    }

    #[Test]
    public function egalite_sans_casse(): void
    {
        $this->assertTrue($this->vrai(Sql::egalSansCasse("'Jean.Dupont@Example.be'"), ['jean.dupont@example.be']));
        $this->assertFalse($this->vrai(Sql::egalSansCasse("'jean@example.be'"), ['jeanne@example.be']));
    }

    #[Test]
    public function conversion_de_fuseau_comme_convert_tz(): void
    {
        if (Sql::moteur() === 'sqlite') {
            $this->assertSame("'x'", Sql::convertirFuseau("'x'", 'UTC', 'Europe/Paris'));

            return;
        }
        if (Sql::moteur() === 'mysql' && $this->valeur("CONVERT_TZ('2026-12-07 23:30:00', 'UTC', 'Europe/Paris')") === null) {
            // MySQL sans tables de fuseaux (conteneur de test) : CONVERT_TZ rend NULL. Cloud SQL les a.
            $this->markTestSkipped('tables de fuseaux MySQL absentes');
        }

        // 23:30 UTC = 00:30 le lendemain à Paris (hiver, UTC+1).
        $expr = Sql::date(Sql::convertirFuseau($this->dateHeure('2026-12-07 23:30:00'), 'UTC', 'Europe/Paris'));
        $this->assertTrue($this->vrai("{$expr} = ?", ['2026-12-08']));
    }
}
