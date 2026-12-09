import { Group, IcosahedronGeometry, type Material, type Object3D } from 'three'
import { B1, B2, CARLIFT, COLUMNS, CORE, CT, GROUND, INNER, LIFTS, LIFT_FRONT, MEZZ, OFFICE, PD, PLATE, SLAB, STOREYS, TOP, WALK, type Level } from './bankGrid'
import { AVENUE, carDoor, CONNECTIONS, coreMachine, covers, cowl, FLOW, INTAKE, LOOP, LOOP_Y, machine, MACHINES, pvPanels, roofLoop, run, SHAFT } from './bankParts'
import { BELOW_XS, CORE_VOID, wallX, wallZ, type BankWorks, type Spec } from './bankWorks'
import { box, Builder, clamp01, easeInOutCubic, easeOutCubic, group, inOrder, popping, type Reveal } from './kit'
import { layStrips, pop, rod, sm, ss, tag, together, type Point } from './siteKit'

/**
 * What goes into the bank's tower once it is closed, and what goes round it:
 * the installations, each a film of its own and each its colour; an office
 * floor fitted out; the garage; the forecourt on the avenue. Films like the
 * works' (bankWorks.ts, bankTower.ts).
 *
 * What the course names is tagged with its term; what it does not (the car
 * lift, the tanks, the desks) is drawn and left unnamed.
 */

/** A riser through these levels, a length between each two: it is seen going up floor by floor. */
function riser(b: Builder, material: Material, x: number, z: number, levels: number[], thickness: number) {
  for (let i = 0; i < levels.length - 1; i++) rod(b, material, [x, levels[i], z], [x, levels[i + 1], z], thickness, false)
}

/** A flat disc, lying: a detector, a fan. Stood up with a turn about x. */
const disc = new IcosahedronGeometry(0.5, 2).scale(1, 1, 0.12)

/** The floors one walks on from the street up, and all of them. */
const UPPER = STOREYS.map((s) => s.floor)
const WALKED = [GROUND, MEZZ, ...UPPER]
const LEVELS = [B2, B1, ...WALKED]
/** Under the street's floor, where the garage's runs hang. */
const HUNG = GROUND - SLAB
/** Under a storey's beams: the top of what hangs from them. */
const under = (top: number) => top - 0.8

// ── Water and drainage ─────────────────────────────────────────────────

/** Where the risers go up, in their cell of the core. */
const WATER: [number, number] = [6.6, 3.2]
const STACK: [number, number] = [9.6, 1.6]

/**
 * Water: the tank and its pumps on the plant level, the riser up the core and
 * a branch to each floor's toilets. Drainage: the stack they fall to, and the
 * collector hung under the street's floor, falling to the avenue.
 */
export function water(w: BankWorks): Spec {
  const { m } = w
  const flat = { cast: false }
  const waste = new Builder()
  const fall = HUNG - 0.35
  riser(waste, m.drain, STACK[0], STACK[1], [fall, ...WALKED, TOP], 0.16)
  // Each floor's branch hangs under it, falling to the stack.
  for (const y of WALKED) run(waste, m.drain, [[8.2, y - 0.34, 0.5], [STACK[0], y - 0.44, STACK[1]]], 0.09)
  run(waste, m.drain, [[STACK[0], fall, STACK[1]], [4.8, fall - 0.08, STACK[1]], [4.8, fall - 0.3, INNER.z1 + 0.6]], 0.2)
  const drains = tag(waste.build(), 'water')

  const supply = new Builder()
  supply.box(sm('#9DB9CC', { rough: 0.5 }), 2.2, 1.7, 2, 2.4, B2, WATER[1], flat)
  for (const z of [WATER[1] - 0.5, WATER[1] + 0.5]) supply.box(m.cold, 0.5, 0.55, 0.4, 4.2, B2, z, flat)
  run(supply, m.cold, [[4.2, B2 + 0.55, WATER[1]], [4.2, B2 + 1.9, WATER[1]], [WATER[0], B2 + 1.9, WATER[1]]], 0.12)
  riser(supply, m.cold, WATER[0], WATER[1], [B2 + 1.9, B1, ...WALKED, TOP - 0.5], 0.12)
  for (const y of WALKED) run(supply, m.cold, [[WATER[0], y + 0.5, WATER[1]], [WATER[0], y + 0.5, 1.9], [9.1, y + 0.5, 1.9]], 0.07)
  const pipes = tag(supply.build(), 'water')

  return {
    root: group(drains, pipes),
    duration: 4.5,
    lead: 0.95,
    stage: 'installations',
    captions: [{ at: 0, key: 'water' }],
    tracks: [
      { from: 0, to: 0.5, show: inOrder(drains) },
      { from: 0.45, to: 1, show: inOrder(pipes) },
    ],
  }
}

