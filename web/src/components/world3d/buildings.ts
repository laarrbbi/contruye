import { BufferGeometry, Float32BufferAttribute, type Material } from 'three'
import { type Builder, glass, glows, mat, seeded, surf } from './kit'

/**
 * What a Spanish street is built of, in parts a Builder can lay by the
 * hundred: windows with their surround, their blind half down and their
 * sill, balconies with bars or glass, shop fronts, flat roofs with their
 * parapet, their stair head and their machines, tiled roofs. The neighbours
 * of the plot, the rest of the town and the institutions are all made of them.
 */

/** A wall's outward side: south (+z), east (+x), north (−z), west (−x). */
export type Dir = 0 | 1 | 2 | 3
export const SOUTH: Dir = 0
export const EAST: Dir = 1
export const NORTH: Dir = 2
export const WEST: Dir = 3

/** The paints of a Spanish street: whites, creams, ochres, a salmon, a grey. */
export const PAINTS = ['#F4F1EA', '#EFE6D3', '#EADBBE', '#E5CCAB', '#DDB995', '#ECE8E0', '#DADFE3', '#F1E4D0', '#E7CFBA', '#F6F4EF'] as const

/** A point on a wall: `along` it (to the left, seen from outside) and `out` of it. */
export function onWall(x: number, z: number, dir: Dir, along: number, out: number): [number, number] {
  const rot = (dir * Math.PI) / 2
  const c = Math.cos(rot)
  const s = Math.sin(rot)
  return [x + along * c + out * s, z - along * s + out * c]
}

/** The middle of one side of a rectangle, and how long it is. */
export function sideOf(x0: number, x1: number, z0: number, z1: number, dir: Dir): { x: number; z: number; length: number } {
  const xc = (x0 + x1) / 2
  const zc = (z0 + z1) / 2
  if (dir === SOUTH) return { x: xc, z: z1, length: x1 - x0 }
  if (dir === EAST) return { x: x1, z: zc, length: z1 - z0 }
  if (dir === NORTH) return { x: xc, z: z0, length: x1 - x0 }
  return { x: x0, z: zc, length: z1 - z0 }
}

export const PARTS = {
  frameWhite: () => mat('#F3F2EE', { rough: 0.6 }),
  /** Anthracite aluminium, the joinery of today's buildings. */
  frameDark: () => mat('#2E3136', { rough: 0.45, metal: 0.5 }),
  pane: () => glass('#4F6C85'),
  /** A window with someone home: lit when the day ends. */
  paneLit: () => glows(mat('#56748E', { rough: 0.07, metal: 0.65, emissive: '#FFD9A0' }), 0.95),
  blind: () => mat('#D9D6CE', { rough: 0.85 }),
  blindGreen: () => mat('#5E7F63', { rough: 0.85 }),
  sill: () => mat('#C8C3B9', { rough: 0.8 }),
  balcony: () => surf('slab', { tint: '#E9E7E2' }),
  bars: () => surf('bars'),
  railGlass: () => mat('#CFE2EE', { opacity: 0.32, rough: 0.05, metal: 0.4 }),
  shop: () => glass('#33495C'),
  door: () => mat('#3A2E26', { rough: 0.6 }),
  metal: () => mat('#9AA1A8', { rough: 0.45, metal: 0.6 }),
  unit: () => mat('#D5D8DB', { rough: 0.6, metal: 0.2 }),
  louvre: () => surf('louvre'),
  white: () => mat('#F7F6F3', { rough: 0.8 }),
}

export interface WindowStyle {
  w: number
  h: number
  dark?: boolean
  /** How far down the blind is, 0 none. */
  blind?: number
  green?: boolean
  sill?: boolean
  lit?: boolean
  balcony?: 'bars' | 'glass'
  /** How far the balcony reaches either side of the window. */
  reach?: number
  awning?: string
}

