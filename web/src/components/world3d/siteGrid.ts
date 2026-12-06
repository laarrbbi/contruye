import { EAST, NORTH, SOUTH, WEST } from './buildings'
import type { Opening, Void, Wall } from './siteKit'
import { PLOT } from './town'

/**
 * The numbers of the building: the course's own example (the professional's
 * «números gordos del solar», Module 1). A plot of 344 m² between party walls,
 * ground floor plus five (B+5), floors of 316.04 · 316.04 · 316.04 · 294.64 ·
 * 229.24 · 114.49 m² stepping back from the street, 18 homes of which 2 are
 * penthouses. The floors keep those areas on the plot's 20 m of frontage.
 *
 * Everything else here is how such a building is laid out in Spain: a grid of
 * columns, a core with the stair and the lift at the back, four homes a floor
 * round a landing, bays of 3.2 m with a balcony door or a window each.
 */

export const FRONTAGE = PLOT.x1 - PLOT.x0
export const HALF = FRONTAGE / 2
/** The street line: the outer face of the front wall. */
export const FRONT = PLOT.z1 - 0.1
const AREAS = [316.04, 316.04, 316.04, 294.64, 229.24, 114.49]
/** The back wall's outer face: behind it, the plot's patio. */
export const BACK = FRONT - AREAS[0] / FRONTAGE
/** How thick a floor slab is. */
export const SLAB = 0.3

/**
 * A storey: `y` is the underside of its floor slab's level (the top of the
 * storey below), `floor` where one walks, `top` the underside of the slab
 * over it. Its walls stand from `floor` to `top`.
 */
export const FLOORS = AREAS.map((area, index) => {
  const depth = area / FRONTAGE
  const y = index === 0 ? 0 : 3.6 + (index - 1) * 3
  const h = index === 0 ? 3.6 : 3
  return { index, depth, y, h, z0: BACK, z1: BACK + depth, zc: BACK + depth / 2, floor: y + SLAB, top: y + h }
})
export type Floor = (typeof FLOORS)[number]
/** The underside of the roof slab, and the roof itself. */
export const BUILDING_TOP = FLOORS[FLOORS.length - 1].top
export const ROOF = BUILDING_TOP + SLAB

// ── The structure ──────────────────────────────────────────────────────

/** The columns: four lines across the frontage, four rows from the back to the street. */
export const LINES = [-9.45, -3.233, 3.233, 9.45]
export const ROWS = [-6.75, -2.15, 3.1, 7.0]
/** A storey's columns: every row that its floor plate reaches. */
export const columnsOf = (f: Floor) => ROWS.filter((z) => z < f.z1 - 0.35).flatMap((z) => LINES.map((x) => ({ x, z })))
export const columnSize = (f: Floor) => (f.index === 0 ? 0.45 : 0.4)

/** The core, at the back: the lift's shaft and the stair's well, holes in every floor. */
export const LIFT_VOID: Void = { x0: -2.4, x1: -0.7, z0: -6.9, z1: -5.1 }
export const STAIR_VOID: Void = { x0: -0.3, x1: 2.4, z0: -6.9, z1: -3.0 }
export const VOIDS = [LIFT_VOID, STAIR_VOID]
export const CORE = { x0: -2.6, x1: 2.6, z0: -7.0, z1: -2.3 }

/** Where a slab is cut into strips, west to east: the order it is poured in. */
export const STRIPS = [-9.97, -8.4, -6.7, -5, -3.333, -2.4, -0.7, -0.3, 2.4, 3.333, 5, 6.7, 8.4, 9.97]

/** The hole of the foundation: the building's footprint, a metre and a half down. The course's example has no basement. */
export const PIT = { x0: -HALF + 0.05, x1: HALF - 0.05, z0: BACK - 0.25, z1: FRONT + 0.05, y: -1.5 }

/** A footing under each column of the ground floor, kept inside the plot at the party walls. */
export const FOOTINGS = columnsOf(FLOORS[0]).map(({ x, z }) => ({
  x,
  z,
  x0: Math.max(x - 1, PIT.x0 + 0.05),
  x1: Math.min(x + 1, PIT.x1 - 0.05),
  z0: Math.max(z - 1, PIT.z0 + 0.05),
  z1: Math.min(z + 1, PIT.z1 - 0.05),
}))
/** The levels of the foundation: the blinding's top, the footings' top, the ground slab's top. */
export const FOUND = { blinding: PIT.y + 0.1, top: PIT.y + 0.7, slab: SLAB }

