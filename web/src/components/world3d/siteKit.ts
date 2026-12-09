import { BoxGeometry, Euler, Group, InstancedMesh, Matrix4, Mesh, Quaternion, Vector3, type Material, type Object3D } from 'three'
import { onWall, type Dir } from './buildings'
import { box, Builder, clamp01, easeOutBack, group, mat, slice, surf, unitBox, unitCylinder, type MatFinish, type PaletteKey, type Put, type Reveal, type SurfOptions } from './kit'
import type { Term } from './terms'
import type { SurfaceKind } from './textures'

/**
 * What a building site is made of, for site.ts: materials of the site's own
 * (they can be cut open and seen through without the town changing), walls
 * laid lift by lift round their openings, floors laid in strips, bars between
 * two points, the people and the machines of the works. Everything is boxes
 * and cylinders, like the rest of the world.
 */

// ── The works' own materials ───────────────────────────────────────────

/** Whose works are being made: the plot's building, or another one's (the bank's). Each has materials of its own. */
let owner = 'site'
const owned = new Map<Material, string>()

/** What `make` builds belongs to `who`: its materials are that works' own, cut and seen through apart from the plot's. */
export function madeFor<T>(who: string, make: () => T): T {
  const before = owner
  owner = who
  try {
    return make()
  } finally {
    owner = before
  }
}
export const ownerNow = () => owner

/** A material that belongs to the works being made alone. */
export function own<T extends Material>(material: T): T {
  if (!owned.has(material)) owned.set(material, owner)
  return material
}
/** Whether a material is some works' own, or those of `who`. */
export const isOwn = (material: Material, who?: string) => (who === undefined ? owned.has(material) : owned.get(material) === who)

/** A plain colour of the works' own. */
export const sm = (color: PaletteKey | string, finish: MatFinish = {}) => own(mat(color, { ...finish, id: owner }))
/** A surface of the works' own. */
export const ss = (kind: SurfaceKind, options: SurfOptions = {}) => own(surf(kind, { ...options, id: owner }))

/** What a part is, for the finger that touches it. */
export function tag<T extends Object3D>(object: T, part: Term): T {
  object.userData.part = part
  return object
}

// ── Ways of appearing ──────────────────────────────────────────────────

/** There or not. */
export const shown = (object: Object3D): Reveal => (k) => {
  object.visible = k > 0.001
}

/** Landing as one thing, with the little bounce of the world's pieces. */
export function pop(object: Object3D): Reveal {
  const base = object.scale.clone()
  return (k) => {
    object.visible = k > 0.001
    const s = Math.max(0.0001, easeOutBack(k))
    object.scale.set(base.x * s, base.y * s, base.z * s)
  }
}

/** Several things as one. */
export const together = (...reveals: Reveal[]): Reveal => (k) => {
  for (const reveal of reveals) reveal(k)
}

/** One after another, each over its share. */
export const inTurn = (...reveals: Reveal[]): Reveal => (k) => {
  reveals.forEach((reveal, i) => reveal(slice(k, i / reveals.length, (i + 1) / reveals.length)))
}

/** A value read off a few points: [where, value], in order. */
export function along(k: number, points: [number, number][]): number {
  if (k <= points[0][0]) return points[0][1]
  for (let i = 1; i < points.length; i++) {
    const [k1, v1] = points[i]
    if (k <= k1) {
      const [k0, v0] = points[i - 1]
      const u = (k - k0) / Math.max(0.0001, k1 - k0)
      return v0 + (v1 - v0) * (u * u * (3 - 2 * u))
    }
  }
  return points[points.length - 1][1]
}

// ── Earth ──────────────────────────────────────────────────────────────

export interface Cell {
  x: number
  z: number
  w: number
  d: number
}

const _m = new Matrix4()

/**
 * Ground dug cell after cell, in the order given: each goes down from its top
 * to nothing as the machine takes it. `show(0)` is the ground untouched,
 * `show(1)` the hole.
 */
export function digging(material: Material, cells: Cell[], y: number, height: number): { mesh: InstancedMesh; show: Reveal } {
  const mesh = new InstancedMesh(unitBox, material, cells.length)
  mesh.receiveShadow = true
  mesh.castShadow = false
  const show: Reveal = (k) => {
    const u = clamp01(k) * cells.length
    cells.forEach((c, i) => {
      const left = 1 - clamp01(u - i)
      if (left < 0.002) _m.makeScale(0, 0, 0)
      else _m.makeScale(c.w, height * left, c.d)
      mesh.setMatrixAt(i, _m.setPosition(c.x, y, c.z))
    })
    mesh.instanceMatrix.needsUpdate = true
  }
  show(0)
  mesh.computeBoundingSphere()
  return { mesh, show }
}

