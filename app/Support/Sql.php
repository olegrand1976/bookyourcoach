<?php

namespace App\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Fragments SQL au même résultat sur MySQL (prod actuelle), PostgreSQL (chantier docs/chantiers/MIGRATION_POSTGRESQL.md)
 * et SQLite (suite PHPUnit). À utiliser dans les selectRaw / whereRaw à la place des fonctions propres à MySQL.
 * Les expressions reçues sont du SQL de confiance (noms de colonnes écrits dans le code), jamais une saisie : les
 * valeurs passent toujours en paramètres liés. Test de parité : tests/Unit/Support/SqlTest.php.
 */
final class Sql
{
    public static function moteur(?ConnectionInterface $connexion = null): string
    {
        return ($connexion ?? DB::connection())->getDriverName();
    }

    public static function estPostgres(?ConnectionInterface $connexion = null): bool
    {
        return self::moteur($connexion) === 'pgsql';
    }

    /** Jour de la semaine de MySQL DAYOFWEEK(x) : 1 = dimanche … 7 = samedi. */
    public static function jourSemaine(string $expr, ?ConnectionInterface $connexion = null): string
    {
        return match (self::moteur($connexion)) {
            'pgsql' => "(CAST(EXTRACT(DOW FROM {$expr}) AS integer) + 1)",
            'sqlite' => "(CAST(strftime('%w', {$expr}) AS INTEGER) + 1)",
            default => "DAYOFWEEK({$expr})",
        };
    }

    /** Valeur DAYOFWEEK (1 = dimanche … 7 = samedi) d'un jour Carbon (0 = dimanche … 6 = samedi). */
    public static function jourSemaineDepuisCarbon(int $jourCarbon): int
    {
        return ($jourCarbon % 7) + 1;
    }

    /**
     * Heure d'une date-heure ou d'une heure, comparable à « HH:MM:SS » : TIME(x). Sur PostgreSQL, CAST(x AS time)
     * accepte aussi un paramètre lié « AAAA-MM-JJ HH:MM:SS » (la date est ignorée, comme TIME(?) sur MySQL).
     */
    public static function heure(string $expr, ?ConnectionInterface $connexion = null): string
    {
        return match (self::moteur($connexion)) {
            'pgsql' => "CAST({$expr} AS time)",
            'sqlite' => "time({$expr})",
            default => "TIME({$expr})",
        };
    }

    /** Date d'une date-heure : DATE(x). */
    public static function date(string $expr, ?ConnectionInterface $connexion = null): string
    {
        return self::estPostgres($connexion) ? "CAST({$expr} AS date)" : "DATE({$expr})";
    }

    /** Année civile, en entier : YEAR(x). */
    public static function annee(string $expr, ?ConnectionInterface $connexion = null): string
    {
        return match (self::moteur($connexion)) {
            'pgsql' => "CAST(EXTRACT(YEAR FROM {$expr}) AS integer)",
            'sqlite' => "CAST(strftime('%Y', {$expr}) AS INTEGER)",
            default => "YEAR({$expr})",
        };
    }

    /** Mois (1 à 12), en entier : MONTH(x). */
    public static function mois(string $expr, ?ConnectionInterface $connexion = null): string
    {
        return match (self::moteur($connexion)) {
            'pgsql' => "CAST(EXTRACT(MONTH FROM {$expr}) AS integer)",
            'sqlite' => "CAST(strftime('%m', {$expr}) AS INTEGER)",
            default => "MONTH({$expr})",
        };
    }

    /**
     * Durée en secondes entre deux heures (colonnes TIME) : TIME_TO_SEC(TIMEDIFF(fin, debut)). Négative si fin < début.
     * Sur SQLite, calcul sur le texte « HH:MM:SS » (julianday est fragile sur les TIME des requêtes Eloquent).
     */
    public static function dureeSecondes(string $fin, string $debut, ?ConnectionInterface $connexion = null): string
    {
        return match (self::moteur($connexion)) {
            'pgsql' => "CAST(EXTRACT(EPOCH FROM (CAST({$fin} AS time) - CAST({$debut} AS time))) AS integer)",
            'sqlite' => "((substr({$fin}, 1, 2) * 3600 + substr({$fin}, 4, 2) * 60 + substr({$fin}, 7, 2))"
                ." - (substr({$debut}, 1, 2) * 3600 + substr({$debut}, 4, 2) * 60 + substr({$debut}, 7, 2)))",
            default => "TIME_TO_SEC(TIMEDIFF({$fin}, {$debut}))",
        };
    }

    /**
     * Date-heure naïve passée d'un fuseau à un autre : CONVERT_TZ(x, de, vers). Les fuseaux sont des noms IANA de la
     * configuration (jamais une saisie). Sur SQLite, pas de base de fuseaux : l'expression est rendue telle quelle.
     */
    public static function convertirFuseau(string $expr, string $de, string $vers,
        ?ConnectionInterface $connexion = null): string
    {
        $de = str_replace("'", "''", $de);
        $vers = str_replace("'", "''", $vers);

        return match (self::moteur($connexion)) {
            'pgsql' => "(({$expr}) AT TIME ZONE '{$de}' AT TIME ZONE '{$vers}')",
            'sqlite' => $expr,
            default => "CONVERT_TZ({$expr}, '{$de}', '{$vers}')",
        };
    }

    /**
     * Égalité de chaînes insensible à la casse, comme utf8mb4_unicode_ci : whereRaw(Sql::egalSansCasse('email'), [$v]).
     * MySQL inchangé (« col = ? » : la collation ignore déjà la casse et garde l'index).
     */
    public static function egalSansCasse(string $colonne, ?ConnectionInterface $connexion = null): string
    {
        return self::moteur($connexion) === 'mysql' ? "{$colonne} = ?" : "LOWER({$colonne}) = LOWER(?)";
    }
}