// ── Heating, cooling, air ──────────────────────────────────────────────

/**
 * The machines on the roof (air to water), the pipes down the core, and on
 * every storey what they feed: a unit by the core, its ducts under the beams
 * and the outlets in them.
 */
export function climate(w: BankWorks): Spec {
  const { m } = w
  const flat = { cast: false }
  const louvre = ss('louvre')
  const plant = new Builder()
  for (const [x, z] of MACHINES) machine(plant, m.unit, louvre, m.steel, x, z)
  coreMachine(plant, m.unit)
  const machines = tag(plant.build(), 'aerothermal')

  // Flow and return: from each machine to the header, along the roof to the core, and down it.
  const loop = new Builder()
  for (const [pipe, at] of [[m.hot, LOOP.hot], [m.cold, LOOP.cold]] as const) {
    roofLoop(loop, pipe, at)
    riser(loop, pipe, FLOW[0] + at[0] * 1.4, FLOW[1] - at[0], [LOOP_Y, ...[...UPPER].reverse(), GROUND + 3.2], at[1])
  }
  const pipes = tag(loop.build(), 'climate')

  const air = new Builder()
  for (const s of STOREYS) {
    const top = under(s.top)
    // The storey's unit, by the core, and the pipes that reach it.
    air.box(m.unit, 1, 0.5, 1.4, 4.4, top - 0.5, 5.2, flat)
    run(air, m.hot, [[FLOW[0], top - 0.2, FLOW[1]], [4.9, top - 0.2, FLOW[1]]], 0.08)
    // Its duct along the core, the three that cross the floor, and the outlets under them.
    air.box(m.duct, 0.5, 0.3, 10.9, 4.4, top - 0.3, -0.95, flat)
    for (const z of [-4.7, 0, 3.6]) {
      air.box(m.duct, 12.85, 0.25, 0.35, -2.275, top - 0.28, z, flat)
      for (const x of [-7, -3.5, 0.5]) air.box(m.dark, 0.5, 0.04, 0.5, x, top - 0.32, z, flat)
    }
  }
  const ducts = tag(air.build(), 'climate')

  return {
    root: group(machines, pipes, ducts),
    duration: 5.5,
    lead: 0.95,
    stage: 'installations',
    captions: [{ at: 0, key: 'aerothermal' }, { at: 0.28, key: 'climate' }],
    tracks: [
      { from: 0, to: 0.26, show: popping(machines, 0.5, 2) },
      { from: 0.28, to: 0.55, show: inOrder(pipes) },
      { from: 0.5, to: 1, show: inOrder(ducts) },
    ],
  }
}

// ── Electricity ────────────────────────────────────────────────────────

/** Where the supply's riser goes up. */
const POWER: [number, number] = [9.6, 3.8]
/**
 * The meter room: on the first basement, where the supply comes in, a bay of
 * the garage's east row walled off, its door on the way on foot to the lifts.
 */
export const METER_ROOM = { x0: 1, x1: 4.1, z0: 5.9, t: 0.12, door: [7.5, 0.9] as [number, number] }
/** Under the garage's ducts and the sewer's collector: where the cables leave that room for the core. */
const TRAY = HUNG - 0.71

/**
 * Electricity: the line that comes in from the street, the room where it is
 * metered, the lines that leave it for the riser up the core, a board on
 * every storey and the trays that leave it. And the earthing: from the ring
 * cast into the foundation, up the wall to the bar in that room, and on up
 * beside the riser. The room's walls take the lid of the garage's plan
 * (`cut`): the room is seen on it, its cabinets facing the avenue.
 */