// ── Bars ───────────────────────────────────────────────────────────────

const rodBox = new BoxGeometry(1, 1, 1)
const UP = new Vector3(0, 1, 0)
const _a = new Vector3()
const _b = new Vector3()
const _d = new Vector3()
const _q = new Quaternion()
const _s = new Vector3()

export type Point = readonly [number, number, number]

function between(from: Point, to: Point, thickness: number, into: Matrix4): Matrix4 {
  _a.set(from[0], from[1], from[2])
  _b.set(to[0], to[1], to[2])
  _d.subVectors(_b, _a)
  const length = Math.max(0.0001, _d.length())
  _q.setFromUnitVectors(UP, _d.divideScalar(length))
  return into.compose(_a.add(_b).multiplyScalar(0.5), _q, _s.set(thickness, length, thickness))
}

/** A bar from one point to another: a brace of the crane, a pipe, a string. */
export function rod(b: Builder, material: Material, from: Point, to: Point, thickness: number, cast = true) {
  b.raw(rodBox, material, between(from, to, thickness, new Matrix4()), cast)
}

const _e = new Euler()

/** A slab on a slope along z, `width` wide: what a flight of stairs stands on. */
export function slope(b: Builder, material: Material, x: number, width: number, from: readonly [number, number], to: readonly [number, number], thickness: number) {
  const dz = to[0] - from[0]
  const dy = to[1] - from[1]
  const length = Math.hypot(dz, dy)
  _q.setFromEuler(_e.set(Math.atan2(-dy, dz), 0, 0))
  b.raw(rodBox, material, new Matrix4().compose(_a.set(x, (from[1] + to[1]) / 2, (from[0] + to[0]) / 2), _q, _s.set(width, thickness, length)), true)
}

/** A bar of its own that can be pointed again: a pump's boom. */
export function bar(material: Material, thickness: number, cast = true): Mesh {
  const m = new Mesh(rodBox, material)
  m.castShadow = cast
  m.receiveShadow = true
  m.matrixAutoUpdate = false
  m.userData.thickness = thickness
  return m
}

export function aim(mesh: Mesh, from: Point, to: Point) {
  between(from, to, mesh.userData.thickness as number, mesh.matrix)
  mesh.matrixWorldNeedsUpdate = true
}

// ── Walls ──────────────────────────────────────────────────────────────

/** How tall a lift of wall is: five courses of brick. Walls rise by it. */
export const LIFT = 0.3

/** A hole in a wall: where along it (from its middle), how wide, how high its sill and how tall. */
export interface Opening {
  a: number
  w: number
  y: number
  h: number
}

/** A straight wall: the middle of its outer line, the side it faces, its length and its holes. */
export interface Wall {
  x: number
  z: number
  dir: Dir
  length: number
  openings: Opening[]
}

/** A layer of a wall: from how far behind its outer line to how far, and how much shorter at each end. */
export interface Layer {
  from: number
  to: number
  trim?: number
  cast?: boolean
}

/** The solid stretches of a wall at one height: its length less the holes it crosses there. */
function solids(wall: Wall, y: number, trim: number): [number, number][] {
  const end = wall.length / 2 - trim
  const holes = wall.openings
    .filter((o) => y > o.y && y < o.y + o.h)
    .map((o) => [o.a - o.w / 2, o.a + o.w / 2] as [number, number])
    .sort((p, q) => p[0] - q[0])
  const out: [number, number][] = []
  let at = -end
  for (const [h0, h1] of [...holes, [end, end] as [number, number]]) {
    const to = Math.min(h0, end)
    if (to - at > 0.02) out.push([at, to])
    at = Math.max(at, h1)
  }
  return out
}

/**
 * Walls laid lift by lift, all of them at once, each lift round the holes it
 * meets: put in the order a bricklayer lays them, so that a Builder shown
 * `inOrder` raises them from the floor.
 */
export function layWalls(b: Builder, material: Material, walls: Wall[], y0: number, height: number, layer: Layer) {
  const lifts = Math.round(height / LIFT)
  for (let k = 0; k < lifts; k++) {
    for (const wall of walls) {
      for (const [s0, s1] of solids(wall, (k + 0.5) * LIFT, layer.trim ?? 0)) {
        const [x, z] = onWall(wall.x, wall.z, wall.dir, (s0 + s1) / 2, -(layer.from + layer.to) / 2)
        b.box(material, s1 - s0, LIFT, layer.to - layer.from, x, y0 + k * LIFT, z, { rot: (wall.dir * Math.PI) / 2, cast: layer.cast ?? true })
      }
    }
  }
}

