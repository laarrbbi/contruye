import { Group, type Material } from 'three'
import { onWall } from './buildings'
import { box, Builder, easeInOutCubic, group, inOrder, lerp, popping, seeded, slice, spreading, type Film, type Track } from './kit'
import {
  BACK,
  BALCONY,
  columnSize,
  columnsOf,
  FLOORS,
  FOOTINGS,
  FOUND,
  FRONT,
  FRONTAGE,
  HALF,
  hasBalcony,
  LIFT_VOID,
  LINES,
  PIT,
  ROOF,
  ROWS,
  SHOWN,
  SKIN,
  SLAB,
  stairOf,
  STAIR_VOID,
  STRIPS,
  VOIDS,
  wallsOf,
  EAST,
  NORTH,
  SOUTH,
  WEST,
  type Face,
  type Floor,
  type Hole,
} from './siteGrid'
import { along, digging, excavator, layStrips, layWalls, pop, slope, tag, tipper, together, worker, type Cell, type Point, type Void, type Wall } from './siteKit'
import type { Mats } from './siteMats'

/**
 * The works, stage by stage: each is a film (kit.ts) that builds its part of
 * the building before the eyes, in the order it is built, with the means it
 * is built with. site.ts gives each its key; the course's step says how far
 * each has got (`site.foundation@0.45` is the steel in and nothing poured).
 *
 * What the course names is tagged with its term and can be named to the
 * student; what it does not name (formwork, props, the machines) is drawn
 * and left unnamed.
 */

export type Spec = Omit<Film, 'key'>

export interface Works {
  m: Mats
  /** What is on the plot before any work: a film puts there what it will take away (the earth it digs). */
  ground: Group
  /** Says where concrete is being poured, or that it no longer is: the site's one pump goes there. */
  pour(who: string, at: Point | null): void
}

/** How high the plan cuts a storey: its doors' heads. What stands taller is made in two, so the cut finds a top. */
export const PLAN_CUT = 2.1

/** Where a lorry stands to be loaded or to unload: the street's lane, in front of the gate. */
export const LORRY: Point = [6.4, 0, 12.5]
/** The middle of the gate in the hoarding. */
export const GATE = { x: 3, z: 10.3, x0: 0.5, x1: 5.5 }

const wrap = (a: number) => Math.atan2(Math.sin(a), Math.cos(a))

// ── Earthworks ─────────────────────────────────────────────────────────

/**
 * The plot is cleared, then dug from the back towards the street down to the
 * foundation's level (the course's example has no basement), the earth
 * loaded on a lorry, and the bottom left ready to be validated.
 */
