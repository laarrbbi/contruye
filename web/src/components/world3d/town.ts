import {
  AdditiveBlending,
  CanvasTexture,
  CircleGeometry,
  ConeGeometry,
  Group,
  IcosahedronGeometry,
  Matrix4,
  MeshBasicMaterial,
  MeshStandardMaterial,
  NotEqualStencilFunc,
  ReplaceStencilOp,
  SRGBColorSpace,
} from 'three'
import { LOT_TOWN } from './bankGrid'
import { EAST, hipGeometry, PAINTS, PARTS, residential, WEST } from './buildings'
import { Builder, glass, glows, mat, seeded, surf, unitBox } from './kit'
import { SUN_AT } from './sky'

/**
 * The town the plot stands in: its streets and pavements, the neighbours
 * either side, the plaza, the park, the river between its walls, the railway,
 * trees, lamps, parked cars; and, beyond the nine blocks of the centre, the
 * rest of the town out to the fields and the hills, fading in the haze.
 *
 * The centre's layout is fixed and the institutions (places.ts) stand on its
 * blocks. Streets are the gaps between the blocks: the ground is asphalt and
 * every block is a pavement raised on it.
 *
 *   north  ·  railway ─ river ─ north strip ─ back street ─ THE PLOT'S BLOCK ─ front street ─ plaza · park ─ avenue  ·  south
 *   west   ·  avenue ─ west blocks (Hacienda, Catastro…) ─ street ─ the plot's block ─ street ─ east blocks (bank, insurer…) ─ avenue  ·  east
 */

/** The plot: 20 × 17.2 m, 344 m², the course's own example of a solar. */
export const PLOT = { x0: -10, x1: 10, z0: -8.6, z1: 8.6 }

/** How deep the ground is hollow under the plot: room for the works below ground. */
export const DEPTH = 2.8

/** The streets, as the stretches of asphalt between blocks: those that run north–south, by x… */
const XS: [number, number][] = [[-390, -382], [-330, -322], [-270, -262], [-210, -202], [-150, -142], [-88, -80], [-36, -28], [28, 36], [66, 76], [128, 136], [188, 196], [248, 256], [308, 316], [368, 376]]
/** …and those that run east–west, by z. */
const ZS: [number, number][] = [[-338, -330], [-278, -270], [-218, -210], [-158, -150], [-98, -90], [-38, -30], [11, 19], [66, 74], [124, 132], [184, 192], [244, 252], [304, 312], [364, 372]]
const CITY = { x0: XS[0][0], x1: XS[XS.length - 1][1], z0: ZS[0][0], z1: ZS[ZS.length - 1][1] }
const RIVER = { z0: -66, z1: -52 }
const RAIL = { z0: -80, z1: -72 }
/** Where the fields end, far past the haze. */
const FAR = 2600
/** The row of blocks the river and the railway cross, and the centre's columns and rows. */
const RIVER_ROW = 4
const CENTRE = { i0: 5, i1: 7, j0: 4, j1: 6 }

const CARS = ['#F4F4F2', '#E6E8EA', '#C9CCD0', '#8F959C', '#3A3D42', '#1E2023', '#274B7A', '#8A1F24', '#B9B1A0', '#F4F4F2', '#D8DADC'] as const
const LEAVES = ['#FFFFFF', '#E8F2D8', '#D2E6B8', '#F4F0C8', '#C8DCA8'] as const
const ROOF_TINTS = ['#FFFFFF', '#D9CBB8', '#C9B29A', '#B9BEC4', '#D2A58A', '#E4E0D8'] as const
const FIELDS = ['#B9C98A', '#D6C98B', '#B49A72', '#9CB877', '#CDBE86', '#A8B36E', '#C2A97E'] as const

export interface Town {
  root: Group
  /** The bank's forecourt on the avenue: the last thing its works build, so they hide it until they do. */
  forecourt: Group
  /** 0 day, 1 dusk: the lamps come on and their light falls on the pavement. */
  setDusk(t: number): void
}

interface Rect {
  x0: number
  x1: number
  z0: number
  z1: number
}

/** A rectangle less the holes in it, in strips from north to south: the ground is laid round what is hollow. */
function around(x0: number, x1: number, z0: number, z1: number, holes: Rect[]): Rect[] {
  const zs = [...new Set([z0, z1, ...holes.flatMap((h) => [h.z0, h.z1])])].filter((z) => z >= z0 && z <= z1).sort((a, b) => a - b)
  const out: Rect[] = []
  for (let i = 0; i < zs.length - 1; i++) {
    const a = zs[i]
    const b = zs[i + 1]
    let x = x0
    for (const h of holes.filter((h) => h.z0 < b - 1e-6 && h.z1 > a + 1e-6).sort((p, q) => p.x0 - q.x0)) {
      if (h.x0 > x) out.push({ x0: x, x1: h.x0, z0: a, z1: b })
      x = Math.max(x, h.x1)
    }
    if (x1 > x) out.push({ x0: x, x1, z0: a, z1: b })
  }
  return out
}

