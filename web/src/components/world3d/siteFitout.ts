import { Group, IcosahedronGeometry, type Material } from 'three'
import { box, Builder, group, inOrder, popping, type Track } from './kit'
import { BACK, bayX, DOORS, FLOORS, FRONT, FRONTAGE, HALF, HOMES, IN, LIFT_VOID, PARTITIONS, ROOF, ROOMS, SHOWN, SKIN, SLAB, SPLIT, stairOf, wallsOf, type Door, type Floor, type Home, type Partition, type Room } from './siteGrid'
import { layStrips, layWalls, LIFT, pop, rod, tag, together, type Point, type Wall } from './siteKit'
import type { Mats } from './siteMats'
import { HEAD, PLAN_CUT, type Spec, type Works } from './siteWorks'

/**
 * What goes into the building once it is closed, and what goes round it: the
 * installations, each with its colour; the homes of one storey fitted out
 * room by room; the street and the patio. Films like the works' (siteWorks.ts).
 */

/** A line through a few points: a pipe, a cable, a duct. */
function run(b: Builder, material: Material, points: Point[], thickness: number) {
  for (let i = 0; i < points.length - 1; i++) rod(b, material, points[i], points[i + 1], thickness, false)
}

/** A riser from one height to another, a storey at a time (each length ends where the plan cuts a storey): it is seen going up. */
function riser(b: Builder, material: Material, x: number, z: number, from: number, to: number, thickness: number) {
  let y = from
  while (y < to - 0.01) {
    const next = Math.min(to, (Math.floor(y / 3 + 0.001) + 1) * 3)
    rod(b, material, [x, y, z], [x, next, z], thickness, false)
    y = next
  }
}

/** The storeys with homes. */
const LIVED = FLOORS.slice(1)
/** Just under a storey's ceiling, where the runs go. */
const ceiling = (f: Floor) => f.top - 0.14
/** Where the homes on the street end and those on the patio begin: the wall the wet rooms back onto. */
const SPINE = -0.72

// ── The installations ──────────────────────────────────────────────────

/** Where a home's own things hang: its hot-water tank and its board, by where it is on the floor. */
function served(home: Home): { tank: [number, number]; board: [number, number] } {
  const side = home.x0 < 0 ? -1 : 1
  const street = home.count === 4 && home.i < 2
  return street ? { tank: [side * 2.25, -0.45], board: [side * 0.5, -0.82] } : { tank: [side * 2.98, -3.6], board: [side * 2.79, -2.12] }
}