export function power(w: BankWorks, cut: number): Spec {
  const { m } = w
  const flat = { cast: false }
  const { x0, x1, z0, t } = METER_ROOM
  /** The face the cabinets stand against, and the line they stand on. */
  const back = z0 + t / 2
  const row = back + 0.27
  const cabinets = [2.05, 2.8, 3.55]
  const top = B1 + 1.9
  /** The line general comes in under the plan's cut: it is seen crossing the room. */
  const high = cut - 0.16
  const feed = new Builder()
  run(feed, m.cable, [[INTAKE, high, INNER.z1 + 0.6], [INTAKE, high, row], [INTAKE, top, row]], 0.14)
  const mainLine = tag(feed.build(), 'main_line')

  const walls = new Builder()
  const h = HUNG - B1
  wallX(walls, m.below, z0, t, x0 - t / 2, x1 + t / 2, B1, h, [], cut)
  wallZ(walls, m.below, x0, t, back, INNER.z1, B1, h, [], cut)
  wallZ(walls, m.below, x1, t, back, INNER.z1, B1, h, [METER_ROOM.door], cut)
  const room = walls.build()
  const cased = new Builder()
  for (const x of cabinets) {
    cased.box(m.cabinet, 0.7, 1.9, 0.5, x, B1, row)
    // Its meters, behind their window.
    for (const y of [0.55, 1.15]) cased.box(m.dark, 0.52, 0.42, 0.02, x, B1 + y, row + 0.26, flat)
  }
  const meters = tag(cased.build(), 'meters')

  const wires = new Builder()
  const last = cabinets[cabinets.length - 1]
  run(wires, m.cable, [[last, top, row], [last, TRAY, row], [4.4, TRAY, row], [4.4, TRAY, POWER[1]], [POWER[0], TRAY, POWER[1]]], 0.12)
  riser(wires, m.cable, POWER[0], POWER[1], [TRAY, ...WALKED, TOP - 0.4], 0.14)
  for (const s of STOREYS) {
    // The storey's board, on the core's wall, and its trays under everything else that hangs.
    wires.box(m.cabinet, 0.16, 0.9, 0.6, CORE.x0 - 0.08, s.floor + 1.1, 5.1, flat)
    const y = under(s.top) - 0.36
    wires.box(m.cable, CORE.x0 - PLATE.x0 - 1, 0.05, 0.25, (CORE.x0 + PLATE.x0 + 1) / 2, y, 6.2, flat)
    wires.box(m.cable, 0.25, 0.05, 12.2, -5.5, y, -0.1, flat)
  }
  const boards = tag(wires.build(), 'electricity')

  // The earthing: up the wall from the foundation, along the room's skirting to its bar, and from the bar to the riser.
  const bare = new Builder()
  const foot = INNER.z1 - 0.06
  const skirting = B1 + 0.07
  const side = x0 + t / 2 + 0.07
  const bar: Point = [side + 0.24, B1 + 1.25, back + 0.04]
  const below = TRAY - 0.16
  run(bare, m.copper, [[side, B2 + 0.04, foot], [side, skirting, foot], [side, skirting, bar[2]], [side, bar[1], bar[2]]], 0.08)
  bare.box(m.copper, 0.48, 0.14, 0.05, bar[0], bar[1], bar[2], flat)
  run(bare, m.copper, [[side, bar[1] + 0.14, bar[2]], [side, below, bar[2]], [side, below, 5.5], [4.25, below, 5.5], [4.25, below, 4.1], [9.95, below, 4.1]], 0.06)
  riser(bare, m.copper, 9.95, 4.1, [below, ...WALKED, TOP - 0.4], 0.06)
  const earthing = tag(bare.build(), 'earthing')

  return {
    root: group(mainLine, room, meters, boards, earthing),
    duration: 6.5,
    lead: 0.95,
    stage: 'installations',
    captions: [{ at: 0, key: 'main_line' }, { at: 0.18, key: 'meters' }, { at: 0.34, key: 'electricity' }, { at: 0.78, key: 'earthing' }],
    tracks: [
      { from: 0, to: 0.06, show: inOrder(room) },
      { from: 0.04, to: 0.18, show: inOrder(mainLine) },
      { from: 0.18, to: 0.34, show: popping(meters, 0.5, 1) },
      { from: 0.34, to: 0.78, show: inOrder(boards) },
      { from: 0.78, to: 1, show: inOrder(earthing) },
    ],
  }
}

// ── Fire ───────────────────────────────────────────────────────────────

/** Where the wet riser goes up: outside the core, by the stair's door. */
const WET: [number, number] = [CORE.x0 - 0.18, -5.2]
/**
 * Protection against fire: the tank and its pump, the riser, a hose reel on
 * every floor and an extinguisher by each stair; in the garage, the ducts that
 * draw its air out, up the core to the roof, and the detectors of CO.
 * `plan` is told when the building is cut open, and at which floor: the
 * garage's plan shows what hangs over it, the plant's under it does not.
 */