export function earthworks(w: Works): Spec {
  const { m } = w
  const SLICES = 10
  const COLS = 4
  const dz = (PIT.z1 - PIT.z0) / SLICES
  const dx = (PIT.x1 - PIT.x0) / COLS
  // Slice after slice from the back, each across the plot and back again.
  const cells: Cell[] = []
  for (let j = 0; j < SLICES; j++) {
    for (let q = 0; q < COLS; q++) {
      const c = j % 2 === 0 ? q : COLS - 1 - q
      cells.push({ x: PIT.x0 + dx * (c + 0.5), z: PIT.z0 + dz * (j + 0.5), w: dx, d: dz })
    }
  }
  const earth = digging(m.earth, cells, PIT.y, -PIT.y)
  tag(earth.mesh, 'earth')
  // The earth is there before the works: the film only takes it away.
  w.ground.add(earth.mesh)
  const zc = (PIT.z0 + PIT.z1) / 2
  const bottom = tag(box(PIT.x1 - PIT.x0, 0.03, PIT.z1 - PIT.z0, 0, PIT.y, zc, m.bottom, { cast: false }), 'pit_bottom')

  const digger = excavator()
  digger.root.rotation.y = Math.PI / 2
  const lorry = tipper()
  lorry.root.position.set(LORRY[0], LORRY[1], LORRY[2])
  const men = new Builder()
  worker(men, -4, PIT.y + 0.03, -2, 0.6, 0)
  worker(men, 3.5, PIT.y + 0.03, 3, 2.4, 1)
  const crew = men.build()

  return {
    root: group(bottom, digger.root, lorry.root, crew),
    duration: 7,
    lead: 0.97,
    stage: 'earthworks',
    captions: [{ at: 0 }, { at: 0.04, key: 'clearing' }, { at: 0.18, key: 'earth' }, { at: 0.86, key: 'pit_bottom' }],
    tracks: [
      { from: 0.18, to: 0.85, show: earth.show },
      { from: 0.86, to: 0.96, show: spreading(bottom, 'z', -1) },
      { from: 0.02, to: 0.08, show: pop(digger.root), out: [0.87, 0.92] },
      { from: 0.1, to: 0.16, show: pop(lorry.root), out: [0.88, 0.93] },
      { from: 0.87, to: 0.9, show: popping(crew), out: [0.97, 1] },
    ],
    also(t) {
      const dig = slice(t, 0.18, 0.85)
      const u = dig * cells.length
      const i = Math.min(cells.length - 1, Math.floor(u))
      const f = Math.min(1, u - i)
      const cell = cells[i]
      const next = cells[Math.min(cells.length - 1, i + 1)]
      // The machine stands on what it has not dug yet, five metres from the face; at the end, in the gate.
      const stand = Math.min(lerp(PIT.z0, PIT.z1, dig) + 5, GATE.z)
      const inGate = slice(stand, 6.4, GATE.z)
      let x = lerp(Math.max(-6.3, Math.min(6.3, lerp(cell.x, next.x, f))), GATE.x, inGate)
      let z = stand
      if (t < 0.18) {
        // Before it digs it comes in through the gate and clears the plot.
        const k = easeInOutCubic(slice(t, 0.04, 0.18))
        x = lerp(GATE.x, x, k)
        z = lerp(7, z, k)
      }
      digger.root.position.set(x, lerp(0, 0.18, slice(z, 8.4, 8.9)), z)
      const working = t >= 0.18 && t < 0.85
      const turn = (px: number, pz: number) => wrap(Math.atan2(-(pz - z), px - x) - Math.PI / 2)
      // A bucketful: down into the face, up, round to the lorry, and back.
      const swing = working ? along(f, [[0, 0], [0.45, 0], [0.62, 1], [0.8, 1], [1, 0]]) : 0
      digger.house.rotation.y = lerp(turn(cell.x, cell.z), turn(LORRY[0] - 1.2, LORRY[2]), swing)
      digger.boom.rotation.z = working ? along(f, [[0, 0.62], [0.12, -0.02], [0.4, 0.06], [0.52, 0.7], [1, 0.62]]) : 0.25
      digger.stick.rotation.z = working ? along(f, [[0, -1.75], [0.12, -1.15], [0.4, -1.62], [0.52, -1.9], [0.62, -1.75], [0.72, -1.25], [0.8, -1.75], [1, -1.75]]) : -1.3
      digger.bucket.rotation.z = working ? along(f, [[0, 0.2], [0.12, 0.5], [0.4, -0.6], [0.62, -0.6], [0.72, 0.9], [0.8, 0.2], [1, 0.2]]) : 0.1
      lorry.load.scale.y = Math.max(0.05, 1.2 * dig)
    },
  }
}

// ── The foundation ─────────────────────────────────────────────────────

/** The beams that tie the footings to one another, along each row and each line. */
function tieBeams() {
  const out: { x: number; z: number; w: number; d: number }[] = []
  const at = (row: number, line: number) => FOOTINGS[row * LINES.length + line]
  for (let r = 0; r < ROWS.length; r++) {
    for (let l = 0; l < LINES.length - 1; l++) {
      const a = at(r, l)
      const b = at(r, l + 1)
      out.push({ x: (a.x1 + b.x0) / 2, z: a.z, w: b.x0 - a.x1, d: 0.4 })
    }
  }
  for (let l = 0; l < LINES.length; l++) {
    for (let r = 0; r < ROWS.length - 1; r++) {
      const a = at(r, l)
      const b = at(r + 1, l)
      out.push({ x: a.x, z: (a.z1 + b.z0) / 2, w: 0.4, d: b.z0 - a.z1 })
    }
  }
  return out
}

/**
 * Footings with tie beams: the steel first, then the concrete, footing by
 * footing; the hole filled back; the ground floor's slab.
 */