export function installations(w: Works): Spec & { park(on: boolean): void } {
  const { m } = w
  const top = FLOORS[5]

  // ── Water and drainage ──
  const sewer = new Builder()
  /** The stacks, at the wet rooms: two on the spine and one at the patio's bathroom, either side. */
  const stacks: [number, number, boolean][] = []
  for (const side of [-1, 1]) stacks.push([side * 7.86, SPINE, false], [side * 4.24, SPINE, false], [side * 6.3, -3.75, true])
  for (const [x, z, through] of stacks) {
    riser(sewer, m.drain, x, z, SLAB, through ? ROOF + 0.6 : top.floor - SLAB, 0.16)
    // Each storey's wet rooms fall to their stack.
    for (const f of LIVED) {
      if (!through && f.index === 5) continue
      run(sewer, m.drain, [[x - Math.sign(x) * 1.4, f.floor + 0.1, z + (through ? 0.9 : 1.6)], [x, f.floor + 0.05, z]], 0.09)
    }
  }
  const drains = tag(sewer.build(), 'water')

  const supply = new Builder()
  const cold: Point = [-2.5, 0, -2.6]
  // The meters by the portal, the run under the ground floor's ceiling, the riser.
  supply.box(m.cold, 1.5, 1.1, 0.3, -2.4, 0.6, 6.6, { cast: false })
  run(supply, m.cold, [[-2.4, 1.7, 6.6], [-2.4, FLOORS[0].top - 0.14, 6.6], [cold[0], FLOORS[0].top - 0.14, cold[2]]], 0.1)
  riser(supply, m.cold, cold[0], cold[2], FLOORS[0].top - 0.14, ceiling(top), 0.1)
  for (const f of LIVED) {
    const y = ceiling(f)
    const z = f.index === 5 ? -2.05 : SPINE + 0.12
    run(supply, m.cold, [[cold[0], y, cold[2]], [cold[0], y, z]], 0.07)
    for (const side of [-1, 1]) {
      run(supply, m.cold, [[cold[0], y, z], [side * 7.7, y, z]], 0.07)
      // Down to each wet room: cold and, beside it, hot.
      for (const x of f.index === 5 ? [side * 6.3, side * 3.9] : [side * 7.7, side * 4.4, side * 6.1]) {
        run(supply, m.cold, [[x, y, z], [x, f.floor + 1.1, z]], 0.05)
        run(supply, m.hot, [[x - side * 0.12, y - 0.1, z], [x - side * 0.12, f.floor + 1.1, z]], 0.05)
      }
    }
  }
  const water = tag(supply.build(), 'water')

  // ── Aerothermal: a unit on the roof for each home, its lines, its tank ──
  const heat = new Builder()
  const ducts: Record<number, Point> = { [-1]: [-2.5, 0, -3.0], [1]: [2.52, 0, -3.15] }
  for (const side of [-1, 1]) {
    const [rx, , rz] = ducts[side]
    const homes = HOMES.filter((h) => (h.x0 < 0 ? -1 : 1) === side)
    homes.forEach((_, i) => {
      const x = side * (3.35 + i * 0.72)
      heat.box(m.unit, 0.6, 0.75, 0.32, x, ROOF + 0.25, -6.72, { cast: true })
      heat.put(disc, m.dark, 0.42, 0.42, 0.42, x, ROOF + 0.62, -6.555, { cast: false })
      heat.box(m.dark, 0.5, 0.1, 0.26, x, ROOF + 0.15, -6.72, { cast: false })
    })
    // The lines: along the roof to the head of the core, down the shaft, out to each home's tank.
    run(heat, m.copper, [[side * 9.2, ROOF + 0.2, -6.42], [side * 2.9, ROOF + 0.2, -6.42], [side * 2.9, ROOF + 0.2, rz], [rx, ROOF + 0.2, rz]], 0.08)
    riser(heat, m.copper, rx, rz, FLOORS[1].floor + 1.6, ROOF + 0.2, 0.09)
    for (const home of homes) {
      const [tx, tz] = served(home).tank
      const y = ceiling(home.floor) - 0.12
      run(heat, m.copper, [[rx, y, rz], [rx, y, tz], [tx, y, tz], [tx, home.floor.floor + 1.55, tz]], 0.05)
      heat.cyl(m.unit, 0.5, 1.5, tx, home.floor.floor + 0.02, tz, { cast: false })
    }
  }
  const aero = tag(heat.build(), 'aerothermal')

  // ── Electricity: the supply's box, the main line, the meters, a line to each home ──
  const feed = new Builder()
  const meters: Point = [3.4, 0.6, 5.2]
  feed.box(m.cabinet, 0.7, 1.0, 0.24, 2.4, 0.7, FRONT - 0.1, { cast: false })
  run(feed, m.cable, [[2.4, 1.7, FRONT - 0.2], [2.4, FLOORS[0].top - 0.2, FRONT - 0.2], [2.4, FLOORS[0].top - 0.2, meters[2]], [meters[0], FLOORS[0].top - 0.2, meters[2]], [meters[0], meters[1] + 1.7, meters[2]]], 0.12)
  const mainLine = tag(feed.build(), 'main_line')
  const bank = new Builder()
  bank.box(m.cabinet, 2.4, 1.7, 0.25, meters[0], meters[1], meters[2], { cast: false })
  for (let i = 0; i < 20; i++) bank.box(m.dark, 0.34, 0.3, 0.03, meters[0] - 0.9 + (i % 5) * 0.45, meters[1] + 0.12 + Math.floor(i / 5) * 0.4, meters[2] + 0.14, { cast: false })
  const metering = tag(bank.build(), 'meters')
  const lines = new Builder()
  const up: Point = [2.52, 0, -2.85]
  run(lines, m.cable, [[meters[0], FLOORS[0].top - 0.32, meters[2] - 0.1], [up[0], FLOORS[0].top - 0.32, meters[2] - 0.1], [up[0], FLOORS[0].top - 0.32, up[2]]], 0.14)
  riser(lines, m.cable, up[0], up[2], FLOORS[0].top - 0.32, ceiling(top), 0.13)
  for (const home of HOMES) {
    const [bx, bz] = served(home).board
    const y = ceiling(home.floor) - 0.24
    const street = bz > -1
    const path: Point[] = street
      ? [[up[0], y, up[2]], [up[0], y, -1.6], [bx, y, -1.6], [bx, y, bz], [bx, home.floor.floor + 1.75, bz]]
      : [[up[0], y, up[2]], [up[0], y, -2.3], [bx, y, -2.3], [bx, y, bz], [bx, home.floor.floor + 1.75, bz]]
    run(lines, m.cable, path, 0.045)
    lines.box(m.cabinet, street ? 0.36 : 0.08, 0.46, street ? 0.08 : 0.36, bx, home.floor.floor + 1.3, bz, { cast: false })
  }
  const branches = tag(lines.build(), 'branches')

  // ── Telecommunications: the lower and upper rooms, the trunk, a box a floor, fibre to each home ──
  const lower = tag(box(0.9, 2, 0.45, 3.3, SLAB, -2.6, m.fibre, { cast: false }), 'riti')
  const upper = tag(box(0.9, 1.8, 0.45, 3.3, ROOF + 0.25, -2.6, m.fibre), 'rits')
  const net = new Builder()
  const trunk: Point = [2.52, 0, -2.55]
  run(net, m.fibre, [[3.3, SLAB + 2, -2.6], [3.3, FLOORS[0].top - 0.44, -2.6], [trunk[0], FLOORS[0].top - 0.44, trunk[2]]], 0.09)
  riser(net, m.fibre, trunk[0], trunk[2], FLOORS[0].top - 0.44, ROOF + 1.2, 0.09)
  run(net, m.fibre, [[trunk[0], ROOF + 1.2, trunk[2]], [3.3, ROOF + 1.2, -2.6]], 0.09)
  for (const f of LIVED) net.box(m.fibre, 0.14, 0.45, 0.45, trunk[0] + 0.02, f.floor + 1.3, trunk[2] + 0.42, { cast: false })
  for (const home of HOMES) {
    const [bx, bz] = served(home).board
    const y = ceiling(home.floor) - 0.36
    const street = bz > -1
    const path: Point[] = street
      ? [[trunk[0], y, trunk[2]], [trunk[0], y, -1.78], [bx - Math.sign(bx) * 0.4, y, -1.78], [bx - Math.sign(bx) * 0.4, y, bz], [bx - Math.sign(bx) * 0.4, home.floor.floor + 0.6, bz]]
      : [[trunk[0], y, trunk[2]], [trunk[0], y, -2.48], [bx, y, -2.48], [bx, y, bz - 0.4], [bx, home.floor.floor + 0.6, bz - 0.4]]
    run(net, m.fibre, path, 0.035)
  }
  // The antennas, on the head of the core.
  const mast: Point = [2.1, ROOF + HEAD.h + 0.2, -2.9]
  rod(net, m.steel, mast, [mast[0], mast[1] + 3.6, mast[2]], 0.07, true)
  for (const [dy, length] of [[3.3, 1.5], [2.9, 1.2], [2.5, 0.9]] as const) rod(net, m.steel, [mast[0] - length / 2, mast[1] + dy, mast[2]], [mast[0] + length / 2, mast[1] + dy, mast[2]], 0.04, false)
  net.put(disc, m.unit, 0.8, 0.8, 0.3, mast[0], mast[1] + 1.5, mast[2] + 0.14, { cast: false })
  const ict = tag(net.build(), 'ict')

  // ── Fire: an extinguisher on every landing and in the garage; the hose reel; the garage's extraction ──
  const reds = new Builder()
  for (const f of LIVED) reds.cyl(m.fire, 0.16, 0.5, 0.2, f.floor + 0.85, -1.0, { cast: false })
  for (const [x, z] of [[-9.15, 3.1], [-3.55, 3.1], [-9.15, -2.15], [-3.55, -6.4], [3.55, 3.1], [9.15, -2.15]] as const) reds.cyl(m.fire, 0.16, 0.5, x, SLAB + 0.85, z, { cast: false })
  const extinguishers = tag(reds.build(), 'extinguishers')
  const guard = new Builder()
  guard.box(m.fire, 0.2, 0.75, 0.6, -9.6, SLAB + 0.9, 0.5, { cast: false })
  // The garage's air: a duct under its ceiling, up the back and out over the roof.
  const duct: Point[] = [[-5.8, FLOORS[0].top - 0.55, 7.4], [-5.8, FLOORS[0].top - 0.55, -6.72], [-8.9, FLOORS[0].top - 0.55, -6.72]]
  run(guard, m.duct, duct, 0.42)
  riser(guard, m.duct, -8.9, -6.72, FLOORS[0].top - 0.55, ROOF + 1.1, 0.42)
  guard.box(m.duct, 0.7, 0.14, 0.7, -8.9, ROOF + 1.1, -6.72, { cast: false })
  for (const [x, z] of [[-7.6, 5], [-3.6, 0], [-7.6, -4.6]] as const) guard.put(disc, m.unit, 0.3, 0.3, 0.3, x, FLOORS[0].top - 0.06, z, { rx: Math.PI / 2, cast: false })
  const fire = tag(guard.build(), 'fire')

  // ── The lift: its guides, a door on every landing, the car ──
  const fixed = new Builder()
  const lx = (LIFT_VOID.x0 + LIFT_VOID.x1) / 2
  const lz = (LIFT_VOID.z0 + LIFT_VOID.z1) / 2
  for (const x of [LIFT_VOID.x0 + 0.1, LIFT_VOID.x1 - 0.1]) riser(fixed, m.steel, x, lz, 0.05, ROOF + 2.3, 0.07)
  for (const f of FLOORS) fixed.box(m.steel, 0.9, 2.1, 0.05, lx, f.floor, LIFT_VOID.z1 + 0.22, { cast: false })
  fixed.box(m.steel, 0.9, 2.1, 0.05, lx, ROOF, LIFT_VOID.z1 + 0.22, { cast: false })
  const guides = fixed.build()
  const car = group(box(1.3, PLAN_CUT, 1.4, 0, 0, 0, m.steel, { cast: false }), box(1.3, 0.15, 1.4, 0, PLAN_CUT, 0, m.steel, { cast: false }), box(0.9, 2.05, 0.04, 0, 0.05, 0.71, m.dark, { cast: false }), box(0.5, 0.25, 0.5, 0, 2.25, 0, m.dark, { cast: false }))
  car.position.set(lx, FLOORS[0].floor, lz)
  const weight = box(0.9, 1.3, 0.14, lx, ROOF, LIFT_VOID.z0 + 0.14, m.dark, { cast: false })
  const lift = tag(group(guides, car, weight), 'lift')

  // The car calls at every floor in turn, and waits at each.
  let clock = 0
  let parked = false
  const stops = FLOORS.map((f) => f.floor)
  const place = (seconds: number) => {
    const leg = 3.2
    const order = [...stops, ...stops.slice(1, -1).reverse()]
    const i = Math.floor(seconds / leg) % order.length
    const u = Math.min(1, ((seconds % leg) / leg) * 1.7)
    const y = order[i] + (order[(i + 1) % order.length] - order[i]) * (u * u * (3 - 2 * u))
    car.position.y = y
    weight.position.y = ROOF + FLOORS[0].floor - y - 1.3
  }
  place(0)

  const tracks: Track[] = [
    { from: 0, to: 0.16, show: inOrder(drains) },
    { from: 0.14, to: 0.3, show: inOrder(water) },
    { from: 0.3, to: 0.45, show: inOrder(aero) },
    { from: 0.45, to: 0.5, show: inOrder(mainLine) },
    { from: 0.49, to: 0.53, show: inOrder(metering) },
    { from: 0.53, to: 0.62, show: inOrder(branches) },
    { from: 0.62, to: 0.66, show: together(pop(lower), pop(upper)) },
    { from: 0.66, to: 0.76, show: inOrder(ict) },
    { from: 0.76, to: 0.81, show: inOrder(extinguishers) },
    { from: 0.8, to: 0.86, show: inOrder(fire) },
    { from: 0.86, to: 0.94, show: inOrder(guides) },
    { from: 0.93, to: 1, show: together(pop(car), pop(weight)) },
  ]

  return {
    root: group(drains, water, aero, mainLine, metering, branches, lower, upper, ict, extinguishers, fire, lift),
    duration: 8,
    lead: 0.97,
    stage: 'installations',
    captions: [{ at: 0, key: 'water' }, { at: 0.3, key: 'aerothermal' }, { at: 0.45, key: 'electricity' }, { at: 0.62, key: 'ict' }, { at: 0.76, key: 'fire' }, { at: 0.86, key: 'lift' }],
    tracks,
    tick(dt) {
      if (parked) return false
      clock += dt
      place(clock)
    },
    park(on) {
      parked = on
      if (on) place((clock = 0))
    },
  }
}

