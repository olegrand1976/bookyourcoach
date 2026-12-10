import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import AppVersion from '~/components/AppVersion.vue'
import NouveautesModal from '~/components/NouveautesModal.vue'
import { NOUVEAUTES } from '~/data/nouveautes'
import {
  aDesNouveautesNonVues,
  comparerVersions,
  grouperParProfil,
  libelleVersion,
  marquerNouveautesVues,
  trierNouveautes,
  versionNouveautesVue,
  type VersionNouveautes,
} from '~/utils/nouveautes'

const CLE = 'activibe-nouveautes-vues'

function configVersion(appVersion?: string, appCommit?: string) {
  ;(globalThis as any).useRuntimeConfig = vi.fn(() => ({
    public: { apiBase: 'http://localhost:8090/api', appVersion, appCommit },
  }))
}

const exemple: VersionNouveautes[] = [
  { version: '2.0.0', date: '2026-01-03', changements: [{ profil: 'club', texte: 'Ancienne' }] },
  { version: '2.10.0', date: '2026-12-20', changements: [{ profil: 'eleve', texte: 'Plus récente' }] },
  { version: '2.9.0', date: '2026-12-20', changements: [{ profil: 'tous', texte: 'Même jour, plus ancienne' }] },
  { version: '2.1.0', date: '2026-12-09', changements: [{ profil: 'enseignant', texte: 'Milieu' }] },
]

describe('utilitaires des nouveautés', () => {
  it('formate le numéro de version', () => {
    expect(libelleVersion('2.1.0')).toBe('v2.1.0')
    expect(libelleVersion('dev')).toBe('dev')
    expect(libelleVersion('')).toBe('dev')
  })

  it('compare les versions numériquement', () => {
    expect(comparerVersions('2.10.0', '2.9.3')).toBeGreaterThan(0)
    expect(comparerVersions('2.1.0', '2.1.0')).toBe(0)
    expect(comparerVersions('1.9.9', '2.0.0')).toBeLessThan(0)
  })

  it('trie les nouveautés de la plus récente à la plus ancienne, sans modifier la liste', () => {
    const copie = [...exemple]
    expect(trierNouveautes(exemple).map((v) => v.version)).toEqual(['2.10.0', '2.9.0', '2.1.0', '2.0.0'])
    expect(exemple).toEqual(copie)
  })

  it('regroupe les changements par profil dans un ordre fixe', () => {
    const groupes = grouperParProfil([
      { profil: 'eleve', texte: 'É1' },
      { profil: 'club', texte: 'C1' },
      { profil: 'tous', texte: 'T1' },
      { profil: 'club', texte: 'C2' },
    ])
    expect(groupes.map((g) => g.profil)).toEqual(['tous', 'club', 'eleve'])
    expect(groupes[1]).toEqual({ profil: 'club', libelle: 'Clubs', textes: ['C1', 'C2'] })
  })
})

describe('données des nouveautés', () => {
  it('ont une entrée 2.1.0 du 09/12/2026 pour les clubs, enseignants et élèves', () => {
    const v210 = NOUVEAUTES.find((v) => v.version === '2.1.0')
    expect(v210?.date).toBe('2026-12-09')
    const profils = new Set(v210?.changements.map((c) => c.profil))
    expect(profils).toEqual(new Set(['tous', 'club', 'enseignant', 'eleve']))
  })

  it('ont des versions SemVer uniques et des dates AAAA-MM-JJ', () => {
    const versions = NOUVEAUTES.map((v) => v.version)
    expect(new Set(versions).size).toBe(versions.length)
    for (const v of NOUVEAUTES) {
      expect(v.version).toMatch(/^\d+\.\d+\.\d+$/)
      expect(v.date).toMatch(/^\d{4}-\d{2}-\d{2}$/)
      expect(v.changements.length).toBeGreaterThan(0)
    }
  })
})

