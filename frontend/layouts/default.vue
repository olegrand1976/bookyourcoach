<template>
  <div class="min-h-screen bg-gray-50">
    <!-- Navigation -->
    <nav class="sticky top-0 z-40 bg-white shadow-lg border-b-4 border-blue-500">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-20">
          <div class="flex items-center">
            <NuxtLink to="/"
              class="flex items-center space-x-3 text-xl font-bold text-gray-900 hover:text-gray-700 transition-colors">
              <img src="/logo-activibe.svg" alt="activibe" class="h-12 w-auto" />
            </NuxtLink>
            <!-- Numéro de version : un clic ouvre les nouveautés -->
            <AppVersion class="ml-2" />
          </div>

          <div class="flex items-center space-x-6">
            <!-- Sélecteur de langue temporairement désactivé -->
            <!-- <LanguageSelector /> -->
            
            <template v-if="isAuthenticated">
              <!-- Compte double club + enseignant : bascule de rôle -->
              <div v-if="hasDualProfile" class="inline-flex rounded-lg border border-gray-300 bg-gray-50 p-0.5 text-sm"
                role="group" aria-label="Rôle actif">
                <button v-for="option in roleOptions" :key="option.value" type="button"
                  class="px-3 py-1.5 rounded-md transition-colors disabled:cursor-wait"
                  :class="authStore.user?.role === option.value
                    ? 'bg-blue-600 text-white font-medium shadow-sm'
                    : 'text-gray-700 hover:bg-gray-200'"
                  :aria-pressed="authStore.user?.role === option.value"
                  :disabled="switchingRole"
                  @click="onSwitchRole(option.value)">
                  {{ option.label }}
                </button>
              </div>

              <!-- Menu utilisateur authentifié -->
              <div class="relative" v-if="showUserMenu">
                <button @click="toggleUserMenu"
                  class="flex items-center space-x-2 text-gray-900 hover:text-gray-700 bg-gray-50 px-4 py-2 rounded-lg transition-colors">
                  <span class="text-lg">👤</span>
                  <span class="font-medium">{{ userName }}</span>
                  <span v-if="mailboxBadge" class="inline-block w-2 h-2 rounded-full bg-red-600" :title="mailboxBadgeLabel" data-testid="menu-mailbox-dot">
                    <span class="sr-only">{{ mailboxBadgeLabel }}</span>
                  </span>
                  <ChevronDownIcon class="w-4 h-4" />
                </button>

                <div v-if="userMenuOpen"
                  class="absolute right-0 mt-2 w-56 max-h-[calc(100vh-6rem)] overflow-y-auto bg-white rounded-xl shadow-xl py-2 z-50 border border-blue-500/20">
                  <NuxtLink v-if="isAdmin" to="/admin" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>📊</span>
                    <span>Tableau de bord</span>
                  </NuxtLink>
                  <NuxtLink v-else-if="isClub" to="/club/dashboard" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>📊</span>
                    <span>Tableau de bord</span>
                  </NuxtLink>
                  <NuxtLink v-else-if="canActAsTeacher" to="/teacher/dashboard" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>📊</span>
                    <span>Tableau de bord</span>
                  </NuxtLink>
                  <NuxtLink v-else-if="isStudent" to="/student/dashboard" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>📊</span>
                    <span>Tableau de bord</span>
                  </NuxtLink>

                  <NuxtLink v-if="canActAsTeacher && !isAdmin" to="/teacher/schedule" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>📅</span>
                    <span>Mon Planning</span>
                  </NuxtLink>

                  <NuxtLink v-if="canActAsTeacher && !isAdmin" to="/teacher/earnings" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>💰</span>
                    <span>Mes Revenus</span>
                  </NuxtLink>

                  <NuxtLink v-if="canActAsTeacher && !isAdmin" to="/journal-activite" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>📝</span>
                    <span>Journal d’activité</span>
                  </NuxtLink>

                  <NuxtLink v-if="isStudent" to="/student/dashboard" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>👨‍🎓</span>
                    <span>Espace Étudiant</span>
                  </NuxtLink>

                  <NuxtLink v-if="isClub" to="/club/teachers" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>👨‍🏫</span>
                    <span>Enseignants</span>
                  </NuxtLink>

                  <NuxtLink v-if="isClub" to="/club/students" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>👨‍🎓</span>
                    <span>Élèves</span>
                  </NuxtLink>

                  <NuxtLink v-if="isClub" to="/club/planning" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>📅</span>
                    <span>Planning</span>
                  </NuxtLink>

                  <NuxtLink v-if="isClub" to="/club/cancelled-lessons" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>🚫</span>
                    <span>Cours annulés</span>
                  </NuxtLink>

                  <NuxtLink v-if="isClub" to="/club/lesson-action-logs" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>📜</span>
                    <span>Journal des cours</span>
                  </NuxtLink>

              <NuxtLink v-if="isClub" to="/club/subscriptions" @click="userMenuOpen = false"
                class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                <span>📋</span>
                <span>Abonnements</span>
              </NuxtLink>
              <NuxtLink v-if="isClub" to="/club/subscription-templates" @click="userMenuOpen = false"
                class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                <span>📄</span>
                <span>Modèles d'Abonnements</span>
              </NuxtLink>
              <NuxtLink v-if="isClub" to="/club/payroll" @click="userMenuOpen = false"
                class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                <span>💰</span>
                <span>Rapports de Paie</span>
              </NuxtLink>
              <NuxtLink v-if="isClub" to="/club/opening-hours" @click="userMenuOpen = false"
                class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                <span>🕒</span>
                <span>Heures d'ouverture</span>
              </NuxtLink>

                  <NuxtLink v-if="isClub" to="/club/communications" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>✉️</span>
                    <span>Communications</span>
                  </NuxtLink>
                  <NuxtLink v-if="isClub" to="/club/mailbox" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>📥</span>
                    <span>Boîte e-mail</span>
                    <span v-if="mailboxBadge" class="ml-auto rounded-full bg-red-600 px-2 py-0.5 text-xs font-semibold text-white" :title="mailboxBadgeLabel" data-testid="menu-mailbox-badge">
                      {{ mailboxBadge }}<span class="sr-only"> ({{ mailboxBadgeLabel }})</span>
                    </span>
                  </NuxtLink>
                  <NuxtLink v-if="isClub" to="/club/volunteer-letter" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>📄</span>
                    <span>Lettres de volontariat</span>
                  </NuxtLink>
                  <NuxtLink v-if="isClub" to="/club/social-dashboard" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>📱</span>
                    <span>Posts réseaux sociaux</span>
                  </NuxtLink>

                  <NuxtLink :to="getProfileRoute()" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>👤</span>
                    <span>Profil</span>
                  </NuxtLink>

                  <NuxtLink v-if="isAdmin" to="/admin" @click="userMenuOpen = false"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-gray-700 hover:bg-gray-100 transition-colors">
                    <span>⚙️</span>
                    <span>Administration</span>
                  </NuxtLink>

                  <hr class="my-2 border-gray-200">

                  <button @click="userMenuOpen = false; handleLogout()"
                    class="flex items-center space-x-2 w-full text-left px-4 py-3 text-red-600 hover:bg-red-50 transition-colors">
                    <span>🚪 Déconnexion</span>
                  </button>
                </div>
              </div>
            </template>

            <template v-else>
              <!-- Menu utilisateur non authentifié -->
              <NuxtLink to="/login"
                class="text-gray-900 hover:text-gray-700 font-medium px-4 py-2 rounded-lg hover:bg-gray-50 transition-colors">
                Connexion
              </NuxtLink>
              <NuxtLink to="/register"
                class="btn-primary bg-emerald-600 hover:bg-emerald-700 text-white font-semibold px-6 py-2 rounded-lg transition-colors">
                🏃 Inscription
              </NuxtLink>
            </template>
          </div>
        </div>
      </div>
    </nav>

    <!-- Contenu principal -->
    <main>
      <slot />
    </main>

    <!-- Footer -->
    <footer class="bg-gray-800 text-gray-100 border-t-4 border-blue-500 mt-auto">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-8">
          <!-- Logo et description -->
          <div class="md:col-span-2">
            <div class="flex items-center space-x-3 mb-4">