/** A flat disc, lying: a fan, a dish, a detector. Stood up with a turn about x. */
const disc = new IcosahedronGeometry(0.5, 2).scale(1, 1, 0.12)

/** The panels on the roof, either side of the head of the core, tilted to the south. */
export function photovoltaic(m: Mats): Group {
  const b = new Builder()
  for (const side of [-1, 1]) {
    for (let row = 0; row < 2; row++) {
      for (let i = 0; i < 3; i++) {
        const x = side * (4.1 + i * 1.95)
        const z = -5.3 + row * 1.9
        b.box(m.panel, 1.75, 0.04, 1.05, x, ROOF + 0.5, z, { rx: 0.38, cast: true })
        for (const dx of [-0.7, 0.7]) b.box(m.steel, 0.05, 0.42, 0.05, x + dx, ROOF + 0.15, z - 0.35, { cast: false })
      }
    }
  }
  return tag(b.build(), 'photovoltaic')
}

// ── The finishes ───────────────────────────────────────────────────────

const half = (p: Partition) => (p.thick ? 0.075 : 0.05)

/** One lift of a wall, `k` lifts up, with the openings it meets there: walls of different thicknesses rise together. */
const liftOf = (wall: Wall, k: number, narrower = 0): Wall => ({
  ...wall,
  openings: wall.openings.filter((o) => (k + 0.5) * LIFT > o.y && (k + 0.5) * LIFT < o.y + o.h).map((o) => ({ ...o, w: o.w - narrower, y: -1, h: 9 })),
})