/**
 * A storey's stair: two flights round the well, a landing half-way at the
 * back. The first flight climbs northwards on the east side, the second
 * comes back on the west side and lands on the floor above at the well's edge.
 */
export function stairOf(f: Floor) {
  const risers = f.index === 0 ? 20 : 18
  const riser = f.h / risers
  const half = risers / 2
  const tread = 0.28
  const start = STAIR_VOID.z1
  const turn = start - (half - 1) * tread
  return { riser, half, tread, start, turn, y0: f.floor, mid: f.floor + f.h / 2, y1: f.floor + f.h, east: 1.8, west: 0.3, width: 1.15 }
}

/** The balconies of the first and second floors: one either side, a metre over the street. */
export const BALCONY = { depth: 1, spans: [[-9.6, -3.55], [3.55, 9.6]] as [number, number][] }
export const hasBalcony = (f: Floor) => f.index === 1 || f.index === 2

// ── The envelope ───────────────────────────────────────────────────────

export const BAYS = 6
export const BAY = (FRONTAGE - 0.6) / BAYS
export const bayX = (i: number) => -HALF + 0.3 + BAY * (i + 0.5)

/** What an opening is: a door onto a balcony or terrace, a window, the garage's door, a high window, the portal, the stair's window. */
export type HoleKind = 'door' | 'window' | 'garage' | 'high' | 'portal' | 'stair'
export interface Hole extends Opening {
  kind: HoleKind
}

const hole = (kind: HoleKind, a: number, w: number, y: number, h: number): Hole => ({ kind, a, w, y, h })

/** The street front, bay by bay. Heights are counted from the storey's floor, in lifts of wall. */
function front(f: Floor): Hole[] {
  if (f.index === 0) {
    return [hole('garage', bayX(0), 2.9, 0, 2.7), hole('high', bayX(1), 2.4, 2.1, 0.9), hole('portal', 0, 3.2, 0, 2.7), hole('high', bayX(4), 2.4, 2.1, 0.9), hole('high', bayX(5), 2.4, 2.1, 0.9)]
  }
  if (f.index === 5) return Array.from({ length: BAYS }, (_, i) => hole('door', bayX(i), 2.6, 0, 2.4))
  return Array.from({ length: BAYS }, (_, i) => (i === 2 || i === 3 ? hole('window', bayX(i), 1.5, 0.9, 1.5) : hole('door', bayX(i), 2.4, 0, 2.4)))
}

/** The back, onto the patio: windows, and the stair's on every floor. `a` runs the other way on a wall that faces north. */
function back(f: Floor): Hole[] {
  const bays = [0, 1, 4, 5]
  if (f.index === 0) return bays.map((i) => hole('high', -bayX(i), 2.4, 2.1, 0.9))
  return [...bays.map((i) => hole('window', -bayX(i), 1.5, 0.9, 1.5)), hole('stair', -1.05, 1.2, 0.9, 1.5)]
}

export interface Face extends Wall {
  openings: Hole[]
}

/** A storey's four walls: the street front, the back, and the two party walls. */
export function wallsOf(f: Floor): Face[] {
  return [
    { x: 0, z: f.z1, dir: SOUTH, length: FRONTAGE, openings: front(f) },
    { x: 0, z: BACK, dir: NORTH, length: FRONTAGE, openings: back(f) },
    { x: HALF, z: f.zc, dir: EAST, length: f.depth, openings: [] },
    { x: -HALF, z: f.zc, dir: WEST, length: f.depth, openings: [] },
  ]
}

/** The wall's layers, from its outer line inwards (m): facing brick, insulation, the lining. */
export const SKIN = { brick: [0.03, 0.15], insulation: [0.15, 0.23], lining: [0.24, 0.29] } as const

// ── The homes ──────────────────────────────────────────────────────────