describe('pastille « nouveau »', () => {
  beforeEach(() => localStorage.clear())

  it('reste affichée tant que les nouveautés de la dernière version ne sont pas ouvertes', () => {
    expect(aDesNouveautesNonVues(exemple)).toBe(true)
    marquerNouveautesVues('2.9.0')
    expect(aDesNouveautesNonVues(exemple)).toBe(true)
    marquerNouveautesVues('2.10.0')
    expect(versionNouveautesVue()).toBe('2.10.0')
    expect(aDesNouveautesNonVues(exemple)).toBe(false)
  })

  it('ne s’affiche pas sans nouveautés', () => {
    expect(aDesNouveautesNonVues([])).toBe(false)
  })
})

describe('AppVersion', () => {
  beforeEach(() => {
    localStorage.clear()
    document.body.innerHTML = ''
  })

  afterEach(() => {
    configVersion(undefined, undefined)
  })

  it('affiche la version au format « v2.1.0 » avec le commit court en infobulle', () => {
    configVersion('2.1.0', 'abc1234')
    const wrapper = mount(AppVersion)
    const bouton = wrapper.get('[data-testid="app-version"]')
    expect(bouton.text()).toContain('v2.1.0')
    expect(bouton.attributes('title')).toContain('abc1234')
  })

  it('affiche « dev » quand la version est inconnue', () => {
    configVersion(undefined, undefined)
    const wrapper = mount(AppVersion)
    expect(wrapper.get('[data-testid="app-version"]').text()).toContain('dev')
    expect(wrapper.get('[data-testid="app-version"]').attributes('title')).not.toContain('Commit')
  })

  it('ouvre les nouveautés au clic, triées de la plus récente à la plus ancienne, et retire la pastille', async () => {
    configVersion('2.1.0', 'abc1234')
    const wrapper = mount(AppVersion, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.find('[data-testid="app-version-pastille"]').exists()).toBe(true)

    await wrapper.get('[data-testid="app-version"]').trigger('click')

    const fenetre = document.querySelector('[data-testid="nouveautes"]')
    expect(fenetre).not.toBeNull()
    expect(fenetre?.textContent).toContain('Version actuelle : v2.1.0')
    expect(fenetre?.textContent).toContain('9 décembre 2026')
    expect(document.querySelector('[data-testid="nouveautes-2.1.0-club"]')?.textContent).toContain('Clubs')
    expect(wrapper.find('[data-testid="app-version-pastille"]').exists()).toBe(false)
    expect(localStorage.getItem(CLE)).toBe(trierNouveautes(NOUVEAUTES)[0].version)

    wrapper.unmount()
  })

  it('n’affiche pas la pastille quand la dernière version a déjà été vue', async () => {
    configVersion('2.1.0', '')
    localStorage.setItem(CLE, trierNouveautes(NOUVEAUTES)[0].version)
    const wrapper = mount(AppVersion)
    await flushPromises()
    expect(wrapper.find('[data-testid="app-version-pastille"]').exists()).toBe(false)
  })
})

describe('NouveautesModal', () => {
  beforeEach(() => {
    document.body.innerHTML = ''
  })

  it('liste les versions de la plus récente à la plus ancienne et se ferme', async () => {
    const wrapper = mount(NouveautesModal, {
      props: { open: true, version: '2.10.0', nouveautes: exemple },
      attachTo: document.body,
    })
    const sections = [...document.querySelectorAll('[data-testid^="nouveautes-version-"]')]
    expect(sections.map((s) => s.getAttribute('data-testid'))).toEqual([
      'nouveautes-version-2.10.0',
      'nouveautes-version-2.9.0',
      'nouveautes-version-2.1.0',
      'nouveautes-version-2.0.0',
    ])

    ;(document.querySelector('[data-testid="nouveautes-fermer"]') as HTMLButtonElement).click()
    expect(wrapper.emitted('close')).toHaveLength(1)
    wrapper.unmount()
  })
})
