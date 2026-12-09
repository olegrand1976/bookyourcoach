<template>
  <div class="p-8">
    <div class="flex justify-between items-center mb-8">
      <div>
        <h1 class="text-3xl font-bold text-gray-900 mb-2">Rapports de Paie</h1>
        <p class="text-gray-600">Gestion des commissions enseignants par période</p>
      </div>
      <button
        @click="showGenerateModal = true"
        class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors shadow-md"
      >
        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
        </svg>
        Générer un rapport
      </button>
    </div>

    <!-- Loading State -->
    <div v-if="loading" class="text-center py-12">
      <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto"></div>
      <p class="mt-4 text-gray-500">Chargement des rapports...</p>
    </div>

    <!-- Error State -->
    <div v-else-if="error" class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
      <div class="flex items-center">
        <svg class="w-5 h-5 text-red-600 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <p class="text-red-800">{{ error }}</p>
      </div>
    </div>

    <!-- Reports List -->
    <div v-else class="space-y-6">
      <!-- 1. Rapports disponibles -->
      <!-- Reports Table -->
      <div class="bg-white rounded-lg shadow overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
          <h2 class="text-lg font-semibold text-gray-900">Rapports disponibles</h2>
          <div class="flex items-center space-x-3">
            <label class="text-sm font-medium text-gray-700">Filtrer par année:</label>
            <select 
              v-model="filterYear" 
              @change="filterReportsByYear"
              class="px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm"
            >
              <option :value="null">Toutes les années</option>
              <option v-for="year in availableReportYears" :key="year" :value="year">{{ year }}</option>
            </select>
          </div>
        </div>
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
              <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Période</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Enseignants</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">VH cours</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Attente payée</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">DCL (€)</th>
                <th v-if="hasNdclInReports" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">NDCL (€)</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total (€)</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
              </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
              <tr v-for="report in filteredReports" :key="`${report.year}-${report.month}`" 
                  :class="selectedReport?.year === report.year && selectedReport?.month === report.month ? 'bg-blue-50' : 'hover:bg-gray-50'"
                  @click="selectReport(report.year, report.month)"
                  class="cursor-pointer">
                <td class="px-6 py-4 whitespace-nowrap">
                  <div class="text-sm font-medium text-gray-900">{{ report.month_name }} {{ report.year }}</div>
                  <div
                    v-if="report.validation"
                    class="text-xs font-medium text-emerald-700"
                    data-testid="payroll-report-validated"
                    :title="payrollValidationBadge(report.validation) || ''"
                  >
                    ✓ Validé le {{ formatPayrollDateTime(report.validation.validated_at) }}
                  </div>
                  <div v-else-if="report.generated_at" class="text-xs text-gray-500">
                    Généré le {{ formatDate(report.generated_at) }}
                  </div>
                  <div
                    v-if="unassignedSubscriptionsCount(report.statistics) > 0"
                    class="text-xs font-medium text-amber-700"
                    :title="unassignedSubscriptionsWarning(unassignedSubscriptionsCount(report.statistics)) || ''"
                  >
                    ⚠ {{ unassignedSubscriptionsCount(report.statistics) }} abonnement(s) sans enseignant
                  </div>
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                  {{ report.teachers_count }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 tabular-nums">
                  {{ formatMinutesAsFrenchHm(report.statistics?.total_duree_cours_minutes ?? 0) }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 tabular-nums">
                  <template v-if="(report.statistics?.total_duree_attente_minutes ?? 0) > 0">
                    {{ formatMinutesAsFrenchHm(report.statistics?.total_duree_attente_minutes ?? 0) }}
                    <span class="block text-xs text-gray-500">{{ report.statistics?.total_duree_attente_minutes }} min</span>
                  </template>
                  <span v-else class="text-gray-400">—</span>
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                  {{ formatCurrency(report.statistics?.total_commissions_dcl || 0) }}
                </td>
                <td v-if="hasNdclInReports" class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                  {{ formatCurrency(report.statistics?.total_commissions_ndcl || 0) }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-900">
                  {{ formatCurrency(report.statistics?.total_a_payer || 0) }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                  <div class="flex space-x-2">
                    <button
                      @click.stop="selectReport(report.year, report.month)"
                      class="text-blue-600 hover:text-blue-900"
                      title="Voir la synthèse"
                    >
                      <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                      </svg>
                    </button>
                    <button
                      @click.stop="reloadReportForPeriod(report.year, report.month)"
                      :disabled="!!report.validation || (reloading && reloadingYear === report.year && reloadingMonth === report.month)"
                      class="text-orange-600 hover:text-orange-900 disabled:opacity-50 disabled:cursor-not-allowed"
                      :title="report.validation ? 'Mois validé : dévalidez-le avant de le réinitialiser' : 'Réinitialiser le rapport de cette période'"
                    >
                      <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                      </svg>
                    </button>
                    <button
                      @click.stop="exportCSV(report.year, report.month)"
                      class="text-green-600 hover:text-green-900"
                      title="Exporter en CSV"
                    >
                      <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                      </svg>
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- 2. Indicateur de synthèse -->
      <div v-if="selectedReport" class="space-y-6">
        <!-- Période -->
        <div class="bg-white rounded-lg shadow p-6 border-l-4 border-indigo-500">
          <div class="flex items-center">
            <div class="p-2 bg-indigo-100 rounded-lg">
              <svg class="w-6 h-6 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
              </svg>
            </div>
            <div class="ml-4">
              <p class="text-sm font-medium text-gray-600">Période</p>
              <p class="text-2xl font-bold text-gray-900">
                {{ selectedReport.month_name || selectedReport.period?.month_name || '' }} {{ selectedReport.year || selectedReport.period?.year || '' }}
              </p>
            </div>
          </div>
        </div>

        <!-- Validation du mois (Q378) : instantané figé, écart avec le calcul du jour, historique -->
        <div
          v-if="selectedReportDetails"
          class="bg-white rounded-lg shadow p-4 border-l-4"
          :class="selectedValidation ? 'border-emerald-500' : 'border-gray-300'"
          data-testid="payroll-validation-panel"
        >
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
              <template v-if="selectedValidation">
                <p class="text-sm font-semibold text-emerald-800" data-testid="payroll-validation-badge">
                  ✓ {{ payrollValidationBadge(selectedValidation) }}
                </p>
                <p class="text-xs text-gray-600 mt-1">
                  Montants figés à la validation : un tarif, un cours ou un abonnement modifié ensuite ne change pas ce mois.
                  Règles de calcul du {{ selectedValidation.calculation_version }}.
                </p>
              </template>
              <p v-else-if="selectedValidatable" class="text-sm text-gray-700">
                Mois non validé : les montants sont recalculés à chaque affichage. Validez-le une fois payé pour les figer.
              </p>
              <p v-else class="text-sm text-gray-700">
                Mois en cours : montants provisoires. Il pourra être validé une fois terminé.
              </p>
            </div>
            <div class="flex flex-wrap gap-2">
              <template v-if="selectedValidation">
                <button
                  type="button"
                  class="px-3 py-2 text-sm rounded-lg border border-indigo-300 text-indigo-700 hover:bg-indigo-50 disabled:opacity-50"
                  :disabled="comparisonLoading"
                  data-testid="payroll-compare"
                  @click="loadComparison"
                >
                  {{ comparisonLoading ? 'Comparaison…' : 'Comparer au calcul actuel' }}
                </button>
                <button
                  type="button"
                  class="px-3 py-2 text-sm rounded-lg border border-red-300 text-red-700 hover:bg-red-50"
                  data-testid="payroll-unvalidate"
                  @click="openPayrollConfirm('unvalidate')"
                >
                  Dévalider
                </button>
              </template>
              <button
                v-else-if="selectedValidatable"
                type="button"
                class="px-3 py-2 text-sm font-medium rounded-lg bg-emerald-600 text-white hover:bg-emerald-700"
                data-testid="payroll-validate"
                @click="openPayrollConfirm('validate')"
              >
                Valider le mois
              </button>
            </div>
          </div>

          <div v-if="comparison" class="mt-4 border-t pt-4" data-testid="payroll-comparison">
            <p class="text-sm font-medium" :class="comparison.has_differences ? 'text-amber-800' : 'text-gray-700'">
              {{ payrollComparisonSummary(comparison) }}
            </p>
            <p
              v-if="comparison.calculation_version_validee !== comparison.calculation_version_actuelle"
              class="text-xs text-gray-500 mt-1"
            >
              Règles de calcul : {{ comparison.calculation_version_validee }} à la validation, {{ comparison.calculation_version_actuelle }} aujourd'hui.
            </p>
            <div class="overflow-x-auto mt-3">
              <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                  <tr>
                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Enseignant</th>
                    <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Validé</th>
                    <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Calcul du jour</th>
                    <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Écart</th>
                    <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Cours (min)</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                  <tr v-for="row in comparison.teachers" :key="row.enseignant_id">
                    <td class="px-3 py-2 text-gray-900">{{ row.nom_enseignant }}</td>
                    <td class="px-3 py-2 text-right tabular-nums">{{ formatCurrency(row.total_valide) }}</td>
                    <td class="px-3 py-2 text-right tabular-nums">{{ formatCurrency(row.total_actuel) }}</td>
                    <td
                      class="px-3 py-2 text-right tabular-nums font-semibold"
                      :class="row.ecart > 0 ? 'text-amber-700' : row.ecart < 0 ? 'text-red-700' : 'text-gray-500'"
                    >
                      {{ formatSignedEuro(row.ecart) }}
                    </td>
                    <td class="px-3 py-2 text-right tabular-nums text-gray-700">
                      {{ row.minutes_cours_valide }}
                      <template v-if="row.minutes_cours_actuel !== row.minutes_cours_valide"> → {{ row.minutes_cours_actuel }}</template>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <details v-if="selectedValidationHistory.length" class="mt-4 border-t pt-3 text-sm text-gray-700">
            <summary class="cursor-pointer font-medium">
              Validations retirées ({{ selectedValidationHistory.length }})
            </summary>
            <ul class="mt-2 space-y-1 text-xs text-gray-600">
              <li v-for="item in selectedValidationHistory" :key="item.id">{{ payrollRevocationLine(item) }}</li>
            </ul>
          </details>
        </div>

        <!-- Rapports de prestations à contrôler : xlsx par enseignant, zip, envoi par e-mail -->
        <PrestationReportsPanel
          v-if="selectedReportDetails"
          :year="selectedReport.year"
          :month="selectedReport.month"
          :period-label="selectedPeriodLabel"
          :refresh-key="selectedValidation?.id ?? 'live'"
        />

        <!-- Abonnements comptés dans la paie d'aucun enseignant (signalés, jamais attribués automatiquement) -->
        <div
          v-if="unassignedSubscriptionsWarning(selectedUnassignedSubscriptions.length)"
          class="bg-amber-50 border-l-4 border-amber-500 rounded-lg shadow p-4"
          data-testid="payroll-unassigned-subscriptions"
        >
          <p class="text-sm font-semibold text-amber-900">
            {{ unassignedSubscriptionsWarning(selectedUnassignedSubscriptions.length) }}
          </p>
          <p class="text-xs text-amber-800 mt-1">
            Payés ce mois-ci, sans enseignant ni cours relié : leur montant n'entre dans aucun total ci-dessous.
          </p>
          <ul class="mt-3 divide-y divide-amber-200 text-sm">
            <li
              v-for="row in selectedUnassignedSubscriptions"
              :key="row.subscription_instance_id"
              class="py-2 flex flex-wrap items-center gap-x-4 gap-y-1"
            >
              <span class="font-medium text-gray-900">{{ row.formule }}</span>
              <span class="text-gray-700">{{ row.students }}</span>
              <span class="text-gray-600">{{ formatYmdFr(row.date_paiement) }}</span>
              <span class="font-semibold text-gray-900 tabular-nums">{{ formatCurrency(row.montant || 0) }}</span>
              <NuxtLink :to="unassignedSubscriptionLink(row)" class="text-blue-700 hover:text-blue-900 underline">
                Ouvrir l'abonnement
              </NuxtLink>
            </li>
          </ul>
        </div>

        <!-- Statistiques principales -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-6">
          <div class="bg-white rounded-lg shadow p-6 border-l-4 border-blue-500">
            <div class="flex items-center">
              <div class="p-2 bg-blue-100 rounded-lg">
                <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
              </div>
              <div class="ml-4">
                <p class="text-sm font-medium text-gray-600">Nb Enseignants</p>
                <p class="text-2xl font-bold text-gray-900">{{ selectedReport.statistics?.nombre_enseignants || 0 }}</p>
              </div>
            </div>
          </div>

          <div class="bg-white rounded-lg shadow p-6 border-l-4 border-teal-500">
            <div class="flex items-center">
              <div class="p-2 bg-teal-100 rounded-lg">
                <svg class="w-6 h-6 text-teal-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
              </div>
              <div class="ml-4">
                <p class="text-sm font-medium text-gray-600">VH cours cumulées</p>
                <p class="text-2xl font-bold text-gray-900">{{ formatMinutesAsFrenchHm(selectedReport.statistics?.total_duree_cours_minutes ?? 0) }}</p>
                <p v-if="selectedReport.statistics?.total_duree_cours_display" class="text-xs text-gray-500 mt-1">
                  {{ selectedReport.statistics.total_duree_cours_display }}
                </p>
                <p
                  v-if="(selectedReport.statistics?.total_duree_attente_minutes ?? 0) > 0"
                  class="text-xs text-emerald-700 mt-1 font-medium"
                >
                  Attente payée :
                  {{ formatMinutesAsFrenchHm(selectedReport.statistics?.total_duree_attente_minutes ?? 0) }}
                  ({{ selectedReport.statistics?.total_duree_attente_minutes }} min)
                </p>
              </div>
            </div>
          </div>

          <div class="bg-white rounded-lg shadow p-6 border-l-4 border-green-500">
            <div class="flex items-center">
              <div class="p-2 bg-green-100 rounded-lg">
                <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
              </div>
              <div class="ml-4">
                <p class="text-sm font-medium text-gray-600">DCL (€)</p>
                <p class="text-2xl font-bold text-gray-900">{{ formatCurrency(selectedReport.statistics?.total_commissions_dcl || 0) }}</p>
              </div>
            </div>
          </div>

          <div class="bg-white rounded-lg shadow p-6 border-l-4 border-purple-500">
            <div class="flex items-center">
              <div class="p-2 bg-purple-100 rounded-lg">
                <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
              </div>
              <div class="ml-4">
                <p class="text-sm font-medium text-gray-600">NDCL (€)</p>
                <p class="text-2xl font-bold text-gray-900">{{ formatCurrency(selectedReport.statistics?.total_commissions_ndcl || 0) }}</p>
              </div>
            </div>
          </div>

          <div class="bg-white rounded-lg shadow p-6 border-l-4 border-red-500">
            <div class="flex items-center">
              <div class="p-2 bg-red-100 rounded-lg">
                <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
              </div>
              <div class="ml-4">
                <p class="text-sm font-medium text-gray-600">Report Mois Suivant (€)</p>
                <p class="text-2xl font-bold" :class="(selectedReport.statistics?.report_mois_suivant || 0) < 0 ? 'text-red-600' : 'text-gray-900'">
                  {{ formatCurrency(selectedReport.statistics?.report_mois_suivant || 0) }}
                </p>
                <p class="text-xs text-gray-500 mt-1">Cours du mois reportés, déjà hors du total</p>
              </div>
            </div>
          </div>

          <div class="bg-white rounded-lg shadow p-6 border-l-4 border-orange-500">
            <div class="flex items-center">
              <div class="p-2 bg-orange-100 rounded-lg">
                <svg class="w-6 h-6 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
              </div>
              <div class="ml-4">
                <p class="text-sm font-medium text-gray-600">Total Payé (€)</p>
                <p class="text-2xl font-bold text-gray-900">{{ formatCurrency(selectedReport.statistics?.total_paye ?? selectedReport.statistics?.total_a_payer ?? 0) }}</p>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- 3. Rapport détaillé -->
      <div v-if="selectedReport && selectedReportDetails" class="bg-white rounded-lg shadow overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 flex justify-between items-center">
          <h2 class="text-lg font-semibold text-gray-900">
            Détails du rapport - {{ selectedReport.month_name }} {{ selectedReport.year }}
          </h2>
          <button
            @click="selectedReport = null; selectedReportDetails = null"
            class="text-gray-400 hover:text-gray-600"
          >
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
              <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Enseignant</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Σ min / VH cours</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Attente payée</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider" title="Part de l’attente payée sur le temps total presté (cours + attente)">
                  % attente / presté
                </th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Commissions DCL (€)</th>
                <th v-if="hasNdclInReportDetails" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Commissions NDCL (€)</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total à Payer (€)</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
              </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
              <template v-for="[teacherId, data] in sortedReportTeachers" :key="teacherId">
                <tr :class="expandedPayrollTeacherId === Number(teacherId) ? 'bg-indigo-50/40' : ''">
                  <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                    {{ data.nom_enseignant }}
                  </td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 tabular-nums">
                    <span class="block">{{ Number(data.total_duree_cours_minutes ?? 0) }} min</span>
                    <span class="text-gray-500 text-xs">{{ formatMinutesAsFrenchHm(Number(data.total_duree_cours_minutes ?? 0)) }}</span>
                  </td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 tabular-nums">
                    <template v-if="Number(data.total_duree_attente_minutes ?? 0) > 0">
                      <span class="block">{{ Number(data.total_duree_attente_minutes) }} min</span>
                      <span class="text-emerald-700 text-xs font-medium">
                        {{ formatMinutesAsFrenchHm(Number(data.total_duree_attente_minutes)) }}
                      </span>
                    </template>
                    <span v-else class="text-gray-400">—</span>
                  </td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm tabular-nums text-gray-900">
                    <span
                      :class="
                        Number(data.total_duree_attente_minutes ?? 0) > 0
                          ? 'font-medium text-emerald-800'
                          : 'text-gray-400'
                      "
                    >
                      {{ formatPayrollWaitingSharePercent(data) }}
                    </span>
                  </td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                    {{ formatCurrency(data.total_commissions_dcl || 0) }}
                  </td>
                  <td v-if="hasNdclInReportDetails" class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                    {{ formatCurrency(data.total_commissions_ndcl || 0) }}
                  </td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-900">
                    {{ formatCurrency(data.total_a_payer) }}
                  </td>
                  <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                    <div class="flex flex-wrap items-center gap-3">
                      <button
                        type="button"
                        class="text-indigo-600 hover:text-indigo-900 inline-flex items-center gap-1 disabled:opacity-60"
                        :disabled="payrollLinesLoading && expandedPayrollTeacherId === Number(teacherId)"
                        :aria-expanded="expandedPayrollTeacherId === Number(teacherId)"
                        @click="togglePayrollTeacherDetail(Number(teacherId))"
                      >
                        <svg
                          v-if="!(payrollLinesLoading && expandedPayrollTeacherId === Number(teacherId))"
                          class="w-5 h-5 shrink-0"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7" />
                        </svg>
                        <span
                          v-else
                          class="inline-block h-4 w-4 shrink-0 animate-spin rounded-full border-2 border-indigo-500 border-t-transparent"
                          aria-hidden="true"
                        />
                        {{
                          payrollLinesLoading && expandedPayrollTeacherId === Number(teacherId)
                            ? 'Chargement…'
                            : expandedPayrollTeacherId === Number(teacherId)
                              ? 'Masquer le détail'
                              : 'Détail par jour'
                        }}
                      </button>
                      <button
                        type="button"
                        @click="openEditModal(parseInt(String(teacherId), 10), data.nom_enseignant)"
                        class="text-blue-600 hover:text-blue-900 inline-flex items-center gap-1"
                        title="Modifier les paiements"
                      >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                        Modifier
                      </button>
                    </div>
                  </td>
                </tr>
                <tr v-if="expandedPayrollTeacherId === Number(teacherId)" class="bg-slate-50">
                  <td :colspan="payrollDetailColspan" class="p-0 align-top border-t border-slate-200">
                    <div class="px-4 py-5 sm:px-6 space-y-6">
                      <p class="text-sm font-medium text-gray-700">
                        Détail sur la période — {{ data.nom_enseignant }}
                        <span class="font-normal text-gray-500">(regroupement par date, sous-totaux journaliers)</span>
                      </p>
                      <p
                        v-if="Number(data.total_duree_attente_minutes ?? 0) > 0"
                        class="text-sm text-emerald-800 -mt-4"
                      >
                        Attente payée sur la période :
                        <strong class="tabular-nums">{{ Number(data.total_duree_attente_minutes) }} min</strong>
                        ({{ formatMinutesAsFrenchHm(Number(data.total_duree_attente_minutes)) }})
                      </p>
                      <div
                        v-if="payrollLinesLoading && expandedPayrollTeacherId === Number(teacherId)"
                        class="flex items-center gap-3 py-6 text-sm text-gray-600"
                      >
                        <span
                          class="inline-block h-5 w-5 animate-spin rounded-full border-2 border-indigo-500 border-t-transparent"
                          aria-hidden="true"
                        />
                        Chargement des séances et montants pour cette période…
                      </div>
                      <template v-else-if="(payrollDaysByTeacher[Number(teacherId)] || []).length">
                        <div
                          v-for="day in (payrollDaysByTeacher[Number(teacherId)] || [])"
                          :key="day.dateKey"
                          class="rounded-lg border border-gray-200 bg-white overflow-hidden shadow-sm"
                        >
                          <div class="px-4 py-2 bg-gray-100 border-b border-gray-200 flex flex-wrap items-baseline justify-between gap-2">
                            <span class="text-sm font-semibold text-gray-900">{{ day.displayDate }}</span>
                            <span class="text-sm tabular-nums text-gray-700 text-right">
                              <span class="block sm:inline">
                                Cours :
                                <strong>{{ day.lessonMinutes }}</strong> min
                                <span v-if="day.lessonMinutes > 0" class="text-gray-500 font-normal">
                                  ({{ formatMinutesAsFrenchHm(day.lessonMinutes) }})
                                </span>
                              </span>
                              <span
                                v-if="day.waitingMinutes > 0"
                                class="block sm:inline sm:ml-2 text-emerald-800"
                              >
                                · Attente payée :
                                <strong>{{ day.waitingMinutes }}</strong> min
                                ({{ formatMinutesAsFrenchHm(day.waitingMinutes) }})
                              </span>
                              <span
                                v-if="day.totalMinutes > 0"
                                class="block sm:inline sm:ml-2 text-slate-700"
                              >
                                · % attente / presté :
                                <strong>{{ formatDayWaitingSharePercent(day.lessonMinutes, day.waitingMinutes) }}</strong>
                              </span>
                              <span class="block sm:inline sm:ml-2">
                                · <strong>{{ formatCurrency(day.totalAmount) }}</strong>
                              </span>
                            </span>
                          </div>
                          <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-100 text-sm">
                              <thead class="bg-gray-50/80">
                                <tr>
                                  <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase w-24">Heure</th>
                                  <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Cours / élève / ligne</th>
                                  <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase w-24">Minutes</th>
                                  <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase w-28">Montant (€)</th>
                                </tr>
                              </thead>
                              <tbody class="divide-y divide-gray-100">
                                <tr v-for="(line, idx) in day.lines" :key="idx" class="hover:bg-gray-50/50">
                                  <td class="px-3 py-2 whitespace-nowrap text-gray-700 tabular-nums">
                                    {{ payrollLineTimeDisplay(line) }}
                                  </td>
                                  <td class="px-3 py-2 text-gray-900">
                                    <div class="flex flex-wrap items-center gap-2">
                                      <span
                                        class="inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium"
                                        :class="
                                          line.kind === 'lesson'
                                            ? 'bg-blue-100 text-blue-800'
                                            : line.kind === 'inter_lesson_gap'
                                              ? 'bg-emerald-100 text-emerald-900'
                                              : 'bg-amber-100 text-amber-900'
                                        "
                                      >
                                        {{
                                          line.line_type_label
                                            || (line.kind === 'lesson'
                                              ? 'Cours'
                                              : line.kind === 'inter_lesson_gap'
                                                ? 'En attente (cours suivant)'
                                                : 'Autre')
                                        }}
                                      </span>
                                      <span class="text-xs text-gray-500">{{ line.segment }}</span>
                                    </div>
                                    <p class="mt-1 text-sm leading-snug">{{ line.label }}</p>
                                    <p v-if="line.student_display && !String(line.label || '').includes('Élève :')" class="mt-0.5 text-xs text-gray-600">
                                      Élève : {{ line.student_display }}
                                    </p>
                                  </td>
                                  <td class="px-3 py-2 text-right tabular-nums text-gray-800">
                                    {{ line.duree_minutes != null ? Number(line.duree_minutes) : '—' }}
                                  </td>
                                  <td class="px-3 py-2 text-right tabular-nums font-medium text-gray-900">
                                    {{ formatCurrency(Number(line.amount ?? 0)) }}
                                  </td>
                                </tr>
                              </tbody>
                            </table>
                          </div>
                        </div>
                      </template>
                      <p v-else class="text-sm text-gray-500 italic">
                        Aucune ligne détaillée pour cet enseignant sur cette période.
                      </p>
                    </div>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Edit Payments Modal -->
    <EditPaymentsModal
      v-if="selectedReport && selectedTeacherId"
      :show="showEditModal"
      :year="selectedReport.year"
      :month="selectedReport.month"
      :teacher-id="selectedTeacherId"
      :teacher-name="selectedTeacherName"
      @close="showEditModal = false"
      @reload="handlePaymentsReload"
    />

    <PayrollMonthConfirmModal
      :show="payrollConfirm !== null"
      :title="payrollConfirm?.action === 'unvalidate' ? 'Dévalider le mois' : 'Valider le mois'"
      :period-label="selectedPeriodLabel"
      :message="payrollConfirm?.action === 'unvalidate' ? unvalidateMessage : validateMessage"
      :confirm-label="payrollConfirm?.action === 'unvalidate' ? 'Dévalider' : 'Valider'"
      :require-reason="payrollConfirm?.action === 'unvalidate'"
      :submitting="payrollConfirmSaving"
      :error-message="payrollConfirm?.error ?? ''"
      @confirm="onPayrollConfirm"
      @cancel="payrollConfirm = null"
    />

    <!-- Generate Modal -->
    <div v-if="showGenerateModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50" @click.self="showGenerateModal = false">
      <div class="bg-white rounded-lg shadow-xl max-w-md w-full mx-4">
        <div class="px-6 py-4 border-b border-gray-200">
          <h3 class="text-lg font-semibold text-gray-900">Générer un rapport de paie</h3>
        </div>
        <div class="px-6 py-4">
          <div class="space-y-4">
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-2">Année</label>
              <select v-model="generateYear" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                <option v-for="year in availableYears" :key="year" :value="year">{{ year }}</option>
              </select>
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-2">Mois</label>
              <select v-model="generateMonth" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                <option v-for="opt in availableGenerateMonths" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
              </select>
            </div>
          </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex justify-end space-x-3">
          <button
            @click="showGenerateModal = false"
            class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors"
          >
            Annuler
          </button>
          <button
            @click="generateReport"
            :disabled="generating"
            class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
          >
            <span v-if="generating">Génération...</span>
            <span v-else>Générer</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { useToast } from '@/composables/useToast'
import EditPaymentsModal from '@/components/payroll/EditPaymentsModal.vue'
import PayrollMonthConfirmModal from '@/components/payroll/PayrollMonthConfirmModal.vue'
import PrestationReportsPanel from '@/components/payroll/PrestationReportsPanel.vue'
import {
  filterReportsNotInFuture,
  isPayrollPeriodInFuture,
  maxAllowedPayrollMonthForYear,
  formatDayWaitingSharePercent,
  formatPayrollWaitingSharePercent,
  sortPayrollReportTeachersEntries,
  unassignedSubscriptionsCount,
  unassignedSubscriptionsWarning,
  unassignedSubscriptionLink,
  formatYmdFr,
  type UnassignedSubscriptionPayment,
  isPayrollPeriodValidatable,
  payrollValidationBadge,
  payrollRevocationLine,
  payrollComparisonSummary,
  formatPayrollDateTime,
  formatSignedEuro,
  buildPayrollConfirmationPayload,
  type PayrollConfirmation,
  type PayrollValidation,
} from '@/utils/payrollPeriod'

console.log('📊 [PAYROLL] Page chargée')

definePageMeta({
  middleware: ['auth']
})

const { $api } = useNuxtApp()
const config = useRuntimeConfig()
const { success: showSuccess, error: showError } = useToast()

console.log('📊 [PAYROLL] $api disponible:', !!$api)
console.log('📊 [PAYROLL] config:', config.public?.apiBase)

// State
const loading = ref(true)
const error = ref<string | null>(null)
const reports = ref<any[]>([])
const selectedReport = ref<any>(null)
const selectedReportDetails = ref<any>(null)
const selectedUnassignedSubscriptions = computed(
  (): UnassignedSubscriptionPayment[] => selectedReportDetails.value?.unassigned_subscriptions ?? []
)
/** Validation du mois affiché (instantané figé), null si le mois est calculé avec les données du jour. */
const selectedValidation = computed(
  (): PayrollValidation | null => selectedReportDetails.value?.validation ?? null
)
const selectedValidatable = computed((): boolean => {
  const details = selectedReportDetails.value
  if (!details || !selectedReport.value) return false
  return typeof details.validatable === 'boolean'
    ? details.validatable
    : isPayrollPeriodValidatable(selectedReport.value.year, selectedReport.value.month)
})
const selectedValidationHistory = computed(
  (): PayrollValidation[] => selectedReportDetails.value?.validation_history ?? []
)
const selectedPeriodLabel = computed(() =>
  selectedReport.value ? `${selectedReport.value.month_name} ${selectedReport.value.year}` : ''
)
const validateMessage =
  "Les montants de ce mois seront figés tels qu'affichés : un tarif, un cours ou un abonnement modifié ensuite ne les changera plus. Les paiements du mois ne pourront plus être modifiés sans dévalider le mois."
const unvalidateMessage =
  "Le mois sera de nouveau recalculé avec les données du jour. La validation retirée reste dans l'historique, avec votre motif."
const comparison = ref<any>(null)
const comparisonLoading = ref(false)
const payrollConfirm = ref<{ action: 'validate' | 'unvalidate'; error: string } | null>(null)
const payrollConfirmSaving = ref(false)
const showGenerateModal = ref(false)
const generating = ref(false)
const showEditModal = ref(false)
const selectedTeacherId = ref<number | null>(null)
const selectedTeacherName = ref<string>('')
const reloading = ref(false)
const reloadingYear = ref<number | null>(null)
const reloadingMonth = ref<number | null>(null)
/** Ligne du tableau paie dont le détail journalier est ouvert */
const expandedPayrollTeacherId = ref<number | null>(null)
const payrollLinesLoading = ref(false)
/** Période (year-month) pour laquelle lines_by_teacher est à jour ; null si à recharger */
const payrollLinesLoadedFor = ref<string | null>(null)

// Generate form
const currentDate = new Date()
const generateYear = ref(currentDate.getFullYear())
const generateMonth = ref(currentDate.getMonth() + 1)
const filterYear = ref<number | null>(currentDate.getFullYear())
const filteredReports = ref<typeof reports.value>([])

const availableYears = Array.from({ length: 5 }, (_, i) => currentDate.getFullYear() - i)
const months = [
  'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
  'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'
]

// Methods
const loadReports = async () => {
  loading.value = true
  error.value = null
  
  try {
    console.log('📊 [PAYROLL] Chargement des rapports...')
    const response = await $api.get('/club/payroll/reports')
    console.log('📊 [PAYROLL] Réponse complète:', response)
    console.log('📊 [PAYROLL] response.data:', response.data)
    console.log('📊 [PAYROLL] response.data?.success:', response.data?.success)
    console.log('📊 [PAYROLL] response.data?.data:', response.data?.data)
    
    // Gérer différentes structures de réponse
    if (response.data?.success && response.data?.data) {
      reports.value = response.data.data || []
      console.log('📊 [PAYROLL] Rapports chargés (via data.data):', reports.value.length)
    } else if (response.data?.success && Array.isArray(response.data)) {
      reports.value = response.data
      console.log('📊 [PAYROLL] Rapports chargés (via data array):', reports.value.length)
    } else if (response.success && response.data) {
      reports.value = Array.isArray(response.data) ? response.data : []
      console.log('📊 [PAYROLL] Rapports chargés (via response.data):', reports.value.length)
    } else {
      console.warn('📊 [PAYROLL] Structure de réponse inattendue:', response)
      reports.value = []
      error.value = response.data?.message || response.message || 'Erreur lors du chargement des rapports'
    }
    
    reports.value = filterReportsNotInFuture(reports.value)

    // Appliquer le filtre après le chargement
    filterReportsByYear()
  } catch (err) {
    console.error('❌ [PAYROLL] Erreur lors du chargement des rapports:', err)
    console.error('❌ [PAYROLL] Erreur complète:', {
      message: err.message,
      response: err.response?.data,
      status: err.response?.status
    })
    error.value = err.response?.data?.message || err.message || 'Erreur lors du chargement des rapports'
    filteredReports.value = []
  } finally {
    loading.value = false
    console.log('📊 [PAYROLL] Chargement terminé, loading:', loading.value)
  }
}

const selectReport = async (year, month) => {
  await loadReportDetails(year, month)
}

const loadReportDetails = async (year, month) => {
  try {
    console.log(`📊 [PAYROLL] Chargement détails pour ${year}/${month}`)
    const response = await $api.get(`/club/payroll/reports/${year}/${month}`)
    console.log('📊 [PAYROLL] Détails reçus:', response)
    
    const data = response.data?.data || response.data || response
    if (data.report) {
      expandedPayrollTeacherId.value = null
      payrollLinesLoadedFor.value = null
      comparison.value = null
      selectedReport.value = {
        year,
        month,
        month_name: data.period?.month_name || `${month}/${year}`,
        period: data.period,
        statistics: data.statistics,
        teachers_count: Object.keys(data.report).length
      }
      selectedReportDetails.value = {
        ...data,
        lines_by_teacher: {},
      }
    }
  } catch (err) {
    console.error('❌ [PAYROLL] Erreur lors du chargement des détails:', err)
    error.value = err.response?.data?.message || err.message || 'Erreur lors du chargement des détails'
  }
}

async function ensureClubPayrollLines(year: number, month: number) {
  const periodKey = `${year}-${month}`
  if (payrollLinesLoadedFor.value === periodKey) return

  payrollLinesLoading.value = true
  try {
    const response = await $api.get(`/club/payroll/reports/${year}/${month}/lines`)
    const payload = response.data?.data ?? response.data
    const lines = payload?.lines_by_teacher ?? {}
    if (
      selectedReportDetails.value &&
      selectedReport.value?.year === year &&
      selectedReport.value?.month === month
    ) {
      selectedReportDetails.value = {
        ...selectedReportDetails.value,
        lines_by_teacher: lines,
      }
      payrollLinesLoadedFor.value = periodKey
    }
  } catch (err: any) {
    console.error('❌ [PAYROLL] Erreur chargement lignes paie:', err)
    const msg =
      err.response?.data?.message || err.message || 'Impossible de charger le détail des séances'
    showError(msg, 'Erreur')
    throw err
  } finally {
    payrollLinesLoading.value = false
  }
}

const reloadReportForPeriod = async (year: number, month: number) => {
  reloading.value = true
  reloadingYear.value = year
  reloadingMonth.value = month
  
  try {
    const response = await $api.post(`/club/payroll/reports/${year}/${month}/reload`, {
      reset_manual_changes: true
    })
    
    if (response.data?.success) {
      // Recharger la liste des rapports
      await loadReports()
      // Si c'est le rapport actuellement sélectionné, recharger aussi les détails
      if (selectedReport.value && selectedReport.value.year === year && selectedReport.value.month === month) {
        await loadReportDetails(year, month)
      }
      showSuccess('Rapport réinitialisé avec succès', 'Succès')
    } else {
      error.value = response.data?.message || 'Erreur lors de la réinitialisation'
      showError(error.value, 'Erreur')
    }
  } catch (err) {
    console.error('❌ [PAYROLL] Erreur lors de la réinitialisation:', err)
    error.value = err.response?.data?.message || err.message || 'Erreur lors de la réinitialisation'
    showError(error.value, 'Erreur')
  } finally {
    reloading.value = false
    reloadingYear.value = null
    reloadingMonth.value = null
  }
}

const generateReport = async () => {
  generating.value = true
  
  try {
    if (isPayrollPeriodInFuture(generateYear.value, generateMonth.value)) {
      error.value = 'Impossible de générer un rapport pour une période future'
      showError(error.value, 'Erreur')
      generating.value = false
      return
    }
    
    console.log(`📊 [PAYROLL] Génération rapport pour ${generateYear.value}/${generateMonth.value}`)
    const response = await $api.post('/club/payroll/generate', {
      year: generateYear.value,
      month: generateMonth.value
    })
    console.log('📊 [PAYROLL] Réponse génération:', response)
    
    const success = response.data?.success || response.success
    if (success) {
      showGenerateModal.value = false
      await loadReports()
      await loadReportDetails(generateYear.value, generateMonth.value)
      showSuccess('Rapport généré avec succès', 'Succès')
    } else {
      error.value = response.data?.message || response.message || 'Erreur lors de la génération'
      showError(error.value, 'Erreur')
    }
  } catch (err) {
    console.error('❌ [PAYROLL] Erreur lors de la génération:', err)
    error.value = err.response?.data?.message || err.message || 'Erreur lors de la génération'
  } finally {
    generating.value = false
  }
}

/** Durée cumulée : ex. 160 min → 2h40min (évite 2,67 h). */
const formatMinutesAsFrenchHm = (totalMinutes: number) => {
  const n = Math.max(0, Math.floor(Number(totalMinutes) || 0))
  if (n <= 0) return '—'
  const h = Math.floor(n / 60)
  const m = n % 60
  if (m === 0) return `${h}h`
  return `${h}h${m}min`
}

/** Décimal heures (ex. VH API) — préférer formatMinutesAsFrenchHm si vous avez les minutes. */
const formatLessonHours = (value) => {
  const v = typeof value === 'number' ? value : parseFloat(String(value).replace(',', '.'))
  if (Number.isNaN(v)) return '—'
  return `${v.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} h`
}

const formatCurrency = (amount) => {
  return new Intl.NumberFormat('fr-FR', {
    style: 'currency',
    currency: 'EUR',
    minimumFractionDigits: 2
  }).format(amount)
}

function getPayrollLinesForTeacher(
  linesByTeacher: Record<string, unknown[]> | undefined,
  teacherId: number
): unknown[] {
  if (!linesByTeacher) return []
  const raw = linesByTeacher[teacherId] ?? linesByTeacher[String(teacherId)]
  return Array.isArray(raw) ? raw : []
}

function formatPayrollSortDateLabel(sortDate: string): string {
  if (!sortDate || sortDate === '0000-00-00') return '—'
  const parts = sortDate.split('-').map((x) => parseInt(x, 10))
  const [y, m, d] = parts
  if (!y || !m || !d) return sortDate
  try {
    return new Date(y, m - 1, d).toLocaleDateString('fr-FR', {
      weekday: 'long',
      day: 'numeric',
      month: 'long',
      year: 'numeric',
    })
  } catch {
    return sortDate
  }
}

function payrollLineDurationMinutes(line: { duree_minutes?: unknown; kind?: string }): number {
  if (line.duree_minutes == null) return 0
  const n = Number(line.duree_minutes)
  return Number.isFinite(n) && n > 0 ? n : 0
}

function buildPayrollDayGroups(lines: any[]) {
  const map = new Map<string, any[]>()
  for (const line of lines) {
    const k = line.sort_date || '0000-00-00'
    if (!map.has(k)) map.set(k, [])
    map.get(k)!.push(line)
  }
  const keys = [...map.keys()].sort()
  return keys.map((dateKey) => {
    const dayLines = map.get(dateKey)!
    dayLines.sort((a, b) =>
      String(a.sort_time || '').localeCompare(String(b.sort_time || ''))
    )
    let lessonMinutes = 0
    let waitingMinutes = 0
    for (const l of dayLines) {
      const mins = payrollLineDurationMinutes(l)
      if (l.kind === 'inter_lesson_gap') {
        waitingMinutes += mins
      } else if (l.kind === 'lesson') {
        lessonMinutes += mins
      }
    }
    const totalMinutes = lessonMinutes + waitingMinutes
    const totalAmount = dayLines.reduce(
      (acc, l) => acc + Number(l.amount ?? 0),
      0
    )
    const displayDate =
      dayLines[0]?.date_display || formatPayrollSortDateLabel(dateKey)
    return {
      dateKey,
      displayDate,
      lines: dayLines,
      lessonMinutes,
      waitingMinutes,
      totalMinutes,
      totalAmount,
    }
  })
}

const payrollDaysByTeacher = computed(() => {
  const details = selectedReportDetails.value as {
    report?: Record<string, unknown>
    lines_by_teacher?: Record<string, any[]>
  } | null
  if (!details?.report) return {} as Record<number, ReturnType<typeof buildPayrollDayGroups>>
  const linesMap = details.lines_by_teacher
  const out: Record<number, ReturnType<typeof buildPayrollDayGroups>> = {}
  for (const key of Object.keys(details.report)) {
    const id = Number(key)
    out[id] = buildPayrollDayGroups(getPayrollLinesForTeacher(linesMap, id) as any[])
  }
  return out
})

const payrollDetailColspan = computed(() => (hasNdclInReportDetails.value ? 8 : 7))

async function togglePayrollTeacherDetail(teacherId: number) {
  if (expandedPayrollTeacherId.value === teacherId) {
    expandedPayrollTeacherId.value = null
    return
  }
  expandedPayrollTeacherId.value = teacherId
  const sr = selectedReport.value
  if (!sr) return
  try {
    await ensureClubPayrollLines(sr.year, sr.month)
  } catch {
    expandedPayrollTeacherId.value = null
  }
}

function payrollLineTimeDisplay(line: any): string {
  if (line.kind === 'inter_lesson_gap' && line.datetime_display) {
    return String(line.datetime_display)
  }
  if (line.kind !== 'lesson') return '—'
  const t = line.sort_time
  if (!t || t === '00:00:00') {
    const dt = line.datetime_display
    if (dt && String(dt).includes(' ')) {
      return String(dt).split(' ')[1]?.slice(0, 5) || '—'
    }
    return '—'
  }
  return String(t).slice(0, 5)
}

const formatDate = (dateString) => {
  if (!dateString) return ''
  const date = new Date(dateString)
  return new Intl.DateTimeFormat('fr-FR', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit'
  }).format(date)
}

/**
 * Export CSV via $api + blob : même auth que le reste (store + cookie auth-token),
 * contrairement à fetch() avec useCookie('token') qui n’existe pas → 401 en prod.
 */
const exportCSV = async (year: number, month: number) => {
  try {
    console.log('📥 [PAYROLL] Export CSV:', { year, month })
    const response = await $api.get(`/club/payroll/export/${year}/${month}/csv`, {
      responseType: 'blob',
    })
    const blob =
      response.data instanceof Blob ? response.data : new Blob([response.data])
    if (!blob || blob.size === 0) {
      showError('Export CSV vide ou incorrect.', 'Erreur')
      return
    }

    let filename = `rapport_paie_${month}_${year}.csv`
    const disposition =
      response.headers?.['content-disposition'] ||
      response.headers?.['Content-Disposition']
    if (disposition && typeof disposition === 'string') {
      const m = disposition.match(/filename\*?=(?:UTF-8''|")?([^\";]+)"?/i)
      if (m?.[1]) {
        filename = decodeURIComponent(m[1].trim())
      }
    }

    const downloadUrl = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = downloadUrl
    link.download = filename
    document.body.appendChild(link)
    link.click()
    document.body.removeChild(link)
    URL.revokeObjectURL(downloadUrl)

    showSuccess('Export CSV téléchargé avec succès', 'Succès')
  } catch (err: any) {
    console.error('❌ [PAYROLL] Erreur lors de l\'export CSV:', err)
    let msg =
      err.response?.data?.message || err.message || 'Erreur lors de l\'export CSV'
    if (err.response?.data instanceof Blob) {
      try {
        const txt = await err.response.data.text()
        const parsed = JSON.parse(txt)
        if (parsed?.message) msg = parsed.message
      } catch (_) {
        /* garder msg par défaut */
      }
    }
    showError(msg, 'Erreur')
  }
}

// Computed properties pour vérifier la présence de valeurs NDCL
const hasNdclInReports = computed(() => {
  return filteredReports.value.some(report => {
    const ndcl = report.statistics?.total_commissions_ndcl || 0
    return ndcl > 0
  })
})

// Computed pour obtenir les années disponibles dans les rapports
const availableReportYears = computed(() => {
  const years = new Set<number>()
  reports.value.forEach(report => {
    years.add(report.year)
  })
  return Array.from(years).sort((a, b) => b - a) // Tri décroissant
})

const availableGenerateMonths = computed(() => {
  const maxMonth = maxAllowedPayrollMonthForYear(generateYear.value)
  return months.slice(0, maxMonth).map((label, index) => ({
    value: index + 1,
    label,
  }))
})

watch(generateYear, () => {
  const maxMonth = maxAllowedPayrollMonthForYear(generateYear.value)
  if (maxMonth > 0 && generateMonth.value > maxMonth) {
    generateMonth.value = maxMonth
  }
})

// Fonction pour filtrer les rapports par année (hors mois futurs)
const filterReportsByYear = () => {
  let list = filterReportsNotInFuture(reports.value)
  if (filterYear.value !== null) {
    list = list.filter((report) => report.year === filterYear.value)
  }
  filteredReports.value = list
}

const hasNdclInSelectedReport = computed(() => {
  if (!selectedReport.value) return false
  const ndcl = selectedReport.value.statistics?.total_commissions_ndcl || 0
  return ndcl > 0
})

const hasNdclInReportDetails = computed(() => {
  if (!selectedReportDetails.value?.report) return false
  return Object.values(selectedReportDetails.value.report).some(data => {
    const ndcl = data.total_commissions_ndcl || 0
    return ndcl > 0
  })
})

/** Enseignants du rapport détaillé, triés par VH cours (heures prestées) décroissant. */
const sortedReportTeachers = computed((): [string, Record<string, unknown>][] => {
  const report = selectedReportDetails.value?.report as Record<string, Record<string, unknown>> | undefined
  if (!report) return []
  return sortPayrollReportTeachersEntries(report)
})

function openEditModal(teacherId: number, teacherName: string) {
  console.log('🔵 [PAYROLL] openEditModal appelé:', { teacherId, teacherName, selectedReport: selectedReport.value })
  
  if (!selectedReport.value) {
    console.error('❌ [PAYROLL] selectedReport n\'est pas défini')
    showError('Veuillez d\'abord sélectionner un rapport', 'Erreur')
    return
  }
  
  selectedTeacherId.value = teacherId
  selectedTeacherName.value = teacherName
  showEditModal.value = true
  
  console.log('✅ [PAYROLL] Modale ouverte:', {
    showEditModal: showEditModal.value,
    teacherId: selectedTeacherId.value,
    teacherName: selectedTeacherName.value,
    year: selectedReport.value.year,
    month: selectedReport.value.month
  })
}

function openPayrollConfirm(action: 'validate' | 'unvalidate') {
  if (!selectedReport.value) return
  payrollConfirm.value = { action, error: '' }
}

async function onPayrollConfirm(confirmation: PayrollConfirmation, reason: string | undefined) {
  const pending = payrollConfirm.value
  const sr = selectedReport.value
  if (!pending || !sr) return
  payrollConfirmSaving.value = true
  try {
    const payload = buildPayrollConfirmationPayload(
      confirmation,
      pending.action === 'unvalidate' ? (reason ?? '') : undefined
    )
    const response = await $api.post(`/club/payroll/reports/${sr.year}/${sr.month}/${pending.action}`, payload)
    payrollConfirm.value = null
    showSuccess(
      response.data?.message || (pending.action === 'validate' ? 'Mois validé' : 'Mois dévalidé'),
      'Succès'
    )
    await loadReports()
    await loadReportDetails(sr.year, sr.month)
  } catch (err: any) {
    const data = err.response?.data
    const firstError = data?.errors ? Object.values(data.errors).flat()[0] : null
    pending.error = String(firstError || data?.message || err.message || 'Erreur')
    payrollConfirm.value = { ...pending }
  } finally {
    payrollConfirmSaving.value = false
  }
}

async function loadComparison() {
  const sr = selectedReport.value
  if (!sr) return
  comparisonLoading.value = true
  try {
    const response = await $api.get(`/club/payroll/reports/${sr.year}/${sr.month}/comparison`)
    comparison.value = response.data?.data ?? null
  } catch (err: any) {
    showError(err.response?.data?.message || err.message || 'Comparaison impossible', 'Erreur')
  } finally {
    comparisonLoading.value = false
  }
}

async function handlePaymentsReload() {
  // Recharger les détails du rapport après modification
  if (selectedReport.value) {
    await loadReportDetails(selectedReport.value.year, selectedReport.value.month)
  }
}

// Lifecycle
onMounted(async () => {
  await loadReports()
  // Charger automatiquement le premier rapport ou le rapport du mois en cours
  if (reports.value.length > 0) {
    // Chercher le rapport du mois en cours, sinon prendre le premier
    const currentDate = new Date()
    const currentYear = currentDate.getFullYear()
    const currentMonth = currentDate.getMonth() + 1
    
    const currentReport = reports.value.find(r => r.year === currentYear && r.month === currentMonth)
    const reportToLoad = currentReport || reports.value[0]
    
    if (reportToLoad) {
      await loadReportDetails(reportToLoad.year, reportToLoad.month)
    }
  }
})
</script>