/** A window on a wall: (x, z) and dir say the wall, `along` and `y` where its sill is. */
export function windowAt(b: Builder, x: number, z: number, dir: Dir, along: number, y: number, s: WindowStyle) {
  const rot = (dir * Math.PI) / 2
  const put = (m: Material, w: number, h: number, d: number, a: number, yy: number, out: number, cast = false) => {
    const [wx, wz] = onWall(x, z, dir, along + a, out)
    b.box(m, w, h, d, wx, yy, wz, { rot, cast })
  }
  put(s.dark ? PARTS.frameDark() : PARTS.frameWhite(), s.w + 0.16, s.h + 0.16, 0.07, 0, y - 0.08, 0.03)
  put(s.lit ? PARTS.paneLit() : PARTS.pane(), s.w, s.h, 0.05, 0, y, 0.07)
  if (s.blind && s.blind > 0.02) put(s.green ? PARTS.blindGreen() : PARTS.blind(), s.w, s.h * s.blind, 0.05, 0, y + s.h * (1 - s.blind), 0.1)
  if (s.sill) put(PARTS.sill(), s.w + 0.3, 0.07, 0.22, 0, y - 0.15, 0.1)
  if (s.balcony) {
    const reach = s.reach ?? 0.5
    const bw = s.w + reach * 2
    put(PARTS.balcony(), bw, 0.14, 1.05, 0, y - 0.2, 0.5, true)
    const rail = s.balcony === 'glass' ? PARTS.railGlass() : PARTS.bars()
    put(rail, bw, 1, 0.04, 0, y - 0.06, 1.0)
    put(rail, 0.04, 1, 1.0, -bw / 2 + 0.02, y - 0.06, 0.5)
    put(rail, 0.04, 1, 1.0, bw / 2 - 0.02, y - 0.06, 0.5)
  }
  if (s.awning) {
    const [wx, wz] = onWall(x, z, dir, along, 0.5)
    // Tilted down and out, like a blind of canvas.
    b.box(mat(s.awning, { rough: 0.9 }), s.w + 0.3, 0.05, 1.05, wx, y + s.h + 0.02, wz, { rot, rx: 0.42, cast: false })
  }
}

// ── Roofs ──────────────────────────────────────────────────────────────

/** A hipped roof of one by one by one, its ridge along x: stretched to any house. */
export const hipGeometry = (() => {
  const r = 0.28
  const p: Record<string, [number, number, number]> = { a: [-0.5, 0, 0.5], b: [0.5, 0, 0.5], c: [0.5, 0, -0.5], d: [-0.5, 0, -0.5], e: [-r, 1, 0], f: [r, 1, 0] }
  const faces = [['a', 'b', 'f'], ['a', 'f', 'e'], ['c', 'd', 'e'], ['c', 'e', 'f'], ['b', 'c', 'f'], ['d', 'a', 'e']]
  const position: number[] = []
  for (const face of faces) for (const k of face) position.push(...p[k])
  const g = new BufferGeometry()
  g.setAttribute('position', new Float32BufferAttribute(position, 3))
  g.setAttribute('uv', new Float32BufferAttribute(new Array((position.length / 3) * 2).fill(0), 2))
  g.computeVertexNormals()
  return g
})()

const ROOFS = [
  () => surf('gravel'),
  () => surf('gravel', { tint: '#C9B7A0' }),
  () => surf('membrane', { tint: '#B9BEC4' }),
  () => surf('pavers', { tint: '#C98B6B' }),
] as const

export interface RoofOptions {
  parapet?: Material
  /** The floor of the roof; one of the usual ones by default. */
  deck?: Material
  /** Stair and lift head. */
  head?: boolean
  machines?: number
  panels?: number
  rnd: () => number
}