export function fire(w: BankWorks): Spec & { plan(open: boolean, level: Level): void } {
  const { m } = w
  const flat = { cast: false }
  const wet = new Builder()
  wet.box(m.duct, 2.6, 1.8, 1.8, 2.4, B2, -2.2, flat)
  wet.box(m.fire, 0.8, 0.7, 0.5, 4.3, B2, -2.2, flat)
  run(wet, m.fire, [[4.3, B2 + 0.7, -2.2], [4.3, B2 + 2.2, -2.2], [WET[0], B2 + 2.2, -2.2], [WET[0], B2 + 2.2, WET[1]]], 0.1)
  riser(wet, m.fire, WET[0], WET[1], [B2 + 2.2, B1, ...WALKED, TOP - 0.6], 0.1)
  const main = tag(wet.build(), 'fire')

  const reels = new Builder()
  for (const y of [B1, ...WALKED]) reels.box(m.fire, 0.2, 0.7, 0.6, CORE.x0 - 0.12, y + 0.9, -4.7, flat)
  const bie = tag(reels.build(), 'bie')

  const reds = new Builder()
  for (const y of LEVELS) for (const z of [-5.75, 5.75]) reds.cyl(m.fire, 0.16, 0.5, CORE.x0 - 0.12, y + 0.85, z, flat)
  for (const c of COLUMNS) reds.cyl(m.fire, 0.16, 0.5, c.x + 0.5, B1 + 0.85, c.z, flat)
  const extinguishers = tag(reds.build(), 'extinguishers')

  // The garage's extraction: a duct over each row of cars, the one that joins them, the fan, and the shaft up the core.
  // What hangs from the garage's ceiling is over the cut of its plan: it is left whole, in materials of its own, and drawn faint on that plan.
  const faint = [m.duct, m.dark, m.unit].map((material) => {
    const one = material.clone()
    one.transparent = true
    return one
  })
  const [duct, grille, fan] = faint
  const hung = new Builder()
  const dy = HUNG - 0.5
  hung.box(duct, 14.4, 0.4, 0.7, -2.6, dy, SHAFT[1], flat)
  hung.box(duct, 8.8, 0.4, 0.7, 0.2, dy, -4.6, flat)
  for (const x of [-8.5, -5.5, -2.5, 0.5, 3.5]) hung.box(grille, 0.9, 0.04, 0.5, x, dy - 0.04, SHAFT[1], flat)
  for (const x of [-2.5, 0.5, 3.5]) hung.box(grille, 0.9, 0.04, 0.5, x, dy - 0.04, -4.6, flat)
  hung.box(duct, 0.7, 0.4, 9.9, 4.95, dy, 0, flat)
  hung.box(fan, 1.1, 0.8, 1.2, 4.95, dy - 0.2, 0, flat)
  hung.box(duct, SHAFT[0] - 5.3 + 0.35, 0.4, 0.7, (SHAFT[0] + 0.35 + 5.3) / 2, dy, SHAFT[1], flat)
  const ducts = tag(hung.build(), 'garage_extraction')
  const up = new Builder()
  const stops = [dy, ...WALKED, TOP, CT + 0.3]
  for (let i = 0; i < stops.length - 1; i++) up.box(m.duct, 0.7, stops[i + 1] - stops[i], 0.5, SHAFT[0], stops[i], SHAFT[1], flat)
  cowl(up, m.duct)
  const stack = tag(up.build(), 'garage_extraction')

  const noses = new Builder()
  const white = sm('#F6F6F2', { rough: 0.5 })
  for (const [x, z] of [[-8.6, 2.2], [-3.4, 0], [1.6, 2.2], [-8.6, -2], [1.6, -2.2], [-3.4, 6.8], [1.6, -6.8]] as const) noses.put(disc, white, 0.36, 0.36, 0.36, x, HUNG - 0.05, z, { rx: Math.PI / 2, cast: false })
  const detectors = tag(noses.build(), 'co_detection')
  const overhead = group(ducts, detectors)
  overhead.traverse((o) => {
    o.userData.whole = true
  })

  return {
    root: group(main, bie, extinguishers, overhead, stack),
    duration: 7.5,
    lead: 0.95,
    stage: 'installations',
    captions: [{ at: 0, key: 'fire' }, { at: 0.3, key: 'bie' }, { at: 0.44, key: 'extinguishers' }, { at: 0.58, key: 'garage_extraction' }, { at: 0.86, key: 'co_detection' }],
    tracks: [
      { from: 0, to: 0.3, show: inOrder(main) },
      { from: 0.3, to: 0.44, show: inOrder(bie) },
      { from: 0.44, to: 0.58, show: inOrder(extinguishers) },
      { from: 0.58, to: 0.76, show: inOrder(ducts) },
      { from: 0.74, to: 0.86, show: inOrder(stack) },
      { from: 0.86, to: 1, show: inOrder(detectors) },
    ],
    plan(open, level) {
      overhead.visible = !(open && level === 'plant')
      const ghost = open && level === 'garage'
      for (const one of faint) {
        one.opacity = ghost ? 0.5 : 1
        one.depthWrite = !ghost
      }
    },
  }
}

// ── The lifts ──────────────────────────────────────────────────────────

/** The road a lift's car takes: the floors it calls at, in turn. It waits at each. */
function calling(stops: number[], speed: number, wait: number): (seconds: number) => number {
  const legs = stops.map((from, i) => {
    const to = stops[(i + 1) % stops.length]
    return { from, to, time: 1.2 + Math.abs(to - from) / speed }
  })
  const whole = legs.reduce((sum, leg) => sum + leg.time + wait, 0)
  return (seconds) => {
    let t = seconds % whole
    for (const leg of legs) {
      if (t < leg.time + wait) return leg.from + (leg.to - leg.from) * easeInOutCubic(clamp01(t / leg.time))
      t -= leg.time + wait
    }
    return stops[0]
  }
}

