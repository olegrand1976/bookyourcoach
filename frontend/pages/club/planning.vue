<template>
  <div class="min-h-screen bg-gray-50 p-8" data-testid="planning-view">
    <div class="max-w-7xl mx-auto">
    <!-- Header -->
      <div class="mb-8 flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 class="text-3xl font-bold text-gray-900">Planning</h1>
          <p class="mt-2 text-gray-600">Gestion des cours et créneaux horaires</p>
        </div>
        <NuxtLink to="/club/availability" class="inline-flex items-center gap-2 px-4 py-2 bg-slate-100 text-slate-700 rounded-lg hover:bg-slate-200 transition-colors text-sm font-medium">
          Plages disponibles
        </NuxtLink>
      </div>

      <!-- Loading State -->
      <div v-if="loading" class="flex items-center justify-center py-20">
        <div class="text-center">
          <div class="animate-spin rounded-full h-16 w-16 border-b-2 border-blue-600 mx-auto mb-4"></div>
          <p class="text-gray-600">Chargement des données...</p>
          </div>
        </div>

      <!-- Error State -->
      <div v-else-if="error" class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
        <p class="text-red-800">{{ error }}</p>
    </div>

      <!-- Content -->
      <div v-else class="space-y-6">
        <!-- Bloc 1: Liste des cours disponibles (disciplines actives) -->
        <DisciplinesList :disciplines="activeDisciplines" />
        
        <!-- Bloc 2: Gestion des créneaux horaires avec sélection -->
        <div id="open-slots-section" data-testid="open-slots-section">
          <SlotsList 
            ref="slotsListRef"
            :slots="openSlots"
            :selected-slot-id="selectedSlot?.id"
            @create-slot="openSlotModal()"
            @edit-slot="openSlotModal"
            @select-slot="handleSlotSelection"
          />
        </div>
        
        <!-- Bouton "Créer un cours" si un créneau est sélectionné -->
        <div
          v-if="selectedSlot"
          class="bg-green-50 border-2 border-green-500 rounded-lg p-4"
          :class="isSelectedDateClosure ? 'opacity-60' : ''">
          <div class="flex items-center justify-between">
            <div class="flex items-center gap-3">
              <div class="w-10 h-10 bg-green-500 rounded-full flex items-center justify-center">
                <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
              </div>
              <div>
                <h3 class="font-semibold text-gray-900">Créneau sélectionné</h3>
                <p class="text-sm text-gray-600">
                  {{ getDayName(selectedSlot.day_of_week) }} • 
                  {{ formatTime(selectedSlot.start_time) }} - {{ formatTime(selectedSlot.end_time) }} • 
                  {{ selectedSlot.discipline?.name }}
                </p>
              </div>
            </div>
            <div class="flex gap-2">
              <button 
                @click="openCreateLessonModal(selectedSlot)"
                :disabled="isSelectedDateClosure"
                class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors flex items-center gap-2 shadow-lg disabled:opacity-50 disabled:pointer-events-none">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                Créer un cours
              </button>
              <button 
                @click="changeSlot"
                class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors">
                Changer de créneau
              </button>
            </div>
          </div>
        </div>
        
        <!-- Bloc : Certificats médicaux à valider (chargé via API dédiée) -->
        <div v-if="pendingCertificateLessons.length > 0" class="bg-amber-50 border border-amber-200 rounded-lg p-4 mb-6">
          <div class="flex flex-col gap-3">
            <div class="flex items-center justify-between flex-wrap gap-3">
              <div class="flex items-center gap-2">
                <span class="text-amber-700 font-semibold">📋 Certificats médicaux à valider</span>
                <span class="px-2 py-0.5 bg-amber-200 text-amber-900 rounded-full text-sm font-medium">{{ pendingCertificateLessons.length }}</span>
              </div>
              <NuxtLink
                to="/club/students"
                class="inline-flex items-center gap-2 px-4 py-2 bg-amber-600 text-white rounded-lg hover:bg-amber-700 transition-colors text-sm font-medium"
              >
                Voir les élèves →
              </NuxtLink>
            </div>
            <p class="text-sm text-amber-800">
              Cours annulés pour raison médicale avec certificat en attente. Ouvrez la fiche de l'élève pour accepter, refuser ou clôturer.
            </p>
            <div v-if="pendingCertificateStudents.length > 0" class="flex flex-wrap items-center gap-2 text-sm">
              <span class="text-amber-700 font-medium">Élèves concernés :</span>
              <NuxtLink
                v-for="s in pendingCertificateStudents"
                :key="s.id"
                :to="`/club/students?openStudent=${s.id}`"
                class="inline-flex items-center gap-1 px-3 py-1.5 bg-white border border-amber-300 text-amber-800 rounded-lg hover:bg-amber-100 transition-colors"
              >
                {{ s.name }}
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
              </NuxtLink>
            </div>
          </div>
        </div>

        <!-- Bloc 3: Cours programmés (filtrés par créneau sélectionné) -->
        <div class="bg-white shadow rounded-lg p-6" data-testid="scheduled-lessons-section">
          <div class="mb-4">
            <!-- Ligne 1 stable : titre | Jour/Mois/Trimestre + Historique -->
            <div class="flex items-center justify-between gap-3 mb-2">
              <h2 class="text-xl font-semibold text-gray-900 min-w-0 truncate">
                Cours programmés
                <span
                  v-if="planningCalendarMode === 'day' && selectedSlot"
                  class="text-base font-normal text-gray-600"
                >
                  • {{ getDayName(selectedSlot.day_of_week) }} {{ formatTime(selectedSlot.start_time) }}
                </span>
                <span
                  v-else-if="planningCalendarMode === 'month'"
                  class="text-base font-normal text-gray-600"
                >
                  • Vue mois
                </span>
                <span
                  v-else-if="planningCalendarMode === 'quarter'"
                  class="text-base font-normal text-gray-600"
                >
                  • Vue trimestre
                </span>
              </h2>
              <div class="flex gap-2 items-center shrink-0">
                <div
                  class="inline-flex rounded-lg border border-gray-300 bg-gray-100 p-0.5 shadow-sm"
                  role="group"
                  aria-label="Échelle du planning"
                  data-testid="planning-calendar-mode"
                >
                  <button
                    type="button"
                    class="px-3 py-1.5 text-sm font-medium rounded-md transition-colors"
                    :class="planningCalendarMode === 'day'
                      ? 'bg-white text-blue-700 shadow-sm'
                      : 'text-gray-600 hover:text-gray-900'"
                    @click="setPlanningCalendarMode('day')"
                  >
                    Jour
                  </button>
                  <button
                    type="button"
                    class="px-3 py-1.5 text-sm font-medium rounded-md transition-colors"
                    :class="planningCalendarMode === 'month'
                      ? 'bg-white text-blue-700 shadow-sm'
                      : 'text-gray-600 hover:text-gray-900'"
                    @click="setPlanningCalendarMode('month')"
                  >
                    Mois
                  </button>
                  <button
                    type="button"
                    class="px-3 py-1.5 text-sm font-medium rounded-md transition-colors"
                    :class="planningCalendarMode === 'quarter'
                      ? 'bg-white text-blue-700 shadow-sm'
                      : 'text-gray-600 hover:text-gray-900'"
                    @click="setPlanningCalendarMode('quarter')"
                  >
                    Trimestre
                  </button>
                </div>
                <button
                  type="button"
                  @click="showHistoryModal = true"
                  class="px-3 py-2 text-sm border border-blue-300 text-blue-700 rounded-lg hover:bg-blue-50 transition-colors flex items-center gap-2"
                >
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                  </svg>
                  Historique complet
                </button>
              </div>
            </div>

            <!-- Ligne 2 : sous-titres + actions jour -->
            <div class="flex flex-wrap items-start justify-between gap-2">
              <p class="text-sm text-gray-500 space-y-0.5 min-w-0 flex-1">
                <template v-if="planningCalendarMode !== 'day'">
                  <span v-if="!selectedSlot" class="text-blue-600 font-medium block">
                    Sélectionnez un créneau ci-dessus pour afficher le kanban (une colonne = un jour du créneau).
                  </span>
                  <template v-else>
                    <span class="text-blue-700 font-medium block">
                      Vue détaillée du créneau — une colonne par {{ getDayName(selectedSlot.day_of_week).toLowerCase() }}.
                    </span>
                    <span class="block text-xs text-gray-500">
                      Cliquez une colonne ou une carte pour ouvrir le détail jour.
                    </span>
                  </template>
                </template>
                <span v-else-if="!selectedSlot" class="text-blue-600 font-medium">
                  ℹ️ Sélectionnez un créneau ci-dessus pour filtrer les cours
                </span>
                <template v-else>
                  <span class="font-bold block" :class="planningDayHasContent ? 'text-green-600' : 'text-orange-600'">
                    {{ lessonsForPlanningGrid.length }} ligne(s) affichée(s)
                    {{ selectedDate ? `le ${formatDateFull(selectedDate)}` : 'dans ce créneau' }}
                    <span v-if="recurringPlanningPlaceholders.length || filteredLessons.some((l) => planningLessonIsInactive(l))" class="font-semibold text-violet-700">
                      ({{ filteredLessons.filter((l) => !planningLessonIsInactive(l)).length }} cours actifs
                      <template v-if="filteredLessons.some((l) => planningLessonIsInactive(l))">
                        + {{ filteredLessons.filter((l) => planningLessonIsInactive(l)).length }} annulé(s)/supprimé(s)
                      </template>
                      <template v-if="recurringPlanningPlaceholders.length">
                        + {{ recurringPlanningPlaceholders.length }} série(s) abo. sans cours ce jour
                      </template>)
                    </span>
                  </span>
                  <span v-if="selectedSlot && selectedDate" class="block text-xs text-gray-500">
                    Icône ⇄ dans un cercle = réservation récurrente (abonnement). Nettoyage : menu <NuxtLink to="/club/recurring-slots" class="text-violet-700 underline font-medium">Créneaux récurrents</NuxtLink>.
                  </span>
                </template>
              </p>
              <div
                v-if="planningCalendarMode === 'day'"
                class="flex gap-2 flex-wrap items-center justify-end shrink-0"
              >
                <div
                  v-if="planningDayHasContent"
                  class="inline-flex rounded-lg border border-gray-300 bg-gray-100 p-0.5 shadow-sm"
                  role="group"
                  aria-label="Mode d'affichage des cours"
                >
                  <button
                    type="button"
                    class="px-3 py-1.5 text-sm font-medium rounded-md transition-colors"
                    :class="planningLessonsDisplayMode === 'cards'
                      ? 'bg-white text-blue-700 shadow-sm'
                      : 'text-gray-600 hover:text-gray-900'"
                    @click="planningLessonsDisplayMode = 'cards'"
                  >
                    Cartes
                  </button>
                  <button
                    type="button"
                    class="px-3 py-1.5 text-sm font-medium rounded-md transition-colors"
                    :class="planningLessonsDisplayMode === 'list'
                      ? 'bg-white text-blue-700 shadow-sm'
                      : 'text-gray-600 hover:text-gray-900'"
                    @click="planningLessonsDisplayMode = 'list'"
                  >
                    Liste
                  </button>
                </div>
                <button
                  v-if="selectedDate"
                  type="button"
                  @click="showBroadcastModal = true"
                  :disabled="dayBroadcastCount === 0"
                  :title="dayBroadcastCount === 0
                    ? (lessons.length === 0 ? 'Chargement des cours en cours ou aucun cours ce jour' : 'Aucun participant ce jour')
                    : 'Envoyer un message à tous les participants du jour'"
                  class="px-3 py-2 text-sm border border-orange-300 text-orange-700 rounded-lg hover:bg-orange-50 transition-colors flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed"
                >
                  <span aria-hidden="true">📣</span>
                  Message collectif
                  <span v-if="dayBroadcastCount > 0" class="text-xs font-semibold bg-orange-100 text-orange-800 rounded-full px-1.5 py-0.5">{{ dayBroadcastCount }}</span>
                </button>
              </div>
            </div>
          </div>

          <!-- Vues mois / trimestre : kanban filtré par créneau -->
          <div
            v-if="planningCalendarMode === 'month' || planningCalendarMode === 'quarter'"
            class="mt-2"
          >
            <div
              v-if="!selectedSlot"
              class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-10 text-center"
              data-testid="planning-kanban-slot-required"
            >
              <p class="text-blue-900 font-medium">Sélectionnez un créneau pour afficher le kanban</p>
              <p class="text-sm text-blue-800/80 mt-2">
                Une colonne = une occurrence du jour du créneau sur le mois ou le trimestre.
              </p>
              <button
                type="button"
                class="mt-4 px-4 py-2 text-sm font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700"
                @click="changeSlot"
              >
                Choisir un créneau
              </button>
            </div>
            <PlanningSlotKanbanView
              v-else
              :title="planningCalendarMode === 'quarter' ? kanbanQuarterTitle : kanbanMonthTitle"
              :slot-label="kanbanSlotLabel"
              :columns="kanbanColumns"
              :loading="calendarRangeLoading"
              :can-prev="canNavigateCalendarPrevious"
              :can-next="canNavigateCalendarNext"
              :prev-label="planningCalendarMode === 'quarter' ? 'Trimestre précédent' : 'Mois précédent'"
              :next-label="planningCalendarMode === 'quarter' ? 'Trimestre suivant' : 'Mois suivant'"
              :top-scrollbar="planningCalendarMode === 'quarter'"
              @prev="navigateCalendarPrevious"
              @next="navigateCalendarNext"
              @go-today="navigateCalendarToday"
              @select-day="onCalendarSelectDay"
              @select-lesson="onKanbanSelectLesson"
              @create-lesson="onKanbanCreateLesson"
            />
          </div>

          <!-- Vue jour (détail créneau) -->
          <div v-else id="scheduled-lessons-day-panel">
            <!-- Navigation par date (visible uniquement si un créneau est sélectionné) -->
            <div v-if="selectedSlot" class="flex flex-wrap items-center gap-2 sm:gap-3 p-3 bg-blue-50 rounded-lg border border-blue-200">
              <button
                type="button"
                @click="navigateToPreviousMonth"
                class="p-2 text-blue-700 hover:bg-blue-100 rounded-lg transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                :disabled="!canNavigatePreviousMonth || closureSaving"
                title="Mois précédent"
                aria-label="Mois précédent">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7M18 19l-7-7 7-7" />
                </svg>
              </button>
              <button
                type="button"
                @click="navigateToPreviousDate"
                class="p-2 text-blue-700 hover:bg-blue-100 rounded-lg transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                :disabled="!canNavigatePrevious || closureSaving"
                title="Semaine précédente"
                aria-label="Semaine précédente">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                </svg>
              </button>

              <div class="flex-1 flex flex-col sm:flex-row items-center justify-center gap-2 sm:gap-3 min-w-0">
                <span class="text-sm font-medium text-gray-700 text-center">
                  📅 {{ formatDateFull(selectedDate) }}
                </span>
                <span
                  v-if="selectedDate"
                  class="text-xs text-gray-500 tabular-nums"
                >
                  {{ formatPlanningMonthLabel(selectedDate) }}
                </span>
                <input
                  type="date"
                  v-model="selectedDateInput"
                  @change="onDateChange"
                  class="px-3 py-1 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                  :min="getMinDate()"
                  :max="getMaxDate()"
                  :disabled="closureSaving" />
                <label
                  v-if="selectedDate"
                  class="inline-flex items-center gap-2 text-sm text-gray-800 cursor-pointer select-none shrink-0">
                  <input
                    type="checkbox"
                    class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                    :checked="isSelectedDateClosure"
                    :disabled="closureSaving || planningLoadFailed"
                    :title="planningLoadFailed ? 'Indisponible : les cours du jour n’ont pas pu être chargés' : undefined"
                    @change="onClosureToggle" />
                  <span class="flex items-center gap-1 font-medium">
                    Congés
                  </span>
                </label>
              </div>

              <button
                type="button"
                @click="navigateToNextDate"
                class="p-2 text-blue-700 hover:bg-blue-100 rounded-lg transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                :disabled="!canNavigateNext || closureSaving"
                title="Semaine suivante"
                aria-label="Semaine suivante">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
              </button>
              <button
                type="button"
                @click="navigateToNextMonth"
                class="p-2 text-blue-700 hover:bg-blue-100 rounded-lg transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                :disabled="!canNavigateNextMonth || closureSaving"
                title="Mois suivant"
                aria-label="Mois suivant">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 5l7 7-7 7M6 5l7 7-7 7" />
                </svg>
              </button>

              <button
                v-if="isTodaySlotDay"
                @click="navigateToToday"
                class="px-3 py-2 text-sm bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors disabled:opacity-50"
                :disabled="closureSaving"
                title="Aller à aujourd'hui">
                Aujourd'hui
              </button>
              <button
                v-else
                @click="navigateToToday"
                class="px-3 py-2 text-sm bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors disabled:opacity-50"
                :disabled="closureSaving"
                title="Aller à la prochaine occurrence">
                Prochain
              </button>
            </div>

            <div
              v-if="selectedSlot && selectedDate && isSelectedDateClosure"
              class="rounded-lg border border-gray-300 bg-gray-100 px-4 py-2 text-sm text-gray-700 flex flex-wrap items-center gap-2"
              role="status">
              <span class="font-medium">Jour fermé</span>
              <span>— pas de déduction abonnement pour les nouveaux cours créés ce jour. La grille est en lecture seule pour les créations.</span>
            </div>

            <!-- Proposition de planning de la veille : moins d'attente payée, mêmes horaires (Q593, Q594). -->
            <PlanningCompactionPanel
              v-if="selectedDate && !isSelectedDateClosure"
              :date="selectedDateYmd"
              :open-initially="openCompactionFromLink"
              @applied="loadLessons()" />

            <!-- Chargement des cours en échec : la journée affichée est incomplète.
                 Sans ce signal, une journée vide est indiscernable d'une journée sans cours. -->
            <div
              v-if="planningLoadFailed"
              class="mt-3 flex flex-wrap items-center gap-3 rounded-lg border border-red-300 bg-red-50 px-3 py-2.5 text-sm text-red-800">
              <svg class="w-5 h-5 shrink-0" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                <path
                  fill-rule="evenodd"
                  d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z"
                  clip-rule="evenodd" />
              </svg>
              <span class="min-w-0 flex-1">
                <span class="font-medium">{{ lessonsLoadFailed ? 'Les cours n’ont pas pu être chargés.' : 'Les élèves des créneaux récurrents n’ont pas pu être rechargés.' }}</span>
                La journée affichée est peut-être incomplète : ne vous y fiez pas pour marquer un congé.
              </span>
              <button
                type="button"
                class="px-3 py-1.5 rounded-lg bg-red-600 text-white text-xs font-medium hover:bg-red-700"
                @click="refreshPlanningData()">
                Réessayer
              </button>
            </div>

            <!-- Résumé des anomalies du jour + filtres par famille -->
            <PlanningDayAnomalyBar
              v-if="selectedSlot && selectedDate"
              class="mt-3"
              :anomalies="dayAnomalies"
              :active-filter="anomalyFilter"
              @update:active-filter="onAnomalyFilterChange"
            />

            <!-- Filtre disponibilité : pleine largeur sur mobile -->
            <div
              v-if="selectedSlot && planningDayHasContent"
              class="mt-3 flex flex-col gap-2">
              <label
                class="flex items-start gap-3 cursor-pointer select-none rounded-lg border border-emerald-200 bg-emerald-50/60 px-3 py-2.5 sm:py-2 text-sm text-gray-800 w-full max-w-full">
                <input
                  v-model="showOnlyAvailablePlages"
                  type="checkbox"
                  class="mt-0.5 sm:mt-0 h-4 w-4 shrink-0 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500"
                />
                <span class="leading-snug min-w-0">
                  <span class="font-medium text-emerald-900">Afficher uniquement les plages encore disponibles</span>
                  <span class="block text-xs text-gray-600 mt-1">
                    Places parallèles libres, récurrence sans cours ce jour, ou place libérée après annulation.
                  </span>
                </span>
              </label>
            </div>

          <!-- Grille ou liste des cours (groupés par plage horaire) + réservations récurrentes sans cours matérialisé -->
          <div v-if="planningDayHasContent" class="space-y-4 mt-4">
            <div
              v-if="displayedTimeSlots.length === 0"
              class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-8 text-center text-amber-950">
              <p class="font-semibold">Aucune plage ne correspond au filtre.</p>
              <p v-if="anomalyFilter === 'inconsistency' && recurringDiagnosticsLoading" class="text-sm mt-2 text-amber-900/90">
                Recherche des incohérences en cours…
              </p>
              <p v-else-if="anomalyFilter !== 'all'" class="text-sm mt-2 text-amber-900/90">
                Aucune anomalie de ce type ce jour. Choisissez « Tous » pour afficher toutes les plages.
              </p>
              <p v-else class="text-sm mt-2 text-amber-900/90">
                Décochez « afficher uniquement les plages encore disponibles » pour afficher toutes les lignes.
              </p>
            </div>
            <template v-else>
            <!-- Pour chaque plage horaire — vue cartes -->
            <template v-if="planningLessonsDisplayMode === 'cards'">
            <div 
              v-for="timeSlot in displayedTimeSlots" 
              :key="'card-' + timeSlot.time"
              class="border border-gray-200 rounded-lg overflow-hidden shadow-sm"
              :class="timeSlot.availability.free > 0 ? 'ring-1 ring-emerald-200/90' : ''">
              
              <!-- En-tête de la plage horaire : jauge de voies + anomalies -->
              <PlanningTimeSlotHeader
                :time="timeSlot.time"
                :availability="timeSlot.availability"
                :anomalies="timeSlot.anomalies"
                :has-teacher-conflict="timeSlotHasTeacherParallelConflict(timeSlot.lessons)"
                :is-closure="isSelectedDateClosure"
                :drawer-open="isAnomalyDrawerOpen(timeSlot.time, timeSlot.anomalies)"
                :can-create="Boolean(selectedSlot && selectedDate)"
                @create-lesson="openCreateLessonModalForTimeSlot(timeSlot.time)"
                @toggle-drawer="toggleAnomalyDrawer(timeSlot.time, timeSlot.anomalies)"
              />

              <!-- Séries attendues sans cours : trous, annulations, incohérences -->
              <PlanningSlotAnomaliesDrawer
                :open="isAnomalyDrawerOpen(timeSlot.time, timeSlot.anomalies)"
                :entries="timeSlot.anomalyEntries"
                :is-closure="isSelectedDateClosure"
                :materializing-id="materializingRecurringSlotId"
                :releasing-id="releasingRecurringSlotId"
                :expand-informative="anomalyFilter === 'club_cancellation'"
                @materialize="materializeRecurringPlaceholderLesson"
                @create-here="openCreateLessonFromRecurringPlaceholder"
                @release="openPlaceholderDeleteModal"
                @open-student="openStudentPanelFromLesson"
              />

              <!-- Grille des cours pour cette plage horaire -->
              <div class="p-3 bg-gray-50 min-w-0 overflow-x-hidden">
                <!-- Cours annulés / supprimés : regroupés dans un compteur replié -->
                <button
                  v-if="timeSlot.inactiveLessons.length"
                  type="button"
                  class="mb-2 inline-flex items-center gap-1 text-xs font-medium text-gray-600 hover:text-gray-900"
                  :aria-expanded="isInactiveLessonsOpen(timeSlot.time)"
                  @click="toggleInactiveLessons(timeSlot.time)">
                  <span aria-hidden="true">{{ isInactiveLessonsOpen(timeSlot.time) ? '▾' : '▸' }}</span>
                  {{ inactiveLessonsLabel(timeSlot.inactiveLessons) }}
                  {{ isInactiveLessonsOpen(timeSlot.time) ? '— masquer' : '— afficher' }}
                </button>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3 min-w-0">
                  <div
                    v-for="lesson in lessonsShownForTimeSlot(timeSlot)"
                    :key="lesson.id"
                    class="border-2 rounded-lg p-3 transition-all min-w-0 max-w-full flex flex-col overflow-hidden"
                    :class="[
                      getLessonBorderClass(lesson),
                      getPlanningGridMeta(lesson)?.hasTeacherConflict ? 'ring-2 ring-red-600 ring-offset-2' : '',
                      isSelectedDateClosure && lesson.status !== 'cancelled'
                        ? 'opacity-55 grayscale pointer-events-none cursor-not-allowed'
                        : 'cursor-pointer hover:shadow-lg hover:scale-[1.02]',
                    ]"
                    :style="getPlanningGridMeta(lesson)?.cardStyle"
                    @click="openLessonModal(lesson)">
                    
                    <!-- Type de cours et statut -->
                    <div class="flex items-start justify-between gap-2 mb-2">
                      <div class="flex items-start gap-1.5 min-w-0 flex-1">
                        <span
                          v-if="getPlanningGridMeta(lesson)?.hasTeacherConflict"
                          class="shrink-0 mt-0.5 text-red-600"
                          title="Sens interdit : ce coach a un autre cours en parallèle sur cette plage. Corrigez l’horaire ou changez d’enseignant."
                        >
                          <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2" />
                            <rect x="6" y="10" width="12" height="4" rx="1" fill="currentColor" />
                          </svg>
                        </span>
                        <span
                          v-if="getPlanningGridMeta(lesson)?.overlapsRecurring"
                          class="shrink-0 mt-0.5 text-violet-600"
                          title="Série récurrente (abonnement) — gérer dans Créneaux récurrents"
                        >
                          <!-- Icône : double flèche ⇄ dans un cercle (récurrence) -->
                          <svg class="w-[17px] h-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="9" />
                            <path d="M7.5 12h9" />
                            <path d="M10 9L7.5 12 10 15" />
                            <path d="M14 9l2.5 3-2.5 3" />
                          </svg>
                        </span>
                        <span
                          v-if="planningLessonIsUniqueSuperposedOnRecurring(lesson)"
                          class="shrink-0 mt-0.5 text-amber-600"
                          title="Cours unique ponctuel sur une place issue d'une récurrence. La série reste active, sans bloc carte dédiée."
                        >
                          <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M12 3.5l2.6 5.2 5.7.8-4.1 4 1 5.6L12 16.9 6.8 19.1l1-5.6-4.1-4 5.7-.8L12 3.5z" />
                          </svg>
                        </span>
                        <h4 class="font-semibold text-gray-900 text-sm leading-tight min-w-0">
                          {{ lesson.course_type?.name || 'Cours' }}
                          <p
                            v-if="lessonInactivityAuditLine(lesson)"
                            class="mt-1.5 mb-0 text-xs font-medium text-red-800 leading-snug"
                          >
                            {{ lessonInactivityAuditLine(lesson) }}
                          </p>
                          <span
                            v-if="planningCancellationImpact(lesson)"
                            class="mt-1 inline-flex max-w-full px-2 py-0.5 rounded-full text-xs font-semibold"
                            :class="planningCancellationImpact(lesson)!.class"
                            data-test="planning-cancel-impact"
                          >{{ planningCancellationImpact(lesson)!.label }}</span>
                        </h4>
                      </div>
                      <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium flex-shrink-0"
                            :class="getStatusBadgeClass(lesson.status, lesson)">
                        {{ getStatusLabel(lesson.status, lesson) }}
                      </span>
                      <span v-if="planningLessonIsInactive(lesson)" class="text-xs text-orange-600 font-semibold ml-1">
                        ⚠️
                      </span>
                    </div>
                    
                    <!-- Horaire -->
                    <div class="text-xs text-gray-500 mb-2 flex items-center gap-1">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                      </svg>
                      {{ formatLessonTime(lesson.start_time) }} - {{ formatLessonTime(lesson.end_time) }}
                    </div>
                    
                    <!-- Élève -->
                    <div class="flex items-center gap-1 text-sm text-gray-700 mb-1 min-w-0">
                      <span class="text-base shrink-0">👤</span>
                      <button
                        v-if="resolveLessonPrimaryStudentId(lesson)"
                        type="button"
                        class="font-medium truncate text-left text-blue-700 hover:text-blue-900 hover:underline underline-offset-2 min-w-0"
                        :title="`Voir la fiche de ${getPlanningGridMeta(lesson)?.studentsLabel}`"
                        @click.stop="openStudentInfoFromLesson(lesson)"
                      >
                        {{ getPlanningGridMeta(lesson)?.studentsLabel }}
                      </button>
                      <span v-else class="font-medium truncate">{{ getPlanningGridMeta(lesson)?.studentsLabel }}</span>
                      <span 
                        v-if="getPlanningGridMeta(lesson)?.hasAbo"
                        class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-emerald-100 text-emerald-700 flex-shrink-0"
                        title="Abonnement actif"
                      >
                        📋
                      </span>
                    </div>
                    <div
                      v-if="getPlanningGridMeta(lesson)?.phonesDisplay"
                      class="flex items-start gap-1 text-xs text-gray-600 mb-1 min-w-0"
                    >
                      <span class="shrink-0" aria-hidden="true">📞</span>
                      <a
                        v-if="getPlanningGridMeta(lesson)?.telHref"
                        :href="getPlanningGridMeta(lesson)?.telHref!"
                        class="truncate text-blue-700 hover:underline"
                        @click.stop
                      >{{ getPlanningGridMeta(lesson)?.phonesDisplay }}</a>
                      <span v-else class="truncate">{{ getPlanningGridMeta(lesson)?.phonesDisplay }}</span>
                    </div>
                    
                    <!-- Coach -->
                    <div class="flex items-center gap-1 text-xs text-gray-500 mb-2 min-w-0">
                      <span class="shrink-0">🎓</span>
                      <button
                        v-if="resolveLessonTeacherId(lesson)"
                        type="button"
                        class="truncate text-left text-blue-700 hover:text-blue-900 hover:underline underline-offset-2 min-w-0"
                        :title="`Voir la fiche de ${lesson.teacher?.user?.name || 'l\'enseignant'}`"
                        @click.stop="openTeacherInfoFromLesson(lesson)"
                      >
                        {{ lesson.teacher?.user?.name || 'Coach' }}
                      </button>
                      <span v-else class="truncate">Coach</span>
                    </div>
                    
                    <!-- Prix et boutons d'action -->
                    <div
                      class="flex items-center justify-between gap-2 pt-2 border-t border-gray-100 relative z-10 min-w-0 w-full mt-auto">
                      <div class="min-w-0 flex-1 truncate">
                        <span v-if="lesson.price" class="text-sm font-semibold text-gray-700">
                          {{ formatPrice(lesson.price) }} €
                        </span>
                        <span v-else class="text-xs text-gray-400">-</span>
                      </div>
                      <div class="flex shrink-0 items-center gap-1 relative z-20">
                        <button
                          @click.stop.prevent="openEditLessonModal(lesson)"
                          class="px-2 py-1 text-xs bg-blue-600 text-white rounded hover:bg-blue-700 transition-colors inline-flex items-center gap-1 cursor-pointer"
                          title="Modifier"
                          type="button">
                          <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                          </svg>
                          Modifier
                        </button>
                        <button
                          @click.stop.prevent="confirmAndDeleteLesson(lesson)"
                          class="px-2 py-1 text-xs rounded transition-colors inline-flex items-center gap-1 cursor-pointer"
                          :class="lesson.status === 'cancelled' ? 'bg-red-800 text-white hover:bg-red-900' : 'bg-red-600 text-white hover:bg-red-700'"
                          :title="lesson.status === 'cancelled' ? 'Supprimer définitivement ce cours annulé' : 'Supprimer'"
                          type="button">
                          <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                          </svg>
                          Supprimer
                        </button>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
            </template>

            <!-- Vue liste : mêmes plages horaires, tableau dense + actions identiques aux cartes -->
            <template v-else>
              <div
                v-for="timeSlot in displayedTimeSlots"
                :key="'list-' + timeSlot.time"
                class="border border-gray-200 rounded-lg overflow-hidden shadow-sm"
                :class="timeSlot.availability.free > 0 ? 'ring-1 ring-emerald-200/90' : ''">
                <PlanningTimeSlotHeader
                  :time="timeSlot.time"
                  :availability="timeSlot.availability"
                  :anomalies="timeSlot.anomalies"
                  :has-teacher-conflict="timeSlotHasTeacherParallelConflict(timeSlot.lessons)"
                  :is-closure="isSelectedDateClosure"
                  :drawer-open="isAnomalyDrawerOpen(timeSlot.time, timeSlot.anomalies)"
                  :can-create="Boolean(selectedSlot && selectedDate)"
                  @create-lesson="openCreateLessonModalForTimeSlot(timeSlot.time)"
                  @toggle-drawer="toggleAnomalyDrawer(timeSlot.time, timeSlot.anomalies)"
                />

                <PlanningSlotAnomaliesDrawer
                  :open="isAnomalyDrawerOpen(timeSlot.time, timeSlot.anomalies)"
                  :entries="timeSlot.anomalyEntries"
                  :is-closure="isSelectedDateClosure"
                  :materializing-id="materializingRecurringSlotId"
                  :releasing-id="releasingRecurringSlotId"
                  :expand-informative="anomalyFilter === 'club_cancellation'"
                  @materialize="materializeRecurringPlaceholderLesson"
                  @create-here="openCreateLessonFromRecurringPlaceholder"
                  @release="openPlaceholderDeleteModal"
                  @open-student="openStudentPanelFromLesson"
                />
                <div class="overflow-x-auto bg-gray-50">
                  <button
                    v-if="timeSlot.inactiveLessons.length"
                    type="button"
                    class="mx-3 my-2 inline-flex items-center gap-1 text-xs font-medium text-gray-600 hover:text-gray-900"
                    :aria-expanded="isInactiveLessonsOpen(timeSlot.time)"
                    @click="toggleInactiveLessons(timeSlot.time)">
                    <span aria-hidden="true">{{ isInactiveLessonsOpen(timeSlot.time) ? '▾' : '▸' }}</span>
                    {{ inactiveLessonsLabel(timeSlot.inactiveLessons) }}
                    {{ isInactiveLessonsOpen(timeSlot.time) ? '— masquer' : '— afficher' }}
                  </button>
                  <table class="min-w-full text-sm text-left border-collapse">
                    <thead>
                      <tr class="bg-gray-200/80 text-gray-700 text-xs uppercase tracking-wide">
                        <th scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">Horaire</th>
                        <th scope="col" class="px-3 py-2 font-semibold min-w-[10rem]">Type</th>
                        <th scope="col" class="px-3 py-2 font-semibold min-w-[8rem]">Élève</th>
                        <th scope="col" class="px-3 py-2 font-semibold min-w-[8rem]">Coach</th>
                        <th scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">Statut</th>
                        <th scope="col" class="px-2 sm:px-3 py-2 font-semibold text-right min-w-0 w-[11rem] sm:w-48">Actions</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="lesson in lessonsShownForTimeSlot(timeSlot)"
                        :key="'row-' + lesson.id"
                        class="border-t border-gray-200 transition-colors"
                        :class="[
                          'bg-white hover:bg-blue-50/40 cursor-pointer',
                          getPlanningGridMeta(lesson)?.hasTeacherConflict ? 'border-l-4 border-l-red-600' : '',
                          isSelectedDateClosure && lesson.status !== 'cancelled'
                            ? 'opacity-55 pointer-events-none'
                            : '',
                        ]"
                        @click="openLessonModal(lesson)">
                        <td class="px-3 py-2 align-top whitespace-nowrap text-gray-600">
                          {{ formatLessonTime(lesson.start_time) }} – {{ formatLessonTime(lesson.end_time) }}
                        </td>
                        <td class="px-3 py-2 align-top">
                          <div class="flex items-start gap-1.5">
                            <span
                              v-if="getPlanningGridMeta(lesson)?.hasTeacherConflict"
                              class="shrink-0 mt-0.5 text-red-600"
                              title="Sens interdit : ce coach a un autre cours en parallèle sur cette plage. Corrigez l’horaire ou changez d’enseignant."
                            >
                              <svg class="w-[15px] h-[15px]" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2" />
                                <rect x="6" y="10" width="12" height="4" rx="1" fill="currentColor" />
                              </svg>
                            </span>
                            <span
                              v-if="getPlanningGridMeta(lesson)?.overlapsRecurring"
                              class="shrink-0 mt-0.5 text-violet-600"
                              title="Série récurrente (abonnement)">
                              <svg class="w-[15px] h-[15px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="9" />
                                <path d="M7.5 12h9" />
                                <path d="M10 9L7.5 12 10 15" />
                                <path d="M14 9l2.5 3-2.5 3" />
                              </svg>
                            </span>
                            <span
                              v-if="planningLessonIsUniqueSuperposedOnRecurring(lesson)"
                              class="shrink-0 mt-0.5 text-amber-600"
                              title="Cours unique sur place récurrente">
                              <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M12 3.5l2.6 5.2 5.7.8-4.1 4 1 5.6L12 16.9 6.8 19.1l1-5.6-4.1-4 5.7-.8L12 3.5z" />
                              </svg>
                            </span>
                            <div class="min-w-0">
                              <div class="font-medium text-gray-900">
                                {{ lesson.course_type?.name || 'Cours' }}
                              </div>
                              <p
                                v-if="lessonInactivityAuditLine(lesson)"
                                class="mt-1 mb-0 text-xs font-medium text-red-800 leading-snug"
                              >
                                {{ lessonInactivityAuditLine(lesson) }}
                              </p>
                              <span
                                v-if="planningCancellationImpact(lesson)"
                                class="mt-1 inline-flex max-w-full px-2 py-0.5 rounded-full text-xs font-semibold"
                                :class="planningCancellationImpact(lesson)!.class"
                                data-test="planning-cancel-impact"
                              >{{ planningCancellationImpact(lesson)!.label }}</span>
                              <div v-if="lesson.price && !planningLessonIsInactive(lesson)" class="text-xs text-gray-500 mt-0.5">
                                {{ formatPrice(lesson.price) }} €
                              </div>
                            </div>
                          </div>
                        </td>
                        <td class="px-3 py-2 align-top text-gray-800">
                          <button
                            v-if="resolveLessonPrimaryStudentId(lesson)"
                            type="button"
                            class="font-medium text-left text-blue-700 hover:underline"
                            @click.stop="openStudentInfoFromLesson(lesson)"
                          >
                            {{ getPlanningGridMeta(lesson)?.studentsLabel }}
                          </button>
                          <span v-else class="font-medium">{{ getPlanningGridMeta(lesson)?.studentsLabel }}</span>
                          <span
                            v-if="getPlanningGridMeta(lesson)?.hasAbo"
                            class="ml-1 inline-flex items-center px-1 py-0.5 rounded text-[10px] font-medium bg-emerald-100 text-emerald-700"
                            title="Abonnement actif">Abo</span>
                          <div
                            v-if="getPlanningGridMeta(lesson)?.phonesDisplay"
                            class="mt-0.5 text-xs text-gray-600 flex items-center gap-1 min-w-0"
                          >
                            <span aria-hidden="true">📞</span>
                            <a
                              v-if="getPlanningGridMeta(lesson)?.telHref"
                              :href="getPlanningGridMeta(lesson)?.telHref!"
                              class="truncate text-blue-700 hover:underline"
                              @click.stop
                            >{{ getPlanningGridMeta(lesson)?.phonesDisplay }}</a>
                            <span v-else class="truncate">{{ getPlanningGridMeta(lesson)?.phonesDisplay }}</span>
                          </div>
                        </td>
                        <td class="px-3 py-2 align-top text-gray-600 truncate max-w-[10rem]">
                          <button
                            v-if="resolveLessonTeacherId(lesson)"
                            type="button"
                            class="text-left text-blue-700 hover:underline truncate max-w-full"
                            @click.stop="openTeacherInfoFromLesson(lesson)"
                          >
                            {{ lesson.teacher?.user?.name || '—' }}
                          </button>
                          <span v-else>—</span>
                        </td>
                        <td class="px-3 py-2 align-top whitespace-nowrap">
                          <span
                            class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                            :class="getStatusBadgeClass(lesson.status, lesson)">
                            {{ getStatusLabel(lesson.status, lesson) }}
                          </span>
                          <p
                            v-if="lessonInactivityAuditLine(lesson)"
                            class="mt-1 mb-0 text-[11px] text-red-800 leading-snug max-w-[14rem]"
                          >
                            {{ lessonInactivityAuditLine(lesson) }}
                          </p>
                          <span
                            v-if="planningCancellationImpact(lesson)"
                            class="mt-1 inline-flex max-w-full px-2 py-0.5 rounded-full text-xs font-semibold whitespace-normal"
                            :class="planningCancellationImpact(lesson)!.class"
                            data-test="planning-cancel-impact"
                          >{{ planningCancellationImpact(lesson)!.label }}</span>
                        </td>
                        <td class="px-2 sm:px-3 py-2 align-top min-w-0 max-w-[min(100vw,12rem)] sm:max-w-none" @click.stop>
                          <div class="flex flex-wrap justify-end gap-1">
                            <button
                              type="button"
                              class="px-2 py-1 text-xs bg-blue-600 text-white rounded hover:bg-blue-700"
                              @click="openEditLessonModal(lesson)">
                              Modifier
                            </button>
                            <button
                              type="button"
                              class="px-2 py-1 text-xs rounded text-white"
                              :class="lesson.status === 'cancelled' ? 'bg-red-800 hover:bg-red-900' : 'bg-red-600 hover:bg-red-700'"
                              @click="confirmAndDeleteLesson(lesson)">
                              Supprimer
                            </button>
                          </div>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </template>
            </template>
          </div>

          <!-- État vide -->
          <div v-else class="text-center py-12 text-gray-500">
            <div class="text-4xl mb-4">📚</div>
            <p class="text-lg mb-2">
              {{ selectedSlot ? 'Aucun cours dans ce créneau' : 'Aucun cours programmé' }}
            </p>
            <p class="text-sm">
              {{ selectedSlot 
                ? 'Cliquez sur "Créer un cours" ci-dessus pour en ajouter un' 
                : 'Sélectionnez un créneau et créez votre premier cours' 
              }}
            </p>
          </div>
          </div><!-- /scheduled-lessons-day-panel -->
        </div> <!-- Fermeture scheduled-lessons-section -->
          
        <!-- Modale Créneau -->
        <div v-if="showSlotModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
          <div class="bg-white rounded-lg max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <div class="p-6">
              <div class="flex items-center justify-between mb-6">
                <h3 class="text-2xl font-bold text-gray-900">
                  {{ editingSlot ? 'Modifier le créneau' : 'Nouveau créneau' }}
                </h3>
                <button @click="closeSlotModal" class="text-gray-400 hover:text-gray-600">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

              <form @submit.prevent="saveSlot" class="space-y-4">
                <!-- Jour de la semaine -->
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-1">Jour de la semaine *</label>
                  <select v-model.number="slotForm.day_of_week" required
                          class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    <option :value="0">Dimanche</option>
                    <option :value="1">Lundi</option>
                    <option :value="2">Mardi</option>
                    <option :value="3">Mercredi</option>
                    <option :value="4">Jeudi</option>
                    <option :value="5">Vendredi</option>
                    <option :value="6">Samedi</option>
                  </select>
        </div>

                <!-- Horaires -->
                <div class="grid grid-cols-2 gap-4">
                  <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Heure de début *</label>
                    <input v-model="slotForm.start_time" type="time" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500" />
            </div>
          <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Heure de fin *</label>
                    <input v-model="slotForm.end_time" type="time" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500" />
                  </div>
            </div>
            
                <!-- Discipline -->
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-1">Discipline *</label>
                  <select v-model.number="slotForm.discipline_id" required
                          class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    <option value="">Sélectionnez une discipline</option>
                    <option v-for="discipline in activeDisciplines" :key="discipline.id" :value="discipline.id">
                      {{ discipline.name }}
              </option>
            </select>
          </div>

                <!-- Durée et Prix -->
                <div class="grid grid-cols-2 gap-4">
            <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Durée (min) *</label>
                    <input v-model.number="slotForm.duration" type="number" min="15" step="5" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500" />
            </div>
            <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Prix (€) *</label>
                    <input v-model.number="slotForm.price" type="number" min="0" step="0.01" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500" />
            </div>
          </div>

                <!-- Capacité et Plages -->
          <div class="grid grid-cols-2 gap-4">
            <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Participants par créneau *</label>
                    <input v-model.number="slotForm.max_capacity" type="number" min="1" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500" />
                    <p class="mt-1 text-xs text-gray-500">Nombre de participants pour UN créneau</p>
            </div>
            <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nombre de plages simultanées *</label>
                    <input v-model.number="slotForm.max_slots" type="number" min="1" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500" />
                    <p class="mt-1 text-xs text-gray-500">Ex: 5 couloirs = 5 cours en même temps</p>
            </div>
          </div>

                <!-- Actif -->
                <div class="flex items-center">
                  <input v-model="slotForm.is_active" type="checkbox" id="is_active"
                         class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded" />
                  <label for="is_active" class="ml-2 block text-sm text-gray-700">
                    Créneau actif
            </label>
          </div>

                <!-- Boutons -->
                <div class="flex items-center justify-between gap-3 mt-6 pt-4 border-t">
                  <button
                    v-if="editingSlot"
                    type="button"
                    @click="deleteSlotFromModal"
                    class="px-4 py-2 text-red-600 border border-red-200 rounded-lg hover:bg-red-50 transition-colors"
                  >
                    Supprimer
                  </button>
                  <div v-else></div>
                  <div class="flex gap-3">
                    <button type="button" @click="closeSlotModal"
                            class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors">
                      Annuler
                    </button>
                    <button type="submit" :disabled="saving"
                            class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors disabled:opacity-50">
                      {{ saving ? 'Enregistrement...' : 'Enregistrer' }}
                    </button>
                  </div>
          </div>
        </form>
            </div>
          </div>
        </div>
      </div>
      
      <!-- Modale Détails du Cours -->
      <div v-if="showLessonModal && selectedLesson" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-lg max-w-2xl w-full max-h-[90vh] overflow-y-auto">
          <div class="p-6">
            <div class="flex items-center justify-between mb-6">
              <h3 class="text-2xl font-bold text-gray-900">
                Détails du cours
              </h3>
              <button @click="closeLessonModal" class="text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>

            <!-- Informations du cours -->
            <div class="space-y-4">
              <!-- Type de cours -->
              <div class="bg-gray-50 rounded-lg p-4">
                <label class="block text-sm font-medium text-gray-500 mb-1">Type de cours</label>
                <p class="text-lg font-semibold text-gray-900">
                  {{ selectedLesson.course_type?.name || 'Non défini' }}
                </p>
              </div>

              <!-- Horaires -->
              <div class="grid grid-cols-2 gap-4">
                <div class="bg-gray-50 rounded-lg p-4">
                  <label class="block text-sm font-medium text-gray-500 mb-1">Début</label>
                  <p class="text-base font-semibold text-gray-900">
                    {{ new Date(selectedLesson.start_time).toLocaleString('fr-FR', { 
                      dateStyle: 'short', 
                      timeStyle: 'short' 
                    }) }}
                  </p>
                </div>
                <div class="bg-gray-50 rounded-lg p-4">
                  <label class="block text-sm font-medium text-gray-500 mb-1">Fin</label>
                  <p class="text-base font-semibold text-gray-900">
                    {{ new Date(selectedLesson.end_time).toLocaleString('fr-FR', { 
                      dateStyle: 'short', 
                      timeStyle: 'short' 
                    }) }}
                  </p>
                </div>
              </div>

              <!-- Participants -->
              <div class="grid grid-cols-2 gap-4">
                <div class="bg-gray-50 rounded-lg p-4">
                  <label class="block text-sm font-medium text-gray-500 mb-1">Étudiant(s)</label>
                  <button
                    v-if="resolveLessonPrimaryStudentId(selectedLesson)"
                    type="button"
                    class="text-base font-semibold text-blue-700 hover:underline text-left"
                    @click="openStudentInfoFromLesson(selectedLesson)"
                  >
                    {{ getLessonStudents(selectedLesson) }}
                  </button>
                  <p v-else class="text-base font-semibold text-gray-900">
                    {{ getLessonStudents(selectedLesson) }}
                  </p>
                  <p
                    v-if="getLessonStudentPhonesDisplay(selectedLesson)"
                    class="mt-1 text-sm text-gray-700 flex items-center gap-1.5 flex-wrap"
                  >
                    <span class="text-base leading-none" aria-hidden="true">📞</span>
                    <a
                      v-if="getLessonStudentTelHref(selectedLesson)"
                      :href="getLessonStudentTelHref(selectedLesson)!"
                      class="text-blue-700 hover:underline break-all"
                    >{{ getLessonStudentPhonesDisplay(selectedLesson) }}</a>
                    <span v-else class="break-all">{{ getLessonStudentPhonesDisplay(selectedLesson) }}</span>
                  </p>
                  <span 
                    v-if="hasActiveSubscription(selectedLesson)"
                    class="mt-2 inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800"
                    title="Avec abonnement actif"
                  >
                    📋 Abonnement
                  </span>
                </div>
                <div class="bg-gray-50 rounded-lg p-4">
                  <label class="block text-sm font-medium text-gray-500 mb-1">Coach</label>
                  <button
                    v-if="resolveLessonTeacherId(selectedLesson)"
                    type="button"
                    class="text-base font-semibold text-blue-700 hover:underline text-left"
                    @click="openTeacherInfoFromLesson(selectedLesson)"
                  >
                    {{ selectedLesson.teacher?.user?.name || 'Non assigné' }}
                  </button>
                  <p v-else class="text-base font-semibold text-gray-900">Non assigné</p>
                </div>
              </div>

              <!-- Prix -->
              <div class="bg-gray-50 rounded-lg p-4">
                <label class="block text-sm font-medium text-gray-500 mb-1">Prix</label>
                <p class="text-lg font-semibold text-gray-900">
                  {{ formatPrice(selectedLesson.price) }} €
                </p>
              </div>

              <!-- Statut -->
              <div class="bg-gray-50 rounded-lg p-4">
                <label class="block text-sm font-medium text-gray-500 mb-2">Statut</label>
                <div class="flex flex-wrap gap-2">
                  <button 
                    @click="updateLessonStatus(selectedLesson.id, 'confirmed')"
                    :class="selectedLesson.status === 'confirmed' ? 'bg-green-500 text-white' : 'bg-gray-200 text-gray-700'"
                    class="px-4 py-2 rounded-lg font-medium transition-colors hover:opacity-80"
                    :disabled="saving">
                    ✓ Confirmé
                  </button>
                  <button 
                    @click="updateLessonStatus(selectedLesson.id, 'pending')"
                    :class="selectedLesson.status === 'pending' ? 'bg-yellow-500 text-white' : 'bg-gray-200 text-gray-700'"
                    class="px-4 py-2 rounded-lg font-medium transition-colors hover:opacity-80"
                    :disabled="saving">
                    ⏳ En attente
                  </button>
                  <button 
                    @click="updateLessonStatus(selectedLesson.id, 'completed')"
                    :class="selectedLesson.status === 'completed' ? 'bg-gray-500 text-white' : 'bg-gray-200 text-gray-700'"
                    class="px-4 py-2 rounded-lg font-medium transition-colors hover:opacity-80"
                    :disabled="saving">
                    ✓ Terminé
                  </button>
                  <button 
                    @click="updateLessonStatus(selectedLesson.id, 'cancelled')"
                    :class="selectedLesson.status === 'cancelled' ? 'bg-red-500 text-white' : 'bg-gray-200 text-gray-700'"
                    class="px-4 py-2 rounded-lg font-medium transition-colors hover:opacity-80"
                    :disabled="saving">
                    ✗ Annulé
                  </button>
                </div>
              </div>

              <!-- Notes -->
              <div v-if="selectedLesson.notes" class="bg-gray-50 rounded-lg p-4">
                <label class="block text-sm font-medium text-gray-500 mb-1">Notes</label>
                <p class="text-sm text-gray-700">{{ selectedLesson.notes }}</p>
              </div>
            </div>

            <!-- Boutons d'action -->
            <div class="flex flex-wrap items-center gap-3 mt-6 pt-4 border-t">
              <template v-if="!selectedLesson.is_recurring_placeholder">
                <button
                  type="button"
                  @click="openEditLessonFromDetails()"
                  :disabled="saving"
                  class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors disabled:opacity-50 inline-flex items-center gap-2">
                  <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                  </svg>
                  Modifier
                </button>
                <button
                  type="button"
                  @click="confirmAndDeleteLesson(selectedLesson)"
                  :disabled="saving"
                  class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors disabled:opacity-50 inline-flex items-center gap-2">
                  <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                  </svg>
                  Supprimer
                </button>
              </template>
              <div v-else class="flex flex-wrap items-center gap-2">
                <button
                  type="button"
                  class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors disabled:opacity-50 inline-flex items-center gap-2"
                  :disabled="saving || releasingRecurringSlotId === selectedLesson.recurring_slot_id"
                  @click="handleReleaseRecurringFromModal(selectedLesson)"
                >
                  <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                  </svg>
                  Libérer la série
                </button>
                <span class="text-xs text-violet-700">
                  ou
                  <NuxtLink to="/club/recurring-slots" class="underline font-medium" @click="closeLessonModal">liste des récurrences</NuxtLink>
                </span>
              </div>
              <button
                type="button"
                @click="closeLessonModal"
                class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors sm:ml-auto">
                Fermer
              </button>
            </div>
          </div>
        </div>
      </div>
      
      <!-- Fiche élève complète (infos, abonnements, planning, historique) par-dessus le planning -->
      <StudentPanel
        :student-id="studentPanelId"
        :tab="studentPanelTab"
        @update:tab="studentPanelTab = $event"
        @updated="refreshPlanningData()"
        @close="studentPanelId = null"
      />

      <PlanningParticipantInfoModal
        :show="showParticipantInfoModal"
        :type="participantInfoType"
        :participant-id="participantInfoId"
        :fallback-name="participantInfoName"
        @close="closeParticipantInfoModal"
      />

      <!-- Modale Historique complet -->
      <ClosureDayConfirmModal
        :show="closureConfirm !== null"
        :action="closureConfirm?.action ?? 'close'"
        :date-label="closureConfirm?.dateLabel ?? ''"
        :message="closureConfirm?.message ?? ''"
        :submitting="closureSaving"
        :error-message="closureConfirm?.error ?? ''"
        @confirm="onClosureConfirm"
        @cancel="closureConfirm = null"
      />

      <BroadcastDayMessageModal
        :show="showBroadcastModal"
        :date-label="formatDateFull(selectedDate)"
        :teachers="dayBroadcastRecipients.teachers"
        :students="dayBroadcastRecipients.students"
        @close="showBroadcastModal = false"
      />

      <LessonsHistoryModal
        :show="showHistoryModal"
        :teachers="teachers"
        :students="students"
        @close="showHistoryModal = false"
        @view-lesson="handleViewLessonFromHistory"
        @edit-lesson="handleEditLessonFromHistory"
      />

      <!-- Modale Création de Cours -->
      <CreateLessonModal
        :show="showCreateLessonModal"
        :form="lessonForm"
        :requested-time="createLessonRequestedTime"
        :selected-slot="selectedSlotForLesson"
        :teachers="teachers"
        :students="students"
        :course-types="filteredCourseTypes"
        :available-days="availableDaysOfWeek"
        :saving="saving"
        :editing-lesson="editingLesson"
        :open-slots="openSlots"
        @close="closeCreateLessonModal"
        @submit="createLesson"
      />

      <LessonScheduleConflictModal
        :show="showScheduleConflictModal"
        :payload="scheduleConflictPayload"
        @close="closeScheduleConflictModal"
        @edit-lesson="onScheduleConflictEditLesson"
        @cancel-lesson="onScheduleConflictCancelLesson"
        @release-recurring="onScheduleConflictReleaseRecurring"
        @apply-planning-alternative="onApplyPlanningAlternative"
      />

      <!-- Modale de confirmation pour la portée de la modification -->
      <div v-if="showUpdateScopeModal" class="fixed inset-0 z-[60] overflow-y-auto">
        <div class="flex items-center justify-center min-h-screen px-4 py-12">
          <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity" @click="showUpdateScopeModal = false"></div>
          
          <div class="relative bg-white rounded-lg shadow-xl max-w-md w-full p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">
              Appliquer ce changement uniquement à ce cours ou à tous les cours suivants de cet abonnement ?
            </h3>
            
            <div v-if="futureLessonsCount > 0" class="bg-blue-50 border border-blue-200 rounded-lg p-3 mb-4">
              <p class="text-sm text-blue-800">
                <strong>{{ futureLessonsCount }}</strong> cours futur(s) seront affectés si vous choisissez "Tous les cours suivants".
              </p>
              <p v-if="pendingTeacherChange" class="text-sm text-amber-800 mt-2">
                Changement de moniteur : les occurrences déjà affectées à un autre moniteur seront
                <strong>conservées</strong> sauf si vous forcez ci-dessous.
              </p>
              <label
                v-if="pendingTeacherChange"
                class="mt-3 flex items-start gap-2 text-sm text-gray-700 cursor-pointer"
              >
                <input
                  v-model="forceTeacherOnExceptions"
                  type="checkbox"
                  class="mt-1 rounded border-gray-300 text-red-600 focus:ring-red-500"
                >
                <span>
                  Forcer aussi les exceptions (écraser les moniteurs déjà différents)
                </span>
              </label>
            </div>
            
            <div v-else-if="futureLessonsCount === 0 && showUpdateScopeModal" class="bg-yellow-50 border border-yellow-200 rounded-lg p-3 mb-4">
              <p class="text-sm text-yellow-800">
                Aucun cours futur trouvé pour cet abonnement.
              </p>
            </div>
            
            <p v-if="saving" class="mb-4 text-sm text-blue-600 flex items-center gap-2">
              <span class="inline-block w-4 h-4 border-2 border-blue-600 border-t-transparent rounded-full animate-spin"></span>
              Modification et génération des occurrences en cours…
            </p>
            <div class="flex flex-col gap-3 mb-6">
              <button
                @click="confirmUpdateSingleLesson"
                :disabled="saving"
                class="flex items-center justify-between p-4 border-2 border-gray-300 rounded-lg hover:border-blue-500 hover:bg-blue-50 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
              >
                <div class="font-semibold">Ce cours uniquement</div>
                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
              </button>
              
              <button
                @click="confirmUpdateAllFutureLessons"
                :disabled="futureLessonsCount === 0 || saving"
                :class="[
                  'flex items-center justify-between p-4 border-2 rounded-lg transition-colors',
                  futureLessonsCount > 0 && !saving
                    ? 'border-green-300 hover:border-green-500 hover:bg-green-50'
                    : 'border-gray-200 bg-gray-50 cursor-not-allowed'
                ]"
              >
                <div>
                  <div class="font-semibold">Tous les cours suivants</div>
                  <div class="text-sm mt-1" :class="futureLessonsCount > 0 ? 'text-green-700' : 'text-gray-400'">
                    {{ futureLessonsCount > 0 ? `Modifier ce cours et ${futureLessonsCount} cours futur(s)` : 'Aucun cours futur à modifier' }}
                  </div>
                </div>
                <svg 
                  v-if="futureLessonsCount > 0"
                  class="w-5 h-5 text-green-500" 
                  fill="none" 
                  stroke="currentColor" 
                  viewBox="0 0 24 24"
                >
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
              </button>
            </div>
            
            <div class="flex justify-end">
              <button
                @click="showUpdateScopeModal = false"
                class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors"
              >
                Annuler
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Modale de confirmation de suppression -->
      <div 
        v-if="showDeleteScopeModal" 
        class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50"
        @click.self="closeDeleteModal"
      >
        <div class="bg-white rounded-lg max-w-lg w-full mx-4 p-6 max-h-[90vh] overflow-y-auto">
          <template v-if="deleteModalStep === 'select'">
            <h3 class="text-xl font-bold text-gray-900 mb-2">
              Choisir les cours à {{ pendingDeleteAction === 'delete' ? 'supprimer' : 'annuler' }}
            </h3>
            <p class="text-sm text-gray-600 mb-4">
              Plusieurs séances seraient impactées. Cochez uniquement celles à traiter.
            </p>
            <div
              v-if="siblingWarningsForDelete.length > 0"
              class="bg-amber-50 border border-amber-200 rounded-lg p-3 mb-4 text-sm text-amber-900"
            >
              <strong>Abonnement familial :</strong>
              d'autres cours le même jour pour d'autres élèves (non cochés par défaut).
            </div>
            <ul class="space-y-2 mb-4 max-h-64 overflow-y-auto border border-gray-200 rounded-lg p-2">
              <li
                v-for="item in affectedLessonsForDelete"
                :key="item.id"
                class="flex items-start gap-2 p-2 rounded hover:bg-gray-50"
              >
                <input
                  :id="`del-lesson-${item.id}`"
                  v-model="selectedDeletionLessonIds"
                  type="checkbox"
                  :value="item.id"
                  class="mt-1 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                />
                <label :for="`del-lesson-${item.id}`" class="text-sm cursor-pointer flex-1">
                  <span class="font-medium text-gray-900">{{ item.student_name }}</span>
                  <span class="text-gray-600"> — {{ formatDateFull(new Date(item.start_time)) }}</span>
                  <span class="text-gray-500"> {{ formatLessonTime(item.start_time) }}</span>
                  <span class="ml-1 inline-flex px-1.5 py-0.5 rounded text-xs" :class="getStatusBadgeClass(item.status)">{{ getStatusLabel(item.status) }}</span>
                </label>
              </li>
            </ul>
            <div class="flex justify-end gap-2 mb-4">
              <button type="button" class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50" @click="deleteModalStep = 'scope'">Retour</button>
              <button type="button" class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 disabled:opacity-50" :disabled="selectedDeletionLessonIds.length === 0" @click="confirmSelectedDeletion">
                Confirmer ({{ selectedDeletionLessonIds.length }})
              </button>
            </div>
          </template>
          <template v-else>
          <h3 class="text-xl font-bold text-gray-900 mb-4">
            Confirmer la suppression
          </h3>
          
          <div v-if="lessonToDelete" class="mb-4">
            <p class="text-sm text-gray-600 mb-2">
              <strong>Élève:</strong> {{ getLessonStudents(lessonToDelete) }}
            </p>
            <p class="text-sm text-gray-600 mb-2">
              <strong>Date:</strong> {{ formatDateFull(new Date(lessonToDelete.start_time)) }}
            </p>
            <p class="text-sm text-gray-600 mb-2">
              <strong>Heure:</strong> {{ formatLessonTime(lessonToDelete.start_time) }}
            </p>
            <p class="text-sm text-gray-600 mb-2">
              <strong>Type:</strong> {{ lessonToDelete.course_type?.name || 'Non défini' }}
            </p>
            <p v-if="lessonToDelete.status === 'cancelled'" class="text-sm text-red-600 mb-2 font-semibold">
              <strong>Statut:</strong> ⚠️ Ce cours est déjà annulé
            </p>
            <p
              v-else-if="lessonToDelete.deleted_at"
              class="text-sm text-orange-700 mb-2 font-semibold"
            >
              <strong>Statut:</strong> ⚠️ Ce cours est déjà archivé (conservé au planning pour audit)
            </p>
          </div>
          
          <div v-if="futureLessonsCountForDelete > 0" class="bg-blue-50 border border-blue-200 rounded-lg p-3 mb-4">
            <p class="text-sm text-blue-800">
              <strong>{{ futureLessonsCountForDelete }}</strong> cours futur(s) seront également {{ lessonToDelete?.status === 'cancelled' ? 'supprimés' : 'traités' }} si vous choisissez "Toutes les séances futures".
            </p>
          </div>
          
          <div v-else-if="futureLessonsCountForDelete === 0 && lessonToDelete?.subscription_instances && lessonToDelete.subscription_instances.length > 0 && lessonToDelete.status !== 'cancelled' && !lessonToDelete.deleted_at" class="bg-yellow-50 border border-yellow-200 rounded-lg p-3 mb-4">
            <p class="text-sm text-yellow-800">
              Aucun cours futur trouvé pour cet abonnement.
            </p>
          </div>
          
          <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-2">
              Raison de la suppression (optionnel)
            </label>
            <textarea
              v-model="deleteReason"
              rows="3"
              class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
              placeholder="Ex: Créneau libéré, changement d'horaire..."
            ></textarea>
          </div>
          
          <div class="mb-4">
            <div class="text-sm font-medium text-gray-700 mb-3">Action à effectuer :</div>

            <!-- Placeholder série : cette occurrence / tous les futurs -->
            <template v-if="lessonToDelete?.is_recurring_placeholder">
              <div class="mb-4 p-3 bg-gray-50 rounded-lg border border-gray-200">
                <div class="font-semibold text-gray-900 mb-1">Cette occurrence uniquement</div>
                <p class="text-xs text-gray-600 mb-2">Retire cette occurrence du planning. La série continue les semaines suivantes.</p>
                <button
                  type="button"
                  @click="executePlaceholderRelease('single')"
                  class="w-full flex items-center justify-center gap-2 px-3 py-2 border-2 border-red-300 rounded-lg hover:border-red-500 hover:bg-red-50 transition-colors"
                >
                  <span class="text-sm font-medium text-red-700">Retirer ce jour</span>
                </button>
              </div>
              <div class="p-3 rounded-lg border mb-4 bg-red-50 border-red-200">
                <div class="font-semibold text-gray-900 mb-1">Cette occurrence et toutes les futures</div>
                <p class="text-xs text-gray-600 mb-2">Termine la série à partir de ce jour (même élève / enseignant) et supprime les cours futurs liés.</p>
                <button
                  type="button"
                  @click="executePlaceholderRelease('all_future')"
                  class="w-full flex items-center justify-center gap-2 px-3 py-2 border-2 border-red-300 rounded-lg hover:border-red-500 hover:bg-red-50 transition-colors"
                >
                  <span class="text-sm font-medium text-red-700">Terminer la série ici</span>
                </button>
              </div>
            </template>

            <template v-else>
            <!-- Option 1: Cette séance uniquement -->
            <div class="mb-4 p-3 bg-gray-50 rounded-lg border border-gray-200">
              <div class="font-semibold text-gray-900 mb-2">Cette séance uniquement</div>
              <div class="flex gap-2">
                <button
                  v-if="!lessonToDelete?.deleted_at"
                  @click="confirmDeleteSingleLesson('cancel')"
                  class="flex-1 flex items-center justify-center gap-2 px-3 py-2 border-2 border-orange-300 rounded-lg hover:border-orange-500 hover:bg-orange-50 transition-colors"
                >
                  <svg class="w-4 h-4 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                  </svg>
                  <span class="text-sm font-medium text-orange-700">Annuler</span>
                </button>
                <button
                  @click="confirmDeleteSingleLesson('delete')"
                  class="flex-1 flex items-center justify-center gap-2 px-3 py-2 border-2 border-red-300 rounded-lg hover:border-red-500 hover:bg-red-50 transition-colors"
                >
                  <svg class="w-4 h-4 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                  </svg>
                  <span class="text-sm font-medium text-red-700">{{ lessonToDelete?.deleted_at ? 'Supprimer définitivement' : 'Supprimer définitivement' }}</span>
                </button>
              </div>
            </div>
            
            <!-- Option 2: Toutes les séances futures (toujours afficher si abonnement lié) -->
            <div v-if="lessonToDelete?.subscription_instances && lessonToDelete.subscription_instances.length > 0" class="p-3 rounded-lg border mb-4" 
                 :class="lessonToDelete?.status === 'cancelled' || lessonToDelete?.deleted_at ? 'bg-orange-50 border-orange-200' : 'bg-red-50 border-red-200'">
              <div class="font-semibold text-gray-900 mb-2">
                Toutes les séances futures 
                <span v-if="futureLessonsCountForDelete > 0">({{ futureLessonsCountForDelete }} séance(s))</span>
                <span v-else class="text-gray-500 text-sm font-normal">(aucune détectée)</span>
              </div>
              <div class="text-xs mb-2" 
                   :class="lessonToDelete?.status === 'cancelled' || lessonToDelete?.deleted_at ? 'text-orange-700' : 'text-gray-600'">
                <template v-if="futureLessonsCountForDelete > 0">
                  <template v-if="lessonToDelete?.status === 'cancelled'">
                    Cette séance annulée et {{ futureLessonsCountForDelete }} séance(s) future(s) également annulée(s) liée(s) au même élève, enseignant, créneau et abonnement
                  </template>
                  <template v-else>
                    Cette séance et {{ futureLessonsCountForDelete }} séance(s) future(s) liée(s) au même élève, enseignant, créneau et abonnement
                  </template>
                </template>
                <template v-else>
                  <template v-if="lessonToDelete?.status === 'cancelled'">
                    Cette séance annulée et toutes les séances futures (s'il y en a) liées au même élève, enseignant, créneau et abonnement seront supprimées définitivement
                  </template>
                  <template v-else>
                    Cette séance et toutes les séances futures (s'il y en a) liées au même élève, enseignant, créneau et abonnement
                  </template>
                </template>
              </div>
              <div class="flex gap-2">
                <button
                  v-if="!lessonToDelete?.deleted_at"
                  @click="confirmDeleteAllFutureLessons('cancel')"
                  class="flex-1 flex items-center justify-center gap-2 px-3 py-2 border-2 border-orange-300 rounded-lg hover:border-orange-500 hover:bg-orange-50 transition-colors"
                >
                  <svg class="w-4 h-4 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                  </svg>
                  <span class="text-sm font-medium text-orange-700">Annuler</span>
                </button>
                <button
                  @click="confirmDeleteAllFutureLessons('delete')"
                  class="flex-1 flex items-center justify-center gap-2 px-3 py-2 border-2 border-red-300 rounded-lg hover:border-red-500 hover:bg-red-50 transition-colors"
                >
                  <svg class="w-4 h-4 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                  </svg>
                  <span class="text-sm font-medium text-red-700">{{ lessonToDelete?.deleted_at ? 'Traiter les futurs (cette séance déjà archivée)' : 'Supprimer définitivement' }}</span>
                </button>
              </div>
            </div>
            </template>
          </div>
          
          <div class="flex justify-end gap-2">
            <button
              @click="closeDeleteModal"
              class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors"
            >
              Annuler
            </button>
          </div>
          </template>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted, computed, watch, nextTick } from 'vue'
import SlotsList from '~/components/planning/SlotsList.vue'
import {
  ymdInRange,
  parseYmd,
  subscriptionRecurringSlotFiresOnDate,
  isLessonLikeRecurringSlot,
} from '~/utils/subscriptionRecurringSlot'
import {
  addCalendarMonths,
  addMonthsForSlotWeekday,
  getClubPlanningInitialRange,
  getClubPlanningLoadRangeAround,
  getClubPlanningMaxDate,
  getClubPlanningMinDate,
  getDefaultDateForSlotDay,
  getMonthBounds,
  getQuarterBounds,
  isDateWithinClubPlanningRange,
} from '~/composables/planning/useDateHelpers'
import {
  resolveClosureToggleDecision,
  buildClosureConfirmationMessage,
  buildClosureAbortMessage,
  buildClosurePostPayload,
  buildReopenConfirmationMessage,
  buildReopenPostPayload,
  parseClosureConflict,
  type ClosureConfirmation,
  type ClosureImpact,
} from '~/composables/planning/useClosureDayGuard'
import PlanningSlotKanbanView from '~/components/planning/PlanningSlotKanbanView.vue'
import {
  getCancellationSubscriptionImpact,
  getCancellationSubscriptionImpactClass,
} from '~/composables/useCancellationLabels'
import type { KanbanLessonCard } from '~/components/planning/PlanningSlotKanbanView.vue'

const route = useRoute()
const router = useRouter()
import DisciplinesList from '~/components/planning/DisciplinesList.vue'
import CreateLessonModal from '~/components/planning/CreateLessonModal.vue'
import LessonScheduleConflictModal from '~/components/planning/LessonScheduleConflictModal.vue'
import type { ScheduleConflictPayload, PlanningAdviceAlternative } from '~/components/planning/LessonScheduleConflictModal.vue'
import {
  anomaliesRequireAttention,
  buildRecurringPlaceholder as buildRecurringPlaceholderPure,
  buildTimeSlotAvailability,
  classifyOccurrence,
  computeRecurringPlaceholders,
  findInactiveLessonFreeingOccurrence,
  isInactivePlanningLesson,
  lessonMaterializesRecurringOnDate as lessonMaterializesRecurringOnDatePure,
  placeholderKey,
  type PlanningAnomaly,
  type TimeSlotAvailability,
} from '~/composables/planning/usePlanningPlaceholders'
import PlanningTimeSlotHeader from '~/components/planning/PlanningTimeSlotHeader.vue'
import PlanningSlotAnomaliesDrawer from '~/components/planning/PlanningSlotAnomaliesDrawer.vue'
import PlanningCompactionPanel from '~/components/planning/PlanningCompactionPanel.vue'
import type { AnomalyDrawerEntry } from '~/components/planning/PlanningSlotAnomaliesDrawer.vue'
import PlanningDayAnomalyBar from '~/components/planning/PlanningDayAnomalyBar.vue'
import type { AnomalyFilter } from '~/components/planning/PlanningDayAnomalyBar.vue'
import LessonsHistoryModal from '~/components/planning/LessonsHistoryModal.vue'
import PlanningParticipantInfoModal from '~/components/planning/PlanningParticipantInfoModal.vue'
import StudentPanel, { type StudentPanelTab } from '~/components/club/StudentPanel.vue'
import BroadcastDayMessageModal from '~/components/planning/BroadcastDayMessageModal.vue'
import ClosureDayConfirmModal from '~/components/planning/ClosureDayConfirmModal.vue'
import {
  resolveLessonPrimaryStudentId,
  resolveLessonTeacherId,
  participantDisplayNameFromStudent,
  participantDisplayNameFromTeacher,
  formatLessonStudentsLabel,
  resolveStudentDisplayName,
} from '~/composables/planning/usePlanningParticipant'
import {
  buildLessonsByLocalDate,
  filterLessonsForOpenSlot,
  lessonHasActiveSubscriptionBadge,
  toLocalYmd,
} from '~/composables/planning/usePlanningLessonIndex'
import {
  calendarPeriodOverlapsPlanningWindow,
  groupLessonsByYmdForSlot,
  listSlotOccurrenceDates,
  pickOpenSlotForCalendarDay,
  pruneYmdListToRange,
  unionLoadedDateRange,
} from '~/composables/planning/usePlanningCalendar'
import {
  createRefreshEpoch,
  planningRefreshRange,
  replaceLessonsInRange,
  upsertById,
} from '~/composables/planning/usePlanningDataMerge'

// Composable pour les toasts
const { success, error: showError, warning } = useToast()
const nuxtApp = useNuxtApp()

function getApiClient() {
  const api = (nuxtApp as any)?.$api
  if (!api) {
    throw new Error("Client API indisponible ($api). Vérifiez le plugin frontend/plugins/api.client.ts.")
  }
  return api
}

/** Logs planning uniquement en dev (évite le coût console en prod). */
function planningDevLog(...args: unknown[]) {
  if (import.meta.dev) {
    // eslint-disable-next-line no-console
    ;(console as Console).log(...args)
  }
}


definePageMeta({
  middleware: ['auth']
})

// Types
interface Discipline {
  id: number
  activity_type_id: number
  name: string
  description: string | null
  slug: string
  is_active: boolean
}

interface DisciplineSettings {
  duration: number
  price: number
  min_participants: number
  max_participants: number
  notes: string
}

interface ClubDiscipline extends Discipline {
  settings: DisciplineSettings
}

interface CourseType {
  id: number
  name: string
  description: string | null
  discipline_id: number | null
  is_individual: boolean
  max_participants: number | null
  is_active: boolean
  duration?: number
  duration_minutes?: number
  price?: number
}

interface OpenSlot {
  id: number
  club_id: number
  day_of_week: number
  start_time: string
  end_time: string
  discipline_id: number | null
  discipline?: Discipline
  max_capacity: number | null
  max_slots: number | null
  duration: number | null
  price: number | null
  is_active: boolean
  course_types?: CourseType[]
}

interface Lesson {
  id: number
  student_id?: number | null
  teacher_id?: number | null
  start_time: string // DateTime ISO string
  end_time: string   // DateTime ISO string
  status: string
  price: number
  teacher?: {
    id: number
    user?: {
      name?: string | null
    } | null
  }
  student?: {
    id: number
    first_name?: string | null
    last_name?: string | null
    name?: string | null
    phone?: string | null
    user?: {
      name?: string | null
      phone?: string | null
    } | null
    subscription_instances?: any[]
  } | null
  students?: Array<{
    id: number
    first_name?: string | null
    last_name?: string | null
    name?: string | null
    phone?: string | null
    user?: {
      name?: string | null
      phone?: string | null
    } | null
    subscription_instances?: any[]
  }>
  course_type?: CourseType
  location?: any
  notes?: string
  cancelled_at?: string | null
  cancelled_by_user_id?: number | null
  cancelled_by_role?: string | null
  cancelled_by_user?: { id?: number; name?: string | null } | null
  deleted_at?: string | null
  /** Entrée virtuelle : réservation récurrente sans cours matérialisé ce jour */
  is_recurring_placeholder?: boolean
  recurring_slot_id?: number
  /** YYYY-MM-DD de l’occurrence (évite les décalages TZ via Date.parse) */
  occurrence_date?: string
  /** Lien pivot si le cours a été généré depuis un créneau récurrent (API) */
  lesson_recurring_slot?: { id?: number; recurring_slot_id?: number } | null
  subscription_instances?: any[]
}

// State
const loading = ref(true)
const error = ref<string | null>(null)
const clubDisciplines = ref<ClubDiscipline[]>([])
const openSlots = ref<OpenSlot[]>([])
const lessons = ref<Lesson[]>([])
/** Créneaux récurrents (abonnements) — pour afficher les réservations sans ligne `lessons` */
const clubRecurringSlots = ref<any[]>([])
const slotsListRef = ref<{ open?: () => void } | null>(null)
/** Libération API en cours (évite double clic) */
const releasingRecurringSlotId = ref<number | null>(null)
const materializingRecurringSlotId = ref<number | null>(null)
/** Affichage des cours programmés : grille de cartes ou tableau par plage horaire */
const planningLessonsDisplayMode = ref<'cards' | 'list'>('cards')
/** Vue calendrier : détail jour (créneau) | mois | trimestre */
const planningCalendarMode = ref<'day' | 'month' | 'quarter'>('day')
/** Ancre de navigation pour les vues mois / trimestre */
const calendarAnchorDate = ref<Date>(new Date())
const calendarRangeLoading = ref(false)
/** Ne garder que les plages horaires avec place(s) libre(s) et/ou série sans cours / annulation */
const showOnlyAvailablePlages = ref(false)
const showSlotModal = ref(false)
const editingSlot = ref<OpenSlot | null>(null)
const saving = ref(false)
const showLessonModal = ref(false)
const selectedLesson = ref<Lesson | null>(null)
const showCreateLessonModal = ref(false)
/** Heure demandée à l'ouverture (clic sur une plage) — transmise à la modale pour éviter toute course avec les watchers. */
const createLessonRequestedTime = ref<string | null>(null)
/** Conflit 422 à la création (récurrence / disponibilités) — détail + actions */
const showScheduleConflictModal = ref(false)
const scheduleConflictPayload = ref<ScheduleConflictPayload | null>(null)
/** D'où vient le conflit : « Appliquer au formulaire » doit rouvrir la bonne modale. */
const scheduleConflictContext = ref<'create' | 'update'>('create')

/**
 * Ouvre la fenêtre de résolution si la réponse porte des conflits.
 * Renvoie false quand il n'y a rien à résoudre : l'appelant affiche alors son erreur.
 */
function openScheduleConflictFrom(
  data: any,
  fallbackMessage: string,
  context: 'create' | 'update',
): boolean {
  const conflicts = data?.conflicts
  if (!Array.isArray(conflicts) || conflicts.length === 0) {
    return false
  }

  scheduleConflictPayload.value = {
    message: typeof data?.message === 'string' ? data.message : fallbackMessage,
    hint: typeof data?.hint === 'string' ? data.hint : null,
    conflicts: conflicts as Record<string, unknown>[],
    planning_advice:
      data?.planning_advice && typeof data.planning_advice === 'object'
        ? (data.planning_advice as Record<string, unknown>)
        : null,
  }
  scheduleConflictContext.value = context
  showScheduleConflictModal.value = true

  warning(
    context === 'create'
      ? 'Conflit de planification : corrigez la cause dans la fenêtre, puis réessayez la création.'
      : 'Conflit de planification : corrigez la cause dans la fenêtre, puis réessayez la modification.',
    'Conflit',
  )

  return true
}
const showHistoryModal = ref(false)
const showBroadcastModal = ref(false)
const showParticipantInfoModal = ref(false)
/** Fiche élève (panneau latéral) ouverte depuis un cours ou un trou de série. */
const studentPanelId = ref<number | null>(null)
const studentPanelTab = ref<StudentPanelTab>('abonnements')
const participantInfoType = ref<'student' | 'teacher'>('student')
const participantInfoId = ref<number | null>(null)
const participantInfoName = ref('')
const selectedSlotForLesson = ref<OpenSlot | null>(null)
const selectedSlot = ref<OpenSlot | null>(null) // Créneau sélectionné pour filtrage
const selectedDate = ref<Date | null>(null) // Date sélectionnée pour filtrage des cours
const selectedDateInput = ref<string>('') // Input date (format YYYY-MM-DD)
// Lien du mail de 18:00 (?date=…&proposition=1) : ouvrir la proposition de planning du jour.
const openCompactionFromLink = ref(false)
/** Dates YYYY-MM-DD marquées comme jour de fermeture (API /club/closure-days) */
const closureDates = ref<string[]>([])

/** Filtre de famille d'anomalie (barre de jour) et état global du tiroir. */
const anomalyFilter = ref<AnomalyFilter>('all')
const anomalyDrawerOpenByTimeKey = ref<Record<string, boolean>>({})
/** Codes d'anomalie structurelle par série, chargés paresseusement (GET /club/recurring-slots/diagnostics). */
const recurringSlotIssueCodes = ref<Map<number, string[]>>(new Map())
const recurringDiagnosticsLoaded = ref(false)
const recurringDiagnosticsLoading = ref(false)
const closureSaving = ref(false)
/** Demande de congés en attente de confirmation (mot de passe ou 2FA). */
const closureConfirm = ref<{
  ymd: string
  dateLabel: string
  action: 'close' | 'open'
  impact: ClosureImpact | null
  message: string
  error: string
} | null>(null)
/** Les cours de la plage n'ont pas pu être chargés : le planning affiché est incomplet. */
const lessonsLoadFailed = ref(false)
/** Échec du chargement des séries récurrentes : les élèves des trous peuvent manquer. */
const recurringSlotsLoadFailed = ref(false)
const planningLoadFailed = computed(() => lessonsLoadFailed.value || recurringSlotsLoadFailed.value)
/** Une réponse partie avant le dernier rafraîchissement complet est ignorée. */
const planningRefreshEpoch = createRefreshEpoch()
const teachers = ref<any[]>([])
const students = ref<any[]>([])

async function changeSlot() {
  slotsListRef.value?.open?.()
  await nextTick()
  if (typeof document !== 'undefined') {
    document
      .getElementById('open-slots-section')
      ?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
}
const courseTypes = ref<any[]>([])
const editingLesson = ref<Lesson | null>(null) // Cours en cours d'édition
const lessonForm = ref({
  teacher_id: null as number | null,
  student_id: null as number | null,
  course_type_id: null as number | null,
  date: '',
  time: '',
  start_time: '',
  duration: 60,
  price: 0,
  notes: '',
  // Champs pour les commissions
  est_legacy: false as boolean | null, // Par défaut DCL (false)
  // Déduction d'abonnement (par défaut true)
  deduct_from_subscription: true as boolean | null,
  force_subscription_override: false,
  // Défaut : chaque semaine si déduction abo (aligné ouverture modale)
  recurring_interval: 1,
  change_recurring_interval: false,
  // Portée de la mise à jour (pour les récurrences)
  update_scope: 'single' as 'single' | 'all_future'
})
const availableDaysOfWeek = ref<number[]>([]) // Jours de la semaine où il y a des créneaux

// Variables pour la modale de confirmation de modification
const showUpdateScopeModal = ref(false)
const futureLessonsCount = ref(0)
const forceTeacherOnExceptions = ref(false)
const pendingTeacherChange = ref(false)
const pendingUpdatePayload = ref<any>(null)
const originalLessonTime = ref<{ date: string; time: string } | null>(null)
const originalTeacherId = ref<number | null>(null)

// Variables pour la modale de confirmation de suppression
const showDeleteScopeModal = ref(false)
const deleteModalStep = ref<'scope' | 'select'>('scope')
const futureLessonsCountForDelete = ref(0)
const lessonToDelete = ref<Lesson | null>(null)
const deleteReason = ref<string>('')
const affectedLessonsForDelete = ref<Array<{
  id: number
  start_time: string
  student_name: string
  status: string
}>>([])
const siblingWarningsForDelete = ref<Array<{
  id: number
  start_time: string
  student_name: string
  status: string
}>>([])
const selectedDeletionLessonIds = ref<number[]>([])
const pendingDeleteScope = ref<'single' | 'all_future'>('single')
const pendingDeleteAction = ref<'cancel' | 'delete'>('delete')

const slotForm = ref({
  day_of_week: 1,
      start_time: '09:00',
      end_time: '10:00',
  discipline_id: null as number | null,
      duration: 60,
  price: 0,
  max_capacity: 1,
  max_slots: 1,
  is_active: true
})

// Computed : Disciplines actives filtrées pour n'afficher que celles avec des types de cours individuels
const activeDisciplines = computed(() => {
  const active = clubDisciplines.value.filter(d => d.is_active)
  
  // Si on a chargé les types de cours, filtrer pour n'afficher que les disciplines
  // qui ont au moins un type de cours individuel
  if (courseTypes.value.length > 0) {
    return active.filter(discipline => {
      // Trouver les types de cours qui correspondent à cette discipline et qui sont individuels
      const individualTypes = courseTypes.value.filter(ct => 
        ct.discipline_id === discipline.id && ct.is_individual === true
      )
      
      // Garder la discipline seulement si elle a au moins un type individuel
      return individualTypes.length > 0
    })
  }
  
  // Si pas de types de cours chargés, retourner toutes les disciplines actives
  return active
})

// Cours avec certificat médical en attente (chargés via API dédiée : GET /club/lessons/pending-certificates)
const pendingCertificateLessons = ref<any[]>([])

// Élèves concernés = ceux ayant déposé le certificat (soumis par), pas forcément le student_id du cours
const pendingCertificateStudents = computed(() => {
  const seen = new Set<number>()
  const list: { id: number; name: string }[] = []
  for (const lesson of pendingCertificateLessons.value) {
    const s = lesson.cancellation_certificate_submitted_by_student ?? lesson.student
    const id = s?.id ?? lesson.cancellation_certificate_submitted_by_student_id ?? lesson.student_id
    if (id && !seen.has(id)) {
      seen.add(id)
      const name = (s?.user?.name ?? [s?.first_name, s?.last_name].filter(Boolean).join(' ')) || 'Élève'
      list.push({ id, name: name.trim() || 'Élève' })
    }
  }
  return list
})

/** Index O(1) par jour local — évite de rescanner toute la fenêtre 8 sem. à chaque filtre. */
const lessonsByLocalDate = computed(() => buildLessonsByLocalDate(lessons.value))

const isKanbanCalendarMode = computed(
  () => planningCalendarMode.value === 'month' || planningCalendarMode.value === 'quarter',
)

const kanbanPeriodBounds = computed(() => {
  if (!isKanbanCalendarMode.value) return null
  return planningCalendarMode.value === 'quarter'
    ? getQuarterBounds(calendarAnchorDate.value)
    : getMonthBounds(calendarAnchorDate.value)
})

const kanbanOccurrenceYmds = computed(() => {
  if (!isKanbanCalendarMode.value || !selectedSlot.value || !kanbanPeriodBounds.value) {
    return [] as string[]
  }
  return listSlotOccurrenceDates(kanbanPeriodBounds.value, selectedSlot.value.day_of_week)
})

const kanbanLessonsByYmd = computed(() => {
  if (!isKanbanCalendarMode.value || !selectedSlot.value) return {} as Record<string, Lesson[]>
  return groupLessonsByYmdForSlot(
    kanbanOccurrenceYmds.value,
    lessonsByLocalDate.value,
    selectedSlot.value,
    formatTime,
    { includeCancelled: false, includePlaceholders: true },
  )
})

const closureDateSet = computed(() => new Set(closureDates.value))

/** Enrichit student depuis la liste club si le payload n’a pas de nom affichable. */
function resolveKanbanStudentName(lesson: Lesson): KanbanLessonCard['student'] {
  if (lesson.student && resolveStudentDisplayName(lesson.student) != null) {
    return lesson.student
  }
  if (!lesson.student_id) return lesson.student ?? null
  const found = students.value.find((s: { id: number }) => s.id === lesson.student_id)
  if (!found || resolveStudentDisplayName(found) == null) return lesson.student ?? null
  return {
    id: found.id,
    first_name: found.first_name,
    last_name: found.last_name,
    name: found.name,
    user: found.user ?? null,
  }
}

const kanbanColumns = computed(() => {
  if (!isKanbanCalendarMode.value) return [] as Array<{
    ymd: string
    label: string
    isClosure: boolean
    lessons: KanbanLessonCard[]
  }>
  return kanbanOccurrenceYmds.value.map((ymd) => {
    const d = new Date(`${ymd}T12:00:00`)
    const label = d.toLocaleDateString('fr-FR', {
      weekday: 'short',
      day: 'numeric',
      month: 'short',
    })
    const dayLessons = (kanbanLessonsByYmd.value[ymd] ?? []).map((lesson) => ({
      ...lesson,
      student: resolveKanbanStudentName(lesson),
    })) as KanbanLessonCard[]
    return {
      ymd,
      label,
      isClosure: closureDateSet.value.has(ymd),
      lessons: dayLessons,
    }
  })
})

const kanbanMonthTitle = computed(() =>
  new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' }).format(calendarAnchorDate.value),
)

const kanbanQuarterTitle = computed(() => {
  const q = Math.floor(calendarAnchorDate.value.getMonth() / 3) + 1
  return `T${q} ${calendarAnchorDate.value.getFullYear()}`
})

const kanbanSlotLabel = computed(() => {
  if (!selectedSlot.value) return ''
  const s = selectedSlot.value
  return `${getDayName(s.day_of_week)} • ${formatTime(s.start_time)} – ${formatTime(s.end_time)}${s.discipline?.name ? ` • ${s.discipline.name}` : ''}`
})

// Cours filtrés par créneau sélectionné ET par date
const filteredLessons = computed(() => {
  if (!selectedSlot.value) {
    // Sans créneau, ne rien rendre (évite une page gigantesque sur toute la plage chargée).
    return []
  }

  const slot = selectedSlot.value
  const candidates = selectedDate.value
    ? (lessonsByLocalDate.value.get(toLocalYmd(selectedDate.value)) ?? [])
    : lessons.value

  return filterLessonsForOpenSlot(candidates, slot, formatTime)
})

/**
 * Participants (enseignants + élèves) ayant un cours ou une série récurrente active le jour sélectionné,
 * tous créneaux/disciplines confondus. Exclut les cours annulés et les séries libérées par annulation ce jour.
 * Alimente le message collectif (ex. annulation chaleur).
 */
const dayBroadcastRecipients = computed(() => {
  const teachersMap = new Map<number, string>()
  const studentsMap = new Map<number, string>()

  if (!selectedDate.value) {
    return { teachers: [], students: [] }
  }

  const selStr = toLocalYmd(selectedDate.value)
  const selDow = selectedDate.value.getDay()

  const addLessonParticipants = (lesson: Lesson) => {
    const teacherId = resolveLessonTeacherId(lesson)
    if (teacherId != null && !teachersMap.has(teacherId)) {
      teachersMap.set(teacherId, participantDisplayNameFromTeacher((lesson as any).teacher))
    }

    const groupStudents = (lesson as any).students as Array<any> | undefined
    if (groupStudents && groupStudents.length > 0) {
      for (const s of groupStudents) {
        if (s?.id != null && !studentsMap.has(Number(s.id))) {
          studentsMap.set(Number(s.id), participantDisplayNameFromStudent(s))
        }
      }
      return
    }

    const studentId = resolveLessonPrimaryStudentId(lesson)
    if (studentId != null && !studentsMap.has(studentId)) {
      const raw = (lesson as any).student ?? null
      studentsMap.set(studentId, participantDisplayNameFromStudent(raw))
    }
  }

  for (const lesson of lessonsByLocalDate.value.get(selStr) ?? []) {
    if ((lesson as any).is_recurring_placeholder || planningLessonIsInactive(lesson)) continue
    addLessonParticipants(lesson)
  }

  // Séries récurrentes (abonnements) sans ligne `lessons` matérialisée ce jour-là
  for (const rs of clubRecurringSlots.value) {
    if (rs.status !== 'active') continue
    if (!isLessonLikeRecurringSlot(rs)) continue
    if (!ymdInRange(selStr, String(rs.start_date), String(rs.end_date))) continue
    if (Number(rs.day_of_week) !== selDow) continue
    if (!subscriptionRecurringSlotFiresOnDate(rs, selStr)) continue

    const alreadyMaterialized = (lessonsByLocalDate.value.get(selStr) ?? []).some(
      (l) => !(l as any).is_recurring_placeholder
        && !planningLessonIsInactive(l)
        && lessonMaterializesRecurringOnDate(l, rs, selStr),
    )
    if (alreadyMaterialized) continue
    if (recurringOccurrenceFreedByInactiveLesson(rs, selStr)) continue

    const teacherId = Number(rs.teacher_id)
    if (teacherId && !teachersMap.has(teacherId)) {
      teachersMap.set(teacherId, participantDisplayNameFromTeacher(rs.teacher))
    }
    const studentId = Number(rs.student_id)
    if (studentId && !studentsMap.has(studentId)) {
      studentsMap.set(studentId, participantDisplayNameFromStudent(rs.student))
    }
  }

  return {
    teachers: Array.from(teachersMap, ([id, name]) => ({ id, name })),
    students: Array.from(studentsMap, ([id, name]) => ({ id, name })),
  }
})

const dayBroadcastCount = computed(
  () => dayBroadcastRecipients.value.teachers.length + dayBroadcastRecipients.value.students.length
)

/** Intervalle temps réel du cours (ms) pour détecter double-booking enseignant */
function planningLessonIntervalEdgeMs(lesson: Lesson): { start: number; end: number } | null {
  if (lesson.is_recurring_placeholder || planningLessonIsInactive(lesson)) return null
  if (!lesson.start_time) return null
  const start = new Date(lesson.start_time as string).getTime()
  if (Number.isNaN(start)) return null
  let end: number
  if (lesson.end_time) {
    end = new Date(lesson.end_time as string).getTime()
  } else {
    const ct = lesson.course_type as { duration_minutes?: number } | undefined
    const raw = (lesson as { duration?: number }).duration ?? ct?.duration_minutes ?? 60
    const mins = Math.max(1, Number(raw) || 60)
    end = start + mins * 60_000
  }
  if (!Number.isFinite(end) || end <= start) {
    end = start + 60_000
  }
  return { start, end }
}

/** Même enseignant : deux cours dont les intervalles se chevauchent (affichage « sens interdit »). */
const teacherParallelConflictLessonIds = computed(() => {
  const bad = new Set<number>()
  const list = filteredLessons.value.filter(
    (l) => !l.is_recurring_placeholder && !planningLessonIsInactive(l) && l.id != null
  )
  const byTeacher = new Map<number, Lesson[]>()
  for (const l of list) {
    const tid = Number(l.teacher_id ?? l.teacher?.id)
    if (!tid) continue
    if (!byTeacher.has(tid)) byTeacher.set(tid, [])
    byTeacher.get(tid)!.push(l)
  }
  for (const [, lessons] of byTeacher) {
    if (lessons.length < 2) continue
    const intervals = lessons
      .map((les) => ({ les, iv: planningLessonIntervalEdgeMs(les) }))
      .filter((x): x is { les: Lesson; iv: { start: number; end: number } } => x.iv != null)
    for (let i = 0; i < intervals.length; i++) {
      for (let j = i + 1; j < intervals.length; j++) {
        const a = intervals[i].iv
        const b = intervals[j].iv
        if (a.start < b.end && a.end > b.start) {
          bad.add(Number(intervals[i].les.id))
          bad.add(Number(intervals[j].les.id))
        }
      }
    }
  }
  return bad
})

function planningLessonHasTeacherParallelConflict(lesson: Lesson): boolean {
  if (!lesson?.id || lesson.is_recurring_placeholder) return false
  return teacherParallelConflictLessonIds.value.has(Number(lesson.id))
}

function timeSlotHasTeacherParallelConflict(lessons: Lesson[]): boolean {
  return lessons.some((l) => planningLessonHasTeacherParallelConflict(l))
}

const selectedDateYmd = computed(() => {
  if (!selectedDate.value) return ''
  return formatDateForInput(selectedDate.value)
})

const isSelectedDateClosure = computed(() => {
  const y = selectedDateYmd.value
  return Boolean(y && closureDates.value.includes(y))
})

/**
 * Le cours « matérialise » l’occurrence du créneau récurrent ce jour-là (donc pas de carte placeholder).
 * Même élève + chevauchement horaire : inclut le remplacement ponctuel d’enseignant sur la séance.
 */
function lessonMaterializesRecurringOnDate(lesson: any, slot: any, dateStr: string): boolean {
  return lessonMaterializesRecurringOnDatePure(lesson, slot, dateStr)
}

/** Cours généré depuis un créneau récurrent (pivot API) */
function lessonIsGeneratedFromRecurringSlot(lesson: Lesson): boolean {
  const lr = (lesson as any).lesson_recurring_slot
  return !!(lr && (lr.id || lr.recurring_slot_id))
}

/**
 * Chevauche une série récurrente (même jour, élève, prof) — icône récurrence.
 * Un cours ponctuel sans pivot peut chevaucher la série : utiliser planningLessonIsUniqueSuperposedOnRecurring pour le distinguer.
 */
function planningLessonOverlapsRecurringSeries(lesson: Lesson): boolean {
  if (lesson.is_recurring_placeholder) return true
  if (planningLessonIsInactive(lesson)) return false
  const ls = new Date(lesson.start_time)
  const y = ls.getFullYear()
  const m = String(ls.getMonth() + 1).padStart(2, '0')
  const d = String(ls.getDate()).padStart(2, '0')
  const dateStr = `${y}-${m}-${d}`
  const tid = Number(lesson.teacher_id ?? lesson.teacher?.id)
  const sid = Number(lesson.student_id ?? lesson.students?.[0]?.id)
  if (!sid) return false
  const le = new Date(lesson.end_time)
  for (const rs of clubRecurringSlots.value) {
    if (rs.status !== 'active') continue
    if (!isLessonLikeRecurringSlot(rs)) continue
    if (!ymdInRange(dateStr, String(rs.start_date), String(rs.end_date))) continue
    if (!subscriptionRecurringSlotFiresOnDate(rs, dateStr)) continue
    if (Number(rs.student_id) !== sid) continue
    const rsStart = new Date(`${dateStr}T${String(rs.start_time).substring(0, 5)}:00`)
    let rsEnd = new Date(`${dateStr}T${String(rs.end_time).substring(0, 5)}:00`)
    if (rsEnd <= rsStart) rsEnd = new Date(rsEnd.getTime() + 86400000)
    if (!(ls < rsEnd && le > rsStart)) continue
    const lr = (lesson as any).lesson_recurring_slot
    const pivotRid = lr?.recurring_slot_id ?? lr?.subscription_recurring_slot_id
    if (pivotRid != null && Number(pivotRid) === Number(rs.id)) return true
    if (tid && Number(rs.teacher_id) === tid) return true
    if (tid) return true
  }
  return false
}

/** Alias historique (icône / filtres) */
function planningLessonTiedToRecurring(lesson: Lesson): boolean {
  return planningLessonOverlapsRecurringSeries(lesson)
}

/** Cours ponctuel créé manuellement au même créneau qu’une réservation récurrente (sans pivot génération) */
function planningLessonIsUniqueSuperposedOnRecurring(lesson: Lesson): boolean {
  if (lesson.is_recurring_placeholder) return false
  if (planningLessonIsInactive(lesson)) return false
  return (
    planningLessonOverlapsRecurringSeries(lesson) && !lessonIsGeneratedFromRecurringSlot(lesson)
  )
}

/** Logique pure dans composables/planning/usePlanningPlaceholders.ts (testée). */
function buildRecurringPlaceholder(rs: any, dateStr: string): Lesson {
  return buildRecurringPlaceholderPure(rs, dateStr) as unknown as Lesson
}

function lessonYmdFromStartTime(startTime: string | undefined | null): string {
  if (!startTime) return ''
  const ls = new Date(startTime)
  const y = ls.getFullYear()
  const m = String(ls.getMonth() + 1).padStart(2, '0')
  const d = String(ls.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}

/** Cours tombant un jour marqué congés club (statut encore « confirmé » en base). */
function planningLessonOnClubClosureDay(lesson: Lesson | any): boolean {
  if (lesson.is_recurring_placeholder) return false
  const ymd = lessonYmdFromStartTime(lesson.start_time)
  return Boolean(ymd && closureDateSet.value.has(ymd))
}

/**
 * Cours inactif sur la grille : annulé, soft-supprimé, ou jour de fermeture club (non maintenu).
 */
function planningLessonIsInactive(lesson: Lesson | any): boolean {
  if (isInactivePlanningLesson(lesson)) return true
  if (planningLessonOnClubClosureDay(lesson)) return true
  return Boolean((lesson as any).is_on_closure_day)
}

/**
 * Une occurrence de série est « libérée » ce jour si un cours annulé ou soft-supprimé
 * couvre le même créneau (élève + chevauchement horaire).
 * La série reste active pour les semaines suivantes.
 */
function recurringOccurrenceFreedByInactiveLesson(rs: { student_id?: number; teacher_id?: number; start_time?: string; end_time?: string }, dateStr: string): boolean {
  return findInactiveLessonFreeingOccurrence(rs as any, dateStr, lessonsByLocalDate.value.get(dateStr) ?? []) !== null
}

/** Information portée par le placeholder à sa construction (plus de recherche par série à chaque appel). */
function isPlaceholderFromCancelledLesson(placeholder: Lesson): boolean {
  return placeholder.is_recurring_placeholder === true && (placeholder as any).is_freed_occurrence === true
}

/** Ligne d’audit affichée sous le titre d’un cours annulé / soft-supprimé. */
/** Cours annulé (non supprimé) : déduit ou non de l'abonnement — tag rouge / vert / ambre. */
function planningCancellationImpact(lesson: Lesson | any): { label: string; class: string } | null {
  if (lesson?.status !== 'cancelled' || lesson?.deleted_at || lesson?.is_recurring_placeholder) return null
  return {
    label: getCancellationSubscriptionImpact(lesson),
    class: getCancellationSubscriptionImpactClass(lesson),
  }
}

function lessonInactivityAuditLine(lesson: Lesson): string | null {
  if (lesson.is_recurring_placeholder || !planningLessonIsInactive(lesson)) return null

  if (planningLessonOnClubClosureDay(lesson) && lesson.status !== 'cancelled' && !lesson.deleted_at) {
    return 'Jour de fermeture du club — cours non maintenu'
  }

  const role = lesson.cancelled_by_role
  const who =
    lesson.cancelled_by_user?.name
    || (role === 'student' ? 'l\'élève' : role === 'club' ? 'le club' : role === 'teacher' ? 'l\'enseignant' : null)

  const whenRaw = lesson.cancelled_at || lesson.deleted_at
  let whenStr = ''
  if (whenRaw) {
    const d = new Date(whenRaw as string)
    if (!Number.isNaN(d.getTime())) {
      whenStr = d.toLocaleString('fr-FR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
      })
    }
  }

  if (lesson.status === 'cancelled') {
    if (who && whenStr) return `Annulé par ${who} — ${whenStr}`
    if (who) return `Annulé par ${who}`
    if (whenStr) return `Annulé — ${whenStr}`
    return 'Annulé'
  }

  // Soft-delete sans status cancelled
  if (whenStr) return `Supprimé par le club — ${whenStr}`
  return 'Supprimé par le club'
}

/**
 * Toutes les séries actives du club qui tombent ce jour dans la plage horaire du créneau ouvert sélectionné
 * (pas de filtre open_slot / discipline : vue complète pour repérer doublons et nettoyer).
 */
const recurringPlanningPlaceholders = computed((): Lesson[] => {
  if (!selectedSlot.value || !selectedDate.value) return []
  // Jour de fermeture : le bandeau « Jour fermé » suffit, pas une ligne par série.
  if (isSelectedDateClosure.value) return []
  const dateStr = toLocalYmd(selectedDate.value)
  const slot = selectedSlot.value
  return computeRecurringPlaceholders({
    recurringSlots: clubRecurringSlots.value,
    dateStr,
    slot: { day_of_week: slot.day_of_week, start_time: slot.start_time, end_time: slot.end_time },
    dayFilteredLessons: filteredLessons.value as any[],
    dayLessons: (lessonsByLocalDate.value.get(dateStr) ?? []) as any[],
    formatTime,
    // Les occurrences libérées par une annulation sont émises : ce sont des anomalies à montrer
    // (annulation élève / club), signalées comme places récupérables et sans occuper de voie.
    includeFreed: true,
    // Un cours supprimé volontairement n'est pas une anomalie à traiter.
    skipFreedByDeleted: true,
  }) as unknown as Lesson[]
})

/** La grille ne contient que des cours réels ; les séries vivent dans le tiroir d'anomalies. */
const lessonsForPlanningGrid = computed((): Lesson[] => filteredLessons.value)

/** Cours réels + occurrences de séries : base des métadonnées et des clés de plage. */
const planningGridEntries = computed((): Lesson[] => [
  ...filteredLessons.value,
  ...recurringPlanningPlaceholders.value,
])

/** Y a-t-il quelque chose à afficher (cours ou anomalie) pour ce créneau / ce jour ? */
const planningDayHasContent = computed(() => planningGridEntries.value.length > 0)

function planningTimeKey(startTime: string): string {
  const date = new Date(startTime)
  return `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`
}

/** Occurrences de séries indexées par plage horaire (même clé HH:MM que la grille). */
const placeholdersByTimeKey = computed(() => {
  const map = new Map<string, Lesson[]>()
  for (const p of recurringPlanningPlaceholders.value) {
    const key = planningTimeKey(p.start_time)
    const bucket = map.get(key)
    if (bucket) bucket.push(p)
    else map.set(key, [p])
  }
  return map
})

/** Anomalies par occurrence : famille + détail, pour le tiroir et la barre de jour. */
const anomaliesByPlaceholderKey = computed(() => {
  const map = new Map<string, PlanningAnomaly[]>()
  const isClosure = isSelectedDateClosure.value
  for (const p of recurringPlanningPlaceholders.value) {
    const dateStr = String((p as any).occurrence_date ?? '')
    const dayLessons = lessonsByLocalDate.value.get(dateStr) ?? []
    const freedId = (p as any).freed_by_lesson_id
    const freedBy = freedId != null ? (dayLessons.find((l) => Number(l.id) === Number(freedId)) ?? null) : null
    const issues = recurringSlotIssueCodes.value.get(Number((p as any).recurring_slot_id)) ?? []
    map.set(placeholderKey(p as any), classifyOccurrence(p as any, freedBy as any, isClosure, issues))
  }
  return map
})

function anomaliesForPlaceholder(p: Lesson): PlanningAnomaly[] {
  return anomaliesByPlaceholderKey.value.get(placeholderKey(p as any)) ?? []
}

/**
 * Le tiroir s'ouvre de lui-même quand le club doit agir (trou de génération, place récupérable),
 * sinon il reste replié. Un clic sur l'en-tête force l'état pour la plage.
 */
function isAnomalyDrawerOpen(timeKey: string, anomalies: PlanningAnomaly[]): boolean {
  // Un filtre de famille actif n'a de sens que si les lignes filtrées sont visibles.
  if (anomalyFilter.value !== 'all') return true
  const forced = anomalyDrawerOpenByTimeKey.value[timeKey]
  if (forced !== undefined) return forced
  return anomaliesRequireAttention(anomalies)
}

function toggleAnomalyDrawer(timeKey: string, anomalies: PlanningAnomaly[]): void {
  anomalyDrawerOpenByTimeKey.value = {
    ...anomalyDrawerOpenByTimeKey.value,
    [timeKey]: !isAnomalyDrawerOpen(timeKey, anomalies),
  }
  void loadRecurringDiagnosticsOnce()
}

/**
 * Incohérences structurelles : un seul appel, à la première ouverture d'un tiroir ou d'un filtre.
 * Jamais au montage — le cold start du planning est verrouillé par un test de performance.
 */
async function loadRecurringDiagnosticsOnce(): Promise<void> {
  if (recurringDiagnosticsLoaded.value || recurringDiagnosticsLoading.value) return
  recurringDiagnosticsLoading.value = true
  try {
    const { data } = await getApiClient().get('/club/recurring-slots/diagnostics')
    const items = data?.data?.items ?? []
    const map = new Map<number, string[]>()
    for (const item of items) {
      const codes = (item?.issues ?? []).map((i: any) => String(i?.code ?? '')).filter(Boolean)
      if (codes.length) map.set(Number(item.id), codes)
    }
    recurringSlotIssueCodes.value = map
    recurringDiagnosticsLoaded.value = true
  } catch (error) {
    planningDevLog('Diagnostics récurrences indisponibles', error)
  } finally {
    recurringDiagnosticsLoading.value = false
  }
}

function onAnomalyFilterChange(value: AnomalyFilter): void {
  anomalyFilter.value = value
  if (value === 'inconsistency') void loadRecurringDiagnosticsOnce()
}

/** Toutes les anomalies du jour affiché (barre de résumé + filtres). */
const dayAnomalies = computed((): PlanningAnomaly[] =>
  recurringPlanningPlaceholders.value.flatMap((p) => anomaliesForPlaceholder(p))
)

/** Lignes du tiroir d'une plage, filtrées par la famille sélectionnée en tête de jour. */
function anomalyEntriesForTimeKey(timeKey: string): AnomalyDrawerEntry[] {
  const placeholders = placeholdersByTimeKey.value.get(timeKey) ?? []
  const entries: AnomalyDrawerEntry[] = []
  for (const p of placeholders) {
    const anomalies = anomaliesForPlaceholder(p)
    if (anomalies.length === 0) continue
    if (anomalyFilter.value !== 'all' && !anomalies.some((a) => a.kind === anomalyFilter.value)) continue
    const meta = getPlanningGridMeta(p)
    entries.push({
      placeholder: p as any,
      anomalies,
      studentsLabel: meta?.studentsLabel,
      teacherName: p.teacher?.user?.name ?? undefined,
    })
  }
  return entries
}

// Cours groupés par plage horaire pour affichage en grille
const lessonsGroupedByTimeSlot = computed(() => {
  // Grouper les cours par heure de début
  const groups: Record<string, any[]> = {}

  // ⚠️ Les clés doivent couvrir cours réels ∪ occurrences de séries : sinon une plage qui ne
  // contient qu'une série orpheline disparaîtrait entièrement du planning.
  for (const timeKey of placeholdersByTimeKey.value.keys()) {
    if (!groups[timeKey]) groups[timeKey] = []
  }

  lessonsForPlanningGrid.value.forEach(lesson => {
    const date = new Date(lesson.start_time)
    const hours = String(date.getHours()).padStart(2, '0')
    const minutes = String(date.getMinutes()).padStart(2, '0')
    const timeKey = `${hours}:${minutes}`
    
    if (!groups[timeKey]) {
      groups[timeKey] = []
    }
    groups[timeKey].push(lesson)
  })
  
  // Trier par heure et convertir en tableau
  return Object.keys(groups)
    .sort()
    .map(time => ({
      time,
      lessons: groups[time].sort((a, b) => {
        const teacherA = a.teacher?.user?.name || ''
        const teacherB = b.teacher?.user?.name || ''
        const normalizeName = (name: string) => {
          return name
            .toUpperCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
        }
        return normalizeName(teacherA).localeCompare(normalizeName(teacherB), 'fr')
      })
    }))
})

/** Capacité parallèle du créneau ouvert sélectionné (couloirs / lignes d’eau). */
const maxParallelSlotsForPlanning = computed(() =>
  Math.max(1, Number(selectedSlot.value?.max_slots) || 1)
)

function timeSlotHasRemainingAvailability(lessons: Lesson[], maxSlots: number, placeholders: Lesson[]): boolean {
  const a = buildTimeSlotAvailability(lessons as any[], maxSlots, placeholders as any[])
  return a.free > 0 || a.hasRecurringPlaceholder
}

/** Plages affichées (filtrées ou non) + disponibilité, occurrences de séries et anomalies. */
const displayedTimeSlots = computed(() => {
  const maxSlots = maxParallelSlotsForPlanning.value
  const base = lessonsGroupedByTimeSlot.value
  const filtered = showOnlyAvailablePlages.value
    ? base.filter((ts) => timeSlotHasRemainingAvailability(ts.lessons, maxSlots, placeholdersByTimeKey.value.get(ts.time) ?? []))
    : base
  const slots = filtered.map((ts) => {
    const placeholders = placeholdersByTimeKey.value.get(ts.time) ?? []
    return {
      ...ts,
      activeLessons: ts.lessons.filter((l: Lesson) => !planningLessonIsInactive(l)),
      inactiveLessons: ts.lessons.filter((l: Lesson) => planningLessonIsInactive(l)),
      placeholders,
      anomalyEntries: anomalyEntriesForTimeKey(ts.time),
      anomalies: placeholders.flatMap((p) => anomaliesForPlaceholder(p)),
      availability: buildTimeSlotAvailability(ts.lessons as any[], maxSlots, placeholders as any[]),
    }
  })
  // Filtre de famille : seules les plages portant au moins une anomalie de cette famille restent.
  return anomalyFilter.value === 'all' ? slots : slots.filter((ts) => ts.anomalyEntries.length > 0)
})

// La barre de filtres disparaît quand le jour ne porte aucune anomalie : un filtre
// resté actif viderait alors le planning sans aucun moyen de revenir à « Tous ».
watch(
  () => dayAnomalies.value.length,
  (total) => {
    if (total === 0 && anomalyFilter.value !== 'all') {
      anomalyFilter.value = 'all'
    }
  }
)

/** Cours annulés / supprimés repliés par défaut, dépliables par plage horaire. */
const inactiveLessonsOpenByTimeKey = ref<Record<string, boolean>>({})

function isInactiveLessonsOpen(timeKey: string): boolean {
  return inactiveLessonsOpenByTimeKey.value[timeKey] === true
}

function toggleInactiveLessons(timeKey: string): void {
  inactiveLessonsOpenByTimeKey.value = {
    ...inactiveLessonsOpenByTimeKey.value,
    [timeKey]: !isInactiveLessonsOpen(timeKey),
  }
}

function lessonsShownForTimeSlot(ts: { time: string; activeLessons: Lesson[]; inactiveLessons: Lesson[] }): Lesson[] {
  return isInactiveLessonsOpen(ts.time) ? [...ts.activeLessons, ...ts.inactiveLessons] : ts.activeLessons
}

/** « 2 supprimés · 1 annulé » */
function inactiveLessonsLabel(inactive: Lesson[]): string {
  const cancelled = inactive.filter((l) => l.status === 'cancelled').length
  const deleted = inactive.length - cancelled
  const parts: string[] = []
  if (deleted) parts.push(`${deleted} supprimé${deleted > 1 ? 's' : ''}`)
  if (cancelled) parts.push(`${cancelled} annulé${cancelled > 1 ? 's' : ''}`)
  return parts.join(' · ')
}


// Types de cours filtrés - Utilise les courseTypes du créneau sélectionné
// au lieu de filtrer la liste globale (relation directe créneau → types)
const filteredCourseTypes = computed(() => {
  // Si la modale n'est pas ouverte, retourner un tableau vide
  if (!showCreateLessonModal.value) {
    return []
  }
  
  // Si pas de créneau sélectionné, retourner tableau vide
  if (!selectedSlotForLesson.value) {
    return []
  }
  
  // ✅ Les courseTypes sont déjà filtrés par le backend selon les disciplines du club
  const slotCourseTypes = selectedSlotForLesson.value.course_types || []
  
  if (import.meta.dev) {
    planningDevLog('🎯 [filteredCourseTypes] Types de cours du créneau', {
      slotId: selectedSlotForLesson.value.id,
      courseTypesCount: slotCourseTypes.length,
    })
    if (slotCourseTypes.length === 0) {
      console.warn('⚠️ [filteredCourseTypes] Aucun type de cours disponible !', {
        slotId: selectedSlotForLesson.value.id,
        slotDisciplineId: selectedSlotForLesson.value.discipline_id,
      })
    }
  }
  
  return slotCourseTypes
})

// Watcher pour initialiser les valeurs quand on sélectionne une discipline
watch(() => slotForm.value.discipline_id, (newDisciplineId) => {
  if (newDisciplineId && !editingSlot.value) {
    // Trouver la discipline sélectionnée
    const selectedDiscipline = clubDisciplines.value.find(d => d.id === newDisciplineId)
    
    if (selectedDiscipline && selectedDiscipline.settings) {
      // Pré-remplir avec les valeurs configurées
      slotForm.value.duration = selectedDiscipline.settings.duration || 60
      slotForm.value.price = selectedDiscipline.settings.price || 0
      slotForm.value.max_capacity = selectedDiscipline.settings.max_participants || 1
      
      planningDevLog('✨ Valeurs initialisées depuis la discipline:', {
        duration: slotForm.value.duration,
        price: slotForm.value.price,
        max_capacity: slotForm.value.max_capacity
      })
    }
  }
})

// Watcher pour pré-remplir durée et prix quand on sélectionne un type de cours
watch(() => lessonForm.value.course_type_id, (newCourseTypeId) => {
  if (newCourseTypeId) {
    // ✅ CORRECTION : Chercher d'abord dans les types de cours filtrés du créneau
    // Si pas trouvé, chercher dans tous les types de cours
    let courseType = filteredCourseTypes.value.find(ct => ct.id === newCourseTypeId)
    if (!courseType) {
      courseType = courseTypes.value.find(ct => ct.id === newCourseTypeId)
    }
    
    if (courseType) {
      // Utiliser duration_minutes en priorité, puis duration
      lessonForm.value.duration = courseType.duration_minutes || courseType.duration || 60
      lessonForm.value.price = courseType.price || 0
      planningDevLog('✨ Durée et prix initialisés depuis type de cours:', {
        name: courseType.name,
        duration: lessonForm.value.duration,
        price: lessonForm.value.price,
        source: filteredCourseTypes.value.find(ct => ct.id === newCourseTypeId) ? 'filtered' : 'all'
      })
    }
  }
})

// Watcher pour réinitialiser le type de cours quand le créneau change
watch(() => selectedSlotForLesson.value, (newSlot, oldSlot) => {
  // Si on change de créneau et que la discipline change
  if (newSlot && oldSlot && newSlot.discipline_id !== oldSlot.discipline_id) {
    // Réinitialiser le type de cours car les options disponibles ont changé
    lessonForm.value.course_type_id = null
    planningDevLog('🔄 Type de cours réinitialisé suite au changement de créneau')
  }
})

// Watcher pour mettre à jour les jours disponibles quand les créneaux changent
watch(openSlots, () => {
  updateAvailableDays()
}, { deep: true })

// Watcher pour combiner date et heure (avec secondes pour Laravel)
watch(() => [lessonForm.value.date, lessonForm.value.time], ([date, time]) => {
  if (date && time) {
    // Ajouter les secondes si elles ne sont pas déjà présentes
    const timeWithSeconds = time.includes(':') && time.split(':').length === 2 
      ? `${time}:00` 
      : time
    lessonForm.value.start_time = `${date}T${timeWithSeconds}`
  }
})

// Fonctions
async function loadClubDisciplines() {
  try {
    error.value = null
    
    const $api = getApiClient()
    const config = useRuntimeConfig()
    
    if (import.meta.dev) {
      planningDevLog('🔍 Début du chargement des disciplines...')
    }
    
    // Profil club + référentiel disciplines en parallèle
    const [profileResponse, disciplinesResponse] = await Promise.all([
      $api.get('/club/profile'),
      $fetch(`${config.public.apiBase}/disciplines`) as Promise<{ data?: any[] }>,
    ])
    
    if (import.meta.dev) {
      planningDevLog('📥 Réponse profil brute:', profileResponse.data)
    }
    
    if (!profileResponse.data.success || !profileResponse.data.data) {
      throw new Error('Impossible de récupérer le profil du club')
    }
    
    const clubData = profileResponse.data.data
    const allDisciplines = disciplinesResponse.data || []
    
    if (import.meta.dev) {
      planningDevLog('📚 Disciplines disponibles:', allDisciplines.map((d: any) => ({ id: d.id, name: d.name })))
    }
    
    // Parser les données du club
    let clubDisciplineIds = []
    
    if (clubData.disciplines) {
      if (Array.isArray(clubData.disciplines)) {
        clubDisciplineIds = clubData.disciplines
      } else if (typeof clubData.disciplines === 'string') {
        try {
          clubDisciplineIds = JSON.parse(clubData.disciplines)
  } catch (e) {
          console.error('Erreur parsing disciplines:', e)
          clubDisciplineIds = []
        }
      }
    }
    
    let disciplineSettings = {}
    
    if (clubData.discipline_settings) {
      if (typeof clubData.discipline_settings === 'string') {
        try {
          disciplineSettings = JSON.parse(clubData.discipline_settings)
  } catch (e) {
          console.error('Erreur parsing discipline_settings:', e)
          disciplineSettings = {}
        }
      } else if (typeof clubData.discipline_settings === 'object') {
        disciplineSettings = clubData.discipline_settings
      }
    }
    
    // Construire la liste des disciplines avec leurs settings
    clubDisciplines.value = clubDisciplineIds
      .map((disciplineId: number) => {
        const discipline = allDisciplines.find((d: Discipline) => d.id === disciplineId)
        
        if (!discipline) {
          if (import.meta.dev) {
            console.warn(`❌ Discipline ${disciplineId} non trouvée dans le référentiel`)
          }
          return null
        }
        
        const settings = disciplineSettings[disciplineId] || {
          duration: 45,
          price: 25.00,
          min_participants: 1,
          max_participants: 8,
  notes: ''
        }
        
      return {
          ...discipline,
          settings
        }
      })
      .filter((d): d is ClubDiscipline => d !== null)
    
    if (import.meta.dev) {
      planningDevLog('🎯 Disciplines club:', clubDisciplines.value.length)
    }
  } catch (err: any) {
    console.error('❌ ERREUR:', err)
    const errorMessage = err.message || 'Erreur lors du chargement des disciplines'
    error.value = errorMessage
    showError(errorMessage, 'Erreur de chargement')
  }
}

// Trouver le créneau le plus proche dans le temps
function findNearestSlot(): OpenSlot | null {
  if (openSlots.value.length === 0) {
    return null
  }
  
  const now = new Date()
  const today = new Date(now.getFullYear(), now.getMonth(), now.getDate())
  const currentTime = now.getHours() * 60 + now.getMinutes() // Minutes depuis minuit
  
  let nearestSlot: OpenSlot | null = null
  let nearestTime: number | null = null
  
  // Parcourir tous les créneaux actifs
  for (const slot of openSlots.value) {
    if (!slot.is_active) continue
    
    // Calculer la prochaine occurrence de ce créneau
    const slotDayOfWeek = slot.day_of_week
    const todayDayOfWeek = today.getDay()
    
    // Extraire l'heure de début du créneau
    const slotTimeParts = slot.start_time.split(':')
    const slotHour = parseInt(slotTimeParts[0])
    const slotMinute = parseInt(slotTimeParts[1] || '0')
    const slotTime = slotHour * 60 + slotMinute // Minutes depuis minuit
    
    // Calculer combien de jours ajouter pour atteindre le jour du créneau
    let daysToAdd = slotDayOfWeek - todayDayOfWeek
    
    // Si le jour est déjà passé cette semaine, aller à la semaine prochaine
    if (daysToAdd < 0) {
      daysToAdd += 7
    }
    
    // Si c'est aujourd'hui mais l'heure est déjà passée, aller à la semaine prochaine
    if (daysToAdd === 0 && slotTime <= currentTime) {
      daysToAdd = 7
    }
    
    // Calculer la date de la prochaine occurrence
    const nextOccurrenceDate = new Date(today)
    nextOccurrenceDate.setDate(today.getDate() + daysToAdd)
    
    // Calculer le timestamp complet (date + heure)
    const nextOccurrence = new Date(nextOccurrenceDate)
    nextOccurrence.setHours(slotHour, slotMinute, 0, 0)
    
    const timeUntilSlot = nextOccurrence.getTime() - now.getTime()
    
    // Garder le créneau le plus proche dans le futur
    if (timeUntilSlot > 0 && (nearestTime === null || timeUntilSlot < nearestTime)) {
      nearestSlot = slot
      nearestTime = timeUntilSlot
    }
  }
  
  return nearestSlot
}

// Charger les créneaux horaires
async function loadOpenSlots() {
  try {
    const $api = getApiClient()
    planningDevLog('🔄 [Planning] Chargement des créneaux horaires...')
    
    const response = await $api.get('/club/open-slots')
    
    planningDevLog('📥 [Planning] Réponse API créneaux:', {
      success: response.data.success,
      data_type: typeof response.data.data,
      data_is_array: Array.isArray(response.data.data),
      data_length: Array.isArray(response.data.data) ? response.data.data.length : 'N/A',
      message: response.data.message
    })
    
    if (response.data.success) {
      openSlots.value = Array.isArray(response.data.data) ? response.data.data : []
      planningDevLog('✅ Créneaux chargés:', openSlots.value.length, 'créneaux')
      
      if (openSlots.value.length === 0) {
        console.warn('⚠️ Aucun créneau trouvé pour ce club')
      } else {
        const slotIdFromQuery = route.query.slot_id ? String(route.query.slot_id) : null
        const slotToSelect = slotIdFromQuery
          ? openSlots.value.find((s: any) => s.id === Number(slotIdFromQuery))
          : findNearestSlot()
        if (slotToSelect) {
          planningDevLog('🎯 Créneau sélectionné:', slotIdFromQuery ? 'depuis URL' : 'plus proche', {
            id: slotToSelect.id,
            day: getDayName(slotToSelect.day_of_week),
            time: formatTime(slotToSelect.start_time),
            discipline: slotToSelect.discipline?.name
          })
          handleSlotSelection(slotToSelect)
        } else {
          planningDevLog('⚠️ Aucun créneau actif trouvé pour présélectionner')
        }
      }
      
      // 🔍 DEBUG: Vérifier les course_types dans chaque slot
      openSlots.value.forEach((slot, index) => {
        planningDevLog(`🔍 [Slot ${index + 1}] ID: ${slot.id}`, {
          club_id: slot.club_id,
          day_of_week: slot.day_of_week,
          start_time: slot.start_time,
          end_time: slot.end_time,
          is_active: slot.is_active,
          discipline_id: slot.discipline_id,
          discipline_name: slot.discipline?.name,
          has_course_types: !!slot.course_types,
          course_types_count: slot.course_types?.length || 0,
          course_types: slot.course_types?.map(ct => ({
            id: ct.id,
            name: ct.name,
            duration_minutes: ct.duration_minutes,
            price: ct.price
          })) || []
        })
      })
    } else {
      console.error('❌ Erreur chargement créneaux:', response.data.message)
      openSlots.value = []
    }
  } catch (err: any) {
    console.error('❌ Erreur chargement créneaux:', {
      message: err.message,
      response: err.response?.data,
      status: err.response?.status
    })
    openSlots.value = []
    
    let errorMessage = 'Erreur lors du chargement des créneaux horaires'
    if (err.response?.data?.message) {
      errorMessage = err.response.data.message
    } else if (err.message) {
      errorMessage = err.message
    }
    
    showError(errorMessage, 'Erreur de chargement')
  }
}

// Variables pour suivre la plage de dates chargée
const loadedLessonsRange = ref<{ start: Date | null, end: Date | null }>({ start: null, end: null })

// Charger les cours réels
async function loadLessons(
  customStartDate?: Date,
  customEndDate?: Date,
  options?: { loadClosures?: boolean }
) {
  const loadClosures = options?.loadClosures !== false
  const epoch = planningRefreshEpoch.current()
  try {
    const $api = getApiClient()
    const today = new Date()
    const initial = getClubPlanningInitialRange(today)
    const startDate = customStartDate ? new Date(customStartDate) : new Date(initial.start)
    const endDate = customEndDate ? new Date(customEndDate) : new Date(initial.end)
    
    const response = await $api.get('/lessons', {
      params: {
        context: 'planning',
        date_from: toLocalYmd(startDate),
        date_to: toLocalYmd(endDate)
        // Pas de limite : on filtre par plage (cap API date range).
      }
    })
    
    // Un rafraîchissement plus récent a démarré : cette réponse peut être périmée.
    if (!planningRefreshEpoch.isCurrent(epoch)) return

    if (response.data.success) {
      lessonsLoadFailed.value = false
      const newLessons = Array.isArray(response.data.data) ? response.data.data : []
      // Plage spécifique : remplacer les cours de cette plage (versions à jour, suppressions
      // prises en compte) sans toucher au reste du planning déjà chargé.
      if (customStartDate || customEndDate) {
        lessons.value = replaceLessonsInRange(lessons.value, newLessons, startDate, endDate)
        if (import.meta.dev) {
          planningDevLog('✅ Cours fusionnés:', { recus: newLessons.length, total: lessons.value.length })
        }
        const prevStart = loadedLessonsRange.value.start
        const prevEnd = loadedLessonsRange.value.end
        loadedLessonsRange.value = unionLoadedDateRange(
          { start: prevStart, end: prevEnd },
          startDate,
          endDate,
        )
      } else {
        lessons.value = newLessons
        if (import.meta.dev) {
          planningDevLog('✅ Cours chargés:', { total: lessons.value.length })
        }
        loadedLessonsRange.value = {
          start: new Date(startDate),
          end: new Date(endDate)
        }
      }

      // Purge : garder uniquement les cours dans la plage chargée (évite la croissance infinie).
      const rangeStart = loadedLessonsRange.value.start
      const rangeEnd = loadedLessonsRange.value.end
      if (rangeStart && rangeEnd) {
        const rs = rangeStart.getTime()
        const re = rangeEnd.getTime()
        lessons.value = lessons.value.filter((l: any) => {
          if (!l?.start_time) return false
          const t = new Date(l.start_time).getTime()
          return t >= rs && t <= re
        })
      }

      if (import.meta.dev) {
        planningDevLog('📋 Plage cours chargée:', {
          total: lessons.value.length,
          start: loadedLessonsRange.value.start ? toLocalYmd(loadedLessonsRange.value.start) : null,
          end: loadedLessonsRange.value.end ? toLocalYmd(loadedLessonsRange.value.end) : null,
        })
      }

      if (loadClosures) {
        await loadClosureDays(startDate, endDate, Boolean(customStartDate || customEndDate))
        pruneClosureDatesToLoadedRange()
      }
    } else {
      console.error('Erreur chargement cours:', response.data.message)
      lessonsLoadFailed.value = true
    }
  } catch (err: any) {
    if (!planningRefreshEpoch.isCurrent(epoch)) return
    console.error('Erreur chargement cours:', err)
    // Un échec de chargement doit rester visible : une journée vide parce que la
    // requête a échoué est indiscernable d'une journée sans cours, et c'est ce qui
    // a permis une fermeture accidentelle le 2026-09-23.
    lessonsLoadFailed.value = true

    let errorMessage = 'Erreur lors du chargement des cours'
    if (err.response?.data?.message) {
      errorMessage = err.response.data.message
    } else if (err.message) {
      errorMessage = err.message
    }
    
    showError(errorMessage, 'Erreur de chargement')
  }
}

async function loadClosureDays(
  customStartDate?: Date,
  customEndDate?: Date,
  mergeWithExisting = false
) {
  try {
    const $api = getApiClient()
    const today = new Date()
    const initial = getClubPlanningInitialRange(today)
    const startDate = customStartDate ? new Date(customStartDate) : new Date(initial.start)
    const endDate = customEndDate ? new Date(customEndDate) : new Date(initial.end)
    const dateFrom = toLocalYmd(startDate)
    const dateTo = toLocalYmd(endDate)
    const response = await $api.get('/club/closure-days', {
      params: { date_from: dateFrom, date_to: dateTo }
    })
    if (!response.data?.success) return
    const newDates: string[] = Array.isArray(response.data.data?.dates)
      ? response.data.data.dates
      : []
    if (mergeWithExisting) {
      closureDates.value = Array.from(new Set([...closureDates.value, ...newDates])).sort()
    } else {
      closureDates.value = newDates
    }
  } catch (err) {
    console.warn('[Planning] Chargement jours de fermeture:', err)
  }
}

/** Aligne les congés sur la plage cours chargée (évite l’accumulation infinie). */
function pruneClosureDatesToLoadedRange() {
  closureDates.value = pruneYmdListToRange(closureDates.value, loadedLessonsRange.value)
}

/** Impact d'une fermeture, demandé au serveur. null si l'appel échoue. */
async function fetchClosureImpact(ymd: string): Promise<ClosureImpact | null> {
  try {
    const response = await getApiClient().get('/club/closure-days/impact', { params: { date: ymd } })
    return response.data?.success ? (response.data.data as ClosureImpact) : null
  } catch (err) {
    console.error('[Planning] Impact fermeture indisponible:', err)
    return null
  }
}

async function onClosureToggle(ev: Event) {
  const input = ev.target as HTMLInputElement
  const wantClosed = input.checked
  // La case ne bouge qu'une fois la demande confirmée et acceptée par le serveur :
  // c'est closureDates qui la pilote ensuite.
  input.checked = !wantClosed
  if (!selectedDate.value) return
  const ymd = formatDateForInput(selectedDate.value)
  const dateLabel = formatDateFull(selectedDate.value)

  if (!wantClosed) {
    closureConfirm.value = { ymd, dateLabel, action: 'open', impact: null, message: buildReopenConfirmationMessage(), error: '' }
    return
  }

  // Fermer une journée détache des abonnements et prévient tout le monde : l'impact
  // est demandé au serveur, jamais déduit de la liste locale — celle-ci peut être vide
  // simplement parce que le chargement a échoué.
  closureSaving.value = true
  const impact = await fetchClosureImpact(ymd)
  closureSaving.value = false

  const context = {
    impact,
    impactFailed: impact === null,
    lessonsLoadFailed: planningLoadFailed.value,
  }
  if (resolveClosureToggleDecision(context) === 'abort') {
    showError(buildClosureAbortMessage(context), 'Jour de congés')
    return
  }

  closureConfirm.value = { ymd, dateLabel, action: 'close', impact, message: buildClosureConfirmationMessage(impact!), error: '' }
}

async function onClosureConfirm(confirmation: ClosureConfirmation) {
  const pending = closureConfirm.value
  if (!pending || closureSaving.value) return

  closureSaving.value = true
  pending.error = ''
  try {
    const payload = pending.action === 'close'
      ? buildClosurePostPayload(pending.ymd, pending.impact!, confirmation)
      : buildReopenPostPayload(pending.ymd, confirmation)
    const response = await getApiClient().post('/club/closure-days', payload)
    if (!response.data?.success) {
      pending.error = response.data?.message || 'La demande n’a pas pu être appliquée.'
      return
    }
    if (pending.action === 'close') {
      if (!closureDates.value.includes(pending.ymd)) {
        closureDates.value = [...closureDates.value, pending.ymd].sort()
      }
    } else {
      closureDates.value = closureDates.value.filter((d) => d !== pending.ymd)
    }
    closureConfirm.value = null
    if (response.data.message) success(response.data.message)
  } catch (err: any) {
    const status = err.response?.status
    // 409 : un cours a été créé ou supprimé depuis l'aperçu. On montre les nouveaux
    // chiffres et on redemande la confirmation — jamais de reprise automatique.
    const conflict = status === 409 ? parseClosureConflict(err) : null
    if (pending.action === 'close' && conflict?.impact) {
      pending.impact = conflict.impact
      pending.message = buildClosureConfirmationMessage(conflict.impact)
      pending.error = 'Le planning de cette journée a changé : vérifiez les nouveaux chiffres, puis confirmez à nouveau.'
    } else if (status === 429) {
      pending.error = 'Trop de tentatives. Réessayez dans quelques minutes.'
    } else {
      pending.error = err.response?.data?.message || err.message || 'Erreur réseau'
    }
  } finally {
    closureSaving.value = false
  }
}

/**
 * Charge les séries récurrentes (elles portent les élèves placés sur les trous).
 * - `replace: false` (extension de plage) : fusion par id, rien n'est retiré.
 * - `replace: true` (rafraîchissement) : la liste reçue fait foi.
 * En cas d'échec, les données déjà affichées sont conservées et un bandeau le signale.
 */
async function loadClubRecurringSlots(
  customStartDate?: Date,
  customEndDate?: Date,
  options?: { replace?: boolean },
) {
  const replace = options?.replace ?? !(customStartDate || customEndDate)
  const epoch = planningRefreshEpoch.current()
  try {
    const $api = getApiClient()
    const today = new Date()
    const initial = getClubPlanningInitialRange(today)
    const rangeStart = customStartDate
      ? new Date(customStartDate)
      : loadedLessonsRange.value.start
        ? new Date(loadedLessonsRange.value.start)
        : new Date(initial.start)
    const rangeEnd = customEndDate
      ? new Date(customEndDate)
      : loadedLessonsRange.value.end
        ? new Date(loadedLessonsRange.value.end)
        : new Date(initial.end)

    const response = await $api.get('/club/recurring-slots', {
      params: {
        status: 'active',
        context: 'planning',
        date_from: toLocalYmd(rangeStart),
        date_to: toLocalYmd(rangeEnd),
      },
    })
    if (!planningRefreshEpoch.isCurrent(epoch)) return
    if (response.data?.success) {
      const incoming = Array.isArray(response.data.data) ? response.data.data : []
      clubRecurringSlots.value = replace ? incoming : upsertById(clubRecurringSlots.value, incoming)
      recurringSlotsLoadFailed.value = false
    } else {
      console.warn('[Planning] Chargement créneaux récurrents:', response.data?.message)
      recurringSlotsLoadFailed.value = true
    }
  } catch (err) {
    if (!planningRefreshEpoch.isCurrent(epoch)) return
    console.warn('[Planning] Chargement créneaux récurrents:', err)
    recurringSlotsLoadFailed.value = true
  }
}

/**
 * Rafraîchit cours + séries après une modification, sur la plage déjà chargée (qui contient
 * le jour affiché). Ne revient jamais à la plage initiale : avant, un jour consulté au-delà
 * de ±2 semaines perdait tous ses élèves après une correction.
 */
async function refreshPlanningData() {
  const range = planningRefreshRange(
    loadedLessonsRange.value,
    selectedDate.value,
    getClubPlanningInitialRange(new Date()),
  )
  planningRefreshEpoch.bump()
  await Promise.all([
    loadLessons(range.start, range.end),
    loadClubRecurringSlots(range.start, range.end, { replace: true }),
  ])
}

/**
 * Libère une série depuis une carte « pas encore de cours généré » (POST /club/recurring-slots/{id}/release).
 * @returns true si la série a été libérée avec succès
 */
/**
 * Génère le cours confirmé pour l’occurrence du jour (POST /club/recurring-slots/{id}/materialize-lesson).
 */
async function materializeRecurringPlaceholderLesson(lesson: Lesson): Promise<void> {
  if (!lesson.is_recurring_placeholder || lesson.recurring_slot_id == null) {
    return
  }
  const id = Number(lesson.recurring_slot_id)
  const dateStr = formatDateForInput(new Date(lesson.start_time))
  materializingRecurringSlotId.value = id
  try {
    const $api = getApiClient()
    const response = await $api.post(`/club/recurring-slots/${id}/materialize-lesson`, { date: dateStr })
    if (response.data?.success) {
      const msg = response.data?.message || 'Cours mis à jour'
      success(msg)
      await refreshPlanningData()
      return
    }
    const suggested = Number(response.data?.data?.suggested_recurring_slot_id ?? response.data?.suggested_recurring_slot_id)
    if (Number.isFinite(suggested) && suggested > 0 && suggested !== id) {
      materializingRecurringSlotId.value = suggested
      const retry = await $api.post(`/club/recurring-slots/${suggested}/materialize-lesson`, { date: dateStr })
      if (retry.data?.success) {
        success(retry.data?.message || 'Cours mis à jour')
        await loadLessons()
        return
      }
    }
    showError(response.data?.message || 'Erreur lors de la génération du cours', 'Planning')
  } catch (err: any) {
    const m = err.response?.data?.message || err.message || 'Erreur lors de la génération du cours'
    showError(m, 'Planning')
  } finally {
    materializingRecurringSlotId.value = null
  }
}

async function openPlaceholderDeleteModal(lesson: Lesson) {
  if (!lesson.is_recurring_placeholder || lesson.recurring_slot_id == null) return
  deleteModalStep.value = 'scope'
  deleteReason.value = ''
  lessonToDelete.value = lesson
  futureLessonsCountForDelete.value = 0
  affectedLessonsForDelete.value = []
  siblingWarningsForDelete.value = []
  showDeleteScopeModal.value = true
}

/** Applique skip / troncature en local pour faire disparaître le placeholder immédiatement. */
function applyLocalRecurringRelease(
  slotId: number,
  scope: 'single' | 'all_future',
  fromDate: string,
  apiSlot?: Record<string, unknown> | null,
) {
  const idx = clubRecurringSlots.value.findIndex((r) => Number(r.id) === slotId)
  if (idx < 0) return

  const current = clubRecurringSlots.value[idx]
  const patch: Record<string, unknown> = {}

  if (apiSlot && typeof apiSlot === 'object') {
    if (Array.isArray(apiSlot.skipped_dates)) {
      patch.skipped_dates = (apiSlot.skipped_dates as unknown[]).map((d) => String(d).substring(0, 10))
    }
    if (apiSlot.end_date != null) {
      patch.end_date = String(apiSlot.end_date).substring(0, 10)
    }
    if (apiSlot.start_date != null) {
      patch.start_date = String(apiSlot.start_date).substring(0, 10)
    }
    if (apiSlot.status != null) {
      patch.status = apiSlot.status
    }
  } else if (scope === 'single') {
    patch.skipped_dates = [
      ...new Set([
        ...(Array.isArray(current.skipped_dates)
          ? current.skipped_dates.map((d: string) => String(d).substring(0, 10))
          : []),
        fromDate,
      ]),
    ]
  } else {
    const from = parseYmd(fromDate)
    from.setDate(from.getDate() - 1)
    patch.end_date = formatDateForInput(from)
  }

  const nextStatus = String(patch.status ?? current.status ?? 'active')
  const nextEnd = String(patch.end_date ?? current.end_date ?? '').substring(0, 10)
  const start = String(patch.start_date ?? current.start_date ?? '').substring(0, 10)

  if (nextStatus !== 'active' || (start && nextEnd && nextEnd < start)) {
    clubRecurringSlots.value = clubRecurringSlots.value.filter((r) => Number(r.id) !== slotId)
    return
  }

  clubRecurringSlots.value[idx] = { ...current, ...patch }
}

async function executePlaceholderRelease(scope: 'single' | 'all_future') {
  const lesson = lessonToDelete.value
  if (!lesson?.is_recurring_placeholder || lesson.recurring_slot_id == null) return
  const id = Number(lesson.recurring_slot_id)
  const fromDate =
    (lesson.occurrence_date && String(lesson.occurrence_date).substring(0, 10))
    || (selectedDate.value ? toLocalYmd(selectedDate.value) : '')
    || formatDateForInput(new Date(lesson.start_time))
  if (!fromDate) {
    showError('Date d\'occurrence manquante', 'Planning')
    return
  }
  releasingRecurringSlotId.value = id
  try {
    const $api = getApiClient()
    const response = await $api.post(`/club/recurring-slots/${id}/release`, {
      scope,
      from_date: fromDate,
      reason: deleteReason.value || 'Suppression depuis le planning club',
    })
    if (response.data?.success) {
      applyLocalRecurringRelease(id, scope, fromDate, response.data?.data?.slot ?? null)
      const purgedIds = Array.isArray(response.data?.data?.purged_lesson_ids)
        ? response.data.data.purged_lesson_ids.map((x: number) => Number(x))
        : []
      if (purgedIds.length > 0) {
        const purged = new Set(purgedIds)
        lessons.value = lessons.value.filter((l) => !purged.has(Number(l.id)))
      }
      success(response.data.message || (scope === 'single' ? 'Occurrence retirée' : 'Série terminée'))
      closeDeleteModal()
      const rangeStart = loadedLessonsRange.value.start ?? undefined
      const rangeEnd = loadedLessonsRange.value.end ?? undefined
      await loadClubRecurringSlots(rangeStart, rangeEnd, { replace: true })
      return
    }
    showError(response.data?.message || 'Erreur lors de la suppression', 'Planning')
  } catch (err: any) {
    showError(err.response?.data?.message || err.message || 'Erreur lors de la suppression', 'Planning')
  } finally {
    releasingRecurringSlotId.value = null
  }
}

async function confirmAndReleaseRecurringPlaceholder(lesson: Lesson): Promise<void> {
  openPlaceholderDeleteModal(lesson)
}

function closeScheduleConflictModal() {
  showScheduleConflictModal.value = false
  scheduleConflictPayload.value = null
}

function onApplyPlanningAlternative(alt: PlanningAdviceAlternative) {
  const date = alt.first_occurrence_date
  const timeRaw = alt.start_time
    ? String(alt.start_time).length >= 5
      ? String(alt.start_time).slice(0, 5)
      : String(alt.start_time)
    : ''
  if (!date || !timeRaw) {
    warning('Créneau suggéré incomplet.', 'Planning')
    return
  }
  lessonForm.value.date = date
  lessonForm.value.time = timeRaw
  lessonForm.value.start_time = `${date}T${timeRaw}:00`
  if (selectedDate.value) {
    const d = new Date(`${date}T12:00:00`)
    if (!Number.isNaN(d.getTime())) {
      selectedDate.value = d
      selectedDateInput.value = date
    }
  }
  closeScheduleConflictModal()

  // Même modale pour la création et l'édition : c'est `editingLesson` qui distingue les deux.
  // Il n'a pas été vidé (le chemin d'échec n'appelle pas closeEditLessonModal), le formulaire
  // retrouve donc le cours en cours de modification et le créneau appliqué a une cible.
  showCreateLessonModal.value = true
  success(
    scheduleConflictContext.value === 'update'
      ? 'Créneau suggéré appliqué. Vérifiez le formulaire puis enregistrez la modification.'
      : 'Créneau suggéré appliqué. Vérifiez le formulaire puis créez le cours.',
    'Planning',
  )
}

/** Charge le cours puis ouvre la même modale d’édition que depuis le planning */
async function onScheduleConflictEditLesson(lessonId: number) {
  try {
    const $api = getApiClient()
    const response = await $api.get(`/lessons/${lessonId}`)
    if (!response.data?.success || !response.data.data) {
      showError(response.data?.message || 'Impossible de charger ce cours', 'Erreur')
      return
    }
    closeScheduleConflictModal()
    await openEditLessonModal(response.data.data as Lesson)
  } catch (e: any) {
    showError(e.response?.data?.message || 'Impossible de charger ce cours', 'Erreur')
  }
}

async function onScheduleConflictCancelLesson(lessonId: number) {
  closeScheduleConflictModal()
  await executeDeleteLesson(lessonId, 'single', 'cancel', 'Annulation depuis résolution de conflit planning')
}

async function onScheduleConflictReleaseRecurring(slotId: number) {
  if (
    !confirm(
      `Libérer la réservation récurrente #${slotId} ?\n\nLes cours déjà générés ne sont pas supprimés automatiquement.`
    )
  ) {
    return
  }
  releasingRecurringSlotId.value = slotId
  try {
    const $api = getApiClient()
    const response = await $api.post(`/club/recurring-slots/${slotId}/release`, {
      reason: 'Libération depuis résolution de conflit planning'
    })
    if (response.data?.success) {
      success('Créneau récurrent libéré')
      await refreshPlanningData()
      closeScheduleConflictModal()
    } else {
      showError(response.data?.message || 'Erreur lors de la libération', 'Libération')
    }
  } catch (err: any) {
    showError(err.response?.data?.message || err.message || 'Erreur lors de la libération', 'Libération')
  } finally {
    releasingRecurringSlotId.value = null
  }
}

async function handleReleaseRecurringFromModal(lesson: Lesson) {
  await confirmAndReleaseRecurringPlaceholder(lesson)
  // Ferme la fiche détail ; la modale de scope reste ouverte jusqu’à confirmation / annulation
  closeLessonModal()
}

// Charger les cours avec certificat médical en attente (bloc CM à valider)
async function loadPendingCertificates() {
  try {
    const { $api } = useNuxtApp()
    const response = await $api.get('/club/lessons/pending-certificates')
    const list = response.data?.data
    pendingCertificateLessons.value = Array.isArray(list) ? list : []
    if (import.meta.dev) {
      planningDevLog('[Planning] CM à valider:', pendingCertificateLessons.value.length, response.data)
      if (response.data?._debug) {
        planningDevLog('[Planning] pending-certificates _debug:', response.data._debug)
      }
    }
  } catch (err: any) {
    pendingCertificateLessons.value = []
    if (import.meta.dev) {
      console.warn('[Planning] Erreur chargement pending-certificates:', err?.response?.status, err?.response?.data)
    }
  }
}

const modalListsLoaded = ref(false)
let modalListsPromise: Promise<void> | null = null

/** Teachers / students : lazy au premier open modale. courseTypes chargé au mount (filtre DisciplinesList). */
async function ensureModalListsLoaded() {
  if (modalListsLoaded.value) return
  if (modalListsPromise) {
    await modalListsPromise
    return
  }
  modalListsPromise = (async () => {
    const tasks: Promise<void>[] = [loadTeachers(), loadStudents()]
    if (courseTypes.value.length === 0) {
      tasks.push(loadCourseTypes())
    }
    await Promise.all(tasks)
    modalListsLoaded.value = true
  })().finally(() => {
    modalListsPromise = null
  })
  await modalListsPromise
}

// Charger les enseignants du club
async function loadTeachers() {
  try {
    const { $api } = useNuxtApp()
    const response = await $api.get('/club/teachers')
    if (import.meta.dev) {
      planningDevLog('🔍 [Planning] Réponse enseignants:', response.data)
    }
    if (response.data.success) {
      // La clé est 'teachers' et non 'data' (voir ClubController::getTeachers)
      teachers.value = response.data.teachers || response.data.data || []
      if (import.meta.dev) {
        planningDevLog('✅ Enseignants chargés:', teachers.value.length)
      }
    }
  } catch (err: any) {
    console.error('Erreur chargement enseignants:', err)
    
    let errorMessage = 'Erreur lors du chargement des enseignants'
    if (err.response?.data?.message) {
      errorMessage = err.response.data.message
    } else if (err.message) {
      errorMessage = err.message
    }
    
    showError(errorMessage, 'Erreur de chargement')
  }
}

// Charger les élèves du club
async function loadStudents() {
  try {
    const { $api } = useNuxtApp()
    // Charger tous les élèves actifs pour la modale de création de cours
    // Utiliser un per_page élevé pour obtenir tous les élèves en une seule requête
    const response = await $api.get('/club/students', {
      params: {
        per_page: 1000, // Nombre élevé pour obtenir tous les élèves
        page: 1,
        status: 'active' // Seulement les élèves actifs
      }
    })
    if (import.meta.dev) {
      planningDevLog('🔍 [Planning] Réponse élèves:', response.data)
    }
    if (response.data.success) {
      students.value = response.data.data || []
      if (import.meta.dev) {
        planningDevLog('✅ Élèves chargés:', students.value.length)
      }
      
      // Si on a reçu exactement le nombre de per_page, il pourrait y avoir plus d'élèves
      // Dans ce cas, charger les pages suivantes
      if (response.data.pagination && response.data.pagination.last_page > 1) {
        const allStudents = [...students.value]
        for (let page = 2; page <= response.data.pagination.last_page; page++) {
          try {
            const nextPageResponse = await $api.get('/club/students', {
              params: {
                per_page: 1000,
                page: page,
                status: 'active'
              }
            })
            if (nextPageResponse.data.success && nextPageResponse.data.data) {
              allStudents.push(...nextPageResponse.data.data)
            }
          } catch (pageErr) {
            if (import.meta.dev) {
              console.warn(`Erreur chargement page ${page} des élèves:`, pageErr)
            }
          }
        }
        students.value = allStudents
        if (import.meta.dev) {
          planningDevLog('✅ Tous les élèves chargés:', students.value.length)
        }
      }
    }
  } catch (err: any) {
    console.error('Erreur chargement élèves:', err)
    
    let errorMessage = 'Erreur lors du chargement des élèves'
    if (err.response?.data?.message) {
      errorMessage = err.response.data.message
    } else if (err.message) {
      errorMessage = err.message
    }
    
    showError(errorMessage, 'Erreur de chargement')
  }
}

async function loadCourseTypes() {
  try {
    const { $api } = useNuxtApp()
    const response = await $api.get('/course-types')
    
    if (response.data.success) {
      courseTypes.value = response.data.data
      if (import.meta.dev) {
        planningDevLog('✅ Types de cours chargés:', courseTypes.value.length)
        planningDevLog('📋 Détail des types de cours:', courseTypes.value.map(ct => ({
          id: ct.id,
          name: ct.name,
          discipline_id: ct.discipline_id,
          duration_minutes: ct.duration_minutes,
          price: ct.price
        })))
      }
    }
  } catch (err: any) {
    console.error('Erreur chargement types de cours:', err)
    
    let errorMessage = 'Erreur lors du chargement des types de cours'
    if (err.response?.data?.message) {
      errorMessage = err.response.data.message
    } else if (err.message) {
      errorMessage = err.message
    }
    
    showError(errorMessage, 'Erreur de chargement')
  }
}

// Calculer les jours de la semaine disponibles basés sur les créneaux
function updateAvailableDays() {
  const days = new Set<number>()
  openSlots.value.forEach(slot => {
    if (slot.is_active) {
      days.add(slot.day_of_week)
    }
  })
  availableDaysOfWeek.value = Array.from(days).sort()
  planningDevLog('📅 Jours disponibles:', availableDaysOfWeek.value)
}

// Vérifier si une date correspond à un jour disponible
function isDateAvailable(dateStr: string): boolean {
  if (!dateStr) return false
  const date = new Date(dateStr)
  const dayOfWeek = date.getDay()
  return availableDaysOfWeek.value.includes(dayOfWeek)
}

// Gestion de la modale
async function openSlotModal(slot?: OpenSlot) {
  if (slot) {
    // Recharger le slot depuis la DB pour avoir le statut actuel
    try {
      const { $api } = useNuxtApp()
      planningDevLog('🔄 [openSlotModal] Rechargement du créneau depuis la DB:', slot.id)
      
      const response = await $api.get(`/club/open-slots/${slot.id}`)
      
      if (response.data.success && response.data.data) {
        const freshSlot = response.data.data
        planningDevLog('✅ [openSlotModal] Créneau rechargé depuis la DB:', {
          id: freshSlot.id,
          is_active: freshSlot.is_active
        })
        
        editingSlot.value = freshSlot
        slotForm.value = {
          day_of_week: freshSlot.day_of_week,
          start_time: formatTime(freshSlot.start_time),
          end_time: formatTime(freshSlot.end_time),
          discipline_id: freshSlot.discipline_id,
          duration: freshSlot.duration || 60,
          price: freshSlot.price || 0,
          max_capacity: freshSlot.max_capacity || 1,
          max_slots: freshSlot.max_slots || 1,
          is_active: freshSlot.is_active ?? true // Utiliser le statut de la DB
        }
      } else {
        // Fallback : utiliser le slot passé en paramètre si le rechargement échoue
        console.warn('⚠️ [openSlotModal] Échec rechargement, utilisation du slot local')
        editingSlot.value = slot
        slotForm.value = {
          day_of_week: slot.day_of_week,
          start_time: formatTime(slot.start_time),
          end_time: formatTime(slot.end_time),
          discipline_id: slot.discipline_id,
          duration: slot.duration || 60,
          price: slot.price || 0,
          max_capacity: slot.max_capacity || 1,
          max_slots: slot.max_slots || 1,
          is_active: slot.is_active ?? true
        }
      }
    } catch (error: any) {
      console.error('❌ [openSlotModal] Erreur lors du rechargement du créneau:', error)
      
      // Afficher un avertissement mais continuer avec le slot local
      warning('Impossible de recharger le créneau depuis le serveur. Utilisation des données locales.', 'Avertissement')
      
      // Fallback : utiliser le slot passé en paramètre
      editingSlot.value = slot
      slotForm.value = {
        day_of_week: slot.day_of_week,
        start_time: formatTime(slot.start_time),
        end_time: formatTime(slot.end_time),
        discipline_id: slot.discipline_id,
        duration: slot.duration || 60,
        price: slot.price || 0,
        max_capacity: slot.max_capacity || 1,
        max_slots: slot.max_slots || 1,
        is_active: slot.is_active ?? true
      }
    }
  } else {
    editingSlot.value = null
    slotForm.value = {
      day_of_week: 1,
      start_time: '09:00',
      end_time: '10:00',
      discipline_id: null,
      duration: 60,
      price: 0,
      max_capacity: 1,
      max_slots: 1,
      is_active: true
    }
  }
  showSlotModal.value = true
}

function closeSlotModal() {
  showSlotModal.value = false
  editingSlot.value = null
}

async function saveSlot() {
  try {
    saving.value = true
    const { $api } = useNuxtApp()
    
    // S'assurer que is_active est toujours un booléen (pas undefined)
    const isActive = slotForm.value.is_active !== undefined ? Boolean(slotForm.value.is_active) : true
    
    const payload = {
      day_of_week: slotForm.value.day_of_week,
      start_time: slotForm.value.start_time,
      end_time: slotForm.value.end_time,
      discipline_id: slotForm.value.discipline_id,
      duration: slotForm.value.duration,
      price: slotForm.value.price,
      max_capacity: slotForm.value.max_capacity,
      max_slots: slotForm.value.max_slots,
      is_active: isActive
    }
    
    planningDevLog('💾 [saveSlot] Envoi du payload:', {
      ...payload,
      is_active_type: typeof payload.is_active,
      is_active_value: payload.is_active
    })
    
    if (editingSlot.value) {
      // Mise à jour
      const response = await $api.put(`/club/open-slots/${editingSlot.value.id}`, payload)
      planningDevLog('✅ Créneau mis à jour:', response.data)
    } else {
      // Création
      const response = await $api.post('/club/open-slots', payload)
      planningDevLog('✅ Créneau créé:', response.data)
    }
    
    // Recharger la liste
    await loadOpenSlots()
    success(editingSlot.value ? 'Créneau mis à jour avec succès' : 'Créneau créé avec succès', 'Succès')
    closeSlotModal()
  } catch (err: any) {
    console.error('Erreur sauvegarde créneau:', err)
    console.error('Détails de l\'erreur:', {
      message: err.message,
      response: err.response?.data,
      status: err.response?.status
    })
    
    let errorMessage = 'Erreur lors de la sauvegarde du créneau'
    if (err.response?.data?.message) {
      errorMessage = err.response.data.message
    } else if (err.response?.data?.errors) {
      const errors = err.response.data.errors
      if (typeof errors === 'object') {
        const formattedErrors = Object.entries(errors)
          .map(([field, msgs]) => {
            const messages = Array.isArray(msgs) ? msgs : [msgs]
            return messages.join(', ')
          })
          .join('\n')
        errorMessage = formattedErrors
      } else {
        errorMessage = errors
      }
    } else if (err.message) {
      errorMessage = err.message
    }
    
    showError(errorMessage, 'Erreur de sauvegarde')
  } finally {
    saving.value = false
  }
}

async function deleteSlot(id: number) {
  if (!confirm('Êtes-vous sûr de vouloir supprimer ce créneau ?')) {
    return
  }
  
  try {
    const { $api } = useNuxtApp()
    await $api.delete(`/club/open-slots/${id}`)
    planningDevLog('✅ Créneau supprimé')

    if (selectedSlot.value?.id === id) {
      selectedSlot.value = null
    }
    closeSlotModal()
    
    // Recharger la liste
    await loadOpenSlots()
    success('Créneau supprimé avec succès', 'Succès')
  } catch (err: any) {
    console.error('Erreur suppression créneau:', err)
    
    let errorMessage = 'Erreur lors de la suppression du créneau'
    if (err.response?.data?.message) {
      errorMessage = err.response.data.message
    } else if (err.message) {
      errorMessage = err.message
    }
    
    showError(errorMessage, 'Erreur de suppression')
  }
}

async function deleteSlotFromModal() {
  if (!editingSlot.value?.id) return
  await deleteSlot(editingSlot.value.id)
}

async function openCreateLessonModal(slot?: OpenSlot, customTime?: string, explicitDate?: string) {
  await ensureModalListsLoaded()

  if (import.meta.dev) {
  planningDevLog('📝 [openCreateLessonModal] DÉBUT - Avant mise à jour selectedSlotForLesson', {
    hasSlot: !!slot,
    slotId: slot?.id,
    slotDisciplineId: slot?.discipline_id,
    slotDisciplineName: slot?.discipline?.name,
    slotHasCourseTypes: !!slot?.course_types,
    slotCourseTypesCount: slot?.course_types?.length || 0,
    slotCourseTypes: slot?.course_types?.map(ct => ct.name) || [],
    totalCourseTypes: courseTypes.value.length,
    currentSelectedSlot: selectedSlotForLesson.value?.id
  })
  }

  selectedSlotForLesson.value = slot || null

  // Initialiser le formulaire AVANT d'ouvrir la modale (jour / heure choisis : date explicite ou sélection, heure plage ou début créneau)
  if (slot) {
    let dateToUse: Date
    if (explicitDate && /^\d{4}-\d{2}-\d{2}$/.test(explicitDate)) {
      dateToUse = new Date(explicitDate + 'T00:00:00')
      selectedDate.value = dateToUse
      selectedDateInput.value = explicitDate
      planningDevLog('📅 [openCreateLessonModal] Date explicite (ex. depuis Plages disponibles):', explicitDate)
    } else if (selectedDate.value && selectedDate.value.getDay() === slot.day_of_week) {
      dateToUse = new Date(selectedDate.value)
      planningDevLog('📅 [openCreateLessonModal] Utilisation de la date sélectionnée:', formatDateForInput(dateToUse))
    } else {
      dateToUse = getDefaultDateForSlotDay(slot.day_of_week)
      selectedDate.value = dateToUse
      selectedDateInput.value = formatDateForInput(dateToUse)
      planningDevLog('📅 [openCreateLessonModal] Date par défaut du créneau:', formatDateForInput(dateToUse))
    }

    const dateStr = formatDateForInput(dateToUse)
    // Heure de la plage (bouton sur une plage) ou heure de début du créneau (bouton vert)
    const timeStr = customTime ?? slot.start_time.substring(0, 5)
    createLessonRequestedTime.value = customTime ?? null

    let courseTypeId = null
    let initialDuration = slot.duration || 60
    let initialPrice = slot.price || 0

    const slotCourseTypes = slot.course_types || []
    if (slotCourseTypes.length > 0) {
      const matchingCourseType = slotCourseTypes.find(ct =>
        ct.discipline_id === slot.discipline_id || !ct.discipline_id
      ) || slotCourseTypes[0]

      if (matchingCourseType) {
        courseTypeId = matchingCourseType.id
        initialDuration = matchingCourseType.duration_minutes || matchingCourseType.duration || initialDuration
        initialPrice = matchingCourseType.price || initialPrice
      }

      planningDevLog('🔍 Recherche type de cours pour discipline', slot.discipline_id, ':', {
        found: !!matchingCourseType,
        selectedId: courseTypeId,
        selectedName: matchingCourseType?.name,
        slotCourseTypes: slotCourseTypes.map(ct => ({ id: ct.id, name: ct.name, discipline_id: ct.discipline_id })),
        allTypes: courseTypes.value.map(ct => ({ id: ct.id, name: ct.name, discipline_id: ct.discipline_id }))
      })
    } else {
      if (slot.discipline_id) {
        const matchingCourseType = courseTypes.value.find(ct => ct.discipline_id === slot.discipline_id)
        if (matchingCourseType) {
          courseTypeId = matchingCourseType.id
          initialDuration = matchingCourseType.duration_minutes || matchingCourseType.duration || initialDuration
          initialPrice = matchingCourseType.price || initialPrice
        }
        planningDevLog('⚠️ [openCreateLessonModal] Aucun type de cours dans le créneau, recherche dans tous les types:', {
          found: !!matchingCourseType,
          selectedId: courseTypeId
        })
      }
    }

    lessonForm.value = {
      teacher_id: null,
      student_id: null,
      course_type_id: courseTypeId,
      date: dateStr,
      time: timeStr,
      start_time: `${dateStr}T${timeStr}:00`,
      duration: initialDuration,
      price: initialPrice,
      notes: '',
      est_legacy: false,
      deduct_from_subscription: true,
      force_subscription_override: false,
      recurring_interval: 1,
      change_recurring_interval: false,
      update_scope: 'single'
    }
  } else {
    createLessonRequestedTime.value = null
    lessonForm.value = {
      teacher_id: null,
      student_id: null,
      course_type_id: null,
      date: '',
      time: '',
      start_time: '',
      duration: 60,
      price: 0,
      notes: '',
      est_legacy: false,
      deduct_from_subscription: true,
      force_subscription_override: false,
      recurring_interval: 1,
      change_recurring_interval: false,
      update_scope: 'single'
    }
  }

  showCreateLessonModal.value = true
  await nextTick()
}

function closeCreateLessonModal() {
  planningDevLog('🚪 [closeCreateLessonModal] Fermeture modale')
  showCreateLessonModal.value = false
  createLessonRequestedTime.value = null
  
  // Si on était en mode édition, utiliser closeEditLessonModal
  if (editingLesson.value) {
    closeEditLessonModal()
    return
  }
  
  // Réinitialiser le formulaire
  lessonForm.value = {
    teacher_id: null,
    student_id: null,
    course_type_id: null,
    date: '',
    time: '',
    start_time: '',
    duration: 60,
    price: 0,
    notes: '',
    est_legacy: false,
    deduct_from_subscription: true,
    force_subscription_override: false,
    recurring_interval: 1,
    change_recurring_interval: false,
    update_scope: 'single'
  }
  
  // Ne pas réinitialiser selectedSlotForLesson immédiatement pour éviter
  // que le computed retourne tous les types pendant la fermeture
  setTimeout(() => {
    selectedSlotForLesson.value = null
    planningDevLog('🧹 [closeCreateLessonModal] selectedSlotForLesson réinitialisé après délai')
  }, 100)
}

// Ouvrir la modale d'édition d'un cours
async function openEditLessonModal(lesson: Lesson) {
  if (lesson.is_recurring_placeholder) {
    navigateTo('/club/recurring-slots')
    return
  }
  await ensureModalListsLoaded()
  editingLesson.value = lesson
  
  if (import.meta.dev) {
  planningDevLog('📝 [openEditLessonModal] Chargement des données du cours:', {
    id: lesson.id,
    start_time: lesson.start_time,
    course_type: lesson.course_type,
    est_legacy: (lesson as any).est_legacy,
    subscription_instances: (lesson as any).subscription_instances,
    teacher: lesson.teacher
  })
  }
  // Extraire la date et l'heure depuis start_time
  if (lesson.start_time) {
    const dateTime = new Date(lesson.start_time)
    // Utiliser formatDateForInput pour éviter les problèmes de timezone (toISOString convertit en UTC)
    lessonForm.value.date = formatDateForInput(dateTime)
    // Extraire l'heure en utilisant formatLessonTime pour garantir la cohérence avec l'affichage
    // formatLessonTime retourne "HH:MM" depuis une chaîne datetime ISO
    const timeString = formatLessonTime(lesson.start_time)
    lessonForm.value.time = timeString
    
    // Sauvegarder l'horaire original pour détecter les changements
    originalLessonTime.value = {
      date: lessonForm.value.date,
      time: lessonForm.value.time
    }
    originalTeacherId.value = lesson.teacher_id != null ? Number(lesson.teacher_id) : null
    
    planningDevLog('📅 [openEditLessonModal] Date et heure extraites:', {
      date: lessonForm.value.date,
      time: lessonForm.value.time,
      start_time: lesson.start_time,
      dateTimeLocal: dateTime.toLocaleString('fr-FR'),
      timeString: timeString,
      originalTime: originalLessonTime.value
    })
    
    // Trouver le créneau qui contient l'heure du cours (même jour ET plage horaire contenant start_time)
    // pour éviter de sélectionner le premier créneau du jour et écraser l'heure par la 1ère plage
    const dayOfWeek = dateTime.getDay() // 0 = dimanche, 1 = lundi, etc.
    const slotsSameDay = openSlots.value.filter(slot => slot.day_of_week === dayOfWeek)
    const lessonStartStr = timeString // "HH:MM"
    const duration = lesson.start_time && lesson.end_time
      ? Math.round((new Date(lesson.end_time).getTime() - new Date(lesson.start_time).getTime()) / (1000 * 60))
      : 60
    const matchingSlot = findSlotContainingTime(slotsSameDay, lessonStartStr, duration) ?? slotsSameDay[0] ?? null
    if (matchingSlot) {
      selectedSlotForLesson.value = matchingSlot
      planningDevLog('🎯 [openEditLessonModal] Créneau trouvé (contenant l\'heure du cours):', {
        day_of_week: dayOfWeek,
        slot_id: matchingSlot.id,
        slot_start: matchingSlot.start_time,
        slot_end: matchingSlot.end_time,
        lesson_time: lessonStartStr
      })
    } else {
      selectedSlotForLesson.value = null
      console.warn('⚠️ [openEditLessonModal] Aucun créneau trouvé pour le jour:', dayOfWeek)
    }
    
    // La modale CreateLessonModal chargera automatiquement les cours existants
    // via ses watchers quand elle sera montée, donc pas besoin de charger ici
  }
  
  // Remplir les autres champs
  lessonForm.value.teacher_id = lesson.teacher?.id || null
  lessonForm.value.student_id = lesson.student?.id || (lesson.students && lesson.students.length > 0 ? lesson.students[0].id : null)
  lessonForm.value.course_type_id = lesson.course_type?.id || null
  lessonForm.value.update_scope = 'single' // Par défaut, modifier uniquement ce cours
  lessonForm.value.change_recurring_interval = false
  lessonForm.value.recurring_interval = 0
  
  // Calculer la durée en minutes
  if (lesson.start_time && lesson.end_time) {
    const start = new Date(lesson.start_time)
    const end = new Date(lesson.end_time)
    lessonForm.value.duration = Math.round((end.getTime() - start.getTime()) / (1000 * 60))
  }
  
  lessonForm.value.price = lesson.price || 0
  lessonForm.value.notes = lesson.notes || ''
  
  // DCL/NDCL : est_legacy = false pour DCL, true pour NDCL
  lessonForm.value.est_legacy = (lesson as any).est_legacy !== undefined ? Boolean((lesson as any).est_legacy) : false
  planningDevLog('🏷️ [openEditLessonModal] Classification chargée:', {
    est_legacy: lessonForm.value.est_legacy,
    label: lessonForm.value.est_legacy ? 'NDCL' : 'DCL',
    raw_value: (lesson as any).est_legacy
  })
  
  // Déduction d'abonnement : utiliser directement le champ du cours, sinon vérifier les abonnements liés
  if ((lesson as any).deduct_from_subscription !== undefined) {
    lessonForm.value.deduct_from_subscription = Boolean((lesson as any).deduct_from_subscription)
  } else {
    // Fallback : vérifier si le cours a des abonnements liés
    const hasSubscriptionInstances = (lesson as any).subscription_instances && Array.isArray((lesson as any).subscription_instances) && (lesson as any).subscription_instances.length > 0
    lessonForm.value.deduct_from_subscription = hasSubscriptionInstances
  }
  planningDevLog('💳 [openEditLessonModal] Déduction d\'abonnement chargée:', {
    deduct_from_subscription: lessonForm.value.deduct_from_subscription,
    raw_value: (lesson as any).deduct_from_subscription,
    has_subscription_instances: (lesson as any).subscription_instances?.length > 0
  })
  
  showCreateLessonModal.value = true
  
  // Attendre un tick pour que le composant soit monté et charger les cours existants pour la date
  await nextTick()
  if (lessonForm.value.date && selectedSlotForLesson.value) {
    // Le watcher dans CreateLessonModal chargera automatiquement les cours existants
  }
}

// Fermer la modale d'édition
function closeEditLessonModal() {
  editingLesson.value = null
  selectedSlotForLesson.value = null
  showCreateLessonModal.value = false
  // Réinitialiser les variables de confirmation
  showUpdateScopeModal.value = false
  pendingUpdatePayload.value = null
  futureLessonsCount.value = 0
  originalLessonTime.value = null
  originalTeacherId.value = null
  forceTeacherOnExceptions.value = false
  pendingTeacherChange.value = false
  // Réinitialiser le formulaire
  lessonForm.value = {
    teacher_id: null,
    student_id: null,
    course_type_id: null,
    date: '',
    time: '',
    start_time: '',
    duration: 60,
    price: 0,
    notes: '',
    est_legacy: false,
    deduct_from_subscription: true,
    force_subscription_override: false,
    recurring_interval: 1,
    change_recurring_interval: false,
    update_scope: 'single'
  }
}

// Gestion de la sélection de créneau
function handleSlotSelection(slot: OpenSlot) {
  planningDevLog('🎯 [handleSlotSelection] Créneau sélectionné:', slot.id)
  selectedSlot.value = slot
  
  // 📅 Initialiser la date à la prochaine occurrence du créneau
  selectedDate.value = getNextOccurrence(slot.day_of_week)
  selectedDateInput.value = formatDateForInput(selectedDate.value)
  
  // Fermer automatiquement le dropdown SlotsList
  // (géré par le composant lui-même via isOpen = false)
}

async function createLesson() {
  // Si on est en mode édition, utiliser updateLesson
  if (editingLesson.value) {
    return updateLesson()
  }
  
  try {
    saving.value = true
    const { $api } = useNuxtApp()
    
    // 🔍 DEBUG : Afficher l'état du formulaire
    planningDevLog('🔍 [createLesson] État du formulaire:', {
      teacher_id: lessonForm.value.teacher_id,
      teacher_id_type: typeof lessonForm.value.teacher_id,
      student_id: lessonForm.value.student_id,
      course_type_id: lessonForm.value.course_type_id,
      date: lessonForm.value.date,
      time: lessonForm.value.time,
      duration: lessonForm.value.duration,
      price: lessonForm.value.price,
      fullForm: JSON.parse(JSON.stringify(lessonForm.value))
    })
    
    // Validations
    const validationErrors = []
    
    if (!lessonForm.value.teacher_id) {
      console.error('❌ [createLesson] teacher_id est vide:', lessonForm.value.teacher_id)
      validationErrors.push('Veuillez sélectionner un enseignant')
    }
    
    if (!lessonForm.value.course_type_id) {
      validationErrors.push('Veuillez sélectionner un type de cours')
    }
    
    if (!lessonForm.value.date || !lessonForm.value.time) {
      validationErrors.push('Veuillez sélectionner une date et une heure')
    }
    
    // Vérifier que la date correspond à un jour disponible
    if (lessonForm.value.date && !isDateAvailable(lessonForm.value.date)) {
      validationErrors.push('Cette date ne correspond à aucun créneau disponible pour ce jour de la semaine')
    }
    
    // Vérifier la durée
    if (!lessonForm.value.duration || lessonForm.value.duration < 15) {
      validationErrors.push('La durée du cours doit être d\'au moins 15 minutes')
    }
    
    // Vérifier le prix
    if (lessonForm.value.price === null || lessonForm.value.price === undefined || lessonForm.value.price < 0) {
      validationErrors.push('Le prix du cours doit être un nombre positif')
    }
    
    // Vérifier que le type de cours correspond à la discipline du créneau
    // ⚠️ NOTE : Pour l'instant, les course_types ont tous discipline_id = NULL
    // Cette validation est donc désactivée car elle bloquerait toujours
    // TODO : Activer quand les course_types auront leurs discipline_id correctement renseignés
    /*
    if (selectedSlotForLesson.value && lessonForm.value.course_type_id) {
      const selectedCourseType = courseTypes.value.find(ct => ct.id === lessonForm.value.course_type_id)
      // Vérifier uniquement si le course_type a un discipline_id défini (pas NULL)
      if (selectedCourseType && selectedCourseType.discipline_id && selectedCourseType.discipline_id !== selectedSlotForLesson.value.discipline_id) {
        validationErrors.push('Le type de cours sélectionné ne correspond pas à la discipline du créneau')
      }
    }
    */
    
    // Afficher les erreurs s'il y en a
    if (validationErrors.length > 0) {
      warning(validationErrors.join('\n'), 'Erreurs de validation')
      return
    }
    
    // Formater start_time correctement avec les secondes pour Laravel
    let startTime = lessonForm.value.start_time
    // Toujours construire depuis date et time pour garantir le bon format
    if (lessonForm.value.date && lessonForm.value.time) {
      const timeStr = lessonForm.value.time.includes(':') && lessonForm.value.time.split(':').length === 2
        ? `${lessonForm.value.time}:00`
        : lessonForm.value.time
      startTime = `${lessonForm.value.date}T${timeStr}`
    } else if (startTime && startTime.match(/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/)) {
      // Si le format est YYYY-MM-DDTHH:mm (sans secondes), ajouter les secondes
      startTime = `${startTime}:00`
    }
    
    const payload = {
      teacher_id: lessonForm.value.teacher_id,
      student_id: lessonForm.value.student_id,
      course_type_id: lessonForm.value.course_type_id,
      start_time: startTime,
      duration: lessonForm.value.duration,
      price: lessonForm.value.price,
      notes: lessonForm.value.notes,
      // Champs pour les commissions
      // DCL = false, NDCL = true
      // Convertir explicitement en boolean pour garantir la bonne valeur
      est_legacy: Boolean(lessonForm.value.est_legacy === true || lessonForm.value.est_legacy === 'true'),
      // Déduction d'abonnement (par défaut true)
      deduct_from_subscription: lessonForm.value.deduct_from_subscription !== false,
      force_subscription_override: lessonForm.value.force_subscription_override === true,
      // 0 = une seule séance (déduction abo possible sans récurrence / sans validation 26 sem.)
      recurring_interval: Math.max(0, Math.min(52, Number.isFinite(Number(lessonForm.value.recurring_interval))
        ? Number(lessonForm.value.recurring_interval)
        : 0))
    }
    
    planningDevLog('📤 Création du cours avec payload:', payload)
    
    const response = await $api.post('/lessons', payload)
    
    if (response.data.success) {
      planningDevLog('✅ Cours créé:', response.data.data)
      success('Cours créé avec succès', 'Succès')
      
      // Recharger les cours et les récurrences (affichage séries / placeholders)
      await refreshPlanningData()
      
      // Conserver la date sélectionnée dans "Cours programmés" si elle existe
      // et correspond au jour du créneau sélectionné
      if (selectedDate.value && selectedSlot.value && 
          selectedDate.value.getDay() === selectedSlot.value.day_of_week) {
        // La date est déjà correcte, pas besoin de la modifier
        planningDevLog('📅 [createLesson] Conservation de la date sélectionnée:', selectedDate.value.toISOString().split('T')[0])
      } else if (selectedSlot.value && lessonForm.value.date) {
        // Si une date a été sélectionnée dans le formulaire et qu'un créneau est sélectionné,
        // mettre à jour selectedDate pour rester sur cette date
        const createdDate = new Date(lessonForm.value.date + 'T00:00:00')
        if (createdDate.getDay() === selectedSlot.value.day_of_week) {
          selectedDate.value = createdDate
          selectedDateInput.value = formatDateForInput(createdDate)
          planningDevLog('📅 [createLesson] Mise à jour de selectedDate avec la date du cours créé:', selectedDate.value.toISOString().split('T')[0])
        }
      }
      
      closeCreateLessonModal()
    } else {
      showError(response.data.message || 'Erreur lors de la création du cours', 'Erreur')
    }
  } catch (err: any) {
    console.error('Erreur création cours:', err)
    
    // Gérer les différents types d'erreurs
    let errorMessage = 'Erreur lors de la création du cours'
    const data = err.response?.data
    
    if (data?.message) {
      errorMessage = data.message
      if (data.hint && typeof data.hint === 'string') {
        errorMessage += '\n\n' + data.hint
      }
      // Enrichir avec les conflits de récurrence si présents (422)
      if (data.conflicts?.length) {
        const dates = [...new Set(
          data.conflicts.map((c: { date?: string }) => c.date).filter(Boolean) as string[]
        )].slice(0, 8)
        if (dates.length) {
          errorMessage += '\nDates concernées : ' + dates.join(', ')
        }
        const typeSet = [...new Set(
          data.conflicts.map((c: { type?: string }) => c.type).filter(Boolean) as string[]
        )]
        if (typeSet.length) {
          errorMessage += '\nTypes : ' + typeSet.join(', ')
        }
        const dupIds = data.duplicate_recurring_slot_ids
        if (Array.isArray(dupIds) && dupIds.length) {
          errorMessage += '\n\nRéf. créneau récurrent : #' + dupIds.join(', #')
          errorMessage += '\n→ Menu Club → Créneaux récurrents pour modifier ou libérer la réservation.'
        }
        const withDiag = data.conflicts.find((c: { recurring_slot?: Record<string, unknown> }) => c.recurring_slot && typeof c.recurring_slot === 'object') as { recurring_slot?: Record<string, unknown> } | undefined
        if (withDiag?.recurring_slot) {
          const d = withDiag.recurring_slot
          const t0 = typeof d.start_time === 'string' ? d.start_time.slice(0, 5) : String(d.start_time ?? '')
          const t1 = typeof d.end_time === 'string' ? d.end_time.slice(0, 5) : String(d.end_time ?? '')
          errorMessage += '\n\n— Détail enregistrement récurrent #' + String(d.id ?? '') + ' : '
            + (d.teacher_name != null ? String(d.teacher_name) : 'enseignant #' + String(d.teacher_id ?? ''))
            + ' + '
            + (d.student_name != null ? String(d.student_name) : 'élève #' + String(d.student_id ?? ''))
            + ', créneau ' + t0 + '–' + t1 + ' — si ce n’est pas votre intention, libérez ce créneau récurrent.'
        }
        errorMessage += '\n\nPour une séance ponctuelle sans dupliquer la série : choisissez « Une seule séance » ou désactivez la déduction d’abonnement. Sinon, changez le jour ou l’horaire.'
      } else if (data.errors?.recurring?.length) {
        const recurringErrors = Array.isArray(data.errors.recurring) ? data.errors.recurring : [data.errors.recurring]
        errorMessage += '\n' + recurringErrors.slice(0, 5).join('\n')
        errorMessage += '\n\nCréez le cours sans récurrence ou choisissez un autre créneau.'
      }
    } else if (data?.errors) {
      const errors = data.errors
      if (typeof errors === 'object') {
        const formattedErrors = Object.entries(errors)
          .map(([field, msgs]) => {
            const messages = Array.isArray(msgs) ? msgs : [msgs]
            return messages.join(', ')
          })
          .join('\n')
        errorMessage = formattedErrors
      } else {
        errorMessage = errors
      }
    } else if (err.message) {
      errorMessage = err.message
    }

    if (!openScheduleConflictFrom(data, errorMessage, 'create')) {
      showError(errorMessage, 'Erreur de création')
    }
  } finally {
    saving.value = false
  }
}

// Vérifier si l'horaire a changé
function hasTimeChanged(): boolean {
  if (!editingLesson.value || !originalLessonTime.value) return false
  
  return lessonForm.value.date !== originalLessonTime.value.date || 
         lessonForm.value.time !== originalLessonTime.value.time
}

function hasTeacherChanged(): boolean {
  if (!editingLesson.value) return false
  const current = lessonForm.value.teacher_id != null ? Number(lessonForm.value.teacher_id) : null
  return current !== originalTeacherId.value
}

// Charger le nombre de cours futurs de l'abonnement
async function loadFutureLessonsCount() {
  if (!editingLesson.value) {
    futureLessonsCount.value = 0
    return
  }
  
  const lesson = editingLesson.value as any
  const subscriptionInstances = lesson.subscription_instances || 
                                lesson.student?.subscription_instances ||
                                (lesson.students && lesson.students.length > 0 ? lesson.students[0].subscription_instances : null)
  
  planningDevLog('🔍 [loadFutureLessonsCount] Début du chargement', {
    hasLesson: !!editingLesson.value,
    hasSubscriptionInstances: !!subscriptionInstances,
    subscriptionInstancesCount: subscriptionInstances?.length || 0
  })
  
  if (!subscriptionInstances || subscriptionInstances.length === 0) {
    planningDevLog('⚠️ [loadFutureLessonsCount] Aucune instance d\'abonnement trouvée')
    futureLessonsCount.value = 0
    return
  }
  
  try {
    const { $api } = useNuxtApp()
    const subscriptionInstanceId = subscriptionInstances[0].id
    const currentLessonDate = new Date(editingLesson.value.start_time)
    
    planningDevLog('📅 [loadFutureLessonsCount] Paramètres', {
      subscriptionInstanceId,
      currentLessonDate: currentLessonDate.toISOString().split('T')[0],
      startTime: editingLesson.value.start_time
    })
    
    // Récupérer les cours futurs de cet abonnement
    const response = await $api.get(`/club/subscription-instances/${subscriptionInstanceId}/future-lessons`, {
      params: {
        after_date: currentLessonDate.toISOString().split('T')[0]
      }
    })
    
    planningDevLog('✅ [loadFutureLessonsCount] Réponse API', {
      success: response.data.success,
      count: response.data.data?.count,
      data: response.data.data
    })
    
    if (response.data.success) {
      futureLessonsCount.value = response.data.data?.count || 0
      planningDevLog('✅ [loadFutureLessonsCount] Nombre de cours futurs:', futureLessonsCount.value)
    } else {
      console.warn('⚠️ [loadFutureLessonsCount] Réponse non réussie:', response.data)
      futureLessonsCount.value = 0
    }
  } catch (err: any) {
    console.error('❌ [loadFutureLessonsCount] Erreur chargement cours futurs:', err)
    console.error('❌ [loadFutureLessonsCount] Détails erreur:', {
      message: err.message,
      response: err.response?.data,
      status: err.response?.status
    })
    futureLessonsCount.value = 0
  }
}

// Confirmer la mise à jour pour ce cours uniquement
async function confirmUpdateSingleLesson() {
  try {
    lessonForm.value.update_scope = 'single'
    await performUpdate(pendingUpdatePayload.value, 'single')
  } finally {
    showUpdateScopeModal.value = false
  }
}

// Confirmer la mise à jour pour tous les cours futurs
async function confirmUpdateAllFutureLessons() {
  if (futureLessonsCount.value === 0) return
  try {
    lessonForm.value.update_scope = 'all_future'
    await performUpdate(pendingUpdatePayload.value, 'all_future')
  } finally {
    showUpdateScopeModal.value = false
  }
}

// Effectuer la mise à jour
async function performUpdate(updatePayload: any, scope: 'single' | 'all_future') {
  if (!editingLesson.value) return
  
  try {
    saving.value = true
    const { $api } = useNuxtApp()
    
    // Ajouter le scope à la payload
    const payloadWithScope = {
      ...updatePayload,
      update_scope: scope // 'single' ou 'all_future'
    }

    if (scope === 'all_future' && forceTeacherOnExceptions.value) {
      payloadWithScope.force_teacher_on_exceptions = true
    }
    
    // Inclure recurring_interval seulement si changement d'intervalle explicite
    if (
      scope === 'all_future'
      && lessonForm.value.change_recurring_interval
      && lessonForm.value.recurring_interval >= 1
    ) {
      payloadWithScope.recurring_interval = lessonForm.value.recurring_interval
    }
    
    planningDevLog('📤 Mise à jour du cours avec payload:', payloadWithScope)
    
    // Mettre à jour le cours
    const response = await $api.put(`/lessons/${editingLesson.value.id}`, payloadWithScope)
    
    if (!response.data.success) {
      // Ne pas fermer la modale d'édition : « Appliquer au formulaire » doit avoir une cible.
      if (!openScheduleConflictFrom(response.data, 'Conflits sur les 26 prochaines semaines.', 'update')) {
        showError(response.data.message || 'Erreur lors de la modification', 'Erreur')
      }
      return
    }
    
    const updatedCount = Number(response.data.updated_future_lessons_count ?? futureLessonsCount.value ?? 0)
    const skippedCount = Number(response.data.skipped_future_lessons_count ?? 0)
    let message = response.data.message || 'Cours modifié avec succès'
    if (scope === 'all_future' && updatedCount > 0 && !response.data.message) {
      message = `Cours modifié avec succès. ${updatedCount} cours futur(s) ont également été mis à jour.`
    }
    if (scope === 'all_future' && skippedCount > 0 && !String(message).includes('conservée')) {
      message += ` ${skippedCount} occurrence(s) conservée(s) (moniteur différent).`
    }
    
    success(message, 'Succès')
    
    // Mettre à jour la relation abonnement si nécessaire
    if (editingLesson.value.id) {
      try {
        await $api.put(`/lessons/${editingLesson.value.id}/subscription`, {
          deduct_from_subscription: lessonForm.value.deduct_from_subscription !== false
        })
      } catch (subErr) {
        console.warn('Erreur lors de la mise à jour de la relation abonnement:', subErr)
      }
    }
    
    await refreshPlanningData()
    closeEditLessonModal()
    
    // Réinitialiser les variables
    pendingUpdatePayload.value = null
    futureLessonsCount.value = 0
    originalLessonTime.value = null
    originalTeacherId.value = null
    forceTeacherOnExceptions.value = false
    pendingTeacherChange.value = false
  } catch (err: any) {
    console.error('Erreur modification cours:', err)
    const data = err.response?.data
    if (!openScheduleConflictFrom(data, 'Conflits sur les 26 prochaines semaines.', 'update')) {
      showError(data?.message || 'Erreur lors de la modification', 'Erreur')
    }
  } finally {
    saving.value = false
  }
}

// Mettre à jour un cours existant
async function updateLesson() {
  if (!editingLesson.value || saving.value) return
  
  try {
    saving.value = true
    const { $api } = useNuxtApp()
    
    // Validation
    const validationErrors: string[] = []
    
    if (!lessonForm.value.teacher_id) {
      validationErrors.push('Veuillez sélectionner un enseignant')
    }
    if (!lessonForm.value.course_type_id) {
      validationErrors.push('Veuillez sélectionner un type de cours')
    }
    if (!lessonForm.value.date) {
      validationErrors.push('Veuillez sélectionner une date')
    }
    if (!lessonForm.value.time) {
      validationErrors.push('Veuillez sélectionner une heure')
    }
    
    // Afficher les erreurs s'il y en a
    if (validationErrors.length > 0) {
      warning(validationErrors.join('\n'), 'Erreurs de validation')
      saving.value = false
      return
    }
    
    // Formater start_time et end_time
    let startTime = ''
    let endTime = ''
    if (lessonForm.value.date && lessonForm.value.time) {
      const timeStr = lessonForm.value.time.includes(':') && lessonForm.value.time.split(':').length === 2
        ? `${lessonForm.value.time}:00`
        : lessonForm.value.time
      startTime = `${lessonForm.value.date}T${timeStr}`
      
      // Calculer end_time depuis start_time et duration
      // Utiliser la même approche que pour start_time pour éviter les problèmes de timezone
      const [hours, minutes] = lessonForm.value.time.split(':').map(Number)
      const [year, month, day] = lessonForm.value.date.split('-').map(Number)
      
      // Créer une date locale (pas UTC) pour éviter les décalages de timezone
      const startDate = new Date(year, month - 1, day, hours, minutes, 0)
      const endDate = new Date(startDate.getTime() + lessonForm.value.duration * 60000)
      
      // Formater end_time au format attendu par le backend (YYYY-MM-DD HH:mm:ss avec espace)
      const endYear = endDate.getFullYear()
      const endMonth = String(endDate.getMonth() + 1).padStart(2, '0')
      const endDay = String(endDate.getDate()).padStart(2, '0')
      const endHours = String(endDate.getHours()).padStart(2, '0')
      const endMinutes = String(endDate.getMinutes()).padStart(2, '0')
      const endSeconds = String(endDate.getSeconds()).padStart(2, '0')
      
      endTime = `${endYear}-${endMonth}-${endDay} ${endHours}:${endMinutes}:${endSeconds}`
    }
    
    const payload: any = {
      teacher_id: lessonForm.value.teacher_id,
      student_id: lessonForm.value.student_id,
      course_type_id: lessonForm.value.course_type_id,
      start_time: startTime,
      duration: lessonForm.value.duration,
      price: typeof lessonForm.value.price === 'string' ? parseFloat(lessonForm.value.price) : lessonForm.value.price,
      notes: lessonForm.value.notes,
      est_legacy: Boolean(lessonForm.value.est_legacy === true || lessonForm.value.est_legacy === 'true'),
      deduct_from_subscription: lessonForm.value.deduct_from_subscription !== false
    }
    
    // Ajouter end_time seulement s'il est défini et valide (après start_time)
    if (endTime) {
      // Vérifier que end_time est après start_time en comparant les dates
      const startDateObj = new Date(startTime)
      const endDateObj = new Date(endTime.replace(' ', 'T')) // Convertir pour la comparaison
      if (endDateObj > startDateObj) {
        payload.end_time = endTime
      } else {
        console.warn('⚠️ [updateLesson] end_time calculé incorrectement, omis du payload:', {
          start_time: startTime,
          end_time: endTime,
          duration: lessonForm.value.duration
        })
      }
    }
    
    // Vérifier si le cours fait partie d'un abonnement et si l'horaire a changé
    const lesson = editingLesson.value as any
    const isPartOfSubscription = (lesson.subscription_instances && lesson.subscription_instances.length > 0) ||
                                  (lesson.student?.subscription_instances && lesson.student.subscription_instances.length > 0) ||
                                  (lesson.students && lesson.students.length > 0 && lesson.students[0].subscription_instances && lesson.students[0].subscription_instances.length > 0)
    const timeChanged = hasTimeChanged()
    const teacherChanged = hasTeacherChanged()
    
    // Abonnement + (horaire ou moniteur) → demander single / all_future
    if (isPartOfSubscription && (timeChanged || teacherChanged)) {
      pendingUpdatePayload.value = payload
      pendingTeacherChange.value = teacherChanged
      forceTeacherOnExceptions.value = false
      await loadFutureLessonsCount()
      showUpdateScopeModal.value = true
      saving.value = false
      return
    }
    
    // Sinon, mettre à jour directement
    await performUpdate(payload, lessonForm.value.update_scope || 'single')
  } catch (err: any) {
    console.error('Erreur modification cours:', err)
    
    let errorMessage = 'Erreur lors de la modification du cours'
    
    if (err.response?.data?.message) {
      errorMessage = err.response.data.message
    } else if (err.response?.data?.errors) {
      const errors = err.response.data.errors
      if (typeof errors === 'object') {
        const formattedErrors = Object.entries(errors)
          .map(([field, msgs]) => {
            const messages = Array.isArray(msgs) ? msgs : [msgs]
            return messages.join(', ')
          })
          .join('\n')
        errorMessage = formattedErrors
      } else {
        errorMessage = errors
      }
    } else if (err.message) {
      errorMessage = err.message
    }
    
    showError(errorMessage, 'Erreur de modification')
    saving.value = false
  }
}

// Gestion de la modale de cours
function openLessonModal(lesson: Lesson) {
  if (lesson.is_recurring_placeholder) {
    navigateTo('/club/recurring-slots')
    return
  }
  selectedLesson.value = lesson
  showLessonModal.value = true
}

function closeLessonModal() {
  showLessonModal.value = false
  selectedLesson.value = null
}

/** Ferme la modale détails puis ouvre l’édition (évite selectedLesson null avant openEditLessonModal). */
function openEditLessonFromDetails() {
  const lesson = selectedLesson.value
  if (!lesson || lesson.is_recurring_placeholder) return
  showLessonModal.value = false
  selectedLesson.value = null
  void nextTick(() => {
    void openEditLessonModal(lesson)
  })
}

function handleViewLessonFromHistory(lesson: any) {
  // Trouver le cours dans la liste locale ou le charger
  const existingLesson = lessons.value.find((l: any) => l.id === lesson.id)
  if (existingLesson) {
    selectedLesson.value = existingLesson
    showLessonModal.value = true
  } else {
    // Si le cours n'est pas dans la liste locale, l'ajouter temporairement
    selectedLesson.value = lesson
    showLessonModal.value = true
  }
}

function handleEditLessonFromHistory(lesson: any) {
  // Ouvrir la modale d'édition avec le cours sélectionné
  openEditLessonModal(lesson)
}

async function updateLessonStatus(lessonId: number, newStatus: string) {
  try {
    saving.value = true
    const { $api } = useNuxtApp()
    
    const response = await $api.put(`/lessons/${lessonId}`, {
      status: newStatus
    })
    
    if (response.data.success) {
      success('Statut du cours mis à jour avec succès', 'Succès')
      await refreshPlanningData()
      closeLessonModal()
    } else {
      showError(response.data.message || 'Erreur lors de la mise à jour du statut', 'Erreur')
    }
  } catch (err: any) {
    console.error('Erreur mise à jour cours:', err)
    
    let errorMessage = 'Erreur lors de la mise à jour du statut'
    if (err.response?.data?.message) {
      errorMessage = err.response.data.message
    } else if (err.message) {
      errorMessage = err.message
    }
    
    showError(errorMessage, 'Erreur')
  } finally {
    saving.value = false
  }
}

// Ouvrir la modale de création pour une plage horaire spécifique
async function openCreateLessonModalForTimeSlot(timeSlot: string) {
  if (!selectedSlot.value || !selectedDate.value) {
    warning('Veuillez sélectionner un créneau et une date', 'Information')
    return
  }
  
  // Vérifier que l'heure de la plage horaire correspond au créneau
  const slotStartTime = formatTime(selectedSlot.value.start_time)
  const slotEndTime = formatTime(selectedSlot.value.end_time)
  
  if (timeSlot < slotStartTime || timeSlot >= slotEndTime) {
    warning(`L'heure ${timeSlot} ne correspond pas au créneau sélectionné (${slotStartTime} - ${slotEndTime})`, 'Information')
    return
  }
  
  // Utiliser le créneau sélectionné et la date sélectionnée avec l'heure de la plage horaire
  await openCreateLessonModal(selectedSlot.value, timeSlot)
  
  planningDevLog('📅 [openCreateLessonModalForTimeSlot] Modale ouverte avec:', {
    date: formatDateForInput(selectedDate.value),
    time: timeSlot,
    slot: selectedSlot.value.id,
    slotTimeRange: `${slotStartTime} - ${slotEndTime}`
  })
}

async function openCreateLessonFromRecurringPlaceholder(lesson: Lesson) {
  if (!lesson.is_recurring_placeholder) return
  const d = new Date(lesson.start_time)
  const hh = String(d.getHours()).padStart(2, '0')
  const mm = String(d.getMinutes()).padStart(2, '0')
  await openCreateLessonModalForTimeSlot(`${hh}:${mm}`)
  // Réservation ponctuelle sur un trou de série : ne pas lancer une récurrence 26 sem. contre la série elle-même
  lessonForm.value.recurring_interval = 0
  const tid = Number(lesson.teacher_id ?? lesson.teacher?.id)
  const sid = Number(lesson.student_id ?? lesson.student?.id)
  if (tid) lessonForm.value.teacher_id = tid
  if (sid) lessonForm.value.student_id = sid
}

function closeDeleteModal() {
  showDeleteScopeModal.value = false
  deleteModalStep.value = 'scope'
  deleteReason.value = ''
  lessonToDelete.value = null
  affectedLessonsForDelete.value = []
  siblingWarningsForDelete.value = []
  selectedDeletionLessonIds.value = []
  futureLessonsCountForDelete.value = 0
}

async function fetchDeletionPreview(
  lessonId: number,
  cancelScope: 'single' | 'all_future',
  action: 'cancel' | 'delete'
) {
  const { $api } = useNuxtApp()
  const response = await $api.get(`/club/lessons/${lessonId}/deletion-preview`, {
    params: { cancel_scope: cancelScope, action },
  })
  if (!response.data?.success) {
    throw new Error(response.data?.message || 'Prévisualisation impossible')
  }
  return response.data.data
}

async function confirmAndDeleteLesson(lesson: Lesson) {
  if (lesson.is_recurring_placeholder) return

  deleteModalStep.value = 'scope'
  affectedLessonsForDelete.value = []
  siblingWarningsForDelete.value = []
  selectedDeletionLessonIds.value = []

  await checkFutureLessonsForDelete(lesson)
  showDeleteScopeModal.value = true
}

async function checkFutureLessonsForDelete(lesson: Lesson) {
  futureLessonsCountForDelete.value = 0
  siblingWarningsForDelete.value = []
  lessonToDelete.value = lesson

  const hasSubscription = Boolean(
    (lesson as { subscription_instances?: unknown[] }).subscription_instances?.length
  )

  if (!hasSubscription) {
    return
  }

  try {
    const preview = await fetchDeletionPreview(lesson.id, 'all_future', 'delete')
    const affected = preview.affected_lessons || []
    futureLessonsCountForDelete.value = Math.max(0, affected.length - 1)
    siblingWarningsForDelete.value = preview.sibling_warnings || []
  } catch (error: any) {
    futureLessonsCountForDelete.value = 0
    const msg = error.response?.data?.message || error.message
    if (msg) {
      warning(msg, 'Prévisualisation suppression')
    }
  }
}

async function prepareDelete(scope: 'single' | 'all_future', action: 'cancel' | 'delete') {
  if (!lessonToDelete.value) return

  try {
    const preview = await fetchDeletionPreview(lessonToDelete.value.id, scope, action)
    const affected = preview.affected_lessons || []

    if (affected.length <= 1) {
      const ids = affected.map((l: { id: number }) => l.id)
      await executeDeleteLesson(lessonToDelete.value.id, scope, action, deleteReason.value, ids)
      closeDeleteModal()
      showLessonModal.value = false
      return
    }

    affectedLessonsForDelete.value = affected
    siblingWarningsForDelete.value = preview.sibling_warnings || []
    selectedDeletionLessonIds.value = [lessonToDelete.value.id]
    pendingDeleteScope.value = scope
    pendingDeleteAction.value = action
    deleteModalStep.value = 'select'
  } catch (error: any) {
    showError(error.response?.data?.message || error.message || 'Erreur lors de la prévisualisation')
  }
}

async function confirmDeleteSingleLesson(action: 'cancel' | 'delete') {
  await prepareDelete('single', action)
}

async function confirmDeleteAllFutureLessons(action: 'cancel' | 'delete') {
  await prepareDelete('all_future', action)
}

async function confirmSelectedDeletion() {
  if (!lessonToDelete.value || selectedDeletionLessonIds.value.length === 0) return

  await executeDeleteLesson(
    lessonToDelete.value.id,
    pendingDeleteScope.value,
    pendingDeleteAction.value,
    deleteReason.value,
    selectedDeletionLessonIds.value
  )
  closeDeleteModal()
  showLessonModal.value = false
}

async function executeDeleteLesson(
  lessonId: number,
  scope: 'single' | 'all_future',
  action: 'cancel' | 'delete',
  reason: string,
  lessonIds?: number[]
) {
  try {
    const { $api } = useNuxtApp()

    const payload: Record<string, unknown> = {
      cancel_scope: scope,
      action,
      reason: reason || (action === 'delete' ? 'Supprimé définitivement par le club' : 'Annulé par le club'),
    }
    if (lessonIds && lessonIds.length > 0) {
      payload.lesson_ids = lessonIds
    }

    const response = await $api.delete(`/club/lessons/${lessonId}`, { data: payload })

    if (response.data.success) {
      const processed = response.data.data?.processed_count ?? 0
      const skipped = response.data.data?.skipped_archived_count ?? 0
      if (processed === 0 && skipped > 0) {
        success(response.data.message || 'Cours déjà archivé')
      } else {
        const actionLabel = action === 'delete' ? 'supprimé' : 'annulé'
        const scopeLabel = processed === 1 ? 'Cours' : `${processed} cours`
        success(response.data.message || `${scopeLabel} ${actionLabel} avec succès`)
      }
      await refreshPlanningData()
    } else {
      showError(response.data.message || 'Erreur lors de la suppression')
    }
  } catch (error: any) {
    showError(error.response?.data?.message || 'Erreur lors de la suppression du cours')
  }
}

// Ancienne fonction deleteLesson conservée pour compatibilité (redirige vers nouvelle méthode)
async function deleteLesson(lessonId: number) {
  await executeDeleteLesson(lessonId, 'single', 'cancel', 'Annulé depuis le planning')
}

// Fonctions utilitaires
function getDayName(dayNumber: number): string {
  const days = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi']
  return days[dayNumber] || 'Inconnu'
}

function formatTime(time: string): string {
  if (!time) return ''
  // Si le format est HH:MM:SS, on prend seulement HH:MM
  return time.substring(0, 5)
}

function formatPrice(price: any): string {
  const numPrice = typeof price === 'string' ? parseFloat(price) : price
  return isNaN(numPrice) ? '0.00' : numPrice.toFixed(2)
}

function formatLessonDate(datetime: string): string {
  const date = new Date(datetime)
  return date.toLocaleDateString('fr-FR', { 
    weekday: 'long', 
    year: 'numeric', 
    month: 'long', 
    day: 'numeric' 
  })
}

function formatLessonTime(datetime: string): string {
  const date = new Date(datetime)
  return date.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
}

function getStatusLabel(status: string, lesson?: Lesson): string {
  if (lesson && planningLessonIsInactive(lesson) && lesson.status !== 'cancelled' && lesson.deleted_at) {
    return '🗑 Supprimé'
  }
  const labels: Record<string, string> = {
    'confirmed': '✓ Confirmé',
    'pending': '⏳ En attente',
    'cancelled': '✗ Annulé',
    'completed': '✓ Terminé',
    'recurring_series': '📅 Série',
  }
  return labels[status] || status
}

function getStatusBadgeClass(status: string, lesson?: Lesson): string {
  if (lesson && planningLessonIsInactive(lesson) && lesson.status !== 'cancelled' && lesson.deleted_at) {
    return 'bg-orange-100 text-orange-900'
  }
  const classes: Record<string, string> = {
    'confirmed': 'bg-green-100 text-green-800',
    'pending': 'bg-yellow-100 text-yellow-800',
    'cancelled': 'bg-red-100 text-red-800',
    'completed': 'bg-gray-100 text-gray-600',
    'recurring_series': 'bg-violet-100 text-violet-900',
  }
  return classes[status] || 'bg-blue-100 text-blue-800'
}

function getLessonBorderClass(lesson: Lesson): string {
  if (planningLessonIsInactive(lesson)) {
    return lesson.status === 'cancelled'
      ? 'border-red-300 bg-red-50'
      : 'border-orange-400 bg-orange-50'
  }
  const classes: Record<string, string> = {
    'confirmed': 'border-green-300 bg-green-50',
    'pending': 'border-yellow-300 bg-yellow-50',
    'cancelled': 'border-red-300 bg-red-50',
    'completed': 'border-gray-300 bg-gray-50'
  }
  return classes[lesson.status] || 'border-blue-300 bg-blue-50'
}

function getLessonCardStyle(lesson: Lesson): Record<string, string> {
  if (planningLessonIsInactive(lesson)) {
    return {}
  }
  // Récupérer la couleur de l'enseignant si disponible
  let teacherColor = lesson.teacher?.color || null
  
  // Si aucune couleur n'est définie, générer une couleur basée sur l'ID
  // Cela garantit qu'un professeur aura toujours la même couleur (même sur différentes journées)
  if (!teacherColor && lesson.teacher?.id) {
    teacherColor = generateColorFromId(lesson.teacher.id)
  }
  
  if (!teacherColor) {
    return {}
  }
  
  // Convertir la couleur hex en RGB pour calculer la luminosité
  const hex = teacherColor.replace('#', '')
  const r = parseInt(hex.substr(0, 2), 16)
  const g = parseInt(hex.substr(2, 2), 16)
  const b = parseInt(hex.substr(4, 2), 16)
  
  // Calculer la luminosité relative (0-1) selon la formule WCAG
  const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255
  
  // Calculer une couleur de bordure avec un contraste encore plus marqué
  // Assombrir la couleur pour la bordure si elle est trop claire
  let borderR = r
  let borderG = g
  let borderB = b
  
  if (luminance > 0.65) {
    // Si la couleur est claire, assombrir significativement pour la bordure (augmenté de 60 à 80)
    borderR = Math.max(0, r - 80)
    borderG = Math.max(0, g - 80)
    borderB = Math.max(0, b - 80)
  } else if (luminance < 0.45) {
    // Si la couleur est foncée, éclaircir plus pour la bordure (augmenté de 30 à 50)
    borderR = Math.min(255, r + 50)
    borderG = Math.min(255, g + 50)
    borderB = Math.min(255, b + 50)
  } else {
    // Pour les couleurs moyennes, ajuster modérément pour plus de contraste
    if (luminance > 0.55) {
      borderR = Math.max(0, r - 50)
      borderG = Math.max(0, g - 50)
      borderB = Math.max(0, b - 50)
    } else {
      borderR = Math.min(255, r + 40)
      borderG = Math.min(255, g + 40)
      borderB = Math.min(255, b + 40)
    }
  }
  
  const borderColor = `rgb(${borderR}, ${borderG}, ${borderB})`
  
  // Utiliser une opacité encore plus élevée pour le fond (35 = ~21% d'opacité) pour un contraste maximal
  // Convertir RGB en hex pour l'opacité
  const hexR = r.toString(16).padStart(2, '0')
  const hexG = g.toString(16).padStart(2, '0')
  const hexB = b.toString(16).padStart(2, '0')
  
  return {
    'border-left': `5px solid ${borderColor}`, // Bordure plus épaisse (4px -> 5px) pour plus de visibilité
    'background-color': `#${hexR}${hexG}${hexB}35` // Opacité de 35 (~21%) pour un contraste maximal
  }
}

// Palette de couleurs bien différenciées pour les professeurs
// Couleurs choisies pour maximiser la différenciation visuelle et le contraste
const TEACHER_COLOR_PALETTE = [
  '#FF6B6B', // Rouge corail
  '#4ECDC4', // Turquoise
  '#45B7D1', // Bleu ciel
  '#FFA07A', // Saumon
  '#98D8C8', // Vert menthe
  '#F7DC6F', // Jaune doré
  '#BB8FCE', // Violet lavande
  '#85C1E2', // Bleu clair
  '#F8B739', // Orange
  '#52BE80', // Vert émeraude
  '#E74C3C', // Rouge vif
  '#3498DB', // Bleu royal
  '#9B59B6', // Violet
  '#1ABC9C', // Turquoise foncé
  '#F39C12', // Orange foncé
  '#E67E22', // Orange-rouge
  '#2ECC71', // Vert
  '#16A085', // Vert océan
  '#27AE60', // Vert forêt
  '#2980B9', // Bleu
  '#8E44AD', // Violet foncé
  '#C0392B', // Rouge brique
  '#D35400', // Orange brûlé
  '#7F8C8D', // Gris bleuté
]

// Générer une couleur basée sur un ID (garantit la cohérence pour un même professeur)
function generateColorFromId(id: number): string {
  // Utiliser l'ID pour sélectionner une couleur de la palette de manière déterministe
  // Cela garantit qu'un professeur aura toujours la même couleur
  const index = id % TEACHER_COLOR_PALETTE.length
  return TEACHER_COLOR_PALETTE[index]
}

// ═══════════════════════════════════════════════════════════════════
// 📅 NAVIGATION PAR DATE
// ═══════════════════════════════════════════════════════════════════

/** Prochaine occurrence du jour de créneau (aujourd'hui si c'est déjà ce jour-là). */
function getNextOccurrence(dayOfWeek: number): Date {
  return getDefaultDateForSlotDay(dayOfWeek)
}

// Naviguer vers la date précédente (même jour, semaine précédente)
async function navigateToPreviousDate() {
  if (!selectedDate.value) return
  
  const newDate = new Date(selectedDate.value)
  newDate.setDate(newDate.getDate() - 7) // Soustraire 7 jours
  
  await applySelectedPlanningDate(newDate)
}

// Naviguer vers la date suivante (même jour, semaine suivante)
async function navigateToNextDate() {
  if (!selectedDate.value) return
  
  const newDate = new Date(selectedDate.value)
  newDate.setDate(newDate.getDate() + 7) // Ajouter 7 jours
  
  await applySelectedPlanningDate(newDate)
}

async function navigateToPreviousMonth() {
  if (!selectedDate.value || !selectedSlot.value) return
  const newDate = addMonthsForSlotWeekday(selectedDate.value, -1, selectedSlot.value.day_of_week)
  await applySelectedPlanningDate(newDate)
}

async function navigateToNextMonth() {
  if (!selectedDate.value || !selectedSlot.value) return
  const newDate = addMonthsForSlotWeekday(selectedDate.value, 1, selectedSlot.value.day_of_week)
  await applySelectedPlanningDate(newDate)
}

async function applySelectedPlanningDate(newDate: Date) {
  selectedDate.value = newDate
  selectedDateInput.value = formatDateForInput(newDate)
  await checkAndReloadLessonsIfNeeded(newDate)
}

function syncSlotForCalendarDay(day: Date) {
  selectedSlot.value = pickOpenSlotForCalendarDay(
    day,
    openSlots.value,
    selectedSlot.value,
    lessonsByLocalDate.value.get(toLocalYmd(day)) ?? [],
    formatTime,
  )
}

const calendarLoadSeq = ref(0)

const canNavigateCalendarPrevious = computed(() => {
  if (planningCalendarMode.value === 'day') return false
  const delta = planningCalendarMode.value === 'quarter' ? -3 : -1
  const probe = addCalendarMonths(calendarAnchorDate.value, delta)
  return calendarPeriodOverlapsPlanningWindow(
    probe,
    planningCalendarMode.value === 'quarter' ? 'quarter' : 'month',
  )
})

const canNavigateCalendarNext = computed(() => {
  if (planningCalendarMode.value === 'day') return false
  const delta = planningCalendarMode.value === 'quarter' ? 3 : 1
  const probe = addCalendarMonths(calendarAnchorDate.value, delta)
  return calendarPeriodOverlapsPlanningWindow(
    probe,
    planningCalendarMode.value === 'quarter' ? 'quarter' : 'month',
  )
})

async function ensureCalendarVisibleRangeLoaded() {
  const mode = planningCalendarMode.value === 'quarter' ? 'quarter' : 'month'
  const bounds =
    mode === 'quarter'
      ? getQuarterBounds(calendarAnchorDate.value)
      : getMonthBounds(calendarAnchorDate.value)

  const loadedStart = loadedLessonsRange.value.start
  const loadedEnd = loadedLessonsRange.value.end
  const covers =
    loadedStart &&
    loadedEnd &&
    startOfDay(loadedStart).getTime() <= startOfDay(bounds.start).getTime() &&
    loadedEnd.getTime() >= bounds.end.getTime()

  if (covers) return

  const seq = ++calendarLoadSeq.value
  calendarRangeLoading.value = true
  try {
    await Promise.all([
      loadLessons(bounds.start, bounds.end),
      loadClubRecurringSlots(bounds.start, bounds.end),
    ])
    if (seq !== calendarLoadSeq.value) return
  } finally {
    if (seq === calendarLoadSeq.value) {
      calendarRangeLoading.value = false
    }
  }
}

async function setPlanningCalendarMode(mode: 'day' | 'month' | 'quarter') {
  planningCalendarMode.value = mode
  if (mode === 'day') return
  if (selectedDate.value) {
    calendarAnchorDate.value = new Date(selectedDate.value)
  } else {
    calendarAnchorDate.value = new Date()
  }
  await ensureCalendarVisibleRangeLoaded()
}

async function onCalendarSelectDay(ymd: string) {
  const day = new Date(`${ymd}T12:00:00`)
  if (Number.isNaN(day.getTime())) return
  if (!isDateWithinClubPlanningRange(day)) {
    warning('Cette date est hors de la fenêtre de planification du club.', 'Date hors plage')
    return
  }
  planningCalendarMode.value = 'day'
  syncSlotForCalendarDay(day)
  selectedDate.value = day
  selectedDateInput.value = ymd
  calendarAnchorDate.value = new Date(day)
  await checkAndReloadLessonsIfNeeded(day)
  await nextTick()
  if (typeof document !== 'undefined') {
    document
      .getElementById('scheduled-lessons-day-panel')
      ?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
}

async function onKanbanSelectLesson(lesson: KanbanLessonCard, ymd: string) {
  await onCalendarSelectDay(ymd)
  const full = lessons.value.find((l) => String(l.id) === String(lesson.id))
  if (!full) return
  if (full.is_recurring_placeholder) {
    await openCreateLessonFromRecurringPlaceholder(full)
    return
  }
  openLessonModal(full)
}

async function onKanbanCreateLesson(ymd: string) {
  if (!selectedSlot.value) {
    await changeSlot()
    return
  }
  if (closureDates.value.includes(ymd)) {
    warning('Ce jour est marqué comme congé.', 'Jour fermé')
    return
  }
  const day = new Date(`${ymd}T12:00:00`)
  selectedDate.value = day
  selectedDateInput.value = ymd
  calendarAnchorDate.value = new Date(day)
  await checkAndReloadLessonsIfNeeded(day)
  await openCreateLessonModal(selectedSlot.value, undefined, ymd)
}

async function navigateCalendarPrevious() {
  if (!canNavigateCalendarPrevious.value) return
  if (planningCalendarMode.value === 'month') {
    calendarAnchorDate.value = addCalendarMonths(calendarAnchorDate.value, -1)
  } else if (planningCalendarMode.value === 'quarter') {
    calendarAnchorDate.value = addCalendarMonths(calendarAnchorDate.value, -3)
  }
  await ensureCalendarVisibleRangeLoaded()
}

async function navigateCalendarNext() {
  if (!canNavigateCalendarNext.value) return
  if (planningCalendarMode.value === 'month') {
    calendarAnchorDate.value = addCalendarMonths(calendarAnchorDate.value, 1)
  } else if (planningCalendarMode.value === 'quarter') {
    calendarAnchorDate.value = addCalendarMonths(calendarAnchorDate.value, 3)
  }
  await ensureCalendarVisibleRangeLoaded()
}

async function navigateCalendarToday() {
  calendarAnchorDate.value = new Date()
  await ensureCalendarVisibleRangeLoaded()
}

// Vérifier si on doit recharger les cours pour couvrir la nouvelle date
async function checkAndReloadLessonsIfNeeded(targetDate: Date) {
  // Vérifier si la date cible est dans la plage actuellement chargée
  const loadedStart = loadedLessonsRange.value.start
  const loadedEnd = loadedLessonsRange.value.end
  
  if (!loadedStart || !loadedEnd) {
    // Si aucune plage n'est chargée, charger autour de la date cible
    if (import.meta.dev) {
      planningDevLog('🔄 Aucune plage cours, chargement chunk autour de:', targetDate.toISOString().split('T')[0])
    }
    const { start: startDate, end: endDate } = getClubPlanningLoadRangeAround(targetDate)
    await Promise.all([
      loadLessons(startDate, endDate),
      loadClubRecurringSlots(startDate, endDate),
    ])
    return
  }
  
  // Si la date cible est en dehors de la plage chargée, étendre la plage
  const marginDays = 7 // Marge de sécurité
  const needsReload = targetDate < new Date(loadedStart.getTime() + marginDays * 24 * 60 * 60 * 1000) || 
                      targetDate > new Date(loadedEnd.getTime() - marginDays * 24 * 60 * 60 * 1000)
  
  if (needsReload) {
    if (import.meta.dev) {
      planningDevLog('🔄 Extension plage cours pour:', targetDate.toISOString().split('T')[0])
    }
    
    // Calculer la nouvelle plage à charger
    let newStartDate = new Date(loadedStart)
    let newEndDate = new Date(loadedEnd)
    
    // Si la date est avant la plage chargée, étendre vers le passé
    if (targetDate < loadedStart) {
      newStartDate = getClubPlanningLoadRangeAround(targetDate).start
    }
    
    // Si la date est après la plage chargée, étendre vers le futur
    if (targetDate > loadedEnd) {
      newEndDate = getClubPlanningLoadRangeAround(targetDate).end
    }
    
    // Charger seulement la partie manquante
    await Promise.all([
      loadLessons(newStartDate, newEndDate),
      loadClubRecurringSlots(newStartDate, newEndDate),
    ])
  }
}

// Aller à la prochaine occurrence (aujourd'hui ou prochain jour du créneau)
async function navigateToToday() {
  if (!selectedSlot.value) return
  
  selectedDate.value = getNextOccurrence(selectedSlot.value.day_of_week)
  selectedDateInput.value = formatDateForInput(selectedDate.value)
  await checkAndReloadLessonsIfNeeded(selectedDate.value)
}

// Gérer le changement de date via l'input
async function onDateChange() {
  if (!selectedDateInput.value) return
  
  const newDate = new Date(selectedDateInput.value + 'T00:00:00')
  
  // Vérifier que c'est le bon jour de la semaine
  if (selectedSlot.value && newDate.getDay() !== selectedSlot.value.day_of_week) {
    warning(`Cette date ne correspond pas au jour du créneau (${getDayName(selectedSlot.value.day_of_week)})`, 'Date invalide')
    selectedDateInput.value = formatDateForInput(selectedDate.value!)
    return
  }
  
  selectedDate.value = newDate
  
  // Recharger les cours si nécessaire pour couvrir la nouvelle date
  await checkAndReloadLessonsIfNeeded(newDate)
}

// Formater une date pour l'input (YYYY-MM-DD)
function formatDateForInput(date: Date): string {
  if (!date) return ''
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

// Retourne le créneau dont la plage horaire contient l'heure de début du cours (et durée)
function findSlotContainingTime(slots: { start_time?: string; end_time?: string }[], lessonStartStr: string, durationMinutes: number): { start_time?: string; end_time?: string } | null {
  if (!slots.length || !lessonStartStr) return null
  const toMinutes = (t: string) => {
    const part = (t || '').substring(0, 5)
    const [h, m] = part.split(':').map(Number)
    return (h ?? 0) * 60 + (m ?? 0)
  }
  const startMin = toMinutes(lessonStartStr)
  const endMin = startMin + durationMinutes
  for (const slot of slots) {
    const slotStart = toMinutes(slot.start_time)
    const slotEnd = toMinutes(slot.end_time)
    if (slotStart <= startMin && slotEnd >= endMin) return slot
  }
  return null
}

function openStudentInfoFromLesson(lesson: Lesson) {
  openStudentPanelFromLesson(lesson)
}

/** Ouvre la fiche élève complète sans quitter le planning (cours ou trou de série). */
function openStudentPanelFromLesson(lesson: Lesson | any) {
  const id = resolveLessonPrimaryStudentId(lesson)
  if (!id) {
    warning('Aucun élève associé à ce cours.', 'Fiche élève')
    return
  }
  studentPanelTab.value = 'abonnements'
  studentPanelId.value = id
}

function openTeacherInfoFromLesson(lesson: Lesson) {
  const id = resolveLessonTeacherId(lesson)
  if (!id) {
    warning('Aucun enseignant associé à ce cours.', 'Fiche enseignant')
    return
  }
  participantInfoType.value = 'teacher'
  participantInfoId.value = id
  participantInfoName.value = lesson.teacher?.user?.name || 'Enseignant'
  showParticipantInfoModal.value = true
}

function closeParticipantInfoModal() {
  showParticipantInfoModal.value = false
  participantInfoId.value = null
  participantInfoName.value = ''
}

// Élèves d'un cours (BelongsTo + M2M) — first_name/last_name si pas de user.name
function getLessonStudents(lesson: Lesson | null): string {
  if (!lesson) return 'Aucun élève'
  if (
    lesson.student_id &&
    (!lesson.student || resolveStudentDisplayName(lesson.student) == null)
  ) {
    const found = students.value.find((s: { id: number }) => s.id === lesson.student_id)
    if (found) {
      return formatLessonStudentsLabel({ ...lesson, student: found }, { emptyLabel: 'Aucun élève' })
    }
  }
  return formatLessonStudentsLabel(lesson, { emptyLabel: 'Aucun élève' })
}

function normalizePhoneDisplay(value: string | null | undefined): string | null {
  if (value == null) return null
  const t = String(value).trim()
  return t !== '' ? t : null
}

/** Téléphone : API (student / students) ou liste club chargée */
function resolvePhoneFromLessonStudentRecord(s: {
  phone?: string | null
  user?: { phone?: string | null }
} | null | undefined): string | null {
  if (!s) return null
  return normalizePhoneDisplay(s.phone) ?? normalizePhoneDisplay(s.user?.phone)
}

function getLessonStudentPhonesDisplay(lesson: Lesson | null): string {
  if (!lesson) return ''
  const orderedUnique: string[] = []
  const seen = new Set<string>()

  const push = (p: string | null) => {
    if (!p) return
    if (seen.has(p)) return
    seen.add(p)
    orderedUnique.push(p)
  }

  push(resolvePhoneFromLessonStudentRecord(lesson.student))

  if (lesson.students && Array.isArray(lesson.students)) {
    for (const st of lesson.students) {
      push(resolvePhoneFromLessonStudentRecord(st))
    }
  }

  const ids: number[] = []
  if (lesson.student_id) ids.push(lesson.student_id)
  if (lesson.student?.id) ids.push(lesson.student.id)
  if (lesson.students?.length) {
    for (const st of lesson.students) {
      if (st.id) ids.push(st.id)
    }
  }
  for (const id of [...new Set(ids)]) {
    const found = students.value.find((s: any) => s.id === id)
    if (found) {
      push(normalizePhoneDisplay(found.phone))
    }
  }

  return orderedUnique.length > 0 ? orderedUnique.join(' · ') : ''
}

/** Lien tel: uniquement si un seul numéro */
function getLessonStudentTelHref(lesson: Lesson | null): string | null {
  const display = getLessonStudentPhonesDisplay(lesson)
  if (!display || display.includes('·')) return null
  const cleaned = display.replace(/\s/g, '')
  if (cleaned.length < 8) return null
  return `tel:${cleaned}`
}

function hasActiveSubscription(lesson: Lesson | null): boolean {
  return lessonHasActiveSubscriptionBadge(lesson as any)
}


function planningGridKey(lesson: Lesson): string {
  if (lesson.is_recurring_placeholder) {
    return `p-${lesson.recurring_slot_id ?? lesson.start_time}`
  }
  return `l-${lesson.id}`
}

type PlanningGridMeta = {
  studentsLabel: string
  phonesDisplay: string | null
  telHref: string | null
  cardStyle: Record<string, string>
  hasTeacherConflict: boolean
  overlapsRecurring: boolean
  hasAbo: boolean
  fromCancelled: boolean
}

/** Pré-calcul O(1) pour le rendu cartes/liste (évite N appels de helpers par propriété). */
const planningGridMetaByKey = computed(() => {
  const map = new Map<string, PlanningGridMeta>()
  for (const lesson of planningGridEntries.value) {
    const phones = getLessonStudentPhonesDisplay(lesson)
    map.set(planningGridKey(lesson), {
      studentsLabel: getLessonStudents(lesson),
      phonesDisplay: phones,
      telHref: phones ? getLessonStudentTelHref(lesson) : null,
      cardStyle: getLessonCardStyle(lesson),
      hasTeacherConflict: planningLessonHasTeacherParallelConflict(lesson),
      overlapsRecurring: planningLessonOverlapsRecurringSeries(lesson),
      hasAbo: hasActiveSubscription(lesson),
      fromCancelled: isPlaceholderFromCancelledLesson(lesson),
    })
  }
  return map
})

function getPlanningGridMeta(lesson: Lesson): PlanningGridMeta | undefined {
  return planningGridMetaByKey.value.get(planningGridKey(lesson))
}

function formatDateFull(date: Date | null): string {
  if (!date) return ''
  
  const options: Intl.DateTimeFormatOptions = { 
    weekday: 'long', 
    year: 'numeric', 
    month: 'long', 
    day: 'numeric' 
  }
  
  return date.toLocaleDateString('fr-FR', options)
}

function getMinDate(): string {
  return formatDateForInput(getClubPlanningMinDate())
}

function getMaxDate(): string {
  return formatDateForInput(getClubPlanningMaxDate())
}

function formatPlanningMonthLabel(date: Date | null): string {
  if (!date) return ''
  return new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' }).format(date)
}

function startOfDay(date: Date): Date {
  const d = new Date(date)
  d.setHours(0, 0, 0, 0)
  return d
}

// Computed: Peut-on naviguer vers la date précédente ?
const canNavigatePrevious = computed(() => {
  if (!selectedDate.value) return false
  const prev = new Date(selectedDate.value)
  prev.setDate(prev.getDate() - 7)
  return isDateWithinClubPlanningRange(prev)
})

// Computed: Peut-on naviguer vers la date suivante ?
const canNavigateNext = computed(() => {
  if (!selectedDate.value) return false
  const next = new Date(selectedDate.value)
  next.setDate(next.getDate() + 7)
  return isDateWithinClubPlanningRange(next)
})

const canNavigatePreviousMonth = computed(() => {
  if (!selectedDate.value || !selectedSlot.value) return false
  const prev = addMonthsForSlotWeekday(selectedDate.value, -1, selectedSlot.value.day_of_week)
  return isDateWithinClubPlanningRange(prev) && startOfDay(prev).getTime() < startOfDay(selectedDate.value).getTime()
})

const canNavigateNextMonth = computed(() => {
  if (!selectedDate.value || !selectedSlot.value) return false
  const next = addMonthsForSlotWeekday(selectedDate.value, 1, selectedSlot.value.day_of_week)
  return isDateWithinClubPlanningRange(next) && startOfDay(next).getTime() > startOfDay(selectedDate.value).getTime()
})

// Computed: Est-ce que le jour actuel correspond au jour du créneau sélectionné ?
const isTodaySlotDay = computed(() => {
  if (!selectedSlot.value) return false
  const today = new Date()
  const todayDayOfWeek = today.getDay() // 0 = Dimanche, 1 = Lundi, etc.
  return todayDayOfWeek === selectedSlot.value.day_of_week
})

// Lifecycle
onMounted(async () => {
  loading.value = true
  const mountT0 = import.meta.dev ? performance.now() : 0
  try {
    const today = new Date()
    const initial = getClubPlanningInitialRange(today)
    await Promise.all([
      loadClubDisciplines(),
      loadOpenSlots(),
      loadLessons(undefined, undefined, { loadClosures: false }),
      loadClosureDays(initial.start, initial.end),
      loadClubRecurringSlots(initial.start, initial.end),
    ])
    pruneClosureDatesToLoadedRange()
    updateAvailableDays()
  } finally {
    loading.value = false
    if (import.meta.dev) {
      planningDevLog('[perf] planning mount critical path ms', Math.round(performance.now() - mountT0))
    }
  }

  // Hors chemin critique (modales / badges)
  void loadCourseTypes()
  void loadPendingCertificates()

  // Depuis la page Plages disponibles : même modale et mêmes règles (CreateLessonModal + createLesson).
  // slot_id + date [+ time] → sélection du créneau (déjà fait dans loadOpenSlots), ouverture modale avec jour/heure.
  const slotId = route.query.slot_id
  const dateFromQuery = route.query.date ? String(route.query.date) : null
  const timeFromQuery = route.query.time ? String(route.query.time) : null
  if (slotId && selectedSlot.value && dateFromQuery) {
    await nextTick()
    await openCreateLessonModal(selectedSlot.value, timeFromQuery || undefined, dateFromQuery)
    await router.replace({ path: '/club/planning', query: {} })
  }

  // Lien du mail « Proposition de planning » : se placer sur le jour proposé et ouvrir la proposition.
  if (!slotId && route.query.proposition === '1' && dateFromQuery && /^\d{4}-\d{2}-\d{2}$/.test(dateFromQuery)) {
    const day = new Date(dateFromQuery + 'T00:00:00')
    syncSlotForCalendarDay(day)
    openCompactionFromLink.value = true
    await applySelectedPlanningDate(day)
    await router.replace({ path: '/club/planning', query: {} })
  }
})
</script>