export interface Home {
  floor: Floor
  /** Its place among its floor's homes, and how many they are. */
  i: number
  count: number
  x0: number
  x1: number
  z0: number
  z1: number
}

/** Where the front homes end and the back ones begin. */
export const SPLIT = -0.9

/** The 18 homes: four a floor from the first to the fourth (two on the street, two on the patio), two penthouses on the fifth. */
export const HOMES: Home[] = FLOORS.slice(1).flatMap((floor) => {
  const side = (i: number, count: number, x0: number, x1: number, z0: number, z1: number): Home => ({ floor, i, count, x0, x1, z0, z1 })
  if (floor.index === 5) return [side(0, 2, -9.7, -0.05, BACK + 0.3, floor.z1 - 0.3), side(1, 2, 0.05, 9.7, BACK + 0.3, floor.z1 - 0.3)]
  return [
    side(0, 4, -9.7, -0.05, SPLIT + 0.05, floor.z1 - 0.3),
    side(1, 4, 0.05, 9.7, SPLIT + 0.05, floor.z1 - 0.3),
    side(2, 4, -9.7, CORE.x0 - 0.05, BACK + 0.3, SPLIT - 0.05),
    side(3, 4, CORE.x1 + 0.05, 9.7, BACK + 0.3, SPLIT - 0.05),
  ]
})

// ── The second floor, room by room: the one the works are shown inside ──

/** The floor whose homes are fitted out before the eyes. */
export const SHOWN = FLOORS[2]

export interface Room {
  x0: number
  x1: number
  z0: number
  z1: number
  /** Porcelain tiles in the rooms and, of another colour, in the wet ones; stone on the landing. */
  floor: 'wood' | 'tiles' | 'stone'
  /** A bathroom or a kitchen: its walls are tiled. */
  wet?: boolean
}

export interface Partition extends Wall {
  /** A wall between homes, or round the stair: thicker. */
  thick?: boolean
}

/** A door of the homes: where it hangs and which way its wall runs. */
export interface Door {
  x: number
  z: number
  /** True on a wall that runs along x. */
  along: boolean
  w: number
  entrance?: boolean
}

/** The inner face of the outer walls: where the rooms begin. */
export const IN = { x: HALF - 0.29, north: BACK + 0.29, south: FRONT - 0.29 }

/** Where the wall between the core and the homes on the patio stands: clear of the lift's own. */
const CORE_WALL = CORE.x0 - 0.1

/** The west half of the floor (the east one mirrors it): a home on the street, a home on the patio. */
const WEST_ROOMS: Room[] = [
  // The home on the street: bathrooms and kitchen along the landing's side, the rooms on the front.
  { x0: -IN.x, x1: -7.7, z0: SPLIT, z1: 3.1, floor: 'tiles', wet: true },
  { x0: -7.7, x1: -4.4, z0: SPLIT, z1: 3.1, floor: 'tiles' },
  { x0: -4.4, x1: -2.6, z0: SPLIT, z1: 3.1, floor: 'tiles', wet: true },
  { x0: -2.6, x1: 0, z0: SPLIT, z1: 3.1, floor: 'wood' },
  { x0: -IN.x, x1: 0, z0: 3.1, z1: 4.3, floor: 'wood' },
  { x0: -IN.x, x1: -6.5, z0: 4.3, z1: IN.south, floor: 'wood' },
  { x0: -6.5, x1: -3.25, z0: 4.3, z1: IN.south, floor: 'wood' },
  { x0: -3.25, x1: 0, z0: 4.3, z1: IN.south, floor: 'wood' },
  // The home on the patio: living room and kitchen in one, a bedroom, a bathroom.
  { x0: -IN.x, x1: -6.45, z0: IN.north, z1: -3.2, floor: 'wood' },
  { x0: -IN.x, x1: -6.45, z0: -3.2, z1: SPLIT, floor: 'tiles' },
  { x0: -6.45, x1: CORE_WALL, z0: IN.north, z1: -3.9, floor: 'wood' },
  { x0: -6.45, x1: -4.6, z0: -3.9, z1: -2.15, floor: 'tiles', wet: true },
  { x0: -4.6, x1: CORE_WALL, z0: -3.9, z1: -2.15, floor: 'wood' },
  { x0: -6.45, x1: CORE_WALL, z0: -2.15, z1: SPLIT, floor: 'wood' },
]
const mirrorRoom = (r: Room): Room => ({ ...r, x0: -r.x1, x1: -r.x0 })