/** A lumpy crown: a tree is not a ball. */
function crownGeometry(): IcosahedronGeometry {
  const g = new IcosahedronGeometry(1, 1)
  const rnd = seeded(77)
  const p = g.attributes.position
  // Vertices are repeated face by face: the same point gets the same push.
  const pushed = new Map<string, number>()
  for (let i = 0; i < p.count; i++) {
    const key = `${p.getX(i).toFixed(3)}|${p.getY(i).toFixed(3)}|${p.getZ(i).toFixed(3)}`
    let k = pushed.get(key)
    if (k === undefined) {
      k = 0.82 + rnd() * 0.36
      pushed.set(key, k)
    }
    p.setXYZ(i, p.getX(i) * k, p.getY(i) * k, p.getZ(i) * k)
  }
  g.computeVertexNormals()
  return g
}

/** The soft round light a street lamp throws on the ground. */
function poolTexture(): CanvasTexture {
  const c = document.createElement('canvas')
  c.width = 128
  c.height = 128
  const ctx = c.getContext('2d')!
  const g = ctx.createRadialGradient(64, 64, 0, 64, 64, 64)
  g.addColorStop(0, 'rgba(255,224,170,1)')
  g.addColorStop(0.35, 'rgba(255,214,150,0.5)')
  g.addColorStop(1, 'rgba(255,200,120,0)')
  ctx.fillStyle = g
  ctx.fillRect(0, 0, 128, 128)
  const t = new CanvasTexture(c)
  t.colorSpace = SRGBColorSpace
  return t
}

