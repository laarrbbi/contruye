import { BoxGeometry, InstancedMesh, Matrix4, Quaternion, Vector3, type BufferGeometry, type Group, type Material, type Mesh } from 'three'
import { B1, B2, CAP, CARLIFT, COLUMNS, CORE, DOORS, GATE, GROUND, INNER, LIFT_FRONT, LOT, PANELS, PD, PILES, PILE_FOOT, PIT, RAFT, SLAB, SOIL, WALK, WALL, WALL_FOOT, WALL_TOP } from './bankGrid'
import type { BankMats } from './bankMats'
import { box, Builder, clamp01, easeInOutCubic, group, inOrder, lerp, popping, slice, spreading, unitBox, unitCylinder, type Film, type Reveal, type Track } from './kit'
import { along, digging, excavator, layStrips, pop, rod, shown, sm, tag, tipper, worker, type Cell, type Point, type Void } from './siteKit'

/**
 * The bank's works below ground, stage by stage: each is a film (kit.ts), as
 * the plot's are (siteWorks.ts). What the plot's building does not have and
 * the lesson names: diaphragm walls round the lot, the basements dug inside
 * them, piles under a raft, floors of flat slab. And what the other stages of
 * the bank share: a wall with its doors, the core, its stairs.
 *
 * What the course names is tagged with its term; what it does not (the rigs,
 * the guide walls, the props against the walls) is drawn and left unnamed.
 */

export type Spec = Omit<Film, 'key'>

export interface BankWorks {
  m: BankMats
  /** What is in the lot before any work: a film puts there what it will take away (the earth it digs). */
  ground: Group
  /** Says where concrete is being poured, or that it no longer is: the works' one pump goes there. */
  pour(who: string, at: Point | null): void
}

// ── Ways of being built ────────────────────────────────────────────────

const _m = new Matrix4()

/**
 * Things cast one after another, each rising from its foot: a wall's panels,
 * piles. `show(k)` is how many of them are cast, the one being poured part-way up.
 */
export function casting(geometry: BufferGeometry, material: Material, parts: Cell[], y: number, height: number): { mesh: InstancedMesh; show: Reveal } {
  const mesh = new InstancedMesh(geometry, material, parts.length)
  mesh.receiveShadow = true
  mesh.castShadow = false
  const show: Reveal = (k) => {
    const u = clamp01(k) * parts.length
    parts.forEach((p, i) => {
      const full = clamp01(u - i)
      if (full < 0.002) _m.makeScale(0, 0, 0)
      else _m.makeScale(p.w, height * full, p.d)
      mesh.setMatrixAt(i, _m.setPosition(p.x, y, p.z))
    })
    mesh.instanceMatrix.needsUpdate = true
  }
  show(1)
  mesh.computeBoundingSphere()
  show(0)
  return { mesh, show }
}

/**
 * The first of `n` at a pace it can be followed at (from `a` to `b` of the
 * film), the others after it in a row (up to `c`): which one is being made,
 * and how far through it.
 */
export function pace(t: number, n: number, [a, b, c]: readonly [number, number, number]): [number, number] {
  if (t < b) return [0, slice(t, a, b)]
  if (t >= c) return [n - 1, 1]
  const u = slice(t, b, c) * (n - 1)
  const i = Math.min(n - 2, Math.floor(u))
  return [i + 1, u - i]
}

// ── Walls, the core, its stairs ────────────────────────────────────────

type Doors = readonly (readonly [number, number])[]

/** A wall less its doors, in stretches: [from, to, whether it is the stretch over a door]. */
function stretches(from: number, to: number, doors: Doors): [number, number, boolean][] {
  const out: [number, number, boolean][] = []
  let at = from
  for (const [c, w] of [...doors].sort((p, q) => p[0] - q[0])) {
    out.push([at, c - w / 2, false], [c - w / 2, c + w / 2, true])
    at = c + w / 2
  }
  out.push([at, to, false])
  return out.filter(([a, b]) => b - a > 0.02)
}

/** Where a plan cuts what is being built: one height, several, or none. */
export type Cut = number | readonly number[] | undefined

/** Where the lids go in something that stands from `y` up `h`: just under each plan that cuts it. */
function lids(cut: Cut, y: number, h: number): number[] {
  const all = cut === undefined ? [] : typeof cut === 'number' ? [cut] : cut
  return all.filter((c) => y < c && y + h > c).map((c) => c - 0.012)
}

/**
 * A wall along z at `x`, `t` thick, from `y0` up `h`, less its doors ([middle,
 * width] along it, `head` high). Where a plan cuts it (`cut`), a lid inside
 * it: a wall cut open shows its section, not its hollow.
 */
export function wallZ(b: Builder, material: Material, x: number, t: number, z0: number, z1: number, y0: number, h: number, doors: Doors = [], cut?: Cut, head = 2.2) {
  for (const [a, c, over] of stretches(z0, z1, doors)) {
    const y = over ? y0 + head : y0
    const hh = over ? h - head : h
    if (hh < 0.02) continue
    b.box(material, t, hh, c - a, x, y, (a + c) / 2)
    for (const at of lids(cut, y, hh)) b.box(material, t - 0.004, 0.006, c - a - 0.004, x, at, (a + c) / 2, { cast: false })
  }
}

/** The same, along x at `z`. */
export function wallX(b: Builder, material: Material, z: number, t: number, x0: number, x1: number, y0: number, h: number, doors: Doors = [], cut?: Cut, head = 2.2) {
  for (const [a, c, over] of stretches(x0, x1, doors)) {
    const y = over ? y0 + head : y0
    const hh = over ? h - head : h
    if (hh < 0.02) continue
    b.box(material, c - a, hh, t, (a + c) / 2, y, z)
    for (const at of lids(cut, y, hh)) b.box(material, c - a - 0.004, 0.006, t - 0.004, (a + c) / 2, at, z, { cast: false })
  }
}