export function foundation(w: Works): Spec {
  const { m } = w
  const zc = (PIT.z0 + PIT.z1) / 2
  const beams = tieBeams()
  const base = FOUND.blinding
  const blinding = box(PIT.x1 - PIT.x0, base - PIT.y, PIT.z1 - PIT.z0, 0, PIT.y, zc, m.lean, { cast: false })

  // The steel: a grill under each footing, the cages of the beams, the bars each column starts from.
  const steel = new Builder()
  for (const f of FOOTINGS) steel.box(m.mesh, f.x1 - f.x0 - 0.2, 0.04, f.z1 - f.z0 - 0.2, (f.x0 + f.x1) / 2, base + 0.06, (f.z0 + f.z1) / 2, { cast: false })
  for (const b of beams) steel.box(m.rebar, b.d === 0.4 ? b.w : 0.3, 0.4, b.d === 0.4 ? 0.3 : b.d, b.x, FOUND.top - 0.45, b.z, { cast: false })
  for (const f of FOOTINGS) steel.box(m.rebar, 0.3, 1.2 - base, 0.3, f.x, base + 0.06, f.z, { cast: false })
  const cages = tag(steel.build(), 'rebar')

  const pads = new Builder()
  for (const f of FOOTINGS) pads.box(m.below, f.x1 - f.x0, FOUND.top - base, f.z1 - f.z0, (f.x0 + f.x1) / 2, base, (f.z0 + f.z1) / 2, { cast: false })
  const footings = tag(pads.build(), 'footings')
  const ties = new Builder()
  for (const b of beams) ties.box(m.below, b.w, 0.5, b.d, b.x, FOUND.top - 0.5, b.z, { cast: false })
  const tied = tag(ties.build(), 'tie_beams')
  // The lift's pit, and each column's start up to the ground floor.
  const starts = new Builder()
  starts.box(m.below, LIFT_VOID.x1 - LIFT_VOID.x0 + 0.4, -base, LIFT_VOID.z1 - LIFT_VOID.z0 + 0.4, (LIFT_VOID.x0 + LIFT_VOID.x1) / 2, base, (LIFT_VOID.z0 + LIFT_VOID.z1) / 2, { cast: false })
  for (const f of FOOTINGS) starts.box(m.below, 0.45, SLAB - FOUND.top, 0.45, f.x, FOUND.top, f.z, { cast: false })
  const stubs = starts.build()

  const fill = box(PIT.x1 - PIT.x0, -base, PIT.z1 - PIT.z0, 0, base, zc, m.fill, { cast: false })

  const net = new Builder()
  layStrips(net, m.mesh, STRIPS, PIT.z0 + 0.1, PIT.z1 - 0.1, 0.12, 0.02, [LIFT_VOID], { cast: false })
  const slabSteel = tag(net.build(), 'rebar')
  const cast = new Builder()
  layStrips(cast, m.groundSlab, STRIPS, PIT.z0, PIT.z1, 0, SLAB, [LIFT_VOID], { cast: false })
  const slab = cast.build()

  const fixers = new Builder()
  worker(fixers, -6.4, base, -4.4, 0.4, 0)
  worker(fixers, 0.6, base, 0.6, 2, 1)
  worker(fixers, 6.2, base, 5, 3.6, 0)
  const crewA = fixers.build()
  const layers = new Builder()
  worker(layers, 7.6, 0.02, -3, 1.2, 1)
  worker(layers, 8.2, 0.02, 4.4, 4, 0)
  const crewB = layers.build()

  const padPours = FOOTINGS.map((f): Point => [f.x, FOUND.top, f.z])
  const tiePours = beams.map((b): Point => [b.x, FOUND.top, b.z])
  const stubPours = FOOTINGS.map((f): Point => [f.x, SLAB, f.z])
  const pick = (list: Point[], k: number) => list[Math.min(list.length - 1, Math.floor(k * list.length))]

  return {
    root: group(blinding, cages, footings, tied, stubs, fill, slabSteel, slab, crewA, crewB),
    duration: 7,
    lead: 0.97,
    stage: 'foundation',
    captions: [{ at: 0 }, { at: 0.05, key: 'rebar' }, { at: 0.45, key: 'footings' }, { at: 0.55, key: 'tie_beams' }, { at: 0.67, key: 'pour' }, { at: 0.75 }, { at: 0.88, key: 'rebar' }, { at: 0.92, key: 'pour' }],
    tracks: [
      { from: 0, to: 0.05, show: spreading(blinding, 'z', -1) },
      { from: 0.05, to: 0.45, show: inOrder(cages) },
      { from: 0.45, to: 0.55, show: inOrder(footings) },
      { from: 0.55, to: 0.67, show: inOrder(tied) },
      { from: 0.67, to: 0.75, show: inOrder(stubs) },
      { from: 0.75, to: 0.88, show: spreading(fill, 'y') },
      { from: 0.88, to: 0.93, show: inOrder(slabSteel) },
      { from: 0.92, to: 1, show: inOrder(slab) },
      { from: 0.06, to: 0.1, show: popping(crewA), out: [0.42, 0.45] },
      { from: 0.885, to: 0.9, show: popping(crewB), out: [0.97, 1] },
    ],
    also(t) {
      let at: Point | null = null
      if (t > 0.45 && t <= 0.55) at = pick(padPours, slice(t, 0.45, 0.55))
      else if (t > 0.55 && t <= 0.67) at = pick(tiePours, slice(t, 0.55, 0.67))
      else if (t > 0.67 && t < 0.75) at = pick(stubPours, slice(t, 0.67, 0.75))
      else if (t > 0.92 && t < 0.995) at = [lerp(STRIPS[0], STRIPS[STRIPS.length - 1], slice(t, 0.92, 1)), SLAB, 1]
      w.pour('foundation', at)
    },
  }
}

// ── The structure ──────────────────────────────────────────────────────

