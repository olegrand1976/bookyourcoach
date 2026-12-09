/**
 * Nouveautés par version (fenêtre « Nouveautés » ouverte depuis le numéro de version).
 *
 * Données : `frontend/data/nouveautes.ts`. Fonctions pures, sûres côté serveur (SSR) : toute lecture ou écriture de
 * localStorage peut échouer (navigation privée, stockage bloqué) et ne doit jamais casser la page.
 */

export type ProfilNouveaute = 'tous' | 'club' | 'enseignant' | 'eleve' | 'admin'

export type ChangementNouveaute = {
  profil: ProfilNouveaute
  texte: string
}

export type VersionNouveautes = {
  /** Numéro SemVer, sans « v » (ex. « 2.1.0 »). */
  version: string
  /** Date de mise en ligne, AAAA-MM-JJ. */
  date: string
  changements: ChangementNouveaute[]
}

export type GroupeProfil = {
  profil: ProfilNouveaute
  libelle: string
  textes: string[]
}

export const LIBELLES_PROFILS: Record<ProfilNouveaute, string> = {
  tous: 'Pour tous',
  club: 'Clubs',
  enseignant: 'Enseignants',
  eleve: 'Élèves et parents',
  admin: 'Administration',
}

const ORDRE_PROFILS: ProfilNouveaute[] = ['tous', 'club', 'enseignant', 'eleve', 'admin']

const CLE_STOCKAGE = 'activibe-nouveautes-vues'

/** « 2.1.0 » → « v2.1.0 » ; une valeur non numérique (« dev ») est rendue telle quelle. */
export function libelleVersion(version: string | null | undefined): string {
  const v = (version || '').trim()
  if (!v) {
    return 'dev'
  }

  return /^\d/.test(v) ? `v${v}` : v
}

/** Compare deux numéros SemVer (« 2.10.0 » > « 2.9.3 »). Négatif si a < b. */
export function comparerVersions(a: string, b: string): number {
  const pa = a.split('.').map((n) => Number.parseInt(n, 10) || 0)
  const pb = b.split('.').map((n) => Number.parseInt(n, 10) || 0)
  for (let i = 0; i < Math.max(pa.length, pb.length); i++) {
    const ecart = (pa[i] ?? 0) - (pb[i] ?? 0)
    if (ecart !== 0) {
      return ecart
    }
  }

  return 0
}

/** Plus récentes d'abord : par date, puis par numéro de version. Ne modifie pas la liste reçue. */
export function trierNouveautes(liste: VersionNouveautes[]): VersionNouveautes[] {
  return [...liste].sort((a, b) => b.date.localeCompare(a.date) || comparerVersions(b.version, a.version))
}

/** Regroupe les changements d'une version par profil, dans un ordre fixe (tous, club, enseignant, élève, admin). */
export function grouperParProfil(changements: ChangementNouveaute[]): GroupeProfil[] {
  return ORDRE_PROFILS
    .map((profil) => ({
      profil,
      libelle: LIBELLES_PROFILS[profil],
      textes: changements.filter((c) => c.profil === profil).map((c) => c.texte),
    }))
    .filter((groupe) => groupe.textes.length > 0)
}

/** « 2026-12-09 » → « 9 décembre 2026 ». */
export function formaterDateNouveaute(date: string): string {
  const d = new Date(`${date}T12:00:00Z`)
  if (Number.isNaN(d.getTime())) {
    return date
  }

  return d.toLocaleDateString('fr-BE', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Europe/Brussels' })
}

function stockage(): Storage | null {
  if (typeof localStorage === 'undefined') {
    return null
  }
  try {
    localStorage.getItem(CLE_STOCKAGE)

    return localStorage
  } catch {
    return null
  }
}

/** Dernière version dont l'utilisateur a ouvert les nouveautés, `null` si jamais ou stockage indisponible. */
export function versionNouveautesVue(): string | null {
  try {
    return stockage()?.getItem(CLE_STOCKAGE) ?? null
  } catch {
    return null
  }
}

export function marquerNouveautesVues(version: string): void {
  try {
    stockage()?.setItem(CLE_STOCKAGE, version)
  } catch {
    // Quota atteint ou stockage refusé : la pastille restera, sans gêner l'utilisateur.
  }
}

/**
 * Pastille « nouveau » : vraie tant que l'utilisateur n'a pas ouvert les nouveautés de la version la plus récente.
 * Sans stockage disponible, pas de pastille (elle ne pourrait jamais disparaître).
 */
export function aDesNouveautesNonVues(liste: VersionNouveautes[]): boolean {
  const derniere = trierNouveautes(liste)[0]
  if (!derniere || !stockage()) {
    return false
  }

  return versionNouveautesVue() !== derniere.version
}