/** A column from `y0` up `h`, with its lid where a plan cuts it. */
export function column(b: Builder, material: Material, x: number, z: number, size: number, y0: number, h: number, cut?: Cut) {
  b.box(material, size, h, size, x, y0, z)
  for (const at of lids(cut, y0, h)) b.box(material, size - 0.004, 0.006, size - 0.004, x, at, z, { cast: false })
}

/**
 * One lift of the core: its four sides, the walls between a stair, the lifts,
 * the toilets, the risers and the other stair, and its doors on the side of
 * the floors.
 */
export function coreWalls(b: Builder, material: Material, y0: number, h: number, cut?: Cut) {
  const { x0, x1, z0, z1, t } = CORE
  wallZ(b, material, x1 - t / 2, t, z0, z1, y0, h, [], cut)
  for (const z of [z0 + t / 2, z1 - t / 2]) wallX(b, material, z, t, x0, x1 - t, y0, h, [], cut)
  wallZ(b, material, x0 + t / 2, t, z0 + t, z1 - t, y0, h, DOORS, cut)
  for (const z of [-5.2, -0.4, 2.4, 5.2]) wallX(b, material, z, 0.25, x0 + t, x1 - t, y0, h, [], cut)
  // The lifts: the wall their doors are in, and the one between the two shafts.
  wallZ(b, material, LIFT_FRONT, 0.2, -5.075, -0.525, y0, h, [[-4, 1.1], [-1.6, 1.1]], cut)
  wallX(b, material, -2.8, 0.2, LIFT_FRONT + 0.1, x1 - t, y0, h, [], cut)
}

/** The core's own floor at a level: the lobby in front of the lifts, the rooms behind it, the landings of its two stairs. */
export function coreFloor(b: Builder, material: Material, top: number, thickness = 0.25) {
  const { x0, x1, t } = CORE
  const y = top - thickness
  b.box(material, LIFT_FRONT - x0 - t, thickness, 10.4, (x0 + t + LIFT_FRONT) / 2, y, 0)
  b.box(material, x1 - t - LIFT_FRONT, thickness, 5.6, (LIFT_FRONT + x1 - t) / 2, y, 2.4)
  for (const z of [-6.575, 6.575]) b.box(material, 0.75, thickness, 2.5, x0 + t + 0.375, y, z)
}

const slabBox = new BoxGeometry(1, 1, 1)
const UP = new Vector3(0, 1, 0)
const _a = new Vector3()
const _b = new Vector3()
const _d = new Vector3()
const _q = new Quaternion()
const _s = new Vector3()

/** A flight of stairs along x, `width` across: a slab on its slope. */
function flight(b: Builder, material: Material, from: Point, to: Point, width: number, thickness = 0.2) {
  _a.set(from[0], from[1], from[2])
  _b.set(to[0], to[1], to[2])
  _d.subVectors(_b, _a)
  const length = _d.length()
  _q.setFromUnitVectors(UP, _d.divideScalar(length))
  b.raw(slabBox, material, new Matrix4().compose(_a.add(_b).multiplyScalar(0.5), _q, _s.set(thickness, length, width)), true)
}

/** The core's two stairs from one floor to the next: two flights each, and the landing between them. */
export function coreStairs(b: Builder, material: Material, y0: number, y1: number) {
  const xa = CORE.x0 + CORE.t + 0.75
  const xb = CORE.x1 - CORE.t - 0.75
  const mid = (y0 + y1) / 2
  for (const s of [-1, 1]) {
    flight(b, material, [xa, y0, s * 7.3], [xb, mid, s * 7.3], 1.2)
    b.box(material, 0.75, 0.2, 2.5, xb + 0.375, mid - 0.2, s * 6.575)
    flight(b, material, [xb, mid, s * 5.95], [xa, y1, s * 5.95], 1.2)
  }
}

/** The core, as a hole in the floors round it: it has its own. */
export const CORE_VOID: Void = { x0: CORE.x0, x1: CORE.x1, z0: CORE.z0, z1: CORE.z1 }

/** A column to cast: where, how wide, and (when not the lift's) how tall and of what. */
export interface Post {
  x: number
  z: number
  size: number
  h?: number
  material?: Material
}

/**
 * What stands on a floor, cast in place: columns and the core's walls. Their
 * steel, the formwork round them, the concrete. The core goes through the
 * floors: its lifts (`core`, [from, height]) are its own.
 */
export function verticals(m: BankMats, y0: number, h: number, columns: Post[], opts: { cut?: Cut; more?: (cast: Builder) => void; core?: [number, number][] } = {}) {
  const { x0, x1, z0, z1 } = CORE
  const lifts = opts.core ?? [[y0, h]]
  const cy = lifts[0][0]
  const ch = lifts[lifts.length - 1][0] + lifts[lifts.length - 1][1] - cy
  const steel = new Builder()
  const still = { cast: false }
  for (const c of columns) steel.box(m.rebar, c.size - 0.14, (c.h ?? h) + 0.9, c.size - 0.14, c.x, y0, c.z, still)
  for (const x of [x0 + 0.175, x1 - 0.175]) steel.box(m.rebar, 0.1, ch + 0.9, z1 - z0 - 0.2, x, cy, 0, still)
  for (const z of [z0 + 0.175, z1 - 0.175]) steel.box(m.rebar, x1 - x0 - 0.5, ch + 0.9, 0.1, (x0 + x1) / 2, cy, z, still)
  const forms = new Builder()
  for (const c of columns) forms.box(m.formwork, c.size + 0.14, c.h ?? h, c.size + 0.14, c.x, y0, c.z)
  for (const x of [x0 - 0.05, x1 + 0.05]) forms.box(m.formwork, 0.08, ch, z1 - z0 + 0.2, x, cy, 0)
  for (const z of [z0 - 0.05, z1 + 0.05]) forms.box(m.formwork, x1 - x0, ch, 0.08, (x0 + x1) / 2, cy, z)
  const cast = new Builder()
  for (const c of columns) column(cast, c.material ?? m.concrete, c.x, c.z, c.size, y0, c.h ?? h, opts.cut)
  for (const [ly, lh] of lifts) coreWalls(cast, m.concrete, ly, lh, opts.cut)
  opts.more?.(cast)
  return { cages: tag(steel.build(), 'rebar'), forms: forms.build(), cast: tag(cast.build(), 'cast_in_place') }
}