/** The lift's shaft through a storey: three walls and the one its door is in. */
function shaft(b: Builder, material: Material, y0: number, height: number, cut: boolean) {
  const { x0, x1, z0, z1 } = LIFT_VOID
  const t = 0.2
  const door = { w: 0.9, h: PLAN_CUT }
  const side = (x1 - x0 - door.w) / 2
  for (const [y, h] of cut ? [[y0, PLAN_CUT], [y0 + PLAN_CUT, height - PLAN_CUT]] : [[y0, height]]) {
    b.box(material, t, h, z1 - z0 + 2 * t, x0 - t / 2, y, (z0 + z1) / 2)
    b.box(material, t, h, z1 - z0 + 2 * t, x1 + t / 2, y, (z0 + z1) / 2)
    b.box(material, x1 - x0, h, t, (x0 + x1) / 2, y, z0 - t / 2)
    b.box(material, side, h, t, x0 + side / 2, y, z1 + t / 2)
    b.box(material, side, h, t, x1 - side / 2, y, z1 + t / 2)
  }
  b.box(material, door.w, height - door.h, t, (x0 + x1) / 2, y0 + door.h, z1 + t / 2)
}

/** A storey's stair: its steps on their two slopes, and the landing between them. */
function stair(b: Builder, material: Material, f: Floor) {
  const s = stairOf(f)
  for (let k = 0; k < s.half - 1; k++) b.box(material, s.width, s.riser, s.tread, s.east, s.y0 + k * s.riser, s.start - (k + 0.5) * s.tread)
  slope(b, material, s.east, s.width, [s.start, s.y0 - 0.08], [s.turn, s.mid - s.riser - 0.08], 0.16)
  b.box(material, STAIR_VOID.x1 - STAIR_VOID.x0, 0.18, s.turn - STAIR_VOID.z0, (STAIR_VOID.x0 + STAIR_VOID.x1) / 2, s.mid - 0.18, (STAIR_VOID.z0 + s.turn) / 2)
  for (let k = 0; k < s.half - 1; k++) b.box(material, s.width, s.riser, s.tread, s.west, s.mid + k * s.riser, s.turn + (k + 0.5) * s.tread)
  slope(b, material, s.west, s.width, [s.turn, s.mid - 0.08], [s.start, s.y1 - s.riser - 0.08], 0.16)
}

const inVoid = (x: number, z: number, voids: Void[]) => voids.some((v) => x > v.x0 - 0.3 && x < v.x1 + 0.3 && z > v.z0 - 0.3 && z < v.z1 + 0.3)

/**
 * One storey of reinforced concrete cast in place: the columns' cages, their
 * formwork, the columns; the deck's formwork on its props, the slab's steel,
 * the slab poured from one party wall to the other; the stair.
 */