/** A flat roof as the sun and the camera see it: parapet, deck, stair head, machines, a mast. */
export function flatRoof(b: Builder, x0: number, x1: number, z0: number, z1: number, y: number, o: RoofOptions) {
  const w = x1 - x0
  const d = z1 - z0
  const xc = (x0 + x1) / 2
  const zc = (z0 + z1) / 2
  const parapet = o.parapet ?? PARTS.white()
  const t = 0.25
  b.box(parapet, w, 0.9, t, xc, y, z1 - t / 2)
  b.box(parapet, w, 0.9, t, xc, y, z0 + t / 2)
  b.box(parapet, t, 0.9, d - 2 * t, x0 + t / 2, y, zc)
  b.box(parapet, t, 0.9, d - 2 * t, x1 - t / 2, y, zc)
  b.box(o.deck ?? ROOFS[Math.floor(o.rnd() * ROOFS.length)](), w - 2 * t, 0.1, d - 2 * t, xc, y, zc, { cast: false })
  if (o.head !== false && w > 7 && d > 7) {
    const hx = x0 + 2.4 + o.rnd() * (w - 4.8)
    const hz = z0 + 2.2 + o.rnd() * 1.5
    b.box(parapet, 3.2, 2.5, 3.6, hx, y, hz)
    b.box(PARTS.sill(), 3.5, 0.15, 3.9, hx, y + 2.5, hz)
    b.box(PARTS.door(), 0.9, 1.9, 0.06, hx, y + 0.1, hz + 1.82, { cast: false })
  }
  const machines = o.machines ?? 1 + Math.floor(o.rnd() * 4)
  for (let i = 0; i < machines; i++) {
    const mx = x0 + 1.4 + o.rnd() * (w - 2.8)
    const mz = zc + (o.rnd() - 0.2) * (d / 2 - 1.6)
    b.box(PARTS.unit(), 1, 0.75, 0.5, mx, y + 0.18, mz)
    b.box(PARTS.louvre(), 0.62, 0.55, 0.04, mx, y + 0.28, mz + 0.27, { cast: false })
  }
  for (let i = 0; i < (o.panels ?? 0); i++) {
    b.box(mat('#1E2C44', { rough: 0.2, metal: 0.6 }), 1.9, 0.06, 1.1, x0 + 1.6 + i * 2.2, y + 0.55, z1 - 2.2, { rx: -0.32, cast: false })
  }
  if (o.rnd() < 0.6) b.cyl(PARTS.metal(), 0.06, 3.2, x1 - 1.2, y, z0 + 1.2, { cast: false })
}

/** A tiled roof on a house of the old town. */
export function tileRoof(b: Builder, x0: number, x1: number, z0: number, z1: number, y: number, tint?: string) {
  const w = x1 - x0
  const d = z1 - z0
  const turn = d > w
  b.box(PARTS.sill(), w + 0.5, 0.25, d + 0.5, (x0 + x1) / 2, y, (z0 + z1) / 2)
  b.put(hipGeometry, surf('rooftile', { tint }), turn ? d + 0.7 : w + 0.7, Math.min(w, d) * 0.24, turn ? w + 0.7 : d + 0.7, (x0 + x1) / 2, y + 0.25, (z0 + z1) / 2, { rot: turn ? Math.PI / 2 : 0 })
}

// ── A block of flats ───────────────────────────────────────────────────

export interface Residential {
  x0: number
  x1: number
  z0: number
  z1: number
  /** Storeys, the ground floor among them. */
  floors: number
  /** The paint, or 'brick' for a face of exposed brick. */
  paint: string | 'brick'
  /** Sides with nothing on them: a party wall, a wall onto a neighbour. */
  blind?: Dir[]
  ground?: 'shops' | 'homes'
  balconies?: 'bars' | 'glass' | 'none'
  roof?: 'flat' | 'tile'
  dark?: boolean
  /** Bands along each floor: the slab's edge showing on the front. */
  bands?: boolean
  seed: number
}

const SHOP_SIGNS = ['#8B2F2F', '#1F4E79', '#2E6B4F', '#B8862B', '#4B3F72', '#2B2B2B', '#A1552A'] as const
const AWNINGS = ['#C9632E', '#3F6B4A', '#B33A3A', '#E0C56A'] as const