<span class="text-2xl">🏃</span>
              <span class="text-xl font-bold">BookYourCoach</span>
            </div>
            <p class="text-gray-100/80 mb-4">
              La plateforme de référence pour réserver vos cours de sports avec les meilleurs clubs et enseignants!
            </p>
            <div class="flex space-x-4">
              <span class="text-2xl">🏆</span>
              <span class="text-2xl">🏃</span>
              <span class="text-2xl">💪</span>
            </div>
          </div>

          <!-- Liens rapides -->
          <div>
            <h4 class="font-semibold text-blue-400 mb-4">Liens Rapides</h4>
            <ul class="space-y-2">
              <li>
                <NuxtLink to="/coaches" class="text-gray-100/80 hover:text-blue-400 transition-colors">
                  Nos Instructeurs</NuxtLink>
              </li>
              <li>
                <NuxtLink to="/centers" class="text-gray-100/80 hover:text-blue-400 transition-colors">
                  Nos clubs affiliés</NuxtLink>
              </li>
              <li>
                <NuxtLink to="/disciplines"
                  class="text-gray-100/80 hover:text-blue-400 transition-colors">
                  Disciplines</NuxtLink>
              </li>
            </ul>
          </div>

          <!-- Contact -->
          <div>
            <h4 class="font-semibold text-blue-400 mb-4">Contact</h4>
            <ul class="space-y-2 text-gray-100/80">
              <li>📧 info@activibe.be</li>
              <li>📞 +32 478.02.33.77</li>
              <li>🏠 Waudrez, Belgique</li>
            </ul>
          </div>
        </div>

        <hr class="border-blue-500/30 my-8">

        <div class="text-center text-gray-100/60">
          <p>&copy; 2025 LL-IT Software & Computer. Tous droits réservés. 🏃</p>
        </div>
      </div>
    </footer>

    <!-- Annonce de nouveautés, une seule fois par navigateur -->
    <ReleaseAnnouncementModal
      :open="showAnnouncement"
      :announcement="announcement"
      @close="dismissCurrentAnnouncement"
    />
  </div>
