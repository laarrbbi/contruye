import type { Void } from './siteKit'

/**
 * The numbers of the bank's tower: the town's big modern building, and the
 * works the construction lessons are also shown on (bank.ts). It is not the
 * course's example (that is the B+5 on the plot, siteGrid.ts): it is what the
 * lessons name and that building does not have. Two basements inside
 * diaphragm walls, piles under a raft, a core of reinforced concrete cast in
 * place, floors of steel and concrete, a skin of glass, a ventilated façade.
 *
 * Everything is in the bank's own space, as its model is drawn (places.ts):
 * +z is its front, on the avenue (east in the town), +x the side its core
 * stands on (north), y up, the pavement at 0.
 */

/** Where it stands in the town. Its front looks east: its own (x, z) is the town's (BANK.x + z, BANK.z − x). */
export const BANK = { x: 48, z: -17 }

// ── The finished building ──────────────────────────────────────────────

/** The podium: the banking hall, two storeys behind a colonnade. */
export const PW = 22
export const PD = 18
export const PH = 8
/** The tower: an office plate of glass, `SX` off the middle, storeys of `ST`. */
export const SX = -2
export const SW = 15
export const SD = 15
export const ST = 3.75
/** Nine storeys, a sky lobby set back, four more. */
export const LOWER = 9
export const UPPER = 4
export const LOBBY = PH + LOWER * ST
export const TOP = LOBBY + ST + UPPER * ST
/** The screen round the machines of the roof. */
export const CH = 2.6
/** The core that carries the tower, beside it. */
export const CX = 8
export const CW = 5
export const CD = 16.6
export const CT = TOP + 5.4

/** The lot: the plinth the building stands on. Under it the ground is hollow (town.ts), for the basements. */
export const LOT = { x0: -(PW + 0.8) / 2, x1: (PW + 0.8) / 2, z0: -(PD + 0.8) / 2, z1: (PD + 0.8) / 2 }
/** The same, in the town. */
export const LOT_TOWN = { x0: BANK.x + LOT.z0, x1: BANK.x + LOT.z1, z0: BANK.z - LOT.x1, z1: BANK.z - LOT.x0 }

// ── Below ground ───────────────────────────────────────────────────────

/** The hall's floor: the top of the plinth. */
export const GROUND = 0.45
/** The diaphragm walls round the lot: how thick, where their foot is, where their capping beam ends. */
export const WALL = 0.6
export const WALL_FOOT = -12.4
export const WALL_TOP = 0.04
export const CAP = 0.5
/** The room inside them. */
export const INNER = { x0: LOT.x0 + WALL, x1: LOT.x1 - WALL, z0: LOT.z0 + WALL, z1: LOT.z1 - WALL }
/** The floors of the two basements: the upper one, and the raft's top. */
export const B1 = -3
export const B2 = -6.3
export const RAFT = 1.2
/** The bottom of the dig, under the raft and its blinding. */
export const PIT = B2 - RAFT - 0.1
/** The lot's soil before the works. */
export const SOIL = 0.16
/** How far down the piles go. */
export const PILE_FOOT = -19
/** A floor of reinforced concrete: the basements', the ground's, the podium's roof. */
export const SLAB = 0.3

/** The diaphragm walls are cast in panels, one after another round the lot, from the north-east corner. */
export interface Panel {
  x: number
  z: number
  /** Along x (the north and south sides) or along z. */
  alongX: boolean
  length: number
}
export const PANELS: Panel[] = (() => {
  const out: Panel[] = []
  const side = (from: number, to: number, fixed: number, alongX: boolean, n: number) => {
    const step = (to - from) / n
    for (let i = 0; i < n; i++) {
      const at = from + step * (i + 0.5)
      out.push(alongX ? { x: at, z: fixed, alongX, length: Math.abs(step) } : { x: fixed, z: at, alongX, length: Math.abs(step) })
    }
  }
  const mx = WALL / 2
  // East, south, west, north: each side between the two it meets.
  side(LOT.x1, LOT.x0, LOT.z1 - mx, true, 8)
  side(LOT.z1 - WALL, LOT.z0 + WALL, LOT.x0 + mx, false, 6)
  side(LOT.x0, LOT.x1, LOT.z0 + mx, true, 8)
  side(LOT.z0 + WALL, LOT.z1 - WALL, LOT.x1 - mx, false, 6)
  return out
})()

// ── The structure ──────────────────────────────────────────────────────

/** The tower's plate: its edges. */
export const PLATE = { x0: SX - SW / 2, x1: SX + SW / 2, z0: -SD / 2, z1: SD / 2 }
/** The core's walls: their outer faces, and how thick. */
export const CORE = { x0: CX - CW / 2, x1: CX + CW / 2, z0: -CD / 2, z1: CD / 2, t: 0.35 }
/** What the core holds, along its length: a stair at each end, two lifts, the landing, the risers. */
export const CELLS = { stairA: [-7.95, -5.2], lifts: [-5.2, -0.4], landing: [-0.4, 2.4], risers: [2.4, 5.2], stairB: [5.2, 7.95] } as const
/** Where the core's cross walls stand. */
export const CROSS = [-5.2, -2.8, -0.4, 2.4, 5.2]
/** The two lift shafts: holes through every floor of the core. */
export const LIFTS: Void[] = [
  { x0: CORE.x0 + 2.2, x1: CORE.x1 - CORE.t, z0: -5.2 + 0.18, z1: -2.8 - 0.18 },
  { x0: CORE.x0 + 2.2, x1: CORE.x1 - CORE.t, z0: -2.8 + 0.18, z1: -0.4 - 0.18 },
]