/** How far a room's edge is from the face of the wall that stands on it: the outer walls' lining, a wall between homes, a partition. */
const faceOf = (edge: number, atX: boolean) => (atX && Math.abs(Math.abs(edge) - IN.x) < 0.01 ? 0 : !atX && Math.abs(edge - SPLIT) < 0.01 ? 0.075 : 0.05)

/** A room's walls tiled up to the doors' heads, each wall round its doors. */
function tiling(b: Builder, material: Material, r: Room, y: number) {
  const edges = [
    { atX: false, at: r.z0, from: r.x0, to: r.x1, inward: 1 },
    { atX: false, at: r.z1, from: r.x0, to: r.x1, inward: -1 },
    { atX: true, at: r.x0, from: r.z0, to: r.z1, inward: 1 },
    { atX: true, at: r.x1, from: r.z0, to: r.z1, inward: -1 },
  ]
  for (const e of edges) {
    const where = e.at + e.inward * (faceOf(e.at, e.atX) + 0.012)
    const spot = (d: Door) => (e.atX ? d.z : d.x)
    const doors = DOORS.filter((d) => d.along !== e.atX && Math.abs((e.atX ? d.x : d.z) - e.at) < 0.01 && spot(d) > e.from && spot(d) < e.to)
      .map((d) => [spot(d) - d.w / 2, spot(d) + d.w / 2] as [number, number])
      .sort((p, q) => p[0] - q[0])
    const end = e.to - 0.06
    let from = e.from + 0.06
    for (const [d0, d1] of [...doors, [end, end] as [number, number]]) {
      const to = Math.min(d0, end)
      if (to - from > 0.05) {
        if (e.atX) b.box(material, 0.02, PLAN_CUT - 0.02, to - from, where, y + 0.02, (from + to) / 2, { cast: false })
        else b.box(material, to - from, PLAN_CUT - 0.02, 0.02, (from + to) / 2, y + 0.02, where, { cast: false })
      }
      from = Math.max(from, d1)
    }
  }
}