/** Every room of the floor, and the landing between the homes. */
export const ROOMS: Room[] = [
  ...WEST_ROOMS,
  ...WEST_ROOMS.map(mirrorRoom),
  { x0: CORE_WALL, x1: -CORE_WALL, z0: CORE.z1, z1: SPLIT, floor: 'stone' },
  { x0: CORE_WALL, x1: -0.4, z0: LIFT_VOID.z1, z1: CORE.z1, floor: 'stone' },
  { x0: STAIR_VOID.x0, x1: -CORE_WALL, z0: STAIR_VOID.z1, z1: CORE.z1, floor: 'stone' },
]

/** A wall along x at `z` from x0 to x1 (seen from the south), with its doors given by their x. */
const wx = (z: number, x0: number, x1: number, doors: [number, number][] = [], thick = false): Partition => ({
  x: (x0 + x1) / 2,
  z,
  dir: SOUTH,
  length: x1 - x0,
  openings: doors.map(([x, w]) => ({ a: x - (x0 + x1) / 2, w, y: 0, h: 2.1 })),
  thick,
})
/** A wall along z at `x` from z0 to z1 (seen from the east), with its doors given by their z. */
const wz = (x: number, z0: number, z1: number, doors: [number, number][] = [], thick = false): Partition => ({
  x,
  z: (z0 + z1) / 2,
  dir: EAST,
  length: z1 - z0,
  openings: doors.map(([z, w]) => ({ a: (z0 + z1) / 2 - z, w, y: 0, h: 2.1 })),
  thick,
})

const WEST_WALLS: Partition[] = [
  // Between the home on the street and the one on the patio, and the landing: the way in at its end.
  wx(SPLIT, -IN.x, 0, [[-1.3, 0.9]], true),
  // The home on the street: each column of the grid stands inside one of its walls.
  wx(3.1, -IN.x, -7.7, [[-8.7, 0.8]]),
  wx(3.1, -4.4, -2.6),
  wx(4.3, -IN.x, -6.5, [[-7.3, 0.8]]),
  wx(4.3, -3.25, 0, [[-2.2, 0.8]]),
  wz(-7.7, SPLIT, 3.1),
  wz(-4.4, SPLIT, 3.1),
  wz(-2.6, SPLIT, 3.1, [[1.5, 0.8]]),
  wz(-6.5, 4.3, IN.south),
  wz(-3.25, 4.3, IN.south),
  // The home on the patio.
  wz(-6.45, IN.north, -2.15),
  wx(-3.9, -6.45, CORE_WALL, [[-3.6, 0.8]]),
  wx(-2.15, -6.45, -4.6, [[-5.5, 0.7]]),
  wx(-2.15, -3.5, CORE_WALL),
  wz(-4.6, -3.9, -2.15),
  // The core's side: the patio home's way in, off the landing.
  wz(CORE_WALL, IN.north, SPLIT, [[-1.5, 0.9]], true),
]
const mirrorWall = (w: Partition): Partition => ({ ...w, x: -w.x, openings: w.openings.map((o) => ({ ...o, a: w.dir === SOUTH ? -o.a : o.a })) })

/** Every partition of the floor: the homes', the wall between the two homes on the street, the stair's. */
export const PARTITIONS: Partition[] = [...WEST_WALLS, ...WEST_WALLS.map(mirrorWall), wz(0, SPLIT, IN.south, [], true), wz(-0.4, IN.north, CORE.z1, [], true)]

/** Every door: one per opening of the partitions. */
export const DOORS: Door[] = PARTITIONS.flatMap((p) =>
  p.openings.map((o) => (p.dir === SOUTH ? { x: p.x + o.a, z: p.z, along: true, w: o.w, entrance: p.thick } : { x: p.x, z: p.z - o.a, along: false, w: o.w, entrance: p.thick })),
)

export { EAST, NORTH, SOUTH, WEST }