/**
 * A flat slab cast in place, its top at `top`: the formwork on its props from
 * the floor below (`below`: its level, or the level under each prop, null
 * where there is nothing to stand one on), its steel, the concrete poured
 * strip by strip.
 */
export function flatSlab(m: BankMats, top: number, xs: number[], z0: number, z1: number, voids: Void[], below: number | ((x: number, z: number) => number | null), concrete: Material = m.concrete) {
  const under = top - SLAB - 0.06
  const deck = new Builder()
  layStrips(deck, m.formwork, xs, z0, z1, under, 0.06, voids, { cast: false })
  for (let i = 0; i < xs.length - 1; i++) {
    const x = (xs[i] + xs[i + 1]) / 2
    for (let z = z0 + 1.2; z < z1 - 0.3; z += 2.4) {
      if (voids.some((v) => x > v.x0 && x < v.x1 && z > v.z0 - 0.2 && z < v.z1 + 0.2)) continue
      const foot = typeof below === 'number' ? below : below(x, z)
      if (foot !== null) deck.cyl(m.prop, 0.1, under - foot, x, foot, z, { cast: false })
    }
  }
  const net = new Builder()
  layStrips(net, m.mesh, xs, z0 + 0.1, z1 - 0.1, top - SLAB + 0.02, 0.02, voids, { cast: false })
  const poured = new Builder()
  layStrips(poured, concrete, xs, z0, z1, top - SLAB, SLAB, voids)
  return { deck: deck.build(), steel: tag(net.build(), 'rebar'), slab: tag(poured.build(), 'flat_slabs') }
}

// ── The yard's machines ────────────────────────────────────────────────

/** Where lorries stand in the yard, inside the gate. */
export const BAY: Point = [(GATE.x0 + GATE.x1) / 2, WALK, 13.4]

const yellow = () => sm('#F2B21F', { rough: 0.5, metal: 0.1 })
const cab = () => sm('#22303B', { rough: 0.06, metal: 0.7 })

interface Rig {
  root: Group
  line: Mesh
  /** What hangs from its rope. */
  tool: Group
  height: number
}

/** A crawler crane facing +x, its rope `reach` in front of it: what digs the walls' trenches, lowers their steel and lifts the earth out of the dig. */
function crawler(m: BankMats, reach: number, height: number): Rig {
  const paint = yellow()
  const b = new Builder()
  for (const z of [-1.35, 1.35]) b.box(m.dark, 5, 0.8, 0.7, 0, 0, z)
  b.box(paint, 3.8, 1.4, 2.9, -0.5, 0.85, 0)
  b.box(m.dark, 1.2, 1.3, 2.95, -2.7, 0.9, 0)
  b.box(cab(), 1.2, 1.1, 0.9, 1, 2.25, 0.95, { cast: false })
  for (const z of [-0.4, 0.4]) rod(b, paint, [1.2, 2.2, z], [reach, height, 0], 0.26)
  rod(b, m.dark, [-2.4, 2.3, 0], [reach, height, 0], 0.06, false)
  const line = box(0.07, 1, 0.07, reach, 0, 0, m.dark, { cast: false })
  const tool = group()
  tool.position.x = reach
  return { root: group(b.build(), line, tool), line, tool, height }
}

/** The rope paid out until what hangs from it is at `y`. */
function lower(rig: Rig, y: number) {
  rig.tool.position.y = y
  rig.line.position.y = y
  rig.line.scale.y = Math.max(0.01, rig.height - y)
}

/** Stood at (x, z) on `y`, facing (dx, dz). */
function face(object: Group, x: number, y: number, z: number, dx: number, dz: number) {
  object.position.set(x, y, z)
  object.rotation.y = Math.atan2(-dz, dx)
}

// ── Diaphragm walls ────────────────────────────────────────────────────

/**
 * The walls round the lot, before anything is dug: panel after panel, a
 * trench the width of the wall is dug to its foot and kept full of mud, its
 * cage of steel is lowered in and the concrete poured from the bottom; then
 * the beam that ties their heads.
 */