export function structure(w: Works, f: Floor): Spec {
  const { m } = w
  const columns = columnsOf(f)
  const size = columnSize(f)
  const above = FLOORS[f.index + 1]
  const next = above ? columnsOf(above) : []
  const h = f.top - f.floor
  const who = `structure.${f.index}`

  // The cages: through the slab and a metre over it where a column goes on up.
  const steel = new Builder()
  for (const c of columns) {
    const on = next.some((n) => n.x === c.x && n.z === c.z)
    steel.box(m.rebar, size - 0.12, h + (on ? SLAB + 1 : 0.2), size - 0.12, c.x, f.floor, c.z, { cast: false })
  }
  const cages = tag(steel.build(), 'rebar')

  const forms = new Builder()
  for (const c of columns) forms.box(m.formwork, size + 0.14, h, size + 0.14, c.x, f.floor, c.z)
  const shutters = forms.build()

  const cast = new Builder()
  const cut = f.index === SHOWN.index
  for (const c of columns) {
    if (cut) cast.box(m.concrete, size, PLAN_CUT, size, c.x, f.floor, c.z).box(m.concrete, size, h - PLAN_CUT, size, c.x, f.floor + PLAN_CUT, c.z)
    else cast.box(m.concrete, size, h, size, c.x, f.floor, c.z)
  }
  shaft(cast, m.concrete, f.floor, f.h, cut)
  const posts = cast.build()

  // The deck: boards from wall to wall on a prop every two metres.
  const deck = new Builder()
  const edge = f.top - 0.06
  for (let i = 0; i < STRIPS.length - 1; i++) {
    const xa = STRIPS[i]
    const xb = STRIPS[i + 1]
    layStrips(deck, m.formwork, [xa, xb], BACK, f.z1, edge, 0.06, VOIDS, { cast: false })
    for (let z = BACK + 0.9; z < f.z1 - 0.3; z += 2) {
      const x = (xa + xb) / 2
      if (!inVoid(x, z, VOIDS)) deck.cyl(m.prop, 0.1, edge - f.floor, x, f.floor, z, { cast: false })
    }
  }
  const balconies = above && hasBalcony(above) ? BALCONY.spans : []
  for (const [x0, x1] of balconies) deck.box(m.formwork, x1 - x0, 0.06, BALCONY.depth, (x0 + x1) / 2, f.top + 0.04, FRONT + BALCONY.depth / 2, { cast: false })
  const decking = deck.build()

  const net = new Builder()
  layStrips(net, m.mesh, STRIPS, BACK + 0.1, f.z1 - 0.1, f.top + 0.04, 0.02, VOIDS, { cast: false })
  const slabSteel = tag(net.build(), 'rebar')

  const poured = new Builder()
  layStrips(poured, m.concrete, STRIPS, BACK, f.z1, f.top, SLAB, VOIDS)
  for (const [x0, x1] of balconies) poured.box(m.concrete, x1 - x0, 0.2, BALCONY.depth, (x0 + x1) / 2, f.top + 0.1, FRONT + BALCONY.depth / 2)
  const slab = tag(poured.build(), 'slabs')

  const flights = new Builder()
  stair(flights, m.concrete, f)
  const stairs = tag(flights.build(), 'stairs')

  // The orange nets on the slab's open edges, until the storey over it is closed.
  const guard = new Builder()
  const y = f.top + SLAB
  guard.box(m.net, FRONTAGE - 0.1, 1, 0.03, 0, y, f.z1 - 0.06, { cast: false })
  guard.box(m.net, FRONTAGE - 0.1, 1, 0.03, 0, y, BACK + 0.06, { cast: false })
  if (f.index >= 4) guard.box(m.net, 0.03, 1, f.depth - 0.1, -HALF + 0.06, y, f.zc, { cast: false })
  if (f.index >= 5) guard.box(m.net, 0.03, 1, f.depth - 0.1, HALF - 0.06, y, f.zc, { cast: false })
  const nets = guard.build('nets')

  const men = new Builder()
  worker(men, 5.6, f.top, f.zc - 2.2, 0.5, 0)
  worker(men, 7.2, f.top, f.zc + 1.4, 2.6, 1)
  worker(men, 8.6, f.top, f.zc - 0.6, 4.2, 0)
  const crew = men.build()

  // The laboratory's cylinders, taken from each pour.
  const samples = new Builder()
  samples.box(m.plank, 1.5, 0.05, 0.6, -1.4, 0.68, 9.6, { cast: false })
  for (const x of [-2.05, -0.75]) samples.box(m.dark, 0.06, 0.5, 0.5, x, 0.18, 9.6, { cast: false })
  for (let i = 0; i < 6; i++) samples.cyl(m.below, 0.15, 0.3, -1.95 + i * 0.22, 0.73, 9.6, { cast: false })
  const probes = tag(samples.build(), 'probes')

  const tracks: Track[] = [
    { from: 0, to: 0.14, show: inOrder(cages) },
    { from: 0.12, to: 0.26, show: inOrder(shutters), out: [0.4, 0.48] },
    { from: 0.24, to: 0.4, show: inOrder(posts) },
    { from: 0.44, to: 0.6, show: inOrder(decking), out: [0.9, 1] },
    { from: 0.58, to: 0.72, show: inOrder(slabSteel) },
    { from: 0.73, to: 0.9, show: inOrder(slab) },
    { from: 0.9, to: 1, show: inOrder(stairs) },
    { from: 0.46, to: 0.5, show: popping(crew), out: [0.82, 0.86] },
    { from: 0.75, to: 0.79, show: pop(probes), out: [0.95, 1] },
  ]
  const span = STRIPS[STRIPS.length - 1] - STRIPS[0]

  return {
    root: group(cages, shutters, posts, decking, slabSteel, slab, stairs, nets, crew, probes),
    duration: 4.5,
    lead: 0.92,
    stage: 'structure',
    captions: [{ at: 0, key: 'rebar' }, { at: 0.24, key: 'pour' }, { at: 0.44, key: 'slabs' }, { at: 0.58, key: 'rebar' }, { at: 0.73, key: 'pour' }, { at: 0.9, key: 'stairs' }],
    tracks,
    also(t) {
      let at: Point | null = null
      if (t > 0.24 && t < 0.4) {
        const c = columns[Math.min(columns.length - 1, Math.floor(slice(t, 0.24, 0.4) * columns.length))]
        at = [c.x, f.top, c.z]
      } else if (t > 0.73 && t < 0.9) at = [STRIPS[0] + span * slice(t, 0.73, 0.9), f.top + SLAB, f.zc]
      w.pour(who, at)
    },
  }
}

// ── The façade ─────────────────────────────────────────────────────────

