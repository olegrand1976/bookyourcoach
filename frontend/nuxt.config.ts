// https://nuxt.com/docs/api/configuration/nuxt-config
import { defineNuxtConfig } from 'nuxt/config'
import { execSync } from 'node:child_process'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

// Version affichée dans l'interface (« v2.1.0 », commit court en infobulle), lue au build.
// Ordre : variables NUXT_PUBLIC_APP_VERSION / NUXT_PUBLIC_APP_COMMIT, puis build-info.json (écrit par
// l'étape build-info de infra/gcp/cloudbuild-prod.yaml), puis ../VERSION (source unique) et git en local.
const frontendDir = dirname(fileURLToPath(import.meta.url))

function lireInfosVersion(): { version: string, commit: string } {
    let version = process.env.NUXT_PUBLIC_APP_VERSION || ''
    let commit = process.env.NUXT_PUBLIC_APP_COMMIT || ''
    try {
        const buildInfo = resolve(frontendDir, 'build-info.json')
        if (existsSync(buildInfo)) {
            const infos = JSON.parse(readFileSync(buildInfo, 'utf8'))
            version ||= String(infos.version || '')
            commit ||= String(infos.commit || '')
        }
    } catch {
        // Fichier illisible : on passe aux sources suivantes.
    }
    if (!version) {
        const fichierVersion = resolve(frontendDir, '..', 'VERSION')
        if (existsSync(fichierVersion)) {
            version = readFileSync(fichierVersion, 'utf8').trim()
        }
    }
    if (!commit) {
        try {
            commit = execSync('git rev-parse --short HEAD', { cwd: frontendDir, stdio: ['ignore', 'pipe', 'ignore'] })
                .toString().trim()
        } catch {
            // Pas de git (image Docker) : commit inconnu.
        }
    }

    return { version: version || 'dev', commit }
}

const infosVersion = lireInfosVersion()

export default defineNuxtConfig({
    devtools: { enabled: true },

    modules: [
        '@nuxtjs/tailwindcss',
        '@pinia/nuxt'
        // '@nuxtjs/i18n' // Temporairement désactivé pour résoudre le problème de build
    ],

    css: [
        '~/assets/css/main.css',
        '@fortawesome/fontawesome-svg-core/styles.css',
        // Fonts locales via Fontsource (beaucoup plus rapide que Google Fonts)
        '@fontsource/inter/400.css',
        '@fontsource/inter/500.css',
        '@fontsource/inter/600.css',
        '@fontsource/inter/700.css'
    ],

    // Configuration i18n temporairement commentée
    // i18n: {
    //     locales: [
    //         { code: 'fr', name: 'Français', file: 'fr.json' },
    //         { code: 'en', name: 'English', file: 'en.json' },
    //         { code: 'nl', name: 'Nederlands', file: 'nl.json' },
    //         { code: 'de', name: 'Deutsch', file: 'de.json' },
    //         { code: 'it', name: 'Italiano', file: 'pt.json' },
    //         { code: 'es', name: 'Español', file: 'pt.json' },
    //         { code: 'pt', name: 'Português', file: 'pt.json' },
    //         { code: 'hu', name: 'Magyar', file: 'pt.json' },
    //         { code: 'pl', name: 'Polski', file: 'pt.json' },
    //         { code: 'zh', name: '中文', file: 'pt.json' },
    //         { code: 'ja', name: '日本語', file: 'pt.json' },
    //         { code: 'sv', name: 'Svenska', file: 'pt.json' },
    //         { code: 'no', name: 'Norsk', file: 'pt.json' },
    //         { code: 'fi', name: 'Suomi', file: 'pt.json' },
    //         { code: 'da', name: 'Dansk', file: 'pt.json' }
    //     ],
    //     defaultLocale: 'fr',
    //     langDir: './locales/',
    //     strategy: 'prefix_except_default',
    //     detectBrowserLanguage: {
    //         useCookie: true,
    //         cookieKey: 'i18n_redirected',
    //         redirectOn: 'root'
    //     }
    // },

    runtimeConfig: {
        public: {
            // Configuration pour le navigateur (utilise le port 8080 pour l'API en dev)
            apiBase: process.env.NUXT_PUBLIC_API_BASE || 'http://localhost:8080/api',
            appName: 'Acti\'Vibe',
            appVersion: infosVersion.version,
            appCommit: infosVersion.commit
        },
        // Configuration côté serveur pour Docker (communication interne)
        apiBase: process.env.NUXT_API_BASE || (process.env.NODE_ENV === 'production' ? 'http://activibe-backend:80/api' : 'http://localhost:8080/api')
    },

    tailwindcss: {
        config: {
            theme: {
                extend: {
                    colors: {
                        primary: {
                            50: '#fdf7f0',
                            100: '#fbeee0',
                            200: '#f5d9c1',
                            300: '#efc19c',
                            400: '#e8a575',
                            500: '#d4824a',
                            600: '#c26d3f',
                            700: '#a15634',
                            800: '#814530',
                            900: '#693829',
                        }
                    },
                    fontFamily: {
                        sans: ['Inter', 'ui-sans-serif', 'system-ui', '-apple-system', 'sans-serif'],
                        serif: ['Merriweather', 'ui-serif', 'Georgia'],
                    },
                    backgroundImage: {
                        'gradient-radial': 'radial-gradient(var(--tw-gradient-stops))',
                        'gradient-conic': 'conic-gradient(from 180deg at 50% 50%, var(--tw-gradient-stops))',
                    }
                }
            }
        }
    },

    routeRules: {
        '/journal-activité': { redirect: '/journal-activite' },
    },

    nitro: {
        compatibilityDate: '2026-03-18',
        devProxy: {
            '/api': {
                target: 'http://localhost:8080/api',
                changeOrigin: true,
                prependPath: true,
            }
        }
    },

    vite: {
        server: {
            hmr: {
                protocol: 'ws',
                host: 'localhost',
            },
            watch: {
                ignored: [
                    '**/vendor/**',
                    '**/node_modules/**',
                    '**/.git/**'
                ]
            }
        }
    }
})