export function walls(w: BankWorks, cuts: readonly number[]): Spec {
  const { m } = w
  const n = PANELS.length
  const head = WALL_TOP - CAP
  const cells: Cell[] = PANELS.map((p) => ({ x: p.x, z: p.z, w: p.alongX ? p.length : WALL, d: p.alongX ? WALL : p.length }))
  // The ground on the wall's line, taken panel by panel as its trench is dug.
  const earth = digging(m.soil, cells, WALL_FOOT, SOIL - WALL_FOOT)
  w.ground.add(earth.mesh)
  const cast = casting(unitBox, m.wall, cells, WALL_FOOT, head - WALL_FOOT)
  tag(cast.mesh, 'diaphragm')
  const mud = box(1, 0.1, 1, 0, 0, 0, m.mud, { cast: false })

  const tie = new Builder()
  for (const z of [LOT.z1 - WALL / 2, LOT.z0 + WALL / 2]) tie.box(m.wall, LOT.x1 - LOT.x0, CAP, WALL, 0, head, z, { cast: false })
  for (const x of [LOT.x0 + WALL / 2, LOT.x1 - WALL / 2]) tie.box(m.wall, WALL, CAP, LOT.z1 - LOT.z0 - 2 * WALL, x, head, 0, { cast: false })
  const beam = tag(tie.build(), 'diaphragm')
  // Cut open at a level below the street, the walls show their section.
  const sections = new Builder()
  for (const cut of cuts) {
    for (const z of [LOT.z1 - WALL / 2, LOT.z0 + WALL / 2]) sections.box(m.wall, LOT.x1 - LOT.x0 - 0.004, 0.006, WALL - 0.004, 0, cut - 0.012, z, { cast: false })
    for (const x of [LOT.x0 + WALL / 2, LOT.x1 - WALL / 2]) sections.box(m.wall, WALL - 0.004, 0.006, LOT.z1 - LOT.z0 - 2 * WALL, x, cut - 0.012, 0, { cast: false })
  }
  const closed = sections.build()

  // The guide walls: a kerb along the trench's inner edge, the line the grab keeps to.
  const guide = new Builder()
  const k = 0.25
  for (const z of [INNER.z1 - k / 2, INNER.z0 + k / 2]) guide.box(m.lean, INNER.x1 - INNER.x0, 0.4, k, 0, SOIL - 0.3, z, { cast: false })
  for (const x of [INNER.x0 + k / 2, INNER.x1 - k / 2]) guide.box(m.lean, k, 0.4, INNER.z1 - INNER.z0 - 2 * k, x, SOIL - 0.3, 0, { cast: false })
  const kerbs = guide.build()

  const REACH = 6.4
  const rig = crawler(m, REACH, 15.5)
  const grab = box(0.5, 3, 2.5, 0, -3, 0, m.dark)
  const cageHeight = head - WALL_FOOT - 0.4
  const cage = tag(box(WALL - 0.24, cageHeight, 2.5, 0, -cageHeight, 0, m.rebar, { cast: false }), 'rebar')
  rig.tool.add(grab, cage)
  const men = new Builder()
  worker(men, REACH - 1.6, 0, 2.4, 0.4, 0)
  worker(men, REACH - 1.9, 0, -2.6, -0.5, 1)
  rig.root.add(men.build())

  // The first panel at the pace it can be followed at; the others after it, as they are made in a row.
  const T = [0.05, 0.22, 0.9] as const
  const DIG = 0.45
  const CAGE = 0.7
  const SET = 0.92
  /** Where the rig stands for a panel: inside the lot, its rope over the trench. */
  const stand = (i: number) => {
    const p = PANELS[i]
    const [dx, dz] = p.alongX ? [0, Math.sign(p.z)] : [Math.sign(p.x), 0]
    return { x: p.x - dx * REACH, z: p.z - dz * REACH, dx, dz }
  }

  return {
    root: group(kerbs, cast.mesh, closed, mud, beam, rig.root),
    duration: 11,
    lead: 0.97,
    stage: 'earthworks',
    captions: [{ at: 0 }, { at: T[0], key: 'diaphragm' }, { at: T[0] + (T[1] - T[0]) * DIG, key: 'rebar' }, { at: T[0] + (T[1] - T[0]) * CAGE, key: 'pour' }, { at: T[1], key: 'diaphragm' }],
    tracks: [
      { from: 0.005, to: 0.035, show: popping(kerbs, 0.5, 0.3), out: [0.9, 0.93] },
      { from: 0.02, to: 0.05, show: pop(rig.root), out: [0.905, 0.935] },
      { from: 0.91, to: 0.99, show: inOrder(beam) },
      { from: T[2], to: T[2] + 0.005, show: shown(closed) },
    ],
    also(t) {
      const [i, f] = pace(t, n, T)
      const on = t >= T[0]
      const over = t >= T[2]
      earth.show(on ? (i + clamp01(f / DIG)) / n : 0)
      cast.show(on ? (i + slice(f, CAGE, SET)) / n : 0)
      // The trench stands full of mud from the first bite of the grab until the concrete has taken its place.
      const c = cells[i]
      mud.visible = on && !over && f > 0.08 && f < SET
      mud.scale.set(c.w - 0.04, 0.1, c.d - 0.04)
      mud.position.set(c.x, SOIL - 0.5, c.z)
      // The rig: from the last panel to this one, then over the trench.
      const here = stand(i)
      const from = stand(Math.max(0, i - 1))
      const move = easeInOutCubic(clamp01(f / 0.12))
      face(rig.root, lerp(from.x, here.x, move), SOIL, lerp(from.z, here.z, move), lerp(from.dx, here.dx, move), lerp(from.dz, here.dz, move))
      const biting = on && !over && f < DIG
      const lowering = on && !over && f >= DIG && f < SET
      grab.visible = !lowering
      cage.visible = lowering
      if (biting) lower(rig, along(f / DIG, [[0, 3.5], [0.3, WALL_FOOT + 3.4], [0.5, 3.5], [0.8, WALL_FOOT + 3.2], [1, 4]]))
      else if (lowering) lower(rig, along(slice(f, DIG, CAGE), [[0, 12.5], [1, head - 0.3]]))
      else lower(rig, 4)
      w.pour('walls', on && !over && f >= CAGE && f < SET ? [c.x, head, c.z] : null)
    },
  }
}