/** What fills an opening: its frame, its leaves, its glass, its blind and its sill. */
function joinery(frames: Builder, panes: Builder, m: Mats, wall: Face, hole: Hole, y0: number, rnd: () => number) {
  const rot = (wall.dir * Math.PI) / 2
  const at = (b: Builder, material: Material, bw: number, bh: number, bd: number, a: number, y: number, out: number) => {
    const [x, z] = onWall(wall.x, wall.z, wall.dir, hole.a + a, out)
    b.box(material, bw, bh, bd, x, y0 + hole.y + y, z, { rot, cast: false })
  }
  /** The plane of the frames, inside the brick. */
  const set = -0.1
  const { w, h } = hole
  if (hole.kind === 'garage') {
    at(frames, m.garageDoor, w, h, 0.06, 0, 0, set)
    return
  }
  const bar = 0.06
  at(frames, m.frame, w, bar, 0.08, 0, h - bar, set)
  at(frames, m.frame, bar, h, 0.08, -w / 2 + bar / 2, 0, set)
  at(frames, m.frame, bar, h, 0.08, w / 2 - bar / 2, 0, set)
  if (hole.kind !== 'door' && hole.kind !== 'portal') at(frames, m.frame, w, bar, 0.08, 0, 0, set)
  const leaves = hole.kind === 'portal' || hole.kind === 'high' ? 3 : hole.kind === 'stair' ? 1 : 2
  for (let i = 1; i < leaves; i++) at(frames, m.frame, 0.05, h, 0.07, -w / 2 + (w * i) / leaves, 0, set)
  const lit = hole.kind === 'portal' || (hole.kind !== 'high' && rnd() < 0.42)
  at(panes, lit ? m.paneLit : m.pane, w - 0.08, h - 0.08, 0.024, 0, 0.04, set)
  if ((hole.kind === 'window' || hole.kind === 'door') && rnd() < 0.45) {
    const down = 0.2 + rnd() * 0.45
    at(frames, m.blind, w - 0.1, h * down, 0.03, 0, h * (1 - down) - 0.03, set + 0.045)
  }
  if (hole.kind === 'window' || hole.kind === 'stair' || hole.kind === 'high') at(frames, m.sill, w + 0.12, 0.05, 0.2, 0, -0.05, -0.07)
}

/** A glass rail on a frame: along x at `z`, or along z at `x`. */
function rail(b: Builder, m: Mats, x: number, z: number, length: number, y: number, alongX: boolean) {
  const [w, d] = alongX ? [length, 0.02] : [0.02, length]
  b.box(m.railGlass, w, 1, d, x, y, z, { cast: false })
  b.box(m.frame, alongX ? length : 0.05, 0.04, alongX ? 0.05 : length, x, y + 1, z, { cast: false })
}

/**
 * A storey's envelope, the classic one: facing brick laid lift by lift round
 * its openings, the insulation, the lining; then the joinery, opening by
 * opening; then the bands, the balconies' rails, the terraces' parapets.
 */
export function facade(w: Works, f: Floor): Spec {
  const { m } = w
  const walls = wallsOf(f)
  const h = f.top - f.floor
  const rnd = seeded(300 + f.index)
  const below = FLOORS[f.index - 1]
  const shown = f.index === 2

  const brickwork = new Builder()
  layWalls(brickwork, f.index === 0 ? m.brickDark : m.brick, walls, f.floor, h, { from: SKIN.brick[0], to: SKIN.brick[1], trim: SKIN.brick[0] })
  const brick = tag(brickwork.build(), 'brick')

  // The two layers behind the brick are laid on the storey the works are shown inside.
  const batts = new Builder()
  const boards = new Builder()
  if (shown) {
    layWalls(batts, m.insulation, walls, f.floor, h, { from: SKIN.insulation[0], to: SKIN.insulation[1], trim: SKIN.insulation[0], cast: false })
    layWalls(boards, m.lining, walls, f.floor, h, { from: SKIN.lining[0], to: SKIN.lining[1], trim: SKIN.lining[0], cast: false })
  }
  const insulation = tag(batts.build(), 'insulation')
  const lining = tag(boards.build(), 'lining')

  const frames = new Builder()
  const panes = new Builder()
  for (const wall of walls) for (const hole of wall.openings) joinery(frames, panes, m, wall, hole, f.floor, rnd)
  const framing = tag(frames.build(), 'joinery')
  const glazing = tag(panes.build(), 'glazing')

  // What finishes the storey: the white band on the edge of the slab over it, and what its balconies and terrace need.
  const trim = new Builder()
  const side = { cast: false }
  trim.box(m.band, FRONTAGE, SLAB, 0.05, 0, f.top, f.z1 - 0.005, side)
  trim.box(m.band, FRONTAGE, SLAB, 0.05, 0, f.top, BACK + 0.005, side)
  for (const sx of [-1, 1]) trim.box(m.band, 0.05, SLAB, f.depth, sx * (HALF - 0.005), f.top, f.zc, side)
  if (f.index === 0) {
    // The ground slab's edge, in stone, and the canopy over the portal.
    trim.box(m.plinth, FRONTAGE, SLAB + 0.02, 0.12, 0, 0, FRONT + 0.02, side)
    trim.box(m.plinth, FRONTAGE, SLAB + 0.02, 0.12, 0, 0, BACK - 0.02, side)
    trim.box(m.band, 3.9, 0.12, 1.1, 0, f.floor + 2.72, FRONT + 0.42, { cast: true })
  }
  if (hasBalcony(f)) {
    for (const [x0, x1] of BALCONY.spans) {
      const xc = (x0 + x1) / 2
      const out = FRONT + BALCONY.depth
      trim.box(m.band, x1 - x0 + 0.04, 0.24, 0.04, xc, f.floor - 0.22, out + 0.01, side)
      for (const x of [x0, x1]) trim.box(m.band, 0.04, 0.24, BALCONY.depth, x, f.floor - 0.22, FRONT + BALCONY.depth / 2, side)
      rail(trim, m, xc, out - 0.04, x1 - x0, f.floor, true)
      for (const x of [x0 + 0.03, x1 - 0.03]) rail(trim, m, x, FRONT + BALCONY.depth / 2, BALCONY.depth - 0.06, f.floor, false)
    }
  }
  if (below && below.z1 - f.z1 > 0.5) {
    // A terrace on the storey below: its side parapets on the party lines, its kerb at the edge, the wall between its two homes.
    const z0 = f.z1
    const z1 = below.z1
    for (const sx of [-1, 1]) trim.box(m.render, 0.2, 1.1, z1 - z0, sx * (HALF - 0.1), f.floor, (z0 + z1) / 2, { cast: true })
    trim.box(m.band, FRONTAGE - 0.4, 0.16, 0.2, 0, f.floor, z1 - 0.1, side)
    trim.box(m.render, 0.1, 1.8, z1 - z0 - 0.25, 0, f.floor, (z0 + z1) / 2 - 0.1, { cast: true })
  }
  const bands = trim.build()

  const tracks: Track[] = [{ from: 0, to: 0.45, show: inOrder(brick) }]
  if (shown) tracks.push({ from: 0.45, to: 0.58, show: inOrder(insulation) }, { from: 0.58, to: 0.72, show: inOrder(lining) })
  tracks.push({ from: 0.72, to: 0.86, show: together(inOrder(framing), inOrder(glazing)) }, { from: 0.86, to: 1, show: inOrder(bands) })

  return {
    root: group(brick, insulation, lining, framing, glazing, bands),
    duration: 4,
    lead: 0.5,
    stage: 'facade',
    captions: shown
      ? [{ at: 0, key: 'brick' }, { at: 0.45, key: 'insulation' }, { at: 0.58, key: 'lining' }, { at: 0.72, key: 'joinery' }, { at: 0.86 }]
      : [{ at: 0, key: 'brick' }, { at: 0.45 }, { at: 0.72, key: 'joinery' }, { at: 0.86 }],
    tracks,
  }
}

