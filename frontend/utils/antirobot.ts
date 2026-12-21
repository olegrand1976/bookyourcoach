/**
 * Défi anti-robot (preuve de travail auto-hébergée, protocole ALTCHA) — internal/platform/antirobot.
 * BookYourCoach : défi servi par l'API Laravel (GET {apiBase}/auth/defi, App\Http\Middleware\Antirobot).
 * Avant un POST de connexion / inscription / mot de passe oublié, le navigateur demande un défi
 * (GET /auth/defi), cherche n tel que SHA-256(sel + n) = défi, et envoie la solution dans l'en-tête
 * X-Antirobot. Aucun service tiers, aucun cookie, rien à cocher : un humain ne voit rien.
 * En cas d'échec (API en mode off → 204, réseau, délai dépassé) on envoie le formulaire sans solution :
 * l'API décide (observation : journal seulement).
 */
export const ANTIROBOT_HEADER = 'X-Antirobot'

/** Mêmes routes que routes/api.php (middleware Antirobot). */
export const ANTIROBOT_PATHS = [
  '/auth/login',
  '/auth/register',
  '/auth/forgot-password',
]

/** Délai maximal de calcul : au-delà, le formulaire part sans solution. */
export const ANTIROBOT_DEADLINE_MS = 8_000

export interface AntirobotChallenge {
  algorithm: string
  challenge: string
  maxnumber: number
  salt: string
  signature: string
}

export function isAntirobotPath(path: string): boolean {
  const p = path.split('?')[0].replace(/\/+$/, '')
  return ANTIROBOT_PATHS.some(s => p.endsWith(s))
}

async function sha256Hex(text: string): Promise<string> {
  const buf = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text))
  return Array.from(new Uint8Array(buf), b => b.toString(16).padStart(2, '0')).join('')
}

/** Cherche le nombre du défi ; null si introuvable avant l'échéance. */
export async function solveChallenge(
  c: AntirobotChallenge,
  digest: (text: string) => Promise<string> = sha256Hex,
  deadline: number = Date.now() + ANTIROBOT_DEADLINE_MS,
  now: () => number = Date.now,
): Promise<string | null> {
  if (c.algorithm !== 'SHA-256' || !(c.maxnumber >= 0)) return null
  for (let n = 0; n <= c.maxnumber; n++) {
    if ((await digest(c.salt + n)) === c.challenge) {
      return btoa(JSON.stringify({ algorithm: c.algorithm, challenge: c.challenge, number: n, salt: c.salt, signature: c.signature }))
    }
    if ((n & 1023) === 0 && now() > deadline) return null
  }
  return null
}

/** Demande un défi à l'API et le résout ; null si le mode est off ou en cas de problème (jamais d'exception). */
export async function antirobotSolution(apiBase: string, fetchImpl: typeof fetch = fetch): Promise<string | null> {
  try {
    const res = await fetchImpl(`${apiBase}/auth/defi`, { cache: 'no-store' })
    if (res.status !== 200) return null
    return await solveChallenge(await res.json() as AntirobotChallenge)
  }
  catch {
    return null
  }
}

/** En-têtes à joindre au POST protégé (vide si pas de solution : l'API décide). */
export async function antirobotHeaders(apiBase: string): Promise<Record<string, string>> {
  const solution = await antirobotSolution(apiBase)
  return solution ? { [ANTIROBOT_HEADER]: solution } : {}
}