// ── The dig ────────────────────────────────────────────────────────────

/** The levels the basements are dug to, one after another: each is propped before the next is opened. */
const LIFT_LEVELS = [SOIL, -2.6, -5.2, PIT]

/**
 * The basements dug inside their walls, in three lifts: a machine in the pit,
 * a crane on its edge that lifts the earth out and loads the lorries, the
 * walls held as they are bared, and the bottom left ready to be validated.
 */
export function dig(w: BankWorks): Spec & { props: Group[] } {
  const { m } = w
  const NX = 4
  const NZ = 3
  const dx = (INNER.x1 - INNER.x0) / NX
  const dz = (INNER.z1 - INNER.z0) / NZ
  const lifts = [0, 1, 2].map((l) => {
    const cells: Cell[] = []
    for (let j = 0; j < NZ; j++) {
      for (let q = 0; q < NX; q++) {
        const c = j % 2 === 0 ? q : NX - 1 - q
        cells.push({ x: INNER.x0 + dx * (c + 0.5), z: INNER.z0 + dz * (j + 0.5), w: dx, d: dz })
      }
    }
    const earth = digging(l === 0 ? m.soil : m.earth, cells, LIFT_LEVELS[l + 1], LIFT_LEVELS[l] - LIFT_LEVELS[l + 1])
    tag(earth.mesh, 'earth')
    // The earth is there before the works: the film only takes it away.
    w.ground.add(earth.mesh)
    return { cells, earth, top: LIFT_LEVELS[l], bottom: LIFT_LEVELS[l + 1] }
  })
  const bottom = tag(box(INNER.x1 - INNER.x0, 0.03, INNER.z1 - INNER.z0, 0, PIT, 0, m.bottom, { cast: false }), 'pit_bottom')

  // What holds the walls as they are bared, at two levels: a waling along each, tied back into the ground
  // behind it. Nothing crosses the pit: the core and the columns come up through it.
  const propsAt = (y: number, gap?: Void) => {
    const b = new Builder()
    const s = 0.26
    for (const z of [INNER.z0 + s / 2, INNER.z1 - s / 2]) {
      const spans: [number, number][] = gap && z < 0 ? [[INNER.x0, gap.x0 - 0.1], [gap.x1 + 0.1, INNER.x1]] : [[INNER.x0, INNER.x1]]
      for (const [from, to] of spans) b.box(m.strut, to - from, s, s, (from + to) / 2, y, z)
    }
    for (const x of [INNER.x0 + s / 2, INNER.x1 - s / 2]) b.box(m.strut, s, s, INNER.z1 - INNER.z0 - 2 * s, x, y, 0)
    // The heads of the anchors, on the waling.
    for (let x = INNER.x0 + 1.6; x < INNER.x1 - 1; x += 2.4) {
      for (const z of [INNER.z0 + s / 2, INNER.z1 - s / 2]) {
        if (gap && z < 0 && x > gap.x0 - 0.4 && x < gap.x1 + 0.4) continue
        b.box(m.dark, 0.34, 0.12, 0.2, x, y + s, z, { cast: false })
      }
    }
    for (let z = INNER.z0 + 1.6; z < INNER.z1 - 1; z += 2.4) for (const x of [INNER.x0 + s / 2, INNER.x1 - s / 2]) b.box(m.dark, 0.2, 0.12, 0.34, x, y + s, z, { cast: false })
    return b.build()
  }
  const props = [propsAt(-1.9, CARLIFT), propsAt(-4.5)]

  const digger = excavator()
  // The crane on the edge, in the yard: its grab goes down into the pit and comes up over the lorry.
  const REACH = 6.4
  const EDGE: Point = [-0.5, WALK, 12.7]
  const crane = crawler(m, REACH, 13)
  crane.root.position.set(EDGE[0], EDGE[1], EDGE[2])
  const shell = box(1.3, 1.1, 1.3, 0, -1.1, 0, m.dark)
  const lump = box(1.1, 0.5, 1.1, 0, -0.75, 0, m.earth, { cast: false })
  crane.tool.add(shell, lump)
  const lorry = tipper()
  lorry.root.position.set(BAY[0], BAY[1], BAY[2])
  lorry.root.rotation.y = -Math.PI / 2
  const men = new Builder()
  worker(men, -3.5, PIT + 0.03, -2.5, 0.6, 0)
  worker(men, 3, PIT + 0.03, -5, 2.4, 1)
  worker(men, 6.5, PIT + 0.03, 1.5, 4, 0)
  const crew = men.build()

  const SPAN: [number, number][] = [[0.06, 0.34], [0.38, 0.62], [0.66, 0.9]]
  const per = lifts[0].cells.length
  const turn = (x: number, z: number, px: number, pz: number) => Math.atan2(-(pz - z), px - x)
  const tracks: Track[] = [
    ...lifts.map((lift, l): Track => ({ from: SPAN[l][0], to: SPAN[l][1], show: lift.earth.show })),
    { from: 0.34, to: 0.38, show: shown(props[0]) },
    { from: 0.62, to: 0.66, show: shown(props[1]) },
    { from: 0.9, to: 0.97, show: spreading(bottom, 'z', -1) },
    { from: 0.01, to: 0.05, show: pop(digger.root), out: [0.9, 0.93] },
    { from: 0.02, to: 0.06, show: pop(crane.root), out: [0.92, 0.95] },
    { from: 0.03, to: 0.07, show: pop(lorry.root), out: [0.93, 0.96] },
    { from: 0.91, to: 0.935, show: popping(crew), out: [0.975, 1] },
  ]

  return {
    root: group(bottom, ...props, digger.root, crane.root, lorry.root, crew),
    props,
    duration: 11,
    lead: 0.97,
    stage: 'earthworks',
    captions: [{ at: 0 }, { at: 0.06, key: 'basement_dig' }, { at: 0.9, key: 'pit_bottom' }],
    tracks,
    also(t) {
      // Which lift is being dug, and how far.
      let l = 0
      while (l < 2 && t >= SPAN[l + 1][0]) l++
      const lift = lifts[l]
      const k = slice(t, SPAN[l][0], SPAN[l][1])
      const u = k * per
      const i = Math.min(per - 1, Math.floor(u))
      const f = Math.min(1, u - i)
      const cell = lift.cells[i]
      const working = k > 0 && k < 1
      // The machine in the pit stands on what it has just dug and takes the cell in front of it.
      const spot = (j: number): Point => {
        if (j <= 0) return [lift.cells[1].x, lift.top, lift.cells[1].z]
        const behind = lift.cells[j - 1]
        const ahead = lift.cells[j]
        return [lerp(behind.x, ahead.x, 0.2), lift.bottom, lerp(behind.z, ahead.z, 0.2)]
      }
      const now = spot(i)
      const was = spot(i - 1)
      const step = easeInOutCubic(clamp01(f / 0.25))
      digger.root.position.set(lerp(was[0], now[0], step), lerp(was[1], now[1], step), lerp(was[2], now[2], step))
      digger.house.rotation.y = turn(now[0], now[2], cell.x, cell.z) + (working ? along(f, [[0, 0], [0.5, 0], [0.7, 1.9], [0.85, 1.9], [1, 0]]) : 0)
      digger.boom.rotation.z = working ? along(f, [[0, 0.55], [0.15, -0.05], [0.45, 0.05], [0.6, 0.6], [1, 0.55]]) : 0.3
      digger.stick.rotation.z = working ? along(f, [[0, -1.7], [0.15, -1.1], [0.45, -1.6], [0.6, -1.85], [0.78, -1.3], [1, -1.7]]) : -1.3
      digger.bucket.rotation.z = working ? along(f, [[0, 0.2], [0.15, 0.5], [0.45, -0.6], [0.7, -0.6], [0.8, 0.9], [1, 0.2]]) : 0.1

      // The crane: its grab down into the pit, up, round to the lorry, and back.
      const c = working ? (u * 0.75) % 1 : 0
      const swing = along(c, [[0, 0], [0.38, 0], [0.62, 1], [0.8, 1], [1, 0]])
      crane.root.rotation.y = lerp(Math.PI / 2, Math.PI, swing)
      lower(crane, along(c, [[0, 5], [0.2, lift.bottom + 1.6], [0.3, lift.bottom + 1.6], [0.45, 5.5], [0.62, 5.5], [0.72, 4], [0.8, 4.6], [1, 5]]))
      lump.visible = working && c > 0.26 && c < 0.74
      lorry.load.scale.y = Math.max(0.05, 1.2 * (t >= SPAN[2][1] ? 1 : working || l > 0 ? (l + k) / 3 : 0))
    },
  }
}