/** What a bathroom is fitted with, on the west half (the east one mirrors it): [w, h, d, x, y, z]. */
const SANITARY: [number, number, number, number, number, number][] = [
  // The street home's two: a shower across the far end, the toilet and the basin on the west wall.
  [1.8, 0.08, 0.85, -8.7, 0, -0.38],
  [0.62, 0.42, 0.38, -9.33, 0, 1.0],
  [0.45, 0.16, 0.6, -9.42, 0.76, 2.0],
  [1.6, 0.08, 0.85, -3.5, 0, -0.38],
  [0.62, 0.42, 0.38, -4.02, 0, 1.0],
  [0.45, 0.16, 0.6, -4.1, 0.76, 2.2],
  // The patio home's: a shower in the corner, the toilet on the east wall, the basin on the west one.
  [0.8, 0.08, 0.8, -5.98, 0, -3.43],
  [0.62, 0.42, 0.38, -4.98, 0, -3.4],
  [0.42, 0.16, 0.5, -6.17, 0.76, -2.62],
]

/**
 * The homes of one storey, fitted out before the eyes in the order of the
 * trades: partitions, floors, wall tiles, paint, doors, wardrobes, kitchens;
 * then what everyone shares.
 */
export function finishes(w: Works): Spec {
  const { m } = w
  const f = SHOWN
  const y = f.floor
  const tall = Math.round((f.top - f.floor) / LIFT)

  // Every partition rises at once, lift by lift.
  const lifts = new Builder()
  for (let k = 0; k < tall; k++) for (const p of PARTITIONS) layWalls(lifts, m.partition, [liftOf(p, k)], y + k * LIFT, LIFT, { from: -half(p), to: half(p), cast: false })
  const partitions = tag(lifts.build(), 'partitions')

  const laid = new Builder()
  for (const r of ROOMS) laid.box(r.floor === 'stone' ? m.stone : r.floor === 'tiles' ? m.gresWet : m.gres, r.x1 - r.x0, 0.02, r.z1 - r.z0, (r.x0 + r.x1) / 2, y, (r.z0 + r.z1) / 2, { cast: false })
  const floors = tag(laid.build(), 'flooring')

  const tiled = new Builder()
  for (const r of ROOMS) if (r.wet) tiling(tiled, m.wallTiles, r, y)
  const tiles = tag(tiled.build(), 'tiling')

  // The paint: a coat over every partition and over the lining of the outer walls.
  const coat = new Builder()
  const outer = wallsOf(f)
  for (let k = 0; k < tall; k++) {
    for (const p of PARTITIONS) layWalls(coat, m.paint, [liftOf(p, k, 0.012)], y + 0.004 + k * LIFT, LIFT, { from: -half(p) - 0.006, to: half(p) + 0.006, trim: -0.006, cast: false })
    layWalls(coat, m.paint, outer.map((wall) => liftOf(wall, k)), y + 0.004 + k * LIFT, LIFT, { from: SKIN.lining[1], to: SKIN.lining[1] + 0.008, trim: SKIN.lining[1], cast: false })
  }
  const paint = tag(coat.build(), 'paint')

  const hung = new Builder()
  for (const d of DOORS) {
    // Ajar, on its hinge.
    const open = d.entrance ? 0.3 : 0.75
    const [hx, hz] = d.along ? [d.x - d.w / 2, d.z] : [d.x, d.z - d.w / 2]
    const turn = d.along ? -open : -Math.PI / 2 + open
    hung.box(d.entrance ? m.walnut : m.oak, d.w, 2.03, 0.04, hx + (d.w / 2) * Math.cos(turn), y + 0.02, hz - (d.w / 2) * Math.sin(turn), { rot: turn, cast: false })
  }
  const doors = tag(hung.build(), 'doors')

  // What each home is given: wardrobes in the bedrooms, the kitchen's units, the bathrooms' pieces.
  const fitted = new Builder()
  const cooked = new Builder()
  const washed = new Builder()
  /** A wardrobe from floor to ceiling, in two: the plan cuts it at its doors' height. */
  const wardrobe = (bw: number, bd: number, x: number, z: number) => {
    fitted.box(m.lacquer, bw, PLAN_CUT - 0.02, bd, x, y + 0.02, z, { cast: false })
    fitted.box(m.lacquer, bw, 0.36, bd, x, y + PLAN_CUT, z, { cast: false })
  }
  for (const side of [-1, 1]) {
    const at = (x: number) => side * x
    wardrobe(1.7, 0.58, at(-8.75), 4.68)
    wardrobe(0.58, 2.2, at(-0.38), 6.1)
    wardrobe(0.58, 2.2, at(-6.08), -5.5)
    // The kitchen of the home on the street: along the wall it shares with the home on the patio.
    const kz = SPLIT + 0.385
    cooked.box(m.lacquer, 2.6, 0.88, 0.6, at(-6.3), y + 0.02, kz, { cast: false })
    cooked.box(m.worktop, 2.64, 0.04, 0.63, at(-6.3), y + 0.9, kz, { cast: false })
    cooked.box(m.inox, 0.6, 2.0, 0.62, at(-4.75), y + 0.02, kz, { cast: false })
    cooked.box(m.lacquer, 2.6, 0.6, 0.34, at(-6.3), y + 1.5, kz - 0.13, { cast: false })
    cooked.box(m.dark, 0.58, 0.02, 0.5, at(-6.6), y + 0.94, kz, { cast: false })
    cooked.box(m.inox, 0.5, 0.02, 0.4, at(-5.6), y + 0.94, kz, { cast: false })
    // And that of the home on the patio, on the other side of the same wall.
    const pz = SPLIT - 0.385
    cooked.box(m.lacquer, 2.4, 0.88, 0.6, at(-8.2), y + 0.02, pz, { cast: false })
    cooked.box(m.worktop, 2.44, 0.04, 0.63, at(-8.2), y + 0.9, pz, { cast: false })
    cooked.box(m.inox, 0.6, 2.0, 0.62, at(-6.82), y + 0.02, pz, { cast: false })
    cooked.box(m.lacquer, 2.4, 0.6, 0.34, at(-8.2), y + 1.5, pz + 0.13, { cast: false })
    cooked.box(m.dark, 0.58, 0.02, 0.5, at(-8.6), y + 0.94, pz, { cast: false })
    cooked.box(m.inox, 0.5, 0.02, 0.4, at(-7.6), y + 0.94, pz, { cast: false })
    for (const [sw, sh, sd, x, dy, z] of SANITARY) washed.box(m.ceramic, sw, sh, sd, at(x), y + 0.02 + dy, z, { cast: false })
  }
  const wardrobes = tag(fitted.build(), 'wardrobes')
  const kitchens = tag(cooked.build(), 'kitchen')
  const baths = washed.build()

  // ── What everyone shares ──
  const shared = new Builder()
  // The stairs' handrails, flight by flight, and a light on every landing.
  for (const floor of FLOORS) {
    const s = stairOf(floor)
    rod(shared, m.steel, [s.east - 0.6, s.y0 + 0.95, s.start], [s.east - 0.6, s.mid + 0.95 - s.riser, s.turn], 0.05, false)
    rod(shared, m.steel, [s.west + 0.6, s.mid + 0.95, s.turn], [s.west + 0.6, s.y1 + 0.95 - s.riser, s.start], 0.05, false)
    shared.box(m.lamp, 0.5, 0.04, 0.5, 0, floor.top - 0.05, -1.6, { cast: false })
  }
  // The portal: its floor in stone, its letter boxes, a lamp either side of the door.
  shared.box(m.stone, 3.2, 0.02, 10.4, 0, SLAB, 2.95, { cast: false })
  shared.box(m.inox, 0.08, 0.9, 1.8, 1.55, SLAB + 0.9, 6.4, { cast: false })
  for (const x of [-1.95, 1.95]) shared.box(m.lamp, 0.14, 0.34, 0.1, x, SLAB + 2.05, FRONT + 0.03, { cast: false })
  // The penthouses' terraces: planters along the edge, a pergola each.
  const terrace = FLOORS[5]
  for (const side of [-1, 1]) {
    for (let i = 0; i < 3; i++) {
      const x = side * (2.2 + i * 3)
      shared.box(m.planter, 1.6, 0.5, 0.45, x, terrace.floor + 0.14, FLOORS[4].z1 - 0.6)
      shared.put(crown, m.leaves, 1.5, 0.7, 0.55, x, terrace.floor + 0.6, FLOORS[4].z1 - 0.6, { cast: true })
    }
    for (const [dx, dz] of [[-1.6, 0.3], [1.6, 0.3], [-1.6, 2.9], [1.6, 2.9]] as const) shared.box(m.oak, 0.12, 2.3, 0.12, side * 5.4 + dx, terrace.floor + 0.14, terrace.z1 + dz)
    for (let k = 0; k < 7; k++) shared.box(m.oak, 3.6, 0.1, 0.07, side * 5.4, terrace.floor + 2.44, terrace.z1 + 0.3 + k * 0.433)
  }
  const common = tag(shared.build(), 'common')

  // The garage: its floor, its bays.
  const parked = new Builder()
  parked.box(m.duct, 7.0, 0.012, 14.9, -6.4, SLAB, 0.65, { cast: false })
  for (let i = 0; i <= 5; i++) parked.box(m.unit, 4.6, 0.006, 0.1, -7.4, SLAB + 0.012, 7.2 - i * 2.5, { cast: false })
  const garage = tag(parked.build(), 'garage')

  return {
    root: group(partitions, floors, tiles, paint, doors, wardrobes, kitchens, baths, common, garage),
    duration: 8,
    lead: 0.97,
    stage: 'finishes',
    captions: [{ at: 0, key: 'partitions' }, { at: 0.2, key: 'flooring' }, { at: 0.34, key: 'tiling' }, { at: 0.44, key: 'paint' }, { at: 0.56, key: 'doors' }, { at: 0.63, key: 'wardrobes' }, { at: 0.68, key: 'kitchen' }, { at: 0.74 }, { at: 0.78, key: 'common' }, { at: 0.92, key: 'garage' }],
    tracks: [
      { from: 0, to: 0.2, show: inOrder(partitions) },
      { from: 0.2, to: 0.36, show: inOrder(floors) },
      { from: 0.34, to: 0.44, show: inOrder(tiles) },
      { from: 0.44, to: 0.56, show: inOrder(paint) },
      { from: 0.56, to: 0.63, show: inOrder(doors) },
      { from: 0.63, to: 0.68, show: inOrder(wardrobes) },
      { from: 0.68, to: 0.74, show: together(inOrder(kitchens), inOrder(baths)) },
      { from: 0.78, to: 0.92, show: inOrder(common) },
      { from: 0.92, to: 1, show: inOrder(garage) },
    ],
  }
}

