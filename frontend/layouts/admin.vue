<template>
  <div class="min-h-screen bg-gray-50">
    <!-- Header Admin Unifié -->
    <nav class="sticky top-0 z-40 bg-white shadow-lg border-b-4 border-red-500">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-20">
          <div class="flex items-center">
            <NuxtLink to="/admin" class="flex items-center space-x-3 text-xl font-bold text-gray-900">
              <img src="/logo-activibe.svg" alt="Acti'Vibe" class="h-12 w-auto" />
              <span class="bg-red-100 text-red-700 text-sm font-semibold px-2.5 py-1 rounded-full">Admin</span>
            </NuxtLink>
            <!-- Numéro de version : un clic ouvre les nouveautés -->
            <AppVersion class="ml-2" />
          </div>

          <div class="flex items-center space-x-6">
            <div class="relative">
              <button @click="toggleUserMenu" class="flex items-center space-x-2 text-gray-900 bg-gray-50 px-4 py-2 rounded-lg">
                <span class="font-medium">{{ userName }}</span>
                <ChevronDownIcon class="w-4 h-4" />
              </button>

              <div v-if="userMenuOpen" class="absolute right-0 mt-2 w-64 bg-white rounded-xl shadow-xl py-2 z-50 border border-gray-200">
                <p class="px-4 py-2 text-xs text-gray-500">Menu Administration</p>
                <NuxtLink to="/admin" @click="userMenuOpen = false" class="flex items-center space-x-3 w-full px-4 py-2 text-gray-700 hover:bg-gray-100">
                  <span>📊</span>
                  <span>Dashboard</span>
                </NuxtLink>
                <NuxtLink to="/admin/users" @click="userMenuOpen = false" class="flex items-center space-x-3 w-full px-4 py-2 text-gray-700 hover:bg-gray-100">
                  <span>👥</span>
                  <span>Utilisateurs</span>
                </NuxtLink>
                <NuxtLink to="/admin/contracts" @click="userMenuOpen = false" class="flex items-center space-x-3 w-full px-4 py-2 text-gray-700 hover:bg-gray-100">
                  <span>📄</span>
                  <span>Contrats</span>
                </NuxtLink>
                <NuxtLink to="/admin/payroll" @click="userMenuOpen = false" class="flex items-center space-x-3 w-full px-4 py-2 text-gray-700 hover:bg-gray-100">
                  <span>💰</span>
                  <span>Rapports de Paie</span>
                </NuxtLink>
                <NuxtLink to="/admin/profile" @click="userMenuOpen = false" class="flex items-center space-x-3 w-full px-4 py-2 text-gray-700 hover:bg-gray-100">
                  <span>🔐</span>
                  <span>Mon compte</span>
                </NuxtLink>
                <NuxtLink to="/admin/settings" @click="userMenuOpen = false" class="flex items-center space-x-3 w-full px-4 py-2 text-gray-700 hover:bg-gray-100">
                  <span>⚙️</span>
                  <span>Paramètres</span>
                </NuxtLink>
                <NuxtLink to="/admin/graph-analysis" @click="userMenuOpen = false" class="flex items-center space-x-3 w-full px-4 py-2 text-gray-700 hover:bg-gray-100">
                  <span>🔗</span>
                  <span>Analyse Graphique</span>
                </NuxtLink>
                
                <hr class="my-2 border-gray-200">

                <NuxtLink to="/" @click="userMenuOpen = false" class="flex items-center space-x-3 w-full px-4 py-2 text-gray-700 hover:bg-gray-100">
                  <span>🌐</span>
                  <span>Retour au site</span>
                </NuxtLink>
                <button @click="userMenuOpen = false; logout()" class="flex items-center space-x-3 w-full text-left px-4 py-2 text-red-600 hover:bg-red-50">
                  <span>🚪</span>
                  <span>Déconnexion</span>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </nav>

    <!-- Contenu principal -->
    <main>
      <slot />
    </main>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { ChevronDownIcon } from '@heroicons/vue/24/outline'
import AppVersion from '~/components/AppVersion.vue'

const authStore = useAuthStore()

const userMenuOpen = ref(false)
const userName = computed(() => authStore.userName || 'Admin')

const toggleUserMenu = () => {
  userMenuOpen.value = !userMenuOpen.value
}

const closeMenu = (e) => {
  if (!e.target.closest('.relative')) {
    userMenuOpen.value = false
  }
}

onMounted(() => {
  document.addEventListener('click', closeMenu)
})

onUnmounted(() => {
  document.removeEventListener('click', closeMenu)
})

const logout = async () => {
  console.log('🚪 [ADMIN LAYOUT] Début de la déconnexion')
  
  // Fermer le menu utilisateur
  userMenuOpen.value = false
  
  try {
    // Appeler la déconnexion du store
    await authStore.logout()
    console.log('🚪 [ADMIN LAYOUT] Store logout terminé')
    
    // Attendre un peu pour que les changements se propagent
    await new Promise(resolve => setTimeout(resolve, 100))
    
    // Forcer la redirection
    await navigateTo('/login')
    console.log('🚪 [ADMIN LAYOUT] Redirection vers /login')
    
  } catch (error) {
    console.error(' [ADMIN LAYOUT] Erreur lors de la déconnexion:', error)
    
    // Nettoyage manuel en cas d'erreur
    authStore.user = null
    authStore.token = null
    authStore.isAuthenticated = false
    
    const tokenCookie = useCookie('auth-token')
    tokenCookie.value = null
    
    if (process.client) {
      localStorage.removeItem('user-data')
    }
    
    // Redirection forcée vers la page de connexion
    window.location.href = '/login'
  }
}
</script>