/** The core's doors on the side of the floors, along it: [middle, width]. A stair, the lifts' lobby, the toilets, the risers, the other stair. */
export const DOORS: [number, number][] = [[-6.6, 1], [-2.8, 3], [1, 0.9], [3.8, 0.9], [6.6, 1]]
/** Where the lifts' doors stand, inside the core. */
export const LIFT_FRONT = CORE.x0 + 2.2
/** The car lift: the way down to the garage on a lot with no room for a ramp. Its shaft, against the west wall. */
export const CARLIFT: Void = { x0: -7.5, x1: -4.5, z0: INNER.z0, z1: -3.2 }

/** The tower's columns: two lines across the plate, three rows; the third line is the core. They go down to the raft. */
export const COLUMN_X = [-9, -2]
export const COLUMN_Z = [-7, 0, 7]
export const COLUMNS = COLUMN_X.flatMap((x) => COLUMN_Z.map((z) => ({ x, z })))
/** A pile under each column, eight under the core. */
export const PILES = [...COLUMNS.map((c) => ({ ...c, d: 1 })), ...[6.6, 9.4].flatMap((x) => [-6.6, -2.2, 2.2, 6.6].map((z) => ({ x, z, d: 0.8 })))]
/** The beams that run from line to line and on to the core, one every 2.33 m. */
export const BEAM_Z = [-7, -4.667, -2.333, 0, 2.333, 4.667, 7]

/** The podium's colonnade, as the finished building shows it. */
export const COLONNADE: { x: number; z: number }[] = (() => {
  const out: { x: number; z: number }[] = []
  for (let x = -PW / 2 + 0.5; x <= PW / 2 - 0.49; x += 3) for (const z of [PD / 2 - 0.4, -PD / 2 + 0.4]) out.push({ x, z })
  for (let k = 1; k < 6; k++) for (const x of [PW / 2 - 0.4, -PW / 2 + 0.4]) out.push({ x, z: -PD / 2 + 0.4 + (k * (PD - 0.8)) / 6 })
  return out
})()
/** The mezzanine over the hall. */
export const MEZZ = 4.1
/** The podium's roof: its slab's top, under the terrace's layers. Its deep white edge: where it starts, how tall, how far out its face. */
export const DECK_TOP = PH - 0.12
export const FASCIA = { y: PH - 1.5, h: 1.5, x: PW / 2 + 0.7, z: PD / 2 + 0.7 }

/**
 * The tower's storeys, from the podium's roof up. `floor` is where one walks,
 * `top` the floor of the storey over it. The tenth (index 9) is the sky lobby.
 */
export const STOREYS = Array.from({ length: LOWER + 1 + UPPER }, (_, index) => {
  const floor = PH + index * ST
  return { index, floor, top: floor + ST, lobby: index === LOWER }
})
export type Storey = (typeof STOREYS)[number]
/** A floor of steel and concrete: the beams' depth, the sheet they carry and the concrete poured on it. */
export const DECK = { beam: 0.45, sheet: 0.06, slab: 0.12 }
/** The office floor the plan opens: the third of the tower. */
export const OFFICE = STOREYS[2]

/** How high the plans cut: the heads of the doors. */
export const CUT = 2.15
/** The three plans: the plant under the garage, the garage and an office floor. Where each is cut, and how much of the lot it must show (across the screen, and up it). */
export const LEVELS = {
  plant: { y: B2 + CUT, width: PW + 4, depth: PD + 4 },
  garage: { y: B1 + CUT, width: PW + 4, depth: PD + 4 },
  office: { y: OFFICE.floor + CUT, width: PW + 4, depth: PD + 4 },
} as const
export type Level = keyof typeof LEVELS
/** The piece of the works (bank.ts) that must stand for each plan to have a floor to cut, and for the works to be worth seeing through. */
export const LEVEL_NEEDS: Record<Level, string> = { plant: 'bank.basement', garage: 'bank.basement', office: 'bank.frame.2' }
export const XRAY_NEEDS = 'bank.walls'
/** The view (bank.ts) that shows the works whole as they stand: the first whose piece is there, the last with nothing built. */
export const WHOLE_VIEWS = [
  ['bank.frame.4', 'tower'],
  ['bank.podium', 'base'],
  ['bank.walls', 'pit'],
  ['', 'lot'],
] as const

// ── Round the lot ──────────────────────────────────────────────────────

/** The hoarding: round the lot and the yard on the avenue's side, where the forecourt will be. */
export const YARD = { x0: -12, x1: 11.9, z0: -10, z1: 16.8 }
/** The gate, on the avenue. */
export const GATE = { x0: -9.4, x1: -4.2, z: YARD.z1 }
/** The pavement the yard stands on. */
export const WALK = 0.18
/** Where the tower crane stands: in the yard, off the core's end. */
export const CRANE = { x: 8, z: 12.4 }