// ── Floors ─────────────────────────────────────────────────────────────

/** A hole in a floor: the lift's shaft, the stair's well. */
export interface Void {
  x0: number
  x1: number
  z0: number
  z1: number
}

/**
 * A floor laid in strips from west to east, each strip less the holes it
 * lies in: the order a slab is poured in, the order its formwork is set.
 */
export function layStrips(b: Builder, material: Material, xs: number[], z0: number, z1: number, y: number, thickness: number, voids: Void[] = [], put: Put = {}) {
  for (let i = 0; i < xs.length - 1; i++) {
    const xa = xs[i]
    const xb = xs[i + 1]
    let spans: [number, number][] = [[z0, z1]]
    for (const v of voids) {
      if (v.x0 > xa + 0.001 || v.x1 < xb - 0.001) continue
      spans = spans.flatMap(([a, c]) => {
        const left: [number, number][] = []
        if (v.z0 > a) left.push([a, Math.min(c, v.z0)])
        if (v.z1 < c) left.push([Math.max(a, v.z1), c])
        return left.filter(([p, q]) => q - p > 0.02)
      })
    }
    for (const [a, c] of spans) b.box(material, xb - xa, thickness, c - a, (xa + xb) / 2, y, (a + c) / 2, put)
  }
}

// ── People ─────────────────────────────────────────────────────────────

const VESTS = ['#E9E32B', '#F27B1B'] as const
const HELMETS = ['#F4F4F2', '#F2C230', '#F4F4F2'] as const

/** Someone at work, 1.75 m tall: what gives the site its size. */
export function worker(b: Builder, x: number, y: number, z: number, rot = 0, who = 0) {
  b.box(sm('#2B3A55', { rough: 0.9 }), 0.32, 0.86, 0.22, x, y, z, { rot })
  b.box(sm(VESTS[who % 2], { rough: 0.8 }), 0.44, 0.6, 0.26, x, y + 0.86, z, { rot })
  b.box(sm('#D7A681', { rough: 0.8 }), 0.2, 0.2, 0.2, x, y + 1.47, z, { rot, cast: false })
  b.box(sm(HELMETS[who % 3], { rough: 0.5 }), 0.27, 0.11, 0.3, x, y + 1.64, z, { rot, cast: false })
}

// ── Machines ───────────────────────────────────────────────────────────

const YELLOW = () => sm('#F2B21F', { rough: 0.5, metal: 0.1 })
const RUBBER = () => sm('#1E2023', { rough: 0.9 })
const IRON = () => sm('#3A3E44', { rough: 0.6, metal: 0.4 })
const CAB = () => sm('#22303B', { rough: 0.06, metal: 0.7 })

export interface Excavator {
  root: Group
  /** The upper part, turning on its tracks. */
  house: Group
  boom: Group
  stick: Group
  bucket: Group
}

/** A tracked excavator facing +x: its house turns, its boom, stick and bucket fold. */
export function excavator(): Excavator {
  const yellow = YELLOW()
  const lower = new Builder()
  for (const z of [-1.05, 1.05]) lower.box(RUBBER(), 3.6, 0.72, 0.62, 0, 0, z)
  lower.box(IRON(), 1.7, 0.3, 1.6, 0, 0.5, 0)
  const house = new Group()
  const upper = new Builder()
  upper.box(yellow, 3.1, 1.15, 2.3, -0.5, 0.8, 0)
  upper.box(IRON(), 0.9, 0.95, 2.34, -1.8, 0.86, 0)
  upper.box(yellow, 1.15, 1.25, 1.0, 0.75, 1.95, 0.62)
  upper.box(CAB(), 1.19, 0.85, 0.92, 0.77, 2.25, 0.62, { cast: false })
  house.add(upper.build())
  const boom = new Group()
  boom.position.set(0.9, 1.75, -0.35)
  boom.add(box(4.6, 0.44, 0.44, 2.3, -0.22, 0, yellow))
  const stick = new Group()
  stick.position.set(4.6, 0, 0)
  stick.add(box(2.7, 0.34, 0.34, 1.35, -0.17, 0, yellow))
  const bucket = new Group()
  bucket.position.set(2.7, 0, 0)
  bucket.add(box(0.95, 0.75, 1.05, 0.25, -0.75, 0, IRON()))
  stick.add(bucket)
  boom.add(stick)
  house.add(boom)
  return { root: group(lower.build(), house), house, boom, stick, bucket }
}

