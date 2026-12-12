<?php

namespace App\Services;

use RuntimeException;

/**
 * Refus d'appliquer une proposition de planning (délai dépassé, planning modifié entre-temps, chevauchement).
 * Le code est le statut HTTP renvoyé au club.
 */
class PlanningCompactionException extends RuntimeException {}
