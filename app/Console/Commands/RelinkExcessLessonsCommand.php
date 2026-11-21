<?php

namespace App\Console\Commands;

use App\Models\SubscriptionInstance;
use App\Services\SubscriptionCounterRepairService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Carnet dont les cours rattachés dépassent la capacité (ex. compteur corrigé à la main alors que des
 * cours restaient attachés) : les cours en excédent passent sur l'abonnement valide suivant de l'élève.
 * Seuls les cours postérieurs à la correction manuelle sont concernés ; trace dans l'historique des cours.
 */
class RelinkExcessLessonsCommand extends Command
{
    protected $signature = 'subscriptions:relink-excess
                            {--instance= : ID de l\'instance d\'abonnement en excédent}
                            {--include-past : Inclure les cours déjà passés (sinon uniquement les cours à venir)}
                            {--apply : Écrire (simulation par défaut, transaction annulée)}';

    protected $description = 'Reporte sur l\'abonnement suivant les cours rattachés au-delà de la capacité d\'un carnet';

    public function handle(SubscriptionCounterRepairService $service): int
    {
        $instance = SubscriptionInstance::with('subscription.template')->find((int) $this->option('instance'));
        if (! $instance) {
            $this->error('--instance est obligatoire et doit exister.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $before = (int) $instance->lessons_used;

        DB::beginTransaction();
        try {
            $moved = $service->relinkExcessLessons($instance, null, (bool) $this->option('include-past'),
                'subscriptions:relink-excess');
            $after = (int) $instance->fresh()->lessons_used;
            $apply ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $this->table(['Cours', 'Date', 'Depuis', 'Vers'], array_map(fn ($m) => [
            $m['lesson_id'], $m['start_time'], $m['from'], $m['to'] ?? '— sans abonnement',
        ], $moved));
        $this->info("Instance #{$instance->id} : cours utilisés {$before} → {$after}");
        $this->info(($apply ? 'Cours reportés : ' : 'Cours à reporter (simulation) : ').count($moved));

        return self::SUCCESS;
    }
}