/** A car seen from the side: its body, its cabin, its wheels. Facing +x, standing on y. */
function auto(b: Builder, m: BankWorks['m'], x: number, y: number, z: number, rot: number, tint: string) {
  const c = Math.cos(rot)
  const s = Math.sin(rot)
  b.box(m.car, 4.2, 0.62, 1.78, x, y + 0.28, z, { rot, tint })
  b.box(m.dark, 2.3, 0.5, 1.6, x - 0.25 * c, y + 0.9, z + 0.25 * s, { rot, cast: false })
  for (const [dx, dz] of [[1.35, 0.8], [1.35, -0.8], [-1.35, 0.8], [-1.35, -0.8]] as const) b.cyl(m.dark, 0.62, 0.22, x + dx * c + dz * s, y + 0.31, z - dx * s + dz * c, { rx: Math.PI / 2, rot, cast: false })
}

/** The middle of the car lift's shaft, and how big its platform is. */
const PLATFORM = { x: (CARLIFT.x0 + CARLIFT.x1) / 2, z: (-(PD - 1.4) / 2 + CARLIFT.z1 - 0.2) / 2, w: CARLIFT.x1 - CARLIFT.x0 - 0.5, d: CARLIFT.z1 - 0.2 + (PD - 1.4) / 2 - 0.2 }

/**
 * The lifts: in each shaft of the core its guides, a door on every floor, the
 * machine in the core's head and the car. And the car lift, the way down to
 * the garage: its platform on its rams, with a car on it.
 */
export function lifts(w: BankWorks, plantCut: number): Spec & { park(on: boolean): void } {
  const { m } = w
  const flat = { cast: false }
  const head = CT - 1.3
  const fixed = new Builder()
  const cars: { car: Group; rope: Object3D; road: (seconds: number) => number }[] = []
  LIFTS.forEach((shaft, i) => {
    const x = (shaft.x0 + shaft.x1) / 2
    const z = (shaft.z0 + shaft.z1) / 2
    for (const dz of [-0.92, 0.92]) riser(fixed, m.steel, x, z + dz, [B2 + 0.05, B1, ...WALKED, TOP, head], 0.07)
    for (const y of LEVELS) fixed.box(m.steel, 0.06, 2.1, 1.04, LIFT_FRONT, y + 0.02, z, flat)
    fixed.box(m.dark, 1.3, 0.6, 1, x, head, z, flat)
    const rope = box(0.05, 1, 0.05, 0, 2.3, 0, m.dark, { cast: false })
    const car = group(box(1.9, 2.3, 1.7, 0, 0, 0, m.steel, { cast: false }), box(0.04, 2.05, 0.92, -0.96, 0.05, 0, m.dark, { cast: false }), rope)
    car.position.set(x + 0.05, GROUND, z)
    const top = UPPER[UPPER.length - 1]
    const stops = i === 0 ? [GROUND, UPPER[3], UPPER[9], top, UPPER[6], B1] : [UPPER[11], UPPER[2], GROUND, B2, GROUND, UPPER[9]]
    cars.push({ car, rope, road: calling(stops, 7, 1.6) })
  })
  const guides = fixed.build()

  // The car lift: two rams under a platform, between the garage and the street.
  const rams = [-1.5, 1.5].map((dz) => box(0.3, 1, 0.3, PLATFORM.x, B2, PLATFORM.z + dz, m.steel, { cast: false }))
  // Cut by the plan of the plant, a ram shows its section.
  const sections = [-1.5, 1.5].map((dz) => box(0.296, 0.006, 0.296, PLATFORM.x, plantCut - 0.012, PLATFORM.z + dz, m.steel, { cast: false }))
  const deck = new Builder()
  deck.box(m.steel, PLATFORM.w, 0.16, PLATFORM.d, 0, -0.16, 0, flat)
  for (const dx of [-PLATFORM.w / 2 + 0.06, PLATFORM.w / 2 - 0.06]) deck.box(m.yellowLine, 0.12, 0.02, PLATFORM.d, dx, 0, 0, flat)
  const ride = new Builder()
  auto(ride, m, 0, 0, 0, Math.PI / 2, '#C4473A')
  const passenger = ride.build()
  const platform = group(deck.build(), passenger)
  platform.position.set(PLATFORM.x, B1, PLATFORM.z)
  const carLift = group(...rams, ...sections, platform)

  let clock = 0
  let parked = false
  const place = (seconds: number) => {
    for (const one of cars) {
      // Out of a plan's way: on the street's floor, over the plans below it and far under the office's.
      const y = parked ? GROUND : one.road(seconds)
      one.car.position.y = y
      one.rope.scale.y = Math.max(0.01, head - y - 2.3)
    }
    // The car lift: up with nobody, a car drives on at the street, down with it, and it drives off in the garage.
    const t = (seconds % 18) / 18
    const up = parked ? 0 : t < 0.1 ? 0 : t < 0.36 ? easeInOutCubic((t - 0.1) / 0.26) : t < 0.6 ? 1 : t < 0.86 ? 1 - easeInOutCubic((t - 0.6) / 0.26) : 0
    const y = B1 + (GROUND - B1) * up
    platform.position.y = y
    for (const ram of rams) ram.scale.y = Math.max(0.01, y - 0.16 - B2)
    passenger.visible = parked || (t > 0.46 && t < 0.95)
  }
  place(0)

  const moving = tag(group(...cars.map((c) => c.car)), 'lifts')
  return {
    root: group(tag(guides, 'lifts'), moving, carLift),
    duration: 4.5,
    lead: 0.95,
    stage: 'installations',
    captions: [{ at: 0, key: 'lifts' }],
    tracks: [
      { from: 0, to: 0.6, show: inOrder(guides) },
      { from: 0.6, to: 0.8, show: together(...cars.map((c) => pop(c.car))) },
      { from: 0.78, to: 1, show: pop(carLift) },
    ],
    tick(dt) {
      if (parked) return false
      clock += dt
      place(clock)
    },
    park(on) {
      if (on === parked) return
      parked = on
      place(on ? (clock = 0) : clock)
    },
  }
}

