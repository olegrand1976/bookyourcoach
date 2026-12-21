import { createHash } from 'node:crypto'
import { describe, expect, it } from 'vitest'
import { antirobotSolution, isAntirobotPath, solveChallenge, type AntirobotChallenge } from '../../utils/antirobot'

const hex = (s: string) => createHash('sha256').update(s).digest('hex')

function defi(n: number, maxnumber = 500): AntirobotChallenge {
  const salt = 'abc123?expires=9999999999'
  return { algorithm: 'SHA-256', challenge: hex(salt + n), maxnumber, salt, signature: 'sig' }
}

describe('antirobot', () => {
  it('reconnaît les chemins protégés, et eux seuls', () => {
    expect(isAntirobotPath('/auth/login')).toBe(true)
    expect(isAntirobotPath('https://api.exemple/api/auth/register?x=1')).toBe(true)
    expect(isAntirobotPath('/auth/forgot-password/')).toBe(true)
    expect(isAntirobotPath('/auth/reset-password')).toBe(false)
    expect(isAntirobotPath('/auth/two-factor/challenge')).toBe(false)
  })

  it('résout un défi au format ALTCHA', async () => {
    const sol = await solveChallenge(defi(321))
    expect(sol).not.toBeNull()
    const p = JSON.parse(atob(sol!))
    expect(p).toEqual({ algorithm: 'SHA-256', challenge: hex('abc123?expires=9999999999321'), number: 321, salt: 'abc123?expires=9999999999', signature: 'sig' })
  })

  it('abandonne après l’échéance ou sur un algorithme inconnu', async () => {
    let t = 0
    expect(await solveChallenge(defi(400_000, 500_000), async s => hex(s), 10, () => (t += 100))).toBeNull()
    expect(await solveChallenge({ ...defi(1), algorithm: 'MD5' })).toBeNull()
  })

  it('ne lève jamais : mode off (204), réseau en panne', async () => {
    const off = (async () => new Response(null, { status: 204 })) as unknown as typeof fetch
    expect(await antirobotSolution('/api/v1', off)).toBeNull()
    const panne = (async () => { throw new Error('réseau') }) as unknown as typeof fetch
    expect(await antirobotSolution('/api/v1', panne)).toBeNull()
    const ok = (async () => new Response(JSON.stringify(defi(7)), { status: 200 })) as unknown as typeof fetch
    expect(JSON.parse(atob((await antirobotSolution('/api/v1', ok))!)).number).toBe(7)
  })
})