// ── The roof ───────────────────────────────────────────────────────────

/** The head of the core on the roof: the lift's overrun and the stair's way out. */
export const HEAD = { x0: -2.7, x1: 2.7, z0: BACK, z1: -2.2, h: 2.7 }

/** Where a flat roof is cut into strips, the core's head among them. */
const ROOF_STRIPS = [-9.82, -8.4, -6.7, -5, -3.85, HEAD.x0, -1.35, 0, 1.35, HEAD.x1, 3.85, 5, 6.7, 8.4, 9.82]

/** The flat roofs: the one over the top storey, and the terrace each set-back storey opens onto. */
export const DECKS = [
  { y: ROOF, z0: BACK + 0.18, z1: FLOORS[5].z1 - 0.18, voids: [{ x0: HEAD.x0, x1: HEAD.x1, z0: HEAD.z0, z1: HEAD.z1 }] as Void[], top: true },
  ...[5, 4, 3].map((i) => ({ y: FLOORS[i].floor, z0: FLOORS[i].z1 + 0.01, z1: FLOORS[i - 1].z1 - 0.2, voids: [] as Void[], top: false })),
]

/**
 * The flat roof and the terraces: parapets and the core's head; the
 * waterproofing; the flood test; the insulation; the protection.
 */
export function roof(w: Works): Spec {
  const { m } = w
  const top = FLOORS[5]

  // The parapet round the roof, and the head of the core.
  const masonry = new Builder()
  const layer = { from: SKIN.brick[0], to: SKIN.brick[1], trim: SKIN.brick[0] }
  const back = (FRONTAGE - (HEAD.x1 - HEAD.x0)) / 2
  const parapet: Wall[] = [
    { x: 0, z: top.z1, dir: SOUTH, length: FRONTAGE, openings: [] },
    { x: -(HEAD.x1 + back / 2), z: BACK, dir: NORTH, length: back, openings: [] },
    { x: HEAD.x1 + back / 2, z: BACK, dir: NORTH, length: back, openings: [] },
    { x: HALF, z: top.zc, dir: EAST, length: top.depth, openings: [] },
    { x: -HALF, z: top.zc, dir: WEST, length: top.depth, openings: [] },
  ]
  layWalls(masonry, m.brick, parapet, ROOF, 0.9, layer)
  const head: Wall[] = [
    { x: 0, z: HEAD.z1, dir: SOUTH, length: HEAD.x1 - HEAD.x0, openings: [{ a: 1.5, w: 0.9, y: 0, h: 2.1 }] },
    { x: 0, z: HEAD.z0, dir: NORTH, length: HEAD.x1 - HEAD.x0, openings: [] },
    { x: HEAD.x1, z: (HEAD.z0 + HEAD.z1) / 2, dir: EAST, length: HEAD.z1 - HEAD.z0, openings: [] },
    { x: HEAD.x0, z: (HEAD.z0 + HEAD.z1) / 2, dir: WEST, length: HEAD.z1 - HEAD.z0, openings: [] },
  ]
  layWalls(masonry, m.brick, head, ROOF, HEAD.h, layer)
  const walls = masonry.build()
  const caps = new Builder()
  caps.box(m.band, FRONTAGE, 0.06, 0.2, 0, ROOF + 0.9, top.z1 - 0.09)
  for (const sx of [-1, 1]) {
    caps.box(m.band, back, 0.06, 0.2, sx * (HEAD.x1 + back / 2), ROOF + 0.9, BACK + 0.09)
    caps.box(m.band, 0.2, 0.06, top.depth, sx * (HALF - 0.09), ROOF + 0.9, top.zc)
  }
  caps.box(m.concrete, HEAD.x1 - HEAD.x0 + 0.3, 0.2, HEAD.z1 - HEAD.z0 + 0.3, 0, ROOF + HEAD.h, (HEAD.z0 + HEAD.z1) / 2)
  caps.box(m.band, HEAD.x1 - HEAD.x0 + 0.34, 0.22, 0.04, 0, ROOF + HEAD.h - 0.01, HEAD.z1 + 0.16, { cast: false })
  caps.box(m.frame, 0.9, 2.1, 0.05, 1.5, ROOF, HEAD.z1 - 0.1, { cast: false })
  const coping = caps.build()

  // Layer on layer, on every deck from the top one down.
  const lay = (material: Material, y: number, thickness: number) => {
    const b = new Builder()
    for (const d of DECKS) layStrips(b, material, ROOF_STRIPS, d.z0, d.z1, d.y + y, thickness, d.voids, { cast: false })
    return b.build()
  }
  const membrane = tag(lay(m.membrane, 0, 0.02), 'waterproofing')
  const boards = tag(lay(m.xps, 0.02, 0.08), 'insulation')
  const cover = new Builder()
  for (const d of DECKS) layStrips(cover, d.top ? m.gravel : m.pavers, ROOF_STRIPS, d.z0, d.z1, d.y + 0.1, d.top ? 0.05 : 0.04, d.voids, { cast: false })
  const protection = tag(cover.build(), 'roof_protection')

  // The flood test: every deck under a hand of water.
  const pools = new Group()
  tag(pools, 'flood_test')
  for (const d of DECKS) {
    const parts: [number, number, number, number][] = d.top
      ? [
          [-9.82, HEAD.x0, d.z0, d.z1],
          [HEAD.x1, 9.82, d.z0, d.z1],
          [HEAD.x0, HEAD.x1, HEAD.z1, d.z1],
        ]
      : [[-9.82, 9.82, d.z0, d.z1]]
    for (const [x0, x1, z0, z1] of parts) pools.add(box(x1 - x0, 0.1, z1 - z0, (x0 + x1) / 2, d.y + 0.02, (z0 + z1) / 2, m.water, { cast: false, receive: false }))
  }
  const flood = together(...pools.children.map((pool) => spreading(pool, 'y')))

  // The terraces of the set-back storeys, finished: their glass rails.
  const rails = new Builder()
  for (const i of [3, 4, 5]) rail(rails, m, 0, FLOORS[i - 1].z1 - 0.1, FRONTAGE - 0.44, FLOORS[i].floor + 0.16, true)
  const terraces = tag(rails.build(), 'terraces')

  return {
    root: group(walls, coping, membrane, pools, boards, protection, terraces),
    duration: 7,
    lead: 0.97,
    stage: 'roof',
    captions: [{ at: 0 }, { at: 0.14, key: 'waterproofing' }, { at: 0.38, key: 'flood_test' }, { at: 0.58, key: 'insulation' }, { at: 0.74, key: 'roof_protection' }, { at: 0.92, key: 'terraces' }],
    tracks: [
      { from: 0, to: 0.12, show: inOrder(walls) },
      { from: 0.11, to: 0.14, show: inOrder(coping) },
      { from: 0.14, to: 0.38, show: inOrder(membrane) },
      { from: 0.38, to: 0.48, show: (k) => { pools.visible = k > 0.001; flood(k) }, out: [0.54, 0.58] },
      { from: 0.58, to: 0.74, show: inOrder(boards) },
      { from: 0.74, to: 0.92, show: inOrder(protection) },
      { from: 0.92, to: 1, show: inOrder(terraces) },
    ],
  }
}