/** A lumpy ball of leaves. */
const crown = new IcosahedronGeometry(0.5, 1).translate(0, 0.5, 0)

// ── The street and the patio ───────────────────────────────────────────

/** A model built round the origin, stood where it goes: it pops up from its own foot. */
function stood(b: Builder, x: number, y: number, z: number): Group {
  const g = b.build()
  g.position.set(x, y, z)
  return g
}

/**
 * Outside: the pavement made new with its trees, the garage's crossing; the
 * patio paved and walled; the lights; the definitive connections, shown for
 * a moment as lines from the street's mains to the building.
 */
export function urbanisation(w: Works): Spec {
  const { m } = w
  const walk = { z0: 8.6, z1: 10.72, y: 0.18 }

  const laid = new Builder()
  const xs = Array.from({ length: 11 }, (_, i) => -HALF + i * 2)
  layStrips(laid, m.pavement, xs, walk.z0, walk.z1, walk.y, 0.025, [], { cast: false })
  // The garage's crossing: setts across the pavement and the kerb lowered.
  laid.box(m.granite, 3.5, 0.012, walk.z1 - walk.z0, bayX(0), walk.y + 0.025, (walk.z0 + walk.z1) / 2, { cast: false })
  laid.box(m.granite, 3.5, 0.215, 0.3, bayX(0), 0, 10.86, { cast: false })
  // The pits of the trees.
  const trees: [number, number][] = [[-4.6, 10.0], [4.4, 10.0], [8.6, 10.0]]
  for (const [x, z] of trees) laid.box(m.planter, 1, 0.012, 1, x, walk.y + 0.025, z, { cast: false })
  const paving = laid.build()

  const green = new Group()
  for (const [x, z] of trees) {
    const b = new Builder()
    b.cyl(m.trunk, 0.16, 2.7, 0, 0, 0)
    b.put(crown, m.leaves, 2.5, 2.4, 2.5, 0, 2.1, 0)
    b.put(crown, m.leaves, 1.7, 1.6, 1.7, 0.5, 3.3, -0.2)
    green.add(stood(b, x, walk.y, z))
  }
  const seat = new Builder()
  for (const dz of [-0.15, 0, 0.15]) seat.box(m.trunk, 1.7, 0.05, 0.12, 0, 0.45, dz)
  seat.box(m.trunk, 1.7, 0.4, 0.05, 0, 0.5, -0.23)
  for (const dx of [-0.7, 0.7]) seat.box(m.lampPost, 0.06, 0.45, 0.42, dx, 0, 0)
  green.add(stood(seat, 6.6, walk.y, 9.25))
  for (const x of [-2.2, 2.2]) {
    const b = new Builder()
    b.box(m.planter, 0.9, 0.55, 0.45, 0, 0, 0)
    b.put(crown, m.leaves, 0.85, 0.8, 0.45, 0, 0.5, 0)
    green.add(stood(b, x, walk.y, 8.92))
  }

  // Behind: the patio paved, and the wall that closes the plot.
  const yard = new Builder()
  layStrips(yard, m.pavement, xs, -8.6, BACK - 0.06, 0, 0.04, [], { cast: false })
  const patio = yard.build()
  const closing = new Builder()
  closing.box(m.render, FRONTAGE, 2, 0.14, 0, 0, -8.53)
  closing.box(m.band, FRONTAGE, 0.06, 0.2, 0, 2, -8.53, { cast: false })
  const enclosure = tag(closing.build(), 'enclosure')

  const lit = new Group()
  for (const x of [-5.95, -2.9, 2.9, 7.3]) {
    const b = new Builder()
    b.cyl(m.lampPost, 0.14, 0.8, 0, 0, 0)
    b.cyl(m.lamp, 0.16, 0.12, 0, 0.8, 0, { cast: false })
    lit.add(stood(b, x, walk.y, 10.45))
  }
  for (const x of [-7.5, 0, 7.5]) lit.add(box(0.3, 0.12, 0.08, x, 1.7, -8.42, m.lamp, { cast: false }))
  tag(lit, 'lighting')

  // The definitive connections: from the mains under the street to where each comes into the building.
  const drawn = new Builder()
  const covers = new Builder()
  const main = 13.2
  const services: [Material, number, number, number][] = [
    [m.cold, -2.4, 0.34, 9.4],
    [m.drain, -5.6, 0.5, 9.3],
    [m.cable, 2.4, 0.5, 9.5],
    [m.fibre, 3.7, 0.6, 10.0],
  ]
  for (const [material, x, size, z] of services) {
    run(drawn, material, [[x - 3, 0.05, main], [x + 3, 0.05, main]], 0.16)
    run(drawn, material, [[x, 0.05, main], [x, 0.05, 10.95], [x, walk.y + 0.07, 10.6], [x, walk.y + 0.07, FRONT + 0.05]], 0.13)
    covers.box(m.cabinet, size, 0.014, size, x, walk.y + 0.025, z, { cast: false })
  }
  covers.cyl(m.cabinet, 0.7, 0.014, -5.6, 0.02, 14.1, { cast: false })
  const lines = drawn.build()
  const lids = covers.build()
  const connections = tag(group(lines, lids), 'connections')

  return {
    root: group(paving, green, patio, enclosure, lit, connections),
    duration: 5,
    lead: 0.97,
    stage: 'urbanisation',
    captions: [{ at: 0 }, { at: 0.5, key: 'enclosure' }, { at: 0.68, key: 'lighting' }, { at: 0.82, key: 'connections' }],
    tracks: [
      { from: 0, to: 0.3, show: inOrder(paving) },
      { from: 0.28, to: 0.5, show: popping(green) },
      { from: 0.5, to: 0.6, show: inOrder(patio) },
      { from: 0.58, to: 0.68, show: inOrder(enclosure) },
      { from: 0.68, to: 0.82, show: popping(lit, 0.6, 0.3) },
      { from: 0.82, to: 0.94, show: inOrder(lines), out: [0.96, 1] },
      { from: 0.86, to: 0.94, show: inOrder(lids) },
    ],
  }
}