/** A block of flats between its neighbours, the way a Spanish street has them. Returns how tall it stands. */
export function residential(b: Builder, o: Residential): number {
  const rnd = seeded(o.seed)
  const groundH = 3.6
  const floorH = 3
  const H = groundH + (o.floors - 1) * floorH
  const w = o.x1 - o.x0
  const d = o.z1 - o.z0
  const xc = (o.x0 + o.x1) / 2
  const zc = (o.z0 + o.z1) / 2
  const wall = o.paint === 'brick' ? surf('brick') : surf('render', { tint: o.paint })
  b.box(wall, w, H - groundH, d, xc, groundH, zc)
  b.box(o.ground === 'homes' ? wall : surf('stone', { tint: '#D9D2C4' }), w + 0.06, groundH, d + 0.06, xc, 0, zc)
  const blind = new Set(o.blind ?? [])
  const balconies = o.balconies ?? 'bars'
  for (const dir of [SOUTH, EAST, NORTH, WEST] as const) {
    if (blind.has(dir)) continue
    const side = sideOf(o.x0, o.x1, o.z0, o.z1, dir)
    const n = Math.max(1, Math.floor((side.length - 1) / 3))
    const start = -((n - 1) * 3) / 2
    // The main front has the balconies; the others have plain windows.
    const front = dir === SOUTH || (dir === EAST && blind.has(SOUTH)) || (dir === NORTH && blind.has(SOUTH) && blind.has(EAST))
    const portal = Math.floor(rnd() * n)
    for (let i = 0; i < n; i++) {
      const along = start + i * 3
      const door = balconies !== 'none' && front && (n < 3 || i % 2 === 0)
      for (let f = 1; f < o.floors; f++) {
        const y = groundH + (f - 1) * floorH
        const lit = rnd() < 0.42
        const blindDown = rnd() < 0.75 ? 0.12 + rnd() * 0.6 : 0
        if (door) windowAt(b, side.x, side.z, dir, along, y + 0.12, { w: 1.5, h: 2.25, dark: o.dark, blind: blindDown * 0.8, lit, balcony: balconies, awning: rnd() < 0.14 ? AWNINGS[Math.floor(rnd() * AWNINGS.length)] : undefined })
        else windowAt(b, side.x, side.z, dir, along, y + 0.95, { w: 1.3, h: 1.45, dark: o.dark, blind: blindDown, lit, sill: true, green: rnd() < 0.1 })
      }
      // The ground floor: shops, the way in, or homes.
      if (o.ground === 'homes') {
        windowAt(b, side.x, side.z, dir, along, 1.1, { w: 1.3, h: 1.45, dark: o.dark, blind: 0.3 + rnd() * 0.5, lit: rnd() < 0.3, sill: true })
      } else if (front && i === portal) {
        const [px, pz] = onWall(side.x, side.z, dir, along, 0.05)
        b.box(PARTS.door(), 1.5, 2.5, 0.1, px, 0.18, pz, { rot: (dir * Math.PI) / 2, cast: false })
        const [cx, cz] = onWall(side.x, side.z, dir, along, 0.45)
        b.box(PARTS.white(), 2.2, 0.12, 0.9, cx, 2.85, cz, { rot: (dir * Math.PI) / 2 })
      } else if (front || rnd() < 0.5) {
        const [sx, sz] = onWall(side.x, side.z, dir, along, 0.05)
        b.box(PARTS.shop(), 2.5, 2.45, 0.08, sx, 0.2, sz, { rot: (dir * Math.PI) / 2, cast: false })
        const [gx, gz] = onWall(side.x, side.z, dir, along, 0.07)
        b.box(mat(SHOP_SIGNS[Math.floor(rnd() * SHOP_SIGNS.length)], { rough: 0.6 }), 2.6, 0.5, 0.1, gx, 2.72, gz, { rot: (dir * Math.PI) / 2, cast: false })
      }
    }
    if (o.bands) {
      for (let f = 1; f < o.floors; f++) {
        const [bx, bz] = onWall(side.x, side.z, dir, 0, 0.04)
        b.box(PARTS.white(), side.length + 0.1, 0.28, 0.1, bx, groundH + (f - 1) * floorH - 0.14, bz, { rot: (dir * Math.PI) / 2, cast: false })
      }
    }
  }
  if (o.roof === 'tile') tileRoof(b, o.x0, o.x1, o.z0, o.z1, H, rnd() < 0.5 ? '#E9D2C0' : undefined)
  else flatRoof(b, o.x0, o.x1, o.z0, o.z1, H, { parapet: wall, rnd })
  return H
}
