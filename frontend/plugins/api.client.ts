import axios from 'axios'
import { useAuthStore } from '~/stores/auth'
import { ANTIROBOT_HEADER, antirobotSolution, isAntirobotPath } from '~/utils/antirobot'

export default defineNuxtPlugin(() => {
  const config = useRuntimeConfig()

  const apiBase = config.public.apiBase || ''
  const isLocalApi =
    apiBase.includes('localhost') || apiBase.includes('127.0.0.1')

  const normalizeToken = (value?: string | null) => {
    if (!value || typeof value !== 'string') return null
    if (value.includes('|')) return value
    try {
      return decodeURIComponent(escape(atob(value)))
    } catch (e) {
      return value
    }
  }

  const api = axios.create({
    baseURL: apiBase,
    // Sanctum SPA (production) : cookie de session ; en local rester à false (voir docs/AUTH_SOLUTION.md)
    withCredentials: !isLocalApi,
    headers: {
      Accept: 'application/json',
      ...(!isLocalApi ? { 'X-Requested-With': 'XMLHttpRequest' as const } : {}),
    },
  })

  // Intercepteur : token + Content-Type JSON sauf FormData / méthodes sans corps
  api.interceptors.request.use(async (config) => {
    const isFormData = config.data && typeof FormData !== 'undefined' && (
      config.data instanceof FormData ||
      (typeof config.data.constructor !== 'undefined' && config.data.constructor.name === 'FormData')
    )
    const method = (config.method || 'get').toLowerCase()
    if (!isFormData && !['get', 'head'].includes(method)) {
      config.headers['Content-Type'] = 'application/json'
    }
    // FormData : ne pas toucher à Content-Type, le navigateur enverra multipart/form-data; boundary=...

    const authStore = useAuthStore()
    
    // Essayer d'abord depuis le store
    let token = normalizeToken(authStore.token)
    
    // Si pas dans le store, essayer depuis les cookies (pour SSR/initialisation)
    if (!token && process.client) {
      const cookies = document.cookie.split(';')
      const tokenCookie = cookies.find(c => c.trim().startsWith('auth-token='))
      if (tokenCookie) {
        try {
          const encodedValue = tokenCookie.split('=')[1]
          token = normalizeToken(encodedValue)
        } catch (e) {
          console.warn('🚀 [API SIMPLIFIÉ] Erreur lors du décodage du cookie token:', e)
        }
      }
    }
    
    // Compte double club + enseignant : rôle choisi dans l'en-tête du site, propre à
    // ce navigateur. Le serveur l'ignore pour un compte qui ne détient pas ce rôle.
    if ((authStore.user?.available_roles?.length ?? 0) > 1 && authStore.user?.role) {
      config.headers['X-Active-Role'] = authStore.user.role
    }

    // Connexion, inscription, mot de passe oublié : solution du défi anti-robot (invisible, jamais bloquante ici).
    if (method === 'post' && isAntirobotPath(config.url || '') && !config.headers[ANTIROBOT_HEADER]) {
      const solution = await antirobotSolution(apiBase)
      if (solution) config.headers[ANTIROBOT_HEADER] = solution
    }

    if (token) {
      config.headers.Authorization = `Bearer ${token}`
      console.log('🚀 [API SIMPLIFIÉ] Token ajouté:', token.substring(0, 10) + '...', 'URL:', config.url)
    } else {
      console.warn('🚀 [API SIMPLIFIÉ] ⚠️ Pas de token disponible pour:', config.url)
    }
    return config
  })

  // Intercepteur pour gérer les erreurs
  api.interceptors.response.use(
    (response) => response,
    (error) => {
      console.log('🚀 [API INTERCEPTOR] Erreur détectée:', {
        status: error.response?.status,
        message: error.response?.data?.message,
        path: error.config?.url
      })
      
      const isTwoFactorStep = (error.config?.url || '').includes('/auth/two-factor/')

      if (error.response?.status === 401 && isTwoFactorStep) {
        // Challenge 2FA expiré : aucune session à nettoyer, la page repart du mot de passe.
        console.warn('🚨 [API INTERCEPTOR] Étape 2FA expirée')
      } else if (error.response?.status === 401) {
        // Token expiré ou invalide - nettoyer le store
        console.warn('🚨 [API INTERCEPTOR] Token invalide détecté - nettoyage du store')
        const authStore = useAuthStore()
        authStore.clearAuth()
      } else if (error.response?.status === 403 && error.response?.data?.code === 'two_factor_setup_required') {
        // Jeton club/admin antérieur à la 2FA : retour au login, qui lance l'enrôlement.
        console.warn('🚨 [API INTERCEPTOR] Double authentification à configurer')
        const authStore = useAuthStore()
        authStore.clearAuth()
        navigateTo('/login?two_factor=setup')
      } else if (error.response?.status === 403) {
        // Accès interdit - log pour debugging mais ne pas déconnecter
        console.warn('🚨 [API INTERCEPTOR] Accès interdit (403):', {
          path: error.config?.url,
          user_role: error.response?.data?.user_role,
          required_role: error.response?.data?.required_role,
          message: error.response?.data?.message
        })
      }
      return Promise.reject(error)
    }
  )

  return {
    provide: {
      api
    }
  }
})