// ── Piles ──────────────────────────────────────────────────────────────

/**
 * Piles bored from the bottom of the dig: the rig drills down to the good
 * ground, the cage of steel goes in and the pile is concreted from its foot.
 */
export function piles(w: BankWorks): Spec {
  const { m } = w
  const n = PILES.length
  const cells: Cell[] = PILES.map((p) => ({ x: p.x, z: p.z, w: p.d, d: p.d }))
  const cast = casting(unitCylinder, m.wall, cells, PILE_FOOT, PIT + 0.06 - PILE_FOOT)
  tag(cast.mesh, 'piles')
  // The bars each pile leaves standing, for the raft to take.
  const bars = new Builder()
  for (const p of PILES) bars.cyl(m.rebar, p.d - 0.2, 1.1, p.x, PIT, p.z, { cast: false })
  const starters = tag(bars.build(), 'rebar')
  const startersIn = inOrder(starters)

  // The rig: a mast on tracks, the head that turns the auger sliding down it.
  const paint = yellow()
  const b = new Builder()
  for (const z of [-1.2, 1.2]) b.box(m.dark, 4.4, 0.75, 0.65, 0, 0, z)
  b.box(paint, 3.4, 1.3, 2.6, -0.6, 0.8, 0)
  b.box(cab(), 1.1, 1, 0.9, 0.7, 2.1, 0.8, { cast: false })
  b.box(paint, 0.5, 13.5, 0.5, 2.3, 0.4, 0)
  rod(b, m.dark, [-1.6, 2.1, 0], [2.3, 11, 0], 0.16, false)
  const head = box(1.1, 0.9, 1, 3, 0, 0, m.dark)
  const auger = box(0.78, 11.6, 0.78, 3, -11.6, 0, m.steel, { cast: false })
  const drill = group(head, auger)
  const rig = group(b.build(), drill)
  const men = new Builder()
  worker(men, 1.6, 0, 2.4, 1.2, 1)
  rig.add(men.build())
  const ARM = 3

  const T = [0.04, 0.26, 0.94] as const
  const stand = (i: number) => {
    const p = PILES[i]
    // From the middle of the pit: the rig never backs into a wall.
    const d = Math.hypot(p.x - 1, p.z) || 1
    const ux = (p.x - 1) / d
    const uz = p.z / d
    return { x: p.x - ux * ARM, z: p.z - uz * ARM, dx: ux, dz: uz }
  }

  return {
    root: group(cast.mesh, starters, rig),
    duration: 7,
    lead: 0.97,
    stage: 'foundation',
    captions: [{ at: 0, key: 'piles' }],
    tracks: [{ from: 0.005, to: 0.04, show: pop(rig), out: [0.95, 0.985] }],
    also(t) {
      const [i, f] = pace(t, n, T)
      const on = t >= T[0]
      const over = t >= T[2]
      const here = stand(i)
      const from = stand(Math.max(0, i - 1))
      const move = easeInOutCubic(clamp01(f / 0.14))
      face(rig, lerp(from.x, here.x, move), PIT, lerp(from.z, here.z, move), lerp(from.dx, here.dx, move), lerp(from.dz, here.dz, move))
      // The auger: down to the foot, and out again before the steel and the concrete go in.
      const depth = on && !over ? along(f, [[0.14, 0], [0.5, 1], [0.56, 1], [0.7, 0], [1, 0]]) : 0
      drill.position.y = lerp(12.4, PILE_FOOT - PIT + 11.6, depth)
      const full = on ? (over ? n : i + slice(f, 0.76, 1)) : 0
      cast.show(full / n)
      startersIn(on ? (over ? 1 : (i + (f > 0.7 ? 1 : 0)) / n) : 0)
    },
  }
}