// ── The sun ────────────────────────────────────────────────────────────

/** Photovoltaic panels on the core's roof, tilted to the south, clear of what stands on it. */
export function solar(w: BankWorks): Group {
  const { m } = w
  const b = new Builder()
  pvPanels(b, m.panel, m.steel)
  return tag(b.build(), 'photovoltaic')
}

// ── An office floor ────────────────────────────────────────────────────

/** How tall a partition is: to the ceiling that will hang under the beams. */
const ROOM = 2.7

/**
 * The third floor of the tower, fitted out: the studs of its partitions and
 * the plasterboard on them, a meeting room in glass, the floor, the doors and
 * what the office is furnished with. `cut` is where the plan cuts it.
 */
export function offices(w: BankWorks, cut: number): Spec {
  const { m } = w
  const flat = { cast: false }
  const y = OFFICE.floor
  const edge = PLATE.x0 + 0.16
  const side = PLATE.z1 - 0.16
  /** The partition between the rooms and the open floor, and the ones between the rooms. */
  const LINE = -6.5
  const ACROSS = [-3.6, 0, 3.6]
  const ROOMS = [-5.4, -1.8, 1.8, 5.4]
  const doors = ROOMS.map((z): [number, number] => [z, 0.9])

  const metal = new Builder()
  for (let z = -side; z <= side + 0.01; z += 0.6) if (!ROOMS.some((d) => Math.abs(z - d) < 0.44)) metal.box(m.stud, 0.07, ROOM, 0.05, LINE, y, z, flat)
  for (const z of ACROSS) for (let x = edge + 0.3; x < LINE - 0.2; x += 0.6) metal.box(m.stud, 0.05, ROOM, 0.07, x, y, z, flat)
  metal.box(m.stud, 0.07, 0.04, 2 * side, LINE, y + ROOM - 0.04, 0, flat)
  for (const z of ACROSS) metal.box(m.stud, LINE - edge, 0.04, 0.07, (LINE + edge) / 2, y + ROOM - 0.04, z, flat)
  const studs = tag(metal.build(), 'partitions')

  const sheets = new Builder()
  wallZ(sheets, m.board, LINE, 0.1, -side, side, y, ROOM, doors, cut, 2.1)
  for (const z of ACROSS) wallX(sheets, m.board, z, 0.1, edge, LINE - 0.05, y, ROOM, [], cut)
  const boards = tag(sheets.build(), 'drywall')

  // The meeting room: glass on the three sides that are not the façade's.
  const MEET = { x0: -2.2, x1: 2.3, z0: 3.9 }
  const clear = new Builder()
  wallX(clear, m.glassWall, MEET.z0, 0.04, MEET.x0, MEET.x1, y, ROOM, [[0, 0.9]], undefined, 2.1)
  for (const x of [MEET.x0, MEET.x1]) clear.box(m.glassWall, 0.04, ROOM, side - MEET.z0, x, y, (side + MEET.z0) / 2, flat)
  for (const x of [MEET.x0, -0.47, 0.47, MEET.x1]) clear.box(m.darkAlu, 0.06, ROOM, 0.06, x, y, MEET.z0, flat)
  const glassRoom = clear.build()

  const tiles = new Builder()
  layStrips(tiles, m.carpet, [edge, LINE, -4.5, -2, 0.5, 3, PLATE.x1], -side, side, y, 0.012, [], flat)
  const carpet = tag(tiles.build(), 'flooring')

  // The doors, each open on its room.
  const leaves = new Builder()
  for (const z of ROOMS) leaves.box(m.oak, 0.04, 2.05, 0.9, LINE - 0.45 * Math.sin(1.2), y, z - 0.45 + 0.45 * Math.cos(1.2), { rot: -1.2, cast: false })
  leaves.box(m.glassWall, 0.9, 2.05, 0.03, -0.45 + 0.45 * Math.cos(1.1), y, MEET.z0 + 0.45 * Math.sin(1.1), { rot: -1.1, cast: false })
  const hung = tag(leaves.build(), 'doors')

  // What it is furnished with: a desk in each room, benches on the open floor, the meeting table, the desk by the lifts.
  const things = new Builder()
  const seat = (x: number, z: number) => things.box(m.dark, 0.5, 0.48, 0.5, x, y, z, flat)
  for (const z of [-5.6, -1.8, 1.8, 5.6]) {
    things.box(m.desk, 0.8, 0.74, 1.6, -8.5, y, z, flat)
    seat(-7.6, z)
  }
  for (const z of [-5.6, -2.3, 1.3]) {
    things.box(m.desk, 4.8, 0.74, 1.5, -2.4, y, z, flat)
    for (const x of [-4, -2.4, -0.8]) for (const dz of [-1.15, 1.15]) seat(x, z + dz)
  }
  things.box(m.desk, 3, 0.74, 1.2, 0.05, y, 5.8, flat)
  for (const x of [-0.9, 0.05, 1]) for (const dz of [-0.95, 0.95]) seat(x, 5.8 + dz)
  things.box(m.walnut, 0.6, 1.05, 2.4, 3.6, y, -2.8, flat)
  const furniture = things.build()

  return {
    root: group(studs, boards, glassRoom, carpet, hung, furniture),
    duration: 8,
    lead: 0.96,
    stage: 'finishes',
    captions: [{ at: 0, key: 'partitions' }, { at: 0.18, key: 'drywall' }, { at: 0.5, key: 'flooring' }, { at: 0.68, key: 'doors' }, { at: 0.8 }],
    tracks: [
      { from: 0, to: 0.18, show: inOrder(studs) },
      { from: 0.18, to: 0.4, show: inOrder(boards) },
      { from: 0.4, to: 0.5, show: inOrder(glassRoom) },
      { from: 0.5, to: 0.68, show: inOrder(carpet) },
      { from: 0.68, to: 0.8, show: inOrder(hung) },
      { from: 0.8, to: 1, show: inOrder(furniture) },
    ],
  }
}