</template>

<script setup>
import { ChevronDownIcon } from '@heroicons/vue/24/outline'
import AppVersion from '~/components/AppVersion.vue'
import { useToast } from '~/composables/useToast'
import {
  mailboxBadgeText,
  mailboxBadgeTitle,
  resetMailboxCounters,
  startMailboxCounters,
  useMailboxCounters,
} from '~/composables/useClubMailbox'
import {
  CURRENT_CLUB_ANNOUNCEMENT,
  dismissAnnouncement,
  isAnnouncementDismissed,
} from '~/composables/useReleaseAnnouncement'

// Utiliser le store d'authentification
const authStore = useAuthStore()
const userMenuOpen = ref(false)

// Computed properties basées sur le store
const isAuthenticated = computed(() => authStore.isAuthenticated)
const userName = computed(() => authStore.userName)
const canActAsTeacher = computed(() => authStore.canActAsTeacher)
const isStudent = computed(() => authStore.isStudent)
const isAdmin = computed(() => authStore.isAdmin)
const isClub = computed(() => authStore.user?.role === 'club')
const showUserMenu = computed(() => isAuthenticated.value)

const hasDualProfile = computed(() => authStore.hasDualProfile)
const roleOptions = [
  { value: 'club', label: 'Club' },
  { value: 'teacher', label: 'Enseignant' },
]
const switchingRole = ref(false)

const onSwitchRole = async (role) => {
  if (switchingRole.value || authStore.user?.role === role) return
  switchingRole.value = true
  userMenuOpen.value = false
  try {
    await authStore.switchRole(role)
  } catch (error) {
    console.error('Bascule de rôle impossible:', error)
    useToast().error(error?.response?.data?.message || error?.message || 'Bascule de rôle impossible.')
  } finally {
    switchingRole.value = false
  }
}

// Pastille « Boîte e-mail » : non lus / à traiter, relevé léger toutes les minutes pour le compte
// club connecté (arrêté pour un membre sans accès à la boîte, 403). Relancé au changement de compte.
const { counters: mailboxCounters } = useMailboxCounters()
const mailboxBadge = computed(() => (isClub.value ? mailboxBadgeText(mailboxCounters.value) : ''))
const mailboxBadgeLabel = computed(() => mailboxBadgeTitle(mailboxCounters.value))
let stopMailboxCounters = null
const mailboxAccount = computed(() => (isAuthenticated.value && isClub.value ? authStore.user?.id ?? null : null))

function followMailboxCounters(accountId) {
  stopMailboxCounters?.()
  stopMailboxCounters = null
  resetMailboxCounters()
  if (accountId) stopMailboxCounters = startMailboxCounters()
}

onMounted(() => followMailboxCounters(mailboxAccount.value))
watch(mailboxAccount, followMailboxCounters)
onUnmounted(() => {
  stopMailboxCounters?.()
  stopMailboxCounters = null
})

// Annonce de nouveautés destinée aux clubs : affichée au premier affichage après connexion,
// puis plus jamais une fois fermée. L'état est lu côté client uniquement (SSR-safe).
const announcement = CURRENT_CLUB_ANNOUNCEMENT
const showAnnouncement = ref(false)

onMounted(() => {
  if (!announcement || !isAuthenticated.value || !isClub.value) {
    return
  }

  showAnnouncement.value = !isAnnouncementDismissed(announcement.id)
})

// Un club qui se connecte après le montage du layout doit voir l'annonce sans recharger.
watch(
  () => [isAuthenticated.value, isClub.value],
  ([authenticated, club]) => {
    if (!announcement || !authenticated || !club) {
      showAnnouncement.value = false

      return
    }

    if (!isAnnouncementDismissed(announcement.id)) {
      showAnnouncement.value = true
    }
  }
)

const dismissCurrentAnnouncement = () => {
  showAnnouncement.value = false

  if (announcement) {
    dismissAnnouncement(announcement.id)
  }
}

const toggleUserMenu = () => {
  userMenuOpen.value = !userMenuOpen.value
}

const getProfileRoute = () => {
  const role = authStore.user?.role
  switch (role) {
    case 'teacher':
      return '/teacher/profile'
    case 'student':
      return '/student/profile'
    case 'club':
      return '/club/profile'
    case 'admin':
      return '/admin/profile'
    default:
      return '/profile'
  }
}

const handleLogout = async () => {
  try {
    await authStore.logout()
  } catch (error) {
    console.error('Erreur lors de la déconnexion:', error)
  }
}

// Fermer le menu utilisateur lors du clic à l'extérieur
onMounted(() => {
  document.addEventListener('click', (e) => {
    if (!e.target.closest('.relative')) {
      userMenuOpen.value = false
    }
  })
})
</script>