// ── The raft ───────────────────────────────────────────────────────────

/** Where a floor below ground is cut into strips: the lines of the columns, the car lift, the core. */
export const BELOW_XS = [INNER.x0, -9, CARLIFT.x0, CARLIFT.x1, -2, 0.5, 3, CORE.x0, 8, CORE.x1, INNER.x1]

/**
 * The raft on the piles: the blinding, the membrane that keeps the water out
 * of the basements, the ring of the earthing, the steel and the concrete.
 */
export function raft(w: BankWorks): Spec {
  const { m } = w
  const width = INNER.x1 - INNER.x0
  const depth = INNER.z1 - INNER.z0
  const blinding = box(width, 0.1, depth, 0, PIT, 0, m.lean, { cast: false })

  // The membrane: laid in rolls across the pit, and turned up against the walls.
  const sheet = new Builder()
  layStrips(sheet, m.membrane, BELOW_XS, INNER.z0, INNER.z1, PIT + 0.1, 0.02, [], { cast: false })
  for (const z of [INNER.z0 + 0.01, INNER.z1 - 0.01]) sheet.box(m.membrane, width, RAFT + 0.5, 0.02, 0, PIT + 0.1, z, { cast: false })
  for (const x of [INNER.x0 + 0.01, INNER.x1 - 0.01]) sheet.box(m.membrane, 0.02, RAFT + 0.5, depth, x, PIT + 0.1, 0, { cast: false })
  const membrane = tag(sheet.build(), 'basement_waterproofing')

  // The earthing: a bare conductor round the foundation, a tail up at each corner.
  const ring = new Builder()
  const ey = PIT + 0.2
  const ex = INNER.x1 - 0.5
  const ez = INNER.z1 - 0.5
  const corners: Point[] = [[-ex, ey, -ez], [ex, ey, -ez], [ex, ey, ez], [-ex, ey, ez]]
  corners.forEach((c, i) => rod(ring, m.copper, c, corners[(i + 1) % 4], 0.07, false))
  for (const c of corners) rod(ring, m.copper, c, [c[0], B2 + 0.9, c[2]], 0.07, false)
  const earthing = tag(ring.build(), 'earthing')

  // The steel: two mats, and the bars the columns and the core will start from.
  const mats = new Builder()
  for (const y of [PIT + 0.18, B2 - 0.12]) layStrips(mats, m.mesh, BELOW_XS, INNER.z0 + 0.15, INNER.z1 - 0.15, y, 0.03, [], { cast: false })
  for (const c of COLUMNS) mats.box(m.rebar, 0.66, RAFT + 1.1, 0.66, c.x, PIT + 0.15, c.z, { cast: false })
  for (const x of [CORE.x0 + 0.175, CORE.x1 - 0.175]) mats.box(m.rebar, 0.1, RAFT + 1.1, CORE.z1 - CORE.z0 - 0.2, x, PIT + 0.15, 0, { cast: false })
  for (const z of [CORE.z0 + 0.175, CORE.z1 - 0.175]) mats.box(m.rebar, CORE.x1 - CORE.x0 - 0.5, RAFT + 1.1, 0.1, (CORE.x0 + CORE.x1) / 2, PIT + 0.15, z, { cast: false })
  const steel = tag(mats.build(), 'rebar')

  const poured = new Builder()
  layStrips(poured, m.raft, BELOW_XS, INNER.z0, INNER.z1, PIT + 0.1, RAFT, [], { cast: false })
  const slab = tag(poured.build(), 'raft')

  const men = new Builder()
  worker(men, -6, B2, 3, 0.5, 0)
  worker(men, -3.5, B2, -4, 2.2, 1)
  worker(men, 1.5, B2, 5.5, 3.6, 0)
  const crew = men.build()

  const POUR: [number, number] = [0.66, 0.95]
  return {
    root: group(blinding, membrane, earthing, steel, slab, crew),
    duration: 8,
    lead: 0.97,
    stage: 'foundation',
    captions: [{ at: 0, key: 'raft' }, { at: 0.12, key: 'basement_waterproofing' }, { at: 0.3, key: 'earthing' }, { at: 0.42, key: 'rebar' }, { at: POUR[0], key: 'pour' }],
    tracks: [
      { from: 0.01, to: 0.12, show: spreading(blinding, 'z', -1) },
      { from: 0.12, to: 0.3, show: inOrder(membrane) },
      { from: 0.3, to: 0.42, show: inOrder(earthing) },
      { from: 0.42, to: 0.64, show: inOrder(steel) },
      { from: POUR[0], to: POUR[1], show: inOrder(slab) },
      { from: 0.5, to: 0.54, show: popping(crew), out: [0.9, 0.94] },
    ],
    also(t) {
      w.pour('raft', t > POUR[0] && t < POUR[1] ? [lerp(INNER.x0 + 1, INNER.x1 - 1, slice(t, POUR[0], POUR[1])), B2, 2] : null)
    },
  }
}

