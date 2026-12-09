import type { Material } from 'three'
import { CARLIFT, CH, CT, CX, GROUND, PD, PLATE, SD, ST, SW, SX, TOP, WALK } from './bankGrid'
import type { Builder } from './kit'
import { rod, slope, type Point } from './siteKit'

/**
 * What the bank's finished model in the town (places.ts) and the end of its
 * works (bankTower.ts, bankFitout.ts) both show, drawn once: the building the
 * town has is the one the works leave. Each part takes the builder it is laid
 * with and what it is made of: the town's materials, or the works' own.
 */

/** A ring of four runs, `t` thick, their outer faces `x` and `z` either side of its middle (`cx`, on the building's axis). */
export function ring(b: Builder, material: Material, y: number, h: number, x: number, z: number, t: number, put: { cast?: boolean } = {}, cx = 0) {
  for (const s of [-1, 1]) b.box(material, 2 * x, h, t, cx, y, s * (z - t / 2), put)
  for (const s of [-1, 1]) b.box(material, t, h, 2 * (z - t), cx + s * (x - t / 2), y, 0, put)
}

/** A line through a few points: a pipe, a cable, a duct. */
export function run(b: Builder, material: Material, points: Point[], thickness: number) {
  for (let i = 0; i < points.length - 1; i++) rod(b, material, points[i], points[i + 1], thickness, false)
}

// ── The sky lobby ──────────────────────────────────────────────────────

/** The sky lobby stands back from the plate's edge behind its terrace. */
export const BACK = 1.2

/**
 * The sky lobby's terrace, from its `floor` to the storey over it (`top`):
 * what carries that storey, clad in aluminium; the terrace's rail of glass;
 * and the floor that sails over it, its steel behind a band and a soffit.
 */
export function skyLobby(b: Builder, alu: Material, railGlass: Material, floor: number, top: number) {
  const flat = { cast: false }
  for (const [x, z] of [[-9, 7], [-9, -7], [5, 7], [5, -7], [-9, 0], [-2, 7], [-2, -7]] as const) b.box(alu, 0.5, ST, 0.5, x, floor, z)
  for (const z of [PLATE.z1 - 0.2, PLATE.z0 + 0.2]) b.box(railGlass, SW - 0.4, 1.1, 0.04, SX, floor, z, flat)
  b.box(railGlass, 0.04, 1.1, SD - 0.4, PLATE.x0 + 0.2, floor, 0, flat)
  const drop = 0.85
  for (const z of [PLATE.z1 - 0.035, PLATE.z0 + 0.035]) b.box(alu, SW, drop, 0.07, SX, top - drop, z, flat)
  b.box(alu, 0.07, drop, SD - 0.14, PLATE.x0 + 0.035, top - drop, 0, flat)
  ring(b, alu, top - drop, 0.04, SW / 2, SD / 2, BACK + 0.2, flat, SX)
}

// ── The tower's roof ───────────────────────────────────────────────────

/** The posts of the screen round the tower's roof, on its kerb. */
export function crownPosts(b: Builder, steel: Material) {
  const flat = { cast: false }
  const y = TOP + 0.3
  const h = CH - 0.3
  for (let k = 0; k <= 10; k++) {
    for (const z of [PLATE.z0 + 0.3, PLATE.z1 - 0.3]) b.box(steel, 0.1, h, 0.1, PLATE.x0 + 0.3 + k * 1.47, y, z, flat)
    if (k > 0 && k < 10) b.box(steel, 0.1, h, 0.1, PLATE.x0 + 0.3, y, PLATE.z0 + 0.3 + k * 1.44, flat)
  }
}

/** Where the machines stand on the tower's roof. */
export const MACHINES: [number, number][] = [[SX - 4, -3.5], [SX - 4, 1], [SX + 0.5, -3.5]]

/** One of them: its casing, its louvres and its two fans. */
export function machine(b: Builder, unit: Material, louvre: Material, steel: Material, x: number, z: number) {
  b.box(unit, 3.4, 1.7, 2.6, x, TOP + 0.3, z)
  b.box(louvre, 3.42, 1.1, 2.62, x, TOP + 0.6, z, { cast: false })
  for (const dx of [-0.8, 0.8]) b.cyl(steel, 1.5, 0.25, x + dx, TOP + 2, z, { cast: false })
}

/** The one on the core's roof. */
export function coreMachine(b: Builder, unit: Material) {
  b.box(unit, 2.6, 1.4, 4, CX, CT + 0.3, -3)
}