export function buildTown(): Town {
  const root = new Group()
  root.name = 'town'
  /** The centre, which casts real shadows, and the town beyond it, which has its own drawn on the ground. */
  const near = new Builder()
  const far = new Builder()
  const shadows = new Builder()
  const pools = new Builder()
  const rnd = seeded(20261206)
  const pick = <T,>(list: readonly T[]): T => list[Math.floor(rnd() * list.length) % list.length]
  const flat = { cast: false }

  const asphalt = surf('asphalt', { world: true })
  const paving = surf('paving', { world: true })
  const kerb = surf('kerb', { world: true })
  const lawn = surf('grass', { world: true })
  const plazaStone = surf('plaza', { world: true })
  const water = surf('water', { world: true, env: 1.5 })
  const stone = surf('stone')
  const line = mat('#F1F1EC', { rough: 0.75 })
  const steel = mat('#5E666F', { rough: 0.4, metal: 0.7 })
  const dark = mat('#2B2F34', { rough: 0.6, metal: 0.3 })
  const wood = surf('wood')

  // ── The ground: asphalt everywhere, hollow under the plot and under the bank (their works dig there), cut by the river ──
  const ground = (r: Rect) => near.box(asphalt, r.x1 - r.x0, DEPTH, r.z1 - r.z0, (r.x0 + r.x1) / 2, -DEPTH, (r.z0 + r.z1) / 2, flat)
  ground({ x0: -FAR, x1: FAR, z0: -FAR, z1: RIVER.z0 })
  for (const r of around(-FAR, FAR, RIVER.z1, FAR, [PLOT, LOT_TOWN])) ground(r)

  const riverZ = (RIVER.z0 + RIVER.z1) / 2
  near.box(surf('soil', { world: true, tint: '#6E6A60' }), FAR * 2, 0.4, RIVER.z1 - RIVER.z0, 0, -DEPTH - 0.3, riverZ, flat)
  near.box(water, FAR * 2, 0.1, RIVER.z1 - RIVER.z0, 0, -1.55, riverZ, flat)

  // ── What a block is made of ──────────────────────────────────────────
  /** A pavement raised on the asphalt, its kerb round it; left open over what is hollow under it. */
  const pavement = (b: Builder, x0: number, x1: number, z0: number, z1: number, edges = true, holes: Rect[] = []) => {
    for (const r of around(x0, x1, z0, z1, holes)) b.box(paving, r.x1 - r.x0, 0.18, r.z1 - r.z0, (r.x0 + r.x1) / 2, 0, (r.z0 + r.z1) / 2, flat)
    if (!edges) return
    const k = 0.28
    b.box(kerb, x1 - x0, 0.2, k, (x0 + x1) / 2, 0, z0 + k / 2, flat)
    b.box(kerb, x1 - x0, 0.2, k, (x0 + x1) / 2, 0, z1 - k / 2, flat)
    b.box(kerb, k, 0.2, z1 - z0 - 2 * k, x0 + k / 2, 0, (z0 + z1) / 2, flat)
    b.box(kerb, k, 0.2, z1 - z0 - 2 * k, x1 - k / 2, 0, (z0 + z1) / 2, flat)
  }
  const grass = (b: Builder, x0: number, x1: number, z0: number, z1: number, tint?: string) => b.box(lawn, x1 - x0, 0.07, z1 - z0, (x0 + x1) / 2, 0.18, (z0 + z1) / 2, { cast: false, tint })

  const crown = crownGeometry()
  const leaves = surf('leaves')
  const bark = mat('#6A503C', { rough: 0.95 })
  const cone = new ConeGeometry(0.5, 1, 8).translate(0, 0.5, 0)
  const cypressGreen = mat('#3F6238', { rough: 0.95 })
  const palmGreen = mat('#5F8444', { rough: 0.9 })
  const tree = (b: Builder, x: number, z: number, s = 1, kind: 'round' | 'cypress' | 'palm' = 'round') => {
    if (kind === 'cypress') {
      b.cyl(bark, 0.25, 1, x, 0.15, z)
      b.put(cone, cypressGreen, 1.5 * s, 8 * s, 1.5 * s, x, 0.9, z)
      return
    }
    if (kind === 'palm') {
      b.cyl(bark, 0.36, 7.2 * s, x, 0.15, z)
      for (let k = 0; k < 4; k++) {
        b.box(palmGreen, 0.55, 0.07, 5.2 * s, x, 7.25 * s, z, { rot: (k * Math.PI) / 4 + 0.2 })
        b.box(palmGreen, 0.45, 0.07, 3.6 * s, x, 7.0 * s, z, { rot: (k * Math.PI) / 4 + 0.6, rx: 0.3 })
      }
      return
    }
    const tint = pick(LEAVES)
    b.cyl(bark, 0.3 * s, 2.3 * s, x, 0.15, z)
    b.put(crown, leaves, 2.2 * s, 1.9 * s, 2.2 * s, x, 3.7 * s, z, { rot: rnd() * 6.28, tint })
    b.put(crown, leaves, 1.5 * s, 1.35 * s, 1.5 * s, x + (rnd() - 0.5) * 1.4 * s, 4.8 * s, z + (rnd() - 0.5) * 1.4 * s, { rot: rnd() * 6.28, tint })
  }

  const paint = mat('#FFFFFF', { rough: 0.34, metal: 0.45 })
  const cabin = glass('#1F2A33')
  const tyre = mat('#1A1C1F', { rough: 0.9 })
  const car = (b: Builder, x: number, z: number, rot: number, long = 4.3) => {
    const c = Math.cos(rot)
    const s = Math.sin(rot)
    b.box(paint, long, 0.72, 1.78, x, 0.3, z, { rot, tint: pick(CARS) })
    b.box(cabin, long * 0.54, 0.58, 1.6, x - 0.25 * c, 1.0, z + 0.25 * s, { rot })
    for (const a of [-long * 0.31, long * 0.31]) b.box(tyre, 0.64, 0.64, 1.86, x + a * c, 0, z - a * s, { rot })
  }

  const lampLight = glows(mat('#FFF6DC', { emissive: '#FFE2A8' }), 2.6)
  const pool = new MeshBasicMaterial({ map: poolTexture(), color: '#FFD9A0', transparent: true, blending: AdditiveBlending, depthWrite: false, opacity: 0 })
  const disc = new CircleGeometry(0.5, 24).rotateX(-Math.PI / 2)
  /** A street lamp on the pavement at (x, z), its arm reaching (dx, dz) over the road. */
  const lamp = (x: number, z: number, dx: number, dz: number) => {
    near.cyl(steel, 0.14, 6.4, x, 0.18, z, flat)
    near.box(steel, dx ? 1.5 : 0.09, 0.09, dz ? 1.5 : 0.09, x + dx * 0.7, 6.5, z + dz * 0.7, flat)
    near.box(lampLight, dx ? 0.75 : 0.3, 0.1, dz ? 0.75 : 0.3, x + dx * 1.3, 6.4, z + dz * 1.3, flat)
    pools.put(disc, pool, 15, 1, 15, x + dx * 1.3, 0.34, z + dz * 1.3, flat)
  }

  const bench = (b: Builder, x: number, z: number, rot = 0) => {
    b.box(wood, 1.8, 0.08, 0.5, x, 0.6, z, { rot, cast: false })
    const c = Math.cos(rot)
    const s = Math.sin(rot)
    b.box(wood, 1.8, 0.5, 0.07, x - 0.24 * s, 0.7, z - 0.24 * c, { rot, cast: false })
    for (const a of [-0.75, 0.75]) b.box(dark, 0.07, 0.45, 0.45, x + a * c, 0.18, z - a * s, { rot, cast: false })
  }

  const inStreet = (v: number, streets: [number, number][], margin = 0) => streets.some(([a, b]) => v > a - margin && v < b + margin)

  // ── The town beyond the centre ───────────────────────────────────────
  const front = surf('facade', { world: true, night: 0.9 })
  const cap = surf('gravel', { world: true })
  const tiles = surf('rooftile')
  const shed = surf('cladding', { world: true, rough: 0.6, metal: 0.2 })
  const shade = new MeshBasicMaterial({ color: '#0E1622', transparent: true, opacity: 0.3, depthWrite: false })
  shade.stencilWrite = true
  shade.stencilRef = 1
  shade.stencilFunc = NotEqualStencilFunc
  shade.stencilZPass = ReplaceStencilOp
  // Where a metre of height throws its shadow, on the ground.
  const sx = -SUN_AT[0] / SUN_AT[1]
  const sz = -SUN_AT[2] / SUN_AT[1]
  const snap = (v: number) => Math.round(v / 3) * 3

  /** A building seen from afar: its fronts painted on, its roof, its shadow on the ground. */
  const distant = (x0: number, x1: number, z0: number, z1: number, floors: number, kind: 'flats' | 'shed' = 'flats') => {
    const w = x1 - x0
    const d = z1 - z0
    if (w < 5 || d < 5) return
    const xc = (x0 + x1) / 2
    const zc = (z0 + z1) / 2
    const h = kind === 'shed' ? 6 + Math.floor(rnd() * 3) : floors * 3
    far.box(kind === 'shed' ? shed : front, w, h, d, xc, 0, zc, { tint: kind === 'shed' ? pick(['#E4E6E8', '#C9D2D9', '#D9D3C6', '#B7C3CC'] as const) : pick(PAINTS) })
    if (kind === 'flats' && rnd() < 0.28 && w < 24) far.put(hipGeometry, tiles, w > d ? w + 0.6 : d + 0.6, 2.6, w > d ? d + 0.6 : w + 0.6, xc, h, zc, { rot: w > d ? 0 : Math.PI / 2 })
    else {
      far.box(cap, w + 0.3, 0.5, d + 0.3, xc, h, zc, { tint: pick(ROOF_TINTS) })
      if (kind === 'flats' && w > 8 && d > 8) far.box(PARTS.white(), 3, 2.4, 3.4, xc + (rnd() - 0.5) * (w - 6), h + 0.5, zc + (rnd() - 0.5) * (d - 6))
    }
    shadows.raw(unitBox, shade, new Matrix4().set(w, sx * h, 0, xc, 0, 0.002, 0, 0.3, 0, sz * h, d, zc, 0, 0, 0, 1))
  }

  /** Buildings side by side along one side of a block. */
  const row = (a0: number, a1: number, b0: number, b1: number, along: 'x' | 'z', maxFloors: number) => {
    let a = a0
    while (a1 - a >= 9) {
      let w = 12 + 3 * Math.floor(rnd() * 4)
      if (a1 - (a + w) < 9) w = a1 - a
      const floors = 3 + Math.floor(rnd() * (maxFloors - 2))
      if (along === 'x') distant(a, a + w, b0, b1, floors)
      else distant(b0, b1, a, a + w, floors)
      a += w
    }
  }

  for (let i = 0; i < XS.length - 1; i++) {
    const xa = XS[i][1]
    const xb = XS[i + 1][0]
    for (let j = 0; j < ZS.length - 1; j++) {
      const za = ZS[j][1]
      const zb = ZS[j + 1][0]
      const central = i >= CENTRE.i0 && i <= CENTRE.i1 && j >= CENTRE.j0 && j <= CENTRE.j1
      if (j === RIVER_ROW) continue
      if (central) continue
      const reach = Math.hypot((xa + xb) / 2, (za + zb) / 2)
      pavement(far, xa, xb, za, zb, reach < 260)
      const X0 = Math.ceil((xa + 2.4) / 3) * 3
      const X1 = Math.floor((xb - 2.4) / 3) * 3
      const Z0 = Math.ceil((za + 2.4) / 3) * 3
      const Z1 = Math.floor((zb - 2.4) / 3) * 3
      const k = rnd()
      // Nothing tall between the centre and where it is looked at from: the south and the east.
      const maxFloors = reach < 190 && (xa > 60 || za > 60) ? 5 : reach < 240 ? 6 : 8
      if (j < RIVER_ROW && k < 0.4) {
        // Beyond the railway: warehouses and yards.
        for (let x = X0; x + 18 <= X1; x += 24) for (let z = Z0; z + 15 <= Z1; z += 21) if (rnd() < 0.85) distant(x, x + 18 + 3 * Math.floor(rnd() * 2), z, z + 15, 2, 'shed')
      } else if (k < 0.1) {
        // A park.
        grass(far, xa + 3, xb - 3, za + 3, zb - 3)
        for (let n = 0; n < 34; n++) tree(far, xa + 5 + rnd() * (xb - xa - 10), za + 5 + rnd() * (zb - za - 10), 0.9 + rnd() * 0.5)
      } else if (k < 0.17) {
        // A school and its pitch.
        grass(far, xa + 6, xb - 6, za + 6, (za + zb) / 2 - 2, '#B9E0A0')
        far.box(line, xb - xa - 14, 0.03, 0.3, (xa + xb) / 2, 0.25, (za + (za + zb) / 2) / 2 + 2, flat)
        distant(X0, X1, snap((za + zb) / 2 + 3), Z1, 3)
      } else if (k < 0.27 && maxFloors > 6) {
        // Slabs of flats standing free on a lawn.
        grass(far, xa + 3, xb - 3, za + 3, zb - 3)
        for (let z = Z0 + 3; z + 12 <= Z1; z += 24) distant(X0 + 3, X1 - 3, z, z + 12, 8 + Math.floor(rnd() * 4))
        for (let n = 0; n < 14; n++) tree(far, xa + 5 + rnd() * (xb - xa - 10), za + 5 + rnd() * (zb - za - 10), 1)
      } else {
        // The usual block: buildings round its edge, a courtyard inside.
        row(X0, X1, Z1 - 12, Z1, 'x', maxFloors)
        row(X0, X1, Z0, Z0 + 12, 'x', maxFloors)
        row(Z0 + 12, Z1 - 12, X0, X0 + 12, 'z', maxFloors)
        row(Z0 + 12, Z1 - 12, X1 - 12, X1, 'z', maxFloors)
        if (X1 - X0 > 30 && Z1 - Z0 > 30) grass(far, X0 + 13, X1 - 13, Z0 + 13, Z1 - 13, '#D8E6C0')
      }
      // Trees along its pavements, near enough to be seen.
      if (reach < 300) {
        for (let x = xa + 6; x < xb - 4; x += 11) {
          if (rnd() < 0.7) tree(far, x, za + 1.2, 0.85)
          if (rnd() < 0.7) tree(far, x + 5, zb - 1.2, 0.85)
        }
      }
    }
  }

  // ── The river's row: its walls, its bank, the railway, across the whole town ──
  for (let i = -1; i < XS.length; i++) {
    const xa = i < 0 ? CITY.x0 - 320 : XS[i][1]
    const xb = i === XS.length - 1 ? CITY.x1 + 320 : XS[i + 1][0]
    const xc = (xa + xb) / 2
    const b = i >= CENTRE.i0 - 1 && i <= CENTRE.i1 + 1 ? near : far
    // The walls that hold the river, a parapet's height over the pavement.
    b.box(stone, xb - xa, DEPTH + 1, 0.5, xc, -DEPTH, RIVER.z1 - 0.15, flat)
    b.box(stone, xb - xa, DEPTH + 1, 0.5, xc, -DEPTH, RIVER.z0 + 0.15, flat)
    b.box(lawn, xb - xa, 0.1, RAIL.z1 - RIVER.z0 - 0.8, xc, 0, (RAIL.z1 + RIVER.z0) / 2 - 0.2, flat)
    for (const z of [RAIL.z1 + 0.15, RAIL.z0 - 0.15]) b.box(surf('fence'), xb - xa, 1.7, 0.05, xc, 0.1, z, flat)
    if (i < 0 || i === XS.length - 1) continue
    const central = i >= CENTRE.i0 && i <= CENTRE.i1
    pavement(b, xa, xb, RIVER.z1 + 0.1, ZS[RIVER_ROW + 1][0])
    pavement(b, xa, xb, ZS[RIVER_ROW][1], RAIL.z0 - 0.4)
    for (let x = xa + 5; x < xb - 3; x += 9) tree(b, x, RIVER.z0 - 3 + (rnd() - 0.5), 0.95 + rnd() * 0.3)
    if (!central) {
      row(Math.ceil((xa + 2.4) / 3) * 3, Math.floor((xb - 2.4) / 3) * 3, -51, -42, 'x', 5)
    }
    for (let x = Math.ceil((xa + 2) / 3) * 3; x + 15 <= xb - 2; x += 21) if (rnd() < 0.8) distant(x, x + 15, -89.4, -81.6, 2, 'shed')
  }
  // Every street crosses the river on a bridge and the railway on the level.
  for (const [xa, xb] of XS) {
    const xc = (xa + xb) / 2
    const b = xa > -100 && xb < 90 ? near : far
    b.box(asphalt, xb - xa, 0.7, RIVER.z1 - RIVER.z0 + 1.2, xc, -0.7, riverZ, flat)
    b.box(stone, xb - xa + 0.6, DEPTH - 0.7, 1.4, xc, -DEPTH, riverZ)
    for (const x of [xa + 0.9, xb - 0.9]) {
      b.box(paving, 1.8, 0.18, RIVER.z1 - RIVER.z0 + 1.2, x, 0, riverZ, flat)
      b.box(stone, 0.35, 1.05, RIVER.z1 - RIVER.z0 + 1.2, x + (x < xc ? -0.72 : 0.72), 0, riverZ)
    }
    b.box(asphalt, xb - xa, 0.06, RAIL.z1 - RAIL.z0 + 0.8, xc, 0.28, (RAIL.z0 + RAIL.z1) / 2, flat)
  }
  // The railway: two tracks on their ballast, the wire over them.
  near.box(surf('track', { world: true }), 1700, 0.3, RAIL.z1 - RAIL.z0, 0, 0, (RAIL.z0 + RAIL.z1) / 2, flat)
  for (const zc of [-74, -78]) {
    for (const dz of [-0.72, 0.72]) near.box(mat('#8D9299', { rough: 0.35, metal: 0.8 }), 1700, 0.09, 0.09, 0, 0.3, zc + dz, flat)
    near.box(dark, 1700, 0.03, 0.03, 0, 5.7, zc, flat)
  }
  for (let x = -520; x <= 520; x += 40) {
    if (inStreet(x, XS, 1)) continue
    near.box(steel, 0.26, 7, 0.26, x, 0.1, RAIL.z1 - 0.4, flat)
    near.box(steel, 0.12, 0.12, 6.6, x, 6.3, RAIL.z1 - 3.6, flat)
  }
  // A train standing in the middle of it.
  const coach = mat('#F2F3F1', { rough: 0.4, metal: 0.3 })
  for (let n = 0; n < 4; n++) {
    const x = -72 - n * 20.5
    near.box(dark, 19, 0.9, 2.6, x, 0.4, -74)
    near.box(coach, 20, 2.9, 2.9, x, 1.1, -74)
    near.box(glass('#22303B'), 20.05, 0.95, 2.95, x, 2.3, -74, flat)
    near.box(mat('#C8102E', { rough: 0.5 }), 20.06, 0.3, 2.96, x, 1.5, -74, flat)
  }

  // ── Streets: their lines, their crossings, the cars parked along them ──
  const centreX = (x: number) => x > -150 && x < 140
  const centreZ = (z: number) => z > -100 && z < 130
  for (const [z0, z1] of ZS) {
    const zc = (z0 + z1) / 2
    const b = centreZ(zc) ? near : far
    for (let x = -264; x < 264; x += 6) if (!inStreet(x, XS, 3.5)) b.box(line, 2.8, 0.03, 0.16, x, 0, zc, flat)
    if (!centreZ(zc)) continue
    for (let x = -140; x < 124; x += 5.6) {
      if (inStreet(x, XS, 7) || (zc === 15 && Math.abs(x) < 13)) continue
      if (rnd() < 0.62) car(near, x, z0 + 1.15, 0)
      if (rnd() < 0.62) car(near, x + 2, z1 - 1.15, Math.PI)
    }
    for (let x = -138; x < 124; x += 18) {
      if (!inStreet(x, XS, 3)) lamp(x, z0 - 0.8, 0, 1)
      if (!inStreet(x + 9, XS, 3)) lamp(x + 9, z1 + 0.8, 0, -1)
    }
  }
  for (const [x0, x1] of XS) {
    const xc = (x0 + x1) / 2
    const b = centreX(xc) ? near : far
    for (let z = -264; z < 264; z += 6) if (!inStreet(z, ZS, 3.5) && !(z > RAIL.z0 - 4 && z < RIVER.z1 + 3)) b.box(line, 0.16, 0.03, 2.8, xc, 0, z, flat)
    if (!centreX(xc)) continue
    for (let z = -150; z < 124; z += 5.6) {
      if (inStreet(z, ZS, 7) || (z > RAIL.z0 - 8 && z < RIVER.z1 + 4)) continue
      if (rnd() < 0.6) car(near, x0 + 1.15, z, Math.PI / 2)
      if (rnd() < 0.6) car(near, x1 - 1.15, z + 2, -Math.PI / 2)
    }
    for (let z = -44; z < 124; z += 18) {
      if (!inStreet(z, ZS, 3)) lamp(x0 - 0.8, z, 1, 0)
      if (!inStreet(z + 9, ZS, 3)) lamp(x1 + 0.8, z + 9, -1, 0)
    }
  }
  // Zebra crossings where the centre's streets meet.
  for (const [x0, x1] of XS.slice(CENTRE.i0, CENTRE.i1 + 2)) {
    for (const [z0, z1] of ZS.slice(CENTRE.j0 + 1, CENTRE.j1 + 2)) {
      for (let k = 0.6; k < x1 - x0 - 0.3; k += 1) {
        near.box(line, 0.5, 0.03, 2.6, x0 + k, 0, z0 - 2.2, flat)
        near.box(line, 0.5, 0.03, 2.6, x0 + k, 0, z1 + 2.2, flat)
      }
      for (let k = 0.6; k < z1 - z0 - 0.3; k += 1) {
        near.box(line, 2.6, 0.03, 0.5, x0 - 2.2, 0, z0 + k, flat)
        near.box(line, 2.6, 0.03, 0.5, x1 + 2.2, 0, z0 + k, flat)
      }
    }
  }
  // A bus at its stop on the front street, a van, a couple of cars on their way.
  near.box(mat('#C4261D', { rough: 0.45, metal: 0.3 }), 11.5, 2.5, 2.5, 46, 0.45, 16.6)
  near.box(glass('#1F2A33'), 11.55, 1.05, 2.55, 46, 1.6, 16.6, flat)
  near.box(tyre, 0.9, 0.9, 2.6, 42, 0, 16.6)
  near.box(tyre, 0.9, 0.9, 2.6, 50, 0, 16.6)
  car(near, -58, 13.4, 0)
  car(near, 31.6, 40, Math.PI / 2)
  car(near, -32.4, -18, -Math.PI / 2)
  car(near, 70, 30, Math.PI / 2)
  car(near, 14, -35.6, Math.PI, 5.4)

  // ── The plot's block: neighbours either side, a courtyard behind ─────
  const B = { x0: XS[6][1], x1: XS[7][0], z0: ZS[5][1], z1: ZS[6][0] }
  near.box(paving, B.x1 - B.x0, 0.18, PLOT.z0 - B.z0, 0, 0, (B.z0 + PLOT.z0) / 2, flat)
  near.box(paving, B.x1 - B.x0, 0.18, B.z1 - PLOT.z1, 0, 0, (PLOT.z1 + B.z1) / 2, flat)
  near.box(paving, PLOT.x0 - B.x0, 0.18, PLOT.z1 - PLOT.z0, (B.x0 + PLOT.x0) / 2, 0, 0, flat)
  near.box(paving, B.x1 - PLOT.x1, 0.18, PLOT.z1 - PLOT.z0, (PLOT.x1 + B.x1) / 2, 0, 0, flat)
  for (const z of [B.z0 + 0.14, B.z1 - 0.14]) near.box(kerb, B.x1 - B.x0, 0.2, 0.28, 0, 0, z, flat)
  for (const x of [B.x0 + 0.14, B.x1 - 0.14]) near.box(kerb, 0.28, 0.2, B.z1 - B.z0, x, 0, (B.z0 + B.z1) / 2, flat)
  // Either side of the plot: party walls (medianeras), as in a Spanish street.
  residential(near, { x0: -25.8, x1: PLOT.x0 - 0.04, z0: -8.4, z1: 8.4, floors: 4, paint: '#F1EBDD', blind: [EAST], bands: true, seed: 11 })
  residential(near, { x0: PLOT.x1 + 0.04, x1: 25.8, z0: -8.4, z1: 8.4, floors: 5, paint: 'brick', blind: [WEST], seed: 12 })
  // Behind, across the courtyard, their fronts on the back street.
  residential(near, { x0: -25.8, x1: -6.4, z0: -27.6, z1: -18.6, floors: 3, paint: '#E9DCC3', roof: 'tile', seed: 13 })
  residential(near, { x0: -4.4, x1: 25.8, z0: -27.6, z1: -18.6, floors: 4, paint: '#EEF0F1', dark: true, balconies: 'glass', seed: 14 })
  grass(near, -24, 24, -17.4, -9.6)
  for (const [x, z] of [[-20, -13], [-12, -15], [-3, -13], [6, -15], [15, -13], [22, -15]]) tree(near, x, z, 1)
  bench(near, -8, -11.2)
  bench(near, 10, -11.2)

  // ── South of the front street: the plaza of the town hall, the park ──
  const S = { x0: XS[6][1], x1: XS[7][0], z0: ZS[6][1], z1: ZS[7][0] }
  pavement(near, S.x0, S.x1, S.z0, S.z1)
  near.box(plazaStone, 27, 0.05, 44.6, -14.2, 0.18, 43, flat)
  // The fountain.
  near.cyl(stone, 6.6, 0.75, -14.5, 0.18, 50)
  near.cyl(water, 5.6, 0.1, -14.5, 0.78, 50, flat)
  near.cyl(stone, 0.9, 2.3, -14.5, 0.18, 50)
  near.cyl(stone, 2, 0.3, -14.5, 1.9, 50)
  for (const [x, z] of [[-25.5, 40], [-3.5, 40], [-25.5, 61], [-3.5, 61]]) tree(near, x, z, 1, 'palm')
  for (const z of [44, 56]) {
    bench(near, -24.6, z, Math.PI / 2)
    bench(near, -4.4, z, -Math.PI / 2)
  }
  // A café's tables under their parasols, at the edge of the plaza.
  for (let n = 0; n < 5; n++) {
    const x = -22 + n * 3.6
    near.cyl(dark, 0.07, 2.3, x, 0.2, 62.6, flat)
    near.put(cone, mat(n % 2 ? '#F4EFE3' : '#C9632E', { rough: 0.9 }), 2.6, 0.7, 2.6, x, 2.2, 62.6)
    near.cyl(PARTS.metal(), 0.8, 0.72, x, 0.2, 62.6, flat)
  }
  // The park: a lawn crossed by two paths, trees, benches.
  grass(near, 3, 26.6, 38.5, 64.6)
  near.box(surf('pavers', { world: true, tint: '#E2D2B4' }), 23.6, 0.04, 2, 14.8, 0.25, 51.5, flat)
  near.box(surf('pavers', { world: true, tint: '#E2D2B4' }), 2, 0.04, 26.1, 14.8, 0.25, 51.5, flat)
  for (const x of [5.5, 10, 19.5, 24]) for (const z of [41.5, 46, 57, 61.5]) tree(near, x + (rnd() - 0.5), z + (rnd() - 0.5), 1 + rnd() * 0.25)
  bench(near, 12.4, 48.6, Math.PI / 2)
  bench(near, 17.2, 54.4, -Math.PI / 2)
  for (const x of [-27, -20, 2.5, 26]) tree(near, x, 20.6, 0.9)

  // ── West: Catastro, Hacienda, the registries; flats behind them ──────
  const W = { x0: XS[5][1], x1: XS[6][0] }
  pavement(near, W.x0, W.x1, ZS[5][1], ZS[6][0])
  pavement(near, W.x0, W.x1, ZS[6][1], ZS[7][0])
  residential(near, { x0: -77.6, x1: -64.4, z0: -27.6, z1: -9.6, floors: 5, paint: '#E9E2D2', seed: 21 })
  residential(near, { x0: -77.6, x1: -64.4, z0: -6.6, z1: 8.6, floors: 4, paint: 'brick', bands: true, seed: 22 })
  residential(near, { x0: -77.6, x1: -64.4, z0: 21.4, z1: 33.6, floors: 4, paint: '#F0E5D2', seed: 23 })
  residential(near, { x0: -77.6, x1: -64.4, z0: 36.4, z1: 48.6, floors: 3, paint: '#E6CDB8', roof: 'tile', seed: 24 })
  residential(near, { x0: -77.6, x1: -64.4, z0: 51.4, z1: 63.6, floors: 4, paint: '#EEF0F1', dark: true, balconies: 'glass', seed: 25 })
  for (const z of [-24, -10, 9, 20.5, 34.5, 50, 64.5]) tree(near, -40.5, z, 0.95)
  for (const z of [-18, 2, 22, 40, 58]) tree(near, -61, z + 7.5, 0.9)

  // ── East: the bank, the insurer, the architects; their forecourt on the avenue ──
  const E = { x0: XS[7][1], x1: XS[8][0] }
  pavement(near, E.x0, E.x1, ZS[5][1], ZS[6][0], true, [LOT_TOWN])
  pavement(near, E.x0, E.x1, ZS[6][1], ZS[7][0])
  for (const z of [0.5, 7.5, 21.5, 31, 49, 64]) tree(near, 62.6, z, 0.95)
  for (const z of [2, 9, 30.5, 49, 64]) tree(near, 39.4, z, 0.9)
  // The bank's forecourt on the avenue: granite, a sheet of water, trees in their planters.
  // Each part a model of its own: the bank's works (bank.ts) build them last, and hide them until then.
  const granite = surf('granite', { world: true, tint: '#C9CCD0' })
  const courtPaving = new Builder()
  for (let k = 0; k < 8; k++) courtPaving.box(granite, 8.2, 0.05, 3.025, 61.5, 0.18, -29.6 + 3.025 * (k + 0.5), flat)
  const courtPool = new Builder()
  courtPool.box(surf('granite', { tint: '#8E9196' }), 4.4, 0.42, 7, 62.4, 0.18, -25.4)
  courtPool.box(water, 3.8, 0.06, 6.4, 62.4, 0.56, -25.4, flat)
  const garden = new Builder()
  for (const [x, z] of [[62.4, -11.2], [62.4, -7.4], [58.9, -7.4]] as const) {
    garden.box(surf('granite', { tint: '#8E9196' }), 1.7, 0.45, 1.7, x, 0.18, z)
    tree(garden, x, z, 0.9)
  }
  const seats = new Builder()
  bench(seats, 59.4, -11.2, Math.PI / 2)
  bench(seats, 59.4, -24, Math.PI / 2)
  const forecourt = new Group()
  forecourt.name = 'forecourt'
  forecourt.add(courtPaving.build('paving'), courtPool.build('basin'), garden.build('garden'), seats.build('furniture'))
  root.add(forecourt)

  // ── North of the back street: the yards, the water authority, the river ──
  for (let x = -24; x < 26; x += 12) bench(near, x + 5, -50.6)
  residential(near, { x0: -19.6, x1: -3.4, z0: -50.6, z1: -41.4, floors: 3, paint: '#E9E4D8', seed: 31 })

  // ── Beyond the town: fields, the roads that leave it, the hills ──────
  const field = surf('grass', { world: true, scale: 7 })
  const fields = (x0: number, x1: number, z0: number, z1: number) => far.box(field, x1 - x0, 0.03, z1 - z0, (x0 + x1) / 2, 0, (z0 + z1) / 2, { cast: false, tint: '#C3CC98' })
  for (const [z0, z1] of [[-FAR, RAIL.z0 - 12], [RIVER.z1 + 12, FAR]] as const) {
    fields(-FAR, CITY.x0 - 4, z0, z1)
    fields(CITY.x1 + 4, FAR, z0, z1)
  }
  fields(CITY.x0 - 4, CITY.x1 + 4, -FAR, CITY.z0 - 4)
  fields(CITY.x0 - 4, CITY.x1 + 4, CITY.z1 + 4, FAR)
  for (let n = 0; n < 90; n++) {
    const a = rnd() * Math.PI * 2
    const r = 520 + rnd() * 1100
    const x = Math.cos(a) * r
    const z = Math.sin(a) * r
    const w = 90 + rnd() * 220
    const d = 70 + rnd() * 200
    if (z - d / 2 < RIVER.z1 + 16 && z + d / 2 > RAIL.z0 - 16) continue
    if (Math.abs(x) - w / 2 < CITY.x1 + 8 && Math.abs(z) - d / 2 < CITY.z1 + 8) continue
    far.box(field, w, 0.03, d, x, 0.04 + n * 0.004, z, { cast: false, tint: pick(FIELDS) })
  }
  // The four streets of the centre carry on as roads.
  for (const [z0, z1] of [ZS[5], ZS[6]]) for (const s of [-1, 1]) far.box(asphalt, 1300, 0.42, z1 - z0, s * (CITY.x1 + 650), 0, (z0 + z1) / 2, flat)
  for (const [x0, x1] of [XS[6], XS[7]]) for (const s of [-1, 1]) far.box(asphalt, x1 - x0, 0.42, 1300, (x0 + x1) / 2, 0, s * (CITY.z1 + 650), flat)

  root.add(near.build('centre'))
  const beyond = far.build('beyond')
  for (const m of beyond.children) m.castShadow = false
  root.add(beyond)
  const shade3 = shadows.build('shadows')
  for (const m of shade3.children) {
    m.castShadow = false
    m.receiveShadow = false
    m.renderOrder = 1
  }
  root.add(shade3)
  const lit = pools.build('pools')
  for (const m of lit.children) {
    m.castShadow = false
    m.receiveShadow = false
    m.renderOrder = 2
  }
  lit.visible = false
  root.add(lit)

  // The hills on the horizon: the haze has taken their colour, not their outline.
  const hill = new IcosahedronGeometry(1, 3)
  const hillMat = new MeshStandardMaterial({ color: '#A9BBCB', roughness: 1, fog: false })
  const hills = new Builder()
  for (let n = 0; n < 16; n++) {
    const a = (n / 16) * Math.PI * 2 + rnd() * 0.25
    const r = 2300 + rnd() * 500
    hills.put(hill, hillMat, 520 + rnd() * 500, 90 + rnd() * 150, 420 + rnd() * 400, Math.cos(a) * r, -30, Math.sin(a) * r, { rot: rnd() * 3 })
  }
  const horizon = hills.build('hills')
  for (const m of horizon.children) {
    m.castShadow = false
    m.receiveShadow = false
  }
  root.add(horizon)

  return {
    root,
    forecourt,
    setDusk(t) {
      lit.visible = t > 0.03
      pool.opacity = 0.5 * t
      shade.opacity = 0.3 * (1 - t * 0.75)
      hillMat.color.set('#A9BBCB').lerp(hillMat.color.clone().set('#3A4466'), t)
    },
  }
}