function chassis(b: Builder, length: number, axles: number[]) {
  b.box(IRON(), length, 0.3, 2.2, 0, 0.62, 0)
  for (const x of axles) for (const z of [0.7, -1.12]) b.put(unitCylinder, RUBBER(), 1.04, 0.42, 1.04, x, 0.52, z, { rx: Math.PI / 2 })
  // The cab, at the front (+x).
  const front = length / 2
  b.box(sm('#F4F4F2', { rough: 0.45, metal: 0.2 }), 2.1, 2.1, 2.4, front - 1.05, 0.92, 0)
  b.box(CAB(), 0.08, 0.95, 2.1, front + 0.02, 1.85, 0, { cast: false })
  b.box(CAB(), 1.2, 0.8, 2.44, front - 0.9, 1.95, 0, { cast: false })
}

export interface Tipper {
  root: Group
  /** The earth in its box. */
  load: Mesh
}

/** A tipper lorry facing +x, for the earth that leaves the site. */
export function tipper(): Tipper {
  const b = new Builder()
  const paint = sm('#D9662B', { rough: 0.6 })
  chassis(b, 7.4, [-2.7, -1.4, 2.5])
  b.box(paint, 4.9, 0.14, 2.4, -1.15, 0.95, 0)
  for (const z of [-1.14, 1.14]) b.box(paint, 4.9, 1.15, 0.12, -1.15, 1.05, z)
  b.box(paint, 0.12, 1.4, 2.4, 1.3, 1.05, 0)
  b.box(paint, 0.12, 1.15, 2.4, -3.6, 1.05, 0)
  const load = box(4.6, 1.2, 2.1, -1.15, 1.1, 0, ss('earth'), { cast: false })
  return { root: group(b.build(), load), load }
}

export interface Pump {
  root: Group
  /** Where the concrete comes out (in the site's own space), or null when nothing is being poured. */
  to(point: Point | null): void
}

/** A concrete mixer standing at `at`, facing +x, with the pump's boom from its back to wherever the concrete goes. */
export function pumpTruck(at: Point): Pump {
  const b = new Builder()
  const white = sm('#ECEDEA', { rough: 0.5 })
  chassis(b, 7.6, [-2.8, -1.5, 2.6])
  // The drum, tilted on the chassis, and its band.
  b.put(unitCylinder, white, 2.3, 4.3, 2.3, 0.75, 1.75, 0, { rz: 1.32 })
  b.put(unitCylinder, sm('#C8102E', { rough: 0.5 }), 2.36, 0.5, 2.36, -0.9, 2.17, 0, { rz: 1.32 })
  b.box(IRON(), 0.7, 1.2, 1.2, -3.3, 0.95, 0)
  const truck = b.build()
  truck.position.set(at[0], at[1], at[2])
  // The boom: up from the back, over the works, down to the pour.
  const steel = sm('#D9DDE2', { rough: 0.4, metal: 0.5 })
  const lower = bar(steel, 0.26)
  const upper = bar(steel, 0.22)
  const hose = bar(sm('#2A2D31', { rough: 0.8 }), 0.17, false)
  const root = group(truck, lower, upper, hose)
  const foot: Point = [at[0] - 3.4, at[1] + 2.1, at[2]]
  return {
    root,
    to(point) {
      root.visible = point !== null
      if (!point) return
      const top: Point = [point[0], point[1] + 1.3, point[2]]
      const apex: Point = [(foot[0] + top[0]) / 2, Math.max(foot[1], top[1]) + 5.5, (foot[2] + top[2]) / 2]
      aim(lower, foot, apex)
      aim(upper, apex, top)
      aim(hose, top, point)
    },
  }
}

export interface TowerCrane {
  root: Group
  /** The mast, bar by bar from the ground. */
  mast: Group
  /** Everything that turns: the jib, the counter-jib, the cab. */
  head: Group
  trolley: Group
  cable: Mesh
  hook: Group
}