// ── The basements ──────────────────────────────────────────────────────

/** The car lift's shaft at the garage's level: three walls against the lot's own, the way out of it on the side of the garage. */
function carShaft(b: Builder, material: Material, y0: number, h: number, cut?: Cut) {
  for (const x of [CARLIFT.x0 + 0.1, CARLIFT.x1 - 0.1]) wallZ(b, material, x, 0.2, CARLIFT.z0, CARLIFT.z1, y0, h, [], cut)
  wallX(b, material, CARLIFT.z1 - 0.1, 0.2, CARLIFT.x0 + 0.2, CARLIFT.x1 - 0.2, y0, h, [[(CARLIFT.x0 + CARLIFT.x1) / 2, 2.4]], cut, 2.3)
}

/**
 * The two basements, from the raft up to the street: on each, the columns and
 * the core's walls cast in place, then a flat slab on its formwork. As each
 * slab sets, the props that held the walls apart have done their work.
 */
export function basement(w: BankWorks, garageCut: number, plantCut: number): Spec {
  const { m } = w
  const columns = COLUMNS.map((c) => ({ ...c, size: 0.8 }))
  const lower = verticals(m, B2, B1 - SLAB - B2, columns, { cut: plantCut, core: [[B2, B1 - B2]] })
  const upper = verticals(m, B1, GROUND - SLAB - B1, columns, { cut: garageCut, core: [[B1, GROUND - B1]], more: (cast) => carShaft(cast, m.concrete, B1, GROUND - SLAB - B1, garageCut) })
  const voids = [CORE_VOID, CARLIFT]
  const first = flatSlab(m, B1, BELOW_XS, INNER.z0, INNER.z1, voids, B2)
  // The floor on the street reaches over the walls' heads: it is the lot's lid.
  const lid = [LOT.x0, ...BELOW_XS.slice(1, -1), LOT.x1]
  const ground = flatSlab(m, GROUND, lid, LOT.z0, LOT.z1, [CORE_VOID, { ...CARLIFT, z0: -(PD - 1.4) / 2 }], B1)
  const floors = new Builder()
  coreFloor(floors, m.concrete, B1)
  coreFloor(floors, m.concrete, GROUND)
  const flights = new Builder()
  coreStairs(flights, m.concrete, B2, B1)
  coreStairs(flights, m.concrete, B1, GROUND)
  const stairs = tag(group(floors.build(), flights.build()), 'stairs')

  const men = new Builder()
  worker(men, -6.5, GROUND, 4.5, 0.4, 0)
  worker(men, -1, GROUND, -5.5, 2.4, 1)
  worker(men, 2.5, GROUND, 6, 4.2, 0)
  const crew = men.build()

  const POURS: [number, number, number][] = [[0.16, 0.28, B1 - SLAB], [0.4, 0.5, B1], [0.56, 0.68, GROUND - SLAB], [0.78, 0.9, GROUND]]
  return {
    root: group(lower.cages, lower.forms, lower.cast, first.deck, first.steel, first.slab, upper.cages, upper.forms, upper.cast, ground.deck, ground.steel, ground.slab, stairs, crew),
    duration: 10,
    lead: 0.96,
    stage: 'structure',
    captions: [
      { at: 0, key: 'rebar' },
      { at: 0.16, key: 'cast_in_place' },
      { at: 0.28, key: 'flat_slabs' },
      { at: 0.4, key: 'pour' },
      { at: 0.5, key: 'rebar' },
      { at: 0.56, key: 'cast_in_place' },
      { at: 0.66, key: 'flat_slabs' },
      { at: 0.78, key: 'pour' },
      { at: 0.9, key: 'stairs' },
    ],
    tracks: [
      { from: 0, to: 0.1, show: inOrder(lower.cages) },
      { from: 0.08, to: 0.17, show: inOrder(lower.forms), out: [0.27, 0.3] },
      { from: 0.16, to: 0.28, show: inOrder(lower.cast) },
      { from: 0.28, to: 0.36, show: inOrder(first.deck), out: [0.52, 0.58] },
      { from: 0.34, to: 0.4, show: inOrder(first.steel) },
      { from: 0.4, to: 0.5, show: inOrder(first.slab) },
      { from: 0.5, to: 0.56, show: inOrder(upper.cages) },
      { from: 0.53, to: 0.58, show: inOrder(upper.forms), out: [0.67, 0.7] },
      { from: 0.56, to: 0.68, show: inOrder(upper.cast) },
      { from: 0.66, to: 0.74, show: inOrder(ground.deck), out: [0.92, 0.98] },
      { from: 0.72, to: 0.78, show: inOrder(ground.steel) },
      { from: 0.78, to: 0.9, show: inOrder(ground.slab) },
      { from: 0.9, to: 1, show: inOrder(stairs) },
      { from: 0.79, to: 0.82, show: popping(crew), out: [0.9, 0.93] },
    ],
    also(t) {
      let at: Point | null = null
      for (const [from, to, y] of POURS) if (t > from && t < to) at = [lerp(-8, 8, slice(t, from, to)), y, lerp(5, -3, slice(t, from, to))]
      w.pour('basement', at)
    },
  }
}