/** Where their flow and return go down the core, how high they run on the roof, and the two of them: how far the second lies off the first, how thick each is. */
export const FLOW: [number, number] = [7.6, 4.9]
export const LOOP_Y = TOP + 0.5
export const LOOP = { hot: [0, 0.11], cold: [0.22, 0.09] } as const

/** One of the two on the roof: from each machine to the header, and along the roof to where it goes down. */
export function roofLoop(b: Builder, pipe: Material, [dz, t]: readonly [number, number]) {
  const hx = SX - 1.9
  run(b, pipe, [[MACHINES[0][0] + 1.7, LOOP_Y, MACHINES[0][1] + dz], [hx + dz, LOOP_Y, MACHINES[0][1] + dz]], t)
  run(b, pipe, [[MACHINES[1][0] + 1.7, LOOP_Y, MACHINES[1][1] + dz], [hx + dz, LOOP_Y, MACHINES[1][1] + dz]], t)
  run(b, pipe, [[MACHINES[2][0] - 1.7, LOOP_Y, MACHINES[2][1] + dz], [hx + dz, LOOP_Y, MACHINES[2][1] + dz]], t)
  run(b, pipe, [[hx + dz, LOOP_Y, MACHINES[0][1] + dz], [hx + dz, LOOP_Y, FLOW[1] - dz], [FLOW[0] + dz * 1.4, LOOP_Y, FLOW[1] - dz]], t)
}

/** The cradle that cleans the glass: the machine on the roof, its mast, and the arm that reaches over the screen on the avenue's side. */
export function cradle(b: Builder, steel: Material) {
  const x = SX + 3.5
  b.box(steel, 1.6, 1.1, 1.6, x, TOP + 0.2, 3.6)
  b.box(steel, 0.36, 1.3, 0.36, x, TOP + 1.3, 3.6, { cast: false })
  b.box(steel, 0.22, 0.22, 5.6, x, TOP + 2.5, 6.2, { rx: -0.12, cast: false })
}

// ── The core's roof ────────────────────────────────────────────────────

/** Photovoltaic panels on the core's roof, tilted to the south, clear of what stands on it. */
export function pvPanels(b: Builder, panel: Material, steel: Material) {
  const y = CT + 0.08
  for (const z of [-6.7, 0.2, 2.4, 6.7]) {
    for (const x of [CX - 1.6, CX, CX + 1.6]) {
      b.box(panel, 1, 0.04, 2, x, y + 0.38, z, { rz: 0.32 })
      for (const dz of [-0.8, 0.8]) {
        b.box(steel, 0.05, 0.52, 0.05, x + 0.42, y, z + dz, { cast: false })
        b.box(steel, 0.05, 0.22, 0.05, x - 0.42, y, z + dz, { cast: false })
      }
    }
  }
}

/** The garage's air goes up the core in a shaft of its own, and out over its roof: where, and the cowl it ends in. */
export const SHAFT: [number, number] = [9.2, 4.6]
export function cowl(b: Builder, duct: Material) {
  b.box(duct, 0.95, 0.45, 0.7, SHAFT[0], CT + 0.3, SHAFT[1], { cast: false })
}

// ── On the street ──────────────────────────────────────────────────────

/** The car lift's door on the back street: how tall it is. */
export const DOOR = 2.7

/** That door, a shutter, and the ramp from the road up to it. */
export function carDoor(b: Builder, shutter: Material, bar: Material, ramp: Material) {
  const flat = { cast: false }
  const x = (CARLIFT.x0 + CARLIFT.x1) / 2
  const street = -(PD - 1.4) / 2
  b.box(shutter, 2.92, DOOR, 0.06, x, GROUND, street, flat)
  for (let k = 1; k < 6; k++) b.box(bar, 2.92, 0.03, 0.08, x, GROUND + (DOOR * k) / 6, street, flat)
  slope(b, ramp, x, 3.4, [-(PD / 2 + 2.3), WALK], [-(PD / 2 + 0.43), GROUND], 0.08)
}

/** Where the supply comes in from the avenue, and where each of the building's connections crosses the forecourt to it, along x: telecoms, electricity, water, the sewer. */
export const INTAKE = 1.9
export const CONNECTIONS = { fibre: 0.9, cable: INTAKE, cold: 3, drain: 4.8 }
/** The avenue's kerb, in the bank's own space. */
export const AVENUE = 17.3

/** Their covers, in the paving by the kerb. */
export function covers(b: Builder, material: Material) {
  for (const x of Object.values(CONNECTIONS)) b.box(material, 0.62, 0.02, 0.62, x, WALK + 0.052, AVENUE - 0.45, { cast: false })
}