/** A tower crane of `height` metres under its jib, standing on (0, 0, 0), its mast `width` wide. */
export function towerCrane(height: number, reach: number, width = 1.2): TowerCrane {
  const yellow = sm('#F2B632', { rough: 0.45, metal: 0.2 })
  const h = width / 2
  const step = 3
  const mast = new Builder()
  mast.box(ss('concrete'), 2.6, 0.3, width + 0.1, 0, -0.2, 0)
  for (let y = 0.1; y < height - 0.01; y += step) {
    const top = Math.min(height, y + step)
    for (const [x, z] of [[-h, -h], [h, -h], [h, h], [-h, h]] as const) rod(mast, yellow, [x, y, z], [x, top, z], 0.13)
    // A brace on each face, leaning one way and then the other.
    const flip = Math.round((y - 0.1) / step) % 2 === 0
    const faces: [Point, Point][] = [
      [[-h, y, h], [h, top, h]],
      [[h, y, -h], [-h, top, -h]],
      [[h, y, h], [h, top, -h]],
      [[-h, y, -h], [-h, top, h]],
    ]
    for (const [p, q] of faces) rod(mast, yellow, flip ? p : [p[0], top, p[2]], flip ? q : [q[0], y, q[2]], 0.07, false)
    const ring: [Point, Point][] = [
      [[-h, top, -h], [h, top, -h]],
      [[h, top, -h], [h, top, h]],
      [[h, top, h], [-h, top, h]],
      [[-h, top, h], [-h, top, -h]],
    ]
    for (const [p, q] of ring) rod(mast, yellow, p, q, 0.07, false)
  }
  const head = new Group()
  head.position.y = height
  const b = new Builder()
  b.put(unitCylinder, IRON(), 1.7, 0.5, 1.7, 0, 0, 0)
  // The jib: two chords below, one above, braces between them.
  const jw = 0.5
  const jh = 1.1
  const y0 = 0.9
  for (const z of [-jw, jw]) rod(b, yellow, [0, y0, z], [reach, y0, z], 0.12)
  rod(b, yellow, [-0.4, y0 + jh, 0], [reach - 1.2, y0 + jh, 0], 0.12)
  for (let x = 0; x < reach - 1.5; x += 1.5) {
    for (const z of [-jw, jw]) {
      rod(b, yellow, [x, y0, z], [x + 0.75, y0 + jh, 0], 0.06, false)
      rod(b, yellow, [x + 0.75, y0 + jh, 0], [x + 1.5, y0, z], 0.06, false)
    }
    rod(b, yellow, [x, y0, -jw], [x, y0, jw], 0.06, false)
  }
  // The counter-jib, its ballast, the tower top and the ties.
  const back = -reach * 0.3
  b.box(yellow, -back, 0.22, 1.2, back / 2, y0, 0)
  for (let k = 0; k < 3; k++) b.box(ss('concrete', { tint: '#D9D9D5' }), 0.75, 1.6, 1.5, back + 0.6 + k * 0.85, y0 - 1.5, 0)
  const tip: Point = [0, y0 + 5.2, 0]
  for (const z of [-jw, jw]) rod(b, yellow, [0.5, y0, z], tip, 0.12)
  rod(b, yellow, [-0.9, y0, 0], tip, 0.12)
  for (const x of [reach * 0.42, reach * 0.8]) rod(b, IRON(), tip, [x, y0 + jh, 0], 0.05, false)
  rod(b, IRON(), tip, [back + 0.3, y0 + 0.25, 0], 0.05, false)
  // The cab, under the jib's root.
  b.box(sm('#F4F4F2', { rough: 0.5 }), 1.3, 1.7, 1.3, 1.25, y0 - 1.9, 0.95)
  b.box(CAB(), 1.34, 0.9, 1.2, 1.3, y0 - 1.35, 1.0, { cast: false })
  head.add(b.build())
  const trolley = new Group()
  trolley.position.set(reach * 0.6, y0 - 0.2, 0)
  trolley.add(box(1.1, 0.25, 1.1, 0, -0.1, 0, IRON()))
  const cable = box(0.05, 1, 0.05, 0, -1, 0, RUBBER(), { cast: false })
  trolley.add(cable)
  const hook = new Group()
  hook.add(box(0.5, 0.6, 0.3, 0, -0.6, 0, yellow))
  hook.add(box(0.12, 0.5, 0.12, 0, -1.1, 0, IRON()))
  trolley.add(hook)
  head.add(trolley)
  const mastGroup = mast.build()
  return { root: group(mastGroup, head), mast: mastGroup, head, trolley, cable, hook }
}

/** How far the hook hangs under the trolley. */
export function hang(crane: TowerCrane, length: number) {
  crane.cable.scale.y = length
  crane.cable.position.y = -0.1 - length
  crane.hook.position.y = -0.1 - length
}