// ── The garage ─────────────────────────────────────────────────────────

/** The rows of bays, either side of the way the cars take: the lines between them, along x. The east row ends at the meter room. */
const BAYS = { east: [-8.5, -6, -3.5, -1.5, 1], west: [-1.5, 1, 3.5], deep: 5 }

/**
 * The garage: its floor's coating, the lines of its bays and what marks the
 * way, the first cars, and last the door on the back street (it opens by
 * itself) with the ramp up to it: a step can stop on the plan before going
 * round to the street for it.
 */
export function garage(w: BankWorks): Spec {
  const { m } = w
  const flat = { cast: false }
  const coat = new Builder()
  layStrips(coat, m.epoxy, BELOW_XS, INNER.z0, INNER.z1, B1, 0.012, [CORE_VOID, CARLIFT], flat)
  const floor = tag(coat.build(), 'garage_floor')

  const paint = new Builder()
  const y = B1 + 0.013
  for (const x of BAYS.east) paint.box(m.line, 0.1, 0.006, BAYS.deep, x, y, INNER.z1 - BAYS.deep / 2, flat)
  for (const x of BAYS.west) paint.box(m.line, 0.1, 0.006, BAYS.deep, x, y, INNER.z0 + BAYS.deep / 2, flat)
  // The way out of the car lift, and the two ways round.
  const arrow = (x: number, z: number, rot: number) => {
    const c = Math.cos(rot)
    const s = Math.sin(rot)
    paint.box(m.line, 1.5, 0.006, 0.14, x, y, z, { rot, cast: false })
    for (const side of [-1, 1]) paint.box(m.line, 0.6, 0.006, 0.14, x + 0.55 * c + side * 0.17 * s, y, z - 0.55 * s + side * 0.17 * c, { rot: rot + side * 0.7, cast: false })
  }
  arrow(PLATFORM.x, -1.9, -Math.PI / 2)
  arrow(0.5, 2.2, 0)
  arrow(0.5, -2.2, Math.PI)
  // The way on foot to the lifts, the stairs and the meter room: hatched, along the core.
  for (let z = -7.2; z <= 7.8; z += 0.6) paint.box(m.yellowLine, 0.9, 0.006, 0.28, 4.7, y, z, flat)
  // The columns, banded where a bumper would meet them.
  for (const c of COLUMNS) paint.box(m.yellowLine, 0.83, 0.5, 0.83, c.x, B1 + 0.5, c.z, flat)
  const marks = tag(paint.build(), 'signage')

  // The door on the back street, and the ramp from the road up to it.
  const way = new Builder()
  carDoor(way, m.shutter, m.darkAlu, m.granite)
  const door = tag(way.build(), 'auto_door')

  const parked = new Builder()
  auto(parked, m, -7.25, B1, INNER.z1 - 2.6, Math.PI / 2, '#FFFFFF')
  auto(parked, m, -0.25, B1, INNER.z1 - 2.5, -Math.PI / 2, '#5D7F9E')
  auto(parked, m, -4.75, B1, INNER.z1 - 2.6, Math.PI / 2, '#3F4347')
  auto(parked, m, 2.25, B1, INNER.z0 + 2.6, -Math.PI / 2, '#E8E2D2')
  const autos = parked.build()

  return {
    root: group(floor, marks, door, autos),
    duration: 6,
    lead: 0.96,
    stage: 'finishes',
    captions: [{ at: 0, key: 'garage' }, { at: 0.06, key: 'garage_floor' }, { at: 0.32, key: 'signage' }, { at: 0.58 }, { at: 0.76, key: 'auto_door' }],
    tracks: [
      { from: 0.02, to: 0.32, show: inOrder(floor) },
      { from: 0.32, to: 0.58, show: inOrder(marks) },
      { from: 0.58, to: 0.74, show: inOrder(autos) },
      { from: 0.76, to: 1, show: inOrder(door) },
    ],
  }
}

// ── The forecourt ──────────────────────────────────────────────────────

/** Rising into place out of the ground it stands on: what belongs to the town and cannot be scaled from its own middle. */
function rising(object: Object3D, depth = 0.8): Reveal {
  const at = object.position.y
  return (k) => {
    const v = clamp01(k)
    object.visible = v > 0.001
    object.position.y = at - (1 - easeOutCubic(v)) * depth
  }
}

/**
 * The forecourt on the avenue, the last thing the works make: the building's
 * connections in their trench, the paving over them, the sheet of water, the
 * trees in their planters, the benches, and the flags and the signs. The
 * forecourt is the town's own (`forecourt`), hidden until now.
 */
export function plaza(w: BankWorks, forecourt: Object3D, dressing: Object3D): Spec & { rest(): void } {
  const { m } = w
  const flat = { cast: false }
  const front = PD / 2 + 0.44
  const dug = new Builder()
  dug.box(m.earth, 5.2, 0.03, AVENUE - front, 2.8, WALK, (AVENUE + front) / 2, flat)
  const lines: [Material, number, number][] = [[m.fibre, CONNECTIONS.fibre, 0.09], [m.cable, CONNECTIONS.cable, 0.12], [m.cold, CONNECTIONS.cold, 0.12], [m.drain, CONNECTIONS.drain, 0.2]]
  for (const [material, x, t] of lines) rod(dug, material, [x, WALK + 0.03 + t / 2, front], [x, WALK + 0.03 + t / 2, AVENUE], t, false)
  const trench = tag(dug.build(), 'connections')
  // Their covers, in the paving by the kerb.
  const lids = new Builder()
  covers(lids, m.dark)
  const lidded = tag(lids.build(), 'connections')

  const part = (name: string) => forecourt.getObjectByName(name)!
  const town: Reveal[] = [inOrder(part('paving')), rising(part('basin'), 0.7), inOrder(part('garden')), inOrder(part('furniture')), rising(dressing, 0)]

  return {
    root: group(trench, lidded),
    duration: 8,
    lead: 0.96,
    stage: 'urbanisation',
    captions: [{ at: 0, key: 'connections' }, { at: 0.24, key: 'paving' }, { at: 0.52 }, { at: 0.64, key: 'gardens' }, { at: 0.8, key: 'furniture' }, { at: 0.9 }],
    tracks: [
      { from: 0, to: 0.2, show: inOrder(trench), out: [0.3, 0.36] },
      { from: 0.24, to: 0.5, show: town[0] },
      { from: 0.5, to: 0.54, show: inOrder(lidded) },
      { from: 0.52, to: 0.64, show: town[1] },
      { from: 0.64, to: 0.8, show: town[2] },
      { from: 0.8, to: 0.9, show: town[3] },
      { from: 0.9, to: 1, show: town[4] },
    ],
    rest() {
      for (const show of town.slice(0, 4)) show(1)
    },
  }
}
