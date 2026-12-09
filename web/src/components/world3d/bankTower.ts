import { type Group, type Material, type Object3D } from 'three'
import { BEAM_Z, CARLIFT, CD, CH, COLONNADE, COLUMNS, COLUMN_X, CORE, CRANE, CT, CW, CX, DECK, DECK_TOP, FASCIA, GROUND, MEZZ, OFFICE, PD, PH, PLATE, PW, SD, SLAB, ST, SW, SX, TOP, WALK, type Storey } from './bankGrid'
import { BACK, cradle, crownPosts, DOOR, ring, skyLobby } from './bankParts'
import { column, coreFloor, coreStairs, CORE_VOID, flatSlab, verticals, wallX, wallZ, type BankWorks, type Post, type Spec } from './bankWorks'
import { box, Builder, clamp01, easeOutBack, group, inOrder, lerp, popping, slice, spreading, type Reveal } from './kit'
import { hang, layStrips, rod, tag, towerCrane, worker, type Point, type Void } from './siteKit'

/**
 * The bank's works above ground, stage by stage, each a film (kit.ts): the
 * tower crane that grows with the building, the podium cast in place, the
 * tower's storeys (the core's walls of reinforced concrete, then columns and
 * beams of steel and the floor poured on its sheet), the core's ventilated
 * façade, the podium's insulation under its render, the skin of glass, the
 * hall's, and the roofs with their test.
 *
 * What the course names is tagged with its term; what it does not (the crane,
 * the sheet under the floors, the rails the panels hang from) is drawn and
 * left unnamed.
 */

// ── The tower crane ────────────────────────────────────────────────────

/** Its mast goes up in sections of 3 m: how many it starts with, and how many it ends with, over the core's head. */
const SECTIONS = 26
const FIRST = 10
const REACH = 30

export interface CraneWorks {
  root: Group
  duration: number
  set(t: number): void
  tick(seconds: number): void
  /** How high the building has got: the crane climbs to stay over it, and is tied to the core as it does. */
  reach(top: number): void
}

/** The tower crane, in the yard off the core's end: it climbs as the building does. */
export function crane(w: BankWorks): CraneWorks {
  const c = towerCrane(0.1 + SECTIONS * 3, REACH, 1.2)
  c.root.position.set(CRANE.x, WALK, CRANE.z)
  const mastUp = inOrder(c.mast)
  // Its ties to the core, one every six sections.
  const ties = [7, 13, 19].map((n) => {
    const y = 0.1 + n * 3
    const b = new Builder()
    for (const [x, to] of [[-0.6, CORE.x0 + 1], [0.6, CORE.x1 - 1]] as const) rod(b, w.m.steel, [CRANE.x + x, WALK + y, CRANE.z - 0.6], [to, WALK + y, CORE.z1], 0.14)
    return { n, tie: b.build() }
  })
  const root = group(c.root, ...ties.map((t) => t.tie))
  let erected = 0
  let sections = FIRST
  let built = GROUND
  /** Its jib over the tower, slewing either side of it. */
  const over = Math.atan2(CRANE.z, SX - CRANE.x)
  let slew = 0.7
  const swing = () => {
    c.head.rotation.y = over + Math.sin(slew) * 0.55
    c.trolley.position.x = REACH * (0.4 + 0.14 * Math.sin(slew * 1.7))
    hang(c, Math.max(3, 0.1 + sections * 3 - built - 7 + 2 * Math.sin(slew * 1.3)))
  }
  const apply = () => {
    mastUp((sections * slice(erected, 0, 0.78)) / SECTIONS)
    c.head.position.y = 0.1 + sections * 3
    const k = slice(erected, 0.78, 1)
    c.head.visible = k > 0.001
    c.head.scale.setScalar(Math.max(0.0001, easeOutBack(k)))
    for (const t of ties) t.tie.visible = erected >= 1 && sections >= t.n + 3 && built >= 0.1 + t.n * 3
    swing()
  }
  return {
    root,
    duration: 3,
    set(t) {
      erected = t
      root.visible = t > 0.001
      apply()
    },
    tick(dt) {
      slew += dt * 0.1
      swing()
    },
    reach(top) {
      built = top
      sections = Math.min(SECTIONS, Math.max(FIRST, Math.ceil((top + 13) / 3)))
      apply()
    },
  }
}

// ── The podium ─────────────────────────────────────────────────────────

/** The car lift where it comes up into the hall: its enclosure, open on the street. */
const LIFT_HALL = { ...CARLIFT, z0: -(PD - 1.4) / 2 }
const LIFT_HEAD = 3
const inLift = (x: number, z: number) => x > LIFT_HALL.x0 && x < LIFT_HALL.x1 && z > LIFT_HALL.z0 && z < LIFT_HALL.z1
/** The mezzanine over the back of the hall. */
const MEZZ_XS = [-9.9, -7, -4.5, -2, 0.5, 3, CORE.x0]
const MEZZ_Z: [number, number] = [-7.9, 1.5]
const onMezz = (x: number, z: number) => x > MEZZ_XS[0] && x < CORE.x0 && z > MEZZ_Z[0] && z < MEZZ_Z[1]
/** The podium's roof: out to the inside of its deep edge. */
const ROOF_XS = [-11.3, -9.5, -7, -4.5, -2, 0.5, 3, CORE.x0, 8, CORE.x1, 11.3]

/**
 * The podium, from the street to the terrace: the tower's columns and the
 * core's walls, the colonnade and the beam on its heads, the mezzanine, the
 * roof that will be the terrace and its deep edge. All of it reinforced
 * concrete cast in place.
 */
export function podium(w: BankWorks): Spec {
  const { m } = w
  const under = DECK_TOP - SLAB
  const head = GROUND + PH - 1.4
  const posts: Post[] = [...COLUMNS.map((c) => ({ ...c, size: 0.8 })), ...COLONNADE.map((c) => ({ ...c, size: 0.56, h: head - GROUND }))]
  const up = verticals(m, GROUND, under - GROUND, posts, {
    core: [[GROUND, MEZZ - GROUND], [MEZZ, PH - MEZZ]],
    more(cast) {
      ring(cast, m.concrete, head, under - head, PW / 2 - 0.1, PD / 2 - 0.1, 0.6)
      for (const x of [LIFT_HALL.x0 + 0.1, LIFT_HALL.x1 - 0.1]) wallZ(cast, m.concrete, x, 0.2, LIFT_HALL.z0, LIFT_HALL.z1, GROUND, LIFT_HEAD)
      wallX(cast, m.concrete, LIFT_HALL.z1 - 0.1, 0.2, LIFT_HALL.x0 + 0.2, LIFT_HALL.x1 - 0.2, GROUND, LIFT_HEAD)
      cast.box(m.concrete, LIFT_HALL.x1 - LIFT_HALL.x0, 0.2, LIFT_HALL.z1 - LIFT_HALL.z0, (LIFT_HALL.x0 + LIFT_HALL.x1) / 2, GROUND + LIFT_HEAD, (LIFT_HALL.z0 + LIFT_HALL.z1) / 2)
    },
  })
  const mezz = flatSlab(m, MEZZ, MEZZ_XS, MEZZ_Z[0], MEZZ_Z[1], [], (x, z) => (inLift(x, z) ? GROUND + LIFT_HEAD + 0.2 : GROUND))
  const roof = flatSlab(m, DECK_TOP, ROOF_XS, -9.3, 9.3, [CORE_VOID], (x, z) => (onMezz(x, z) ? MEZZ : inLift(x, z) ? null : GROUND))
  const edge = new Builder()
  ring(edge, m.concrete, FASCIA.y, DECK_TOP - FASCIA.y, FASCIA.x - 0.15, FASCIA.z - 0.15, 0.25)
  const fascia = tag(edge.build(), 'cast_in_place')
  const floors = new Builder()
  coreFloor(floors, m.concrete, MEZZ)
  coreFloor(floors, m.concrete, PH)
  const flights = new Builder()
  coreStairs(flights, m.concrete, GROUND, MEZZ)
  coreStairs(flights, m.concrete, MEZZ, PH)
  const stairs = tag(group(floors.build(), flights.build()), 'stairs')

  const men = new Builder()
  worker(men, -7, DECK_TOP, 8.4, 0.4, 0)
  worker(men, -1, DECK_TOP, -8.5, 2.4, 1)
  worker(men, -10.4, DECK_TOP, 2, 4.2, 0)
  const crew = men.build()

  const POURS: [number, number, number][] = [[0.14, 0.26, under], [0.38, 0.46, MEZZ], [0.68, 0.84, DECK_TOP]]
  return {
    root: group(up.cages, up.forms, up.cast, mezz.deck, mezz.steel, mezz.slab, roof.deck, roof.steel, roof.slab, fascia, stairs, crew),
    duration: 9,
    lead: 0.96,
    stage: 'structure',
    captions: [
      { at: 0, key: 'rebar' },
      { at: 0.14, key: 'cast_in_place' },
      { at: 0.28, key: 'flat_slabs' },
      { at: 0.38, key: 'pour' },
      { at: 0.5, key: 'flat_slabs' },
      { at: 0.6, key: 'rebar' },
      { at: 0.68, key: 'pour' },
      { at: 0.9, key: 'stairs' },
    ],
    tracks: [
      { from: 0, to: 0.08, show: inOrder(up.cages), out: [0.27, 0.29] },
      { from: 0.06, to: 0.16, show: inOrder(up.forms), out: [0.24, 0.28] },
      { from: 0.14, to: 0.26, show: inOrder(up.cast) },
      { from: 0.28, to: 0.34, show: inOrder(mezz.deck), out: [0.48, 0.52] },
      { from: 0.33, to: 0.38, show: inOrder(mezz.steel), out: [0.46, 0.47] },
      { from: 0.38, to: 0.46, show: inOrder(mezz.slab) },
      { from: 0.5, to: 0.6, show: inOrder(roof.deck), out: [0.9, 0.96] },
      { from: 0.6, to: 0.68, show: inOrder(roof.steel), out: [0.84, 0.85] },
      { from: 0.68, to: 0.84, show: inOrder(roof.slab) },
      { from: 0.84, to: 0.94, show: inOrder(fascia) },
      { from: 0.9, to: 1, show: inOrder(stairs) },
      { from: 0.69, to: 0.72, show: popping(crew), out: [0.84, 0.87] },
    ],
    also(t) {
      let at: Point | null = null
      for (const [from, to, y] of POURS) if (t > from && t < to) at = [lerp(-8, 8, slice(t, from, to)), y, lerp(6, -4, slice(t, from, to))]
      w.pour('podium', at)
    },
  }
}

// ── The tower's storeys ────────────────────────────────────────────────

/** How far the floors stop short of the plate's edge on its three glazed sides: the skin hangs in front of them. */
const EDGE = 0.16
const DECK_XS = [PLATE.x0 + EDGE, -7, -4.5, -2, 0.5, 3, PLATE.x1]
const DECK_Z: [number, number] = [PLATE.z0 + EDGE, PLATE.z1 - EDGE]

/**
 * One storey of the tower: the core's walls cast in place inside their
 * formwork, then the steel (columns, the two girders across them, the beams
 * that run on to the core), the sheet laid on it, its mesh and the concrete
 * poured on top. The floor it makes is the storey above's.
 */
export function frame(w: BankWorks, s: Storey, officeCut: number): Spec & { nets: Object3D } {
  const { m } = w
  const cut = s.index === OFFICE.index ? officeCut : undefined
  const base = s.index === 0 ? DECK_TOP : s.floor
  const steelTop = s.top - DECK.slab - DECK.sheet
  const lift = verticals(m, s.floor, ST, [], { cut })

  const posts = new Builder()
  for (const c of COLUMNS) column(posts, m.steelwork, c.x, c.z, 0.4, base, steelTop - 0.6 - base, cut)
  const columns = tag(posts.build(), 'steel')
  const iron = new Builder()
  for (const x of COLUMN_X) iron.box(m.steelwork, 0.3, 0.6, DECK_Z[1] - DECK_Z[0], x, steelTop - 0.6, 0)
  for (const z of BEAM_Z) iron.box(m.steelwork, CORE.x0 - DECK_XS[0], DECK.beam, 0.2, (CORE.x0 + DECK_XS[0]) / 2, steelTop - DECK.beam, z, { cast: false })
  const beams = tag(iron.build(), 'steel')

  const laid = new Builder()
  layStrips(laid, m.sheet, DECK_XS, DECK_Z[0], DECK_Z[1], steelTop, DECK.sheet, [], { cast: false })
  const sheet = laid.build()
  const net = new Builder()
  layStrips(net, m.mesh, DECK_XS, DECK_Z[0] + 0.1, DECK_Z[1] - 0.1, s.top - DECK.slab + 0.02, 0.02, [], { cast: false })
  const mesh = tag(net.build(), 'rebar')
  const poured = new Builder()
  layStrips(poured, m.concrete, DECK_XS, DECK_Z[0], DECK_Z[1], s.top - DECK.slab, DECK.slab)
  const slab = tag(poured.build(), 'slabs')

  const floors = new Builder()
  coreFloor(floors, m.concrete, s.top)
  const flights = new Builder()
  coreStairs(flights, m.concrete, s.floor, s.top)
  const stairs = tag(group(floors.build(), flights.build()), 'stairs')

  // The orange nets on the floor's three open edges, until the skin closes the storey over it.
  const guard = new Builder()
  guard.box(m.net, 0.03, 1, SD - 0.2, PLATE.x0 + 0.1, s.top, 0, { cast: false })
  for (const z of [PLATE.z0 + 0.1, PLATE.z1 - 0.1]) guard.box(m.net, SW - 0.2, 1, 0.03, SX, s.top, z, { cast: false })
  const nets = guard.build('nets')

  const men = new Builder()
  worker(men, -6, s.top, 3, 0.5, 0)
  worker(men, 1.5, s.top, -4, 2.6, 1)
  const crew = men.build()

  const first = s.index === 0
  return {
    root: group(lift.cages, lift.forms, lift.cast, columns, beams, sheet, mesh, slab, stairs, nets, crew),
    nets,
    duration: first ? 6.5 : 2.6,
    lead: first ? 0.97 : 0.6,
    stage: 'structure',
    captions: [{ at: 0, key: 'rebar' }, { at: 0.1, key: 'cast_in_place' }, { at: 0.3, key: 'steel' }, { at: 0.6, key: 'slabs' }, { at: 0.8, key: 'pour' }],
    tracks: [
      { from: 0, to: 0.07, show: inOrder(lift.cages), out: [0.28, 0.3] },
      { from: 0.05, to: 0.11, show: inOrder(lift.forms), out: [0.27, 0.31] },
      { from: 0.1, to: 0.27, show: inOrder(lift.cast) },
      { from: 0.3, to: 0.4, show: inOrder(columns) },
      { from: 0.4, to: 0.6, show: inOrder(beams) },
      { from: 0.6, to: 0.72, show: inOrder(sheet) },
      { from: 0.72, to: 0.8, show: inOrder(mesh), out: [0.96, 0.97] },
      { from: 0.8, to: 0.96, show: inOrder(slab) },
      { from: 0.9, to: 1, show: inOrder(stairs) },
      { from: 0.62, to: 0.66, show: popping(crew), out: [0.96, 0.99] },
    ],
  }
}

/** The core's head over the tower's roof: the lifts' machines are in it. Its walls, and the slab that closes it. */
export function head(w: BankWorks): Spec {
  const { m } = w
  const lift = verticals(m, TOP, CT - TOP - 0.3, [])
  const cap = tag(box(CW, 0.3, CD, CX, CT - 0.3, 0, m.concrete), 'cast_in_place')
  // The kerb round the tower's roof: what its screen will stand on and its membrane turn up against.
  const kerbs = new Builder()
  for (const z of [PLATE.z0 + 0.3, PLATE.z1 - 0.3]) kerbs.box(m.concrete, PLATE.x1 - DECK_XS[0], 0.3, 0.28, (PLATE.x1 + DECK_XS[0]) / 2, TOP, z)
  kerbs.box(m.concrete, 0.28, 0.3, SD - 0.9, PLATE.x0 + 0.3, TOP, 0)
  const kerb = kerbs.build()
  return {
    root: group(lift.cages, lift.forms, lift.cast, cap, kerb),
    duration: 3.2,
    lead: 0.95,
    stage: 'structure',
    captions: [{ at: 0, key: 'rebar' }, { at: 0.2, key: 'cast_in_place' }, { at: 0.6, key: 'pour' }],
    tracks: [
      { from: 0, to: 0.14, show: inOrder(lift.cages), out: [0.58, 0.6] },
      { from: 0.1, to: 0.22, show: inOrder(lift.forms), out: [0.56, 0.62] },
      { from: 0.2, to: 0.56, show: inOrder(lift.cast) },
      { from: 0.6, to: 0.82, show: spreading(cap, 'z', -1) },
      { from: 0.82, to: 1, show: inOrder(kerb) },
    ],
  }
}

// ── The envelope ───────────────────────────────────────────────────────

/** How far the core's ventilated façade stands off its concrete: the insulation, the air behind the panels, the panels. */
const WOOL = 0.08
const AIR = 0.09
const PANEL = 0.03
const OUT = WOOL + AIR + PANEL
/** The core's façade is in two heights: under the podium's roof, and from its terrace to the top. */
const CLAD: [number, number, number][] = [
  [GROUND, DECK_TOP - SLAB, 5],
  [PH + 0.1, CT, 38],
]
/** The glass that lights each stair, up the core's ends: between which rows of the upper height. */
const SLOT = { w: 1.1, from: 1, to: 33 }

/**
 * The core's ventilated façade: insulation fixed to the concrete, the rails
 * the panels hang from, and the panels, with air behind them. Then what
 * finishes it: the glass of the stairs, the dark joint against the tower, its
 * cap, and the screen round the machines of the tower's roof.
 */
export function cladding(w: BankWorks): Spec {
  const { m } = w
  const { x0, x1, z0, z1 } = CORE
  const wool = new Builder()
  const rails = new Builder()
  const panels = new Builder()
  const flat = { cast: false }
  /** The faces: the long one (north), the two ends, and over the tower's roof the side that looks on it. */
  const NORTH = 6
  CLAD.forEach(([from, to, rows], zone) => {
    const h = (to - from) / rows
    for (let r = 0; r < rows; r++) {
      const y = from + r * h
      const slot = zone === 1 && r >= SLOT.from && r < SLOT.to
      // The long face.
      const wide = (z1 - z0 + 2 * OUT) / NORTH
      for (let i = 0; i < NORTH; i++) {
        const z = z0 - OUT + wide * (i + 0.5)
        wool.box(m.wool, WOOL, h - 0.02, wide - 0.02, x1 + WOOL / 2, y, z, flat)
        panels.box(m.panelWarm, PANEL, h - 0.03, wide - 0.03, x1 + OUT - PANEL / 2, y, z)
      }
      // The ends: either side of the stair's glass where there is one.
      for (const s of [-1, 1]) {
        const z = s * (z1 + OUT)
        const runs: [number, number][] = slot ? [[x0, CX - SLOT.w / 2], [CX + SLOT.w / 2, x1 + OUT]] : [[x0, CX], [CX, x1 + OUT]]
        for (const [a, c] of runs) {
          wool.box(m.wool, c - a - 0.02, h - 0.02, WOOL, (a + c) / 2, y, s * (z1 + WOOL / 2), flat)
          panels.box(m.panelWarm, c - a - 0.03, h - 0.03, PANEL, (a + c) / 2, y, z - (s * PANEL) / 2)
        }
      }
      // Over the roof, the last row of the side that looks on the tower.
      if (y >= CT - 1.6) {
        wool.box(m.wool, WOOL, h - 0.02, z1 - z0, x0 - WOOL / 2, y, 0, flat)
        panels.box(m.panelWarm, PANEL, h - 0.03, z1 - z0 + 2 * OUT, x0 - OUT + PANEL / 2, y, 0)
      }
    }
    // The rails, floor to top, at every joint.
    for (let i = 0; i <= NORTH; i++) rails.box(m.profile, AIR, to - from, 0.06, x1 + WOOL + AIR / 2, from, z0 - OUT + ((z1 - z0 + 2 * OUT) / NORTH) * i + (i === 0 ? 0.03 : i === NORTH ? -0.03 : 0), flat)
    for (const s of [-1, 1]) for (const x of [x0 + 0.05, CX - SLOT.w / 2 - 0.05, CX + SLOT.w / 2 + 0.05, x1 + OUT - 0.05]) rails.box(m.profile, 0.06, to - from, AIR, x, from, s * (z1 + WOOL + AIR / 2), flat)
  })
  const insulation = tag(wool.build(), 'insulation')
  const profiles = rails.build()
  const skin = tag(panels.build(), 'ventilated')

  // The stairs' glass, the dark joint between the core and the tower, the cap.
  const [from, to, rows] = CLAD[1]
  const row = (to - from) / rows
  const rest = new Builder()
  for (const s of [-1, 1]) rest.box(m.ribbon, SLOT.w, (SLOT.to - SLOT.from) * row, 0.06, CX, from + SLOT.from * row, s * (z1 + OUT - 0.05), flat)
  for (const s of [-1, 1]) rest.box(m.darkAlu, 0.45, TOP - PH - 0.1, PLATE.z0 + CD / 2 + OUT, x0 - 0.225, PH + 0.1, s * (PLATE.z1 + (z1 + OUT - PLATE.z1) / 2), flat)
  rest.box(m.darkAlu, 0.45, CT - 1.6 - TOP, z1 - z0 + 2 * OUT, x0 - 0.225, TOP, 0)
  ring(rest, m.alu, CT, 0.3, (CW + 0.3) / 2 + OUT, (CD + 0.3) / 2 + OUT, 0.5, {}, CX)
  rest.cyl(m.steel, 0.16, 7.8, CX, CT, 4.6, flat)
  rest.box(m.fire, 0.3, 0.3, 0.3, CX, CT + 7.8, 4.6, flat)
  const finish = rest.build()

  // The screen round the tower's roof: posts on its kerb, dark panels on them.
  const posts = new Builder()
  const screen = new Builder()
  crownPosts(posts, m.steel)
  for (const z of [PLATE.z1 - 0.15, PLATE.z0 + 0.15]) for (let k = 0; k < 10; k++) screen.box(m.panelDark, SW / 10 - 0.02, CH, 0.3, PLATE.x0 + (SW / 10) * (k + 0.5), TOP, z)
  for (let k = 0; k < 10; k++) screen.box(m.panelDark, 0.3, CH, (SD - 0.6) / 10 - 0.02, PLATE.x0 + 0.15, TOP, PLATE.z0 + 0.3 + ((SD - 0.6) / 10) * (k + 0.5))
  const crown = group(posts.build(), screen.build())

  return {
    root: group(insulation, profiles, skin, finish, crown),
    duration: 9,
    lead: 0.96,
    stage: 'facade',
    captions: [{ at: 0, key: 'insulation' }, { at: 0.3 }, { at: 0.45, key: 'ventilated' }, { at: 0.86 }],
    tracks: [
      { from: 0, to: 0.32, show: inOrder(insulation) },
      { from: 0.3, to: 0.45, show: inOrder(profiles) },
      { from: 0.45, to: 0.84, show: inOrder(skin) },
      { from: 0.84, to: 0.9, show: inOrder(finish) },
      { from: 0.9, to: 1, show: inOrder(crown) },
    ],
  }
}

/**
 * The podium's deep edge: insulation fixed on the outside of its concrete
 * (SATE) and the render over it, white. The colonnade is rendered with it.
 */
export function sate(w: BankWorks): Spec {
  const { m } = w
  const flat = { cast: false }
  const boards = new Builder()
  const T = 0.12
  const fx = FASCIA.x - 0.03
  const fz = FASCIA.z - 0.03
  const h = (DECK_TOP - FASCIA.y) / 2
  for (const r of [0, 1]) {
    const y = FASCIA.y + r * h
    const nx = Math.round((2 * fx) / 1.2)
    for (let i = 0; i < nx; i++) for (const s of [-1, 1]) boards.box(m.eps, (2 * fx) / nx - 0.015, h - 0.015, T, -fx + ((2 * fx) / nx) * (i + 0.5), y, s * (fz - T / 2), flat)
    const nz = Math.round((2 * (fz - T)) / 1.2)
    for (let i = 0; i < nz; i++) for (const s of [-1, 1]) boards.box(m.eps, T, h - 0.015, (2 * (fz - T)) / nz - 0.015, s * (fx - T / 2), y, -(fz - T) + ((2 * (fz - T)) / nz) * (i + 0.5), flat)
  }
  const eps = tag(boards.build(), 'sate')
  const coat = new Builder()
  ring(coat, m.white, FASCIA.y - 0.03, PH - FASCIA.y + 0.03, FASCIA.x, FASCIA.z, 0.03)
  ring(coat, m.white, FASCIA.y - 0.03, 0.03, FASCIA.x - 0.03, FASCIA.z - 0.03, 0.4, flat)
  const render = tag(coat.build(), 'sate')
  const sleeves = new Builder()
  for (const c of COLONNADE) sleeves.box(m.white, 0.6, PH - 1.4, 0.6, c.x, GROUND, c.z)
  const columns = sleeves.build()
  return {
    root: group(eps, render, columns),
    duration: 5,
    lead: 0.95,
    stage: 'facade',
    captions: [{ at: 0, key: 'sate' }],
    tracks: [
      { from: 0, to: 0.5, show: inOrder(eps) },
      { from: 0.5, to: 0.78, show: inOrder(render) },
      { from: 0.74, to: 1, show: inOrder(columns) },
    ],
  }
}

/** A storey of the tower's skin: units of glass in aluminium, a storey high, hung in front of the floors' edges. */
const UNIT = 1.5
const GLASS = 0.14
/**
 * One storey of the skin: its units hung one after another round the three
 * glazed sides, the band that closes the floor's edge, and the fins on the
 * sides the sun reaches. The sky lobby's storey is glazed behind its terrace.
 */
export function skin(w: BankWorks, s: Storey): Spec {
  const { m } = w
  const flat = { cast: false }
  const glass = new Builder()
  if (s.lobby) {
    const gx = [PLATE.x0 + BACK, PLATE.x1 - BACK]
    const gz = PLATE.z1 - BACK
    for (const z of [gz - 0.05, -gz + 0.05]) glass.box(m.hall, gx[1] - gx[0], ST, 0.1, SX, s.floor, z, flat)
    for (const x of [gx[0] + 0.05, gx[1] - 0.05]) glass.box(m.hall, 0.1, ST, 2 * gz - 0.2, x, s.floor, 0, flat)
  } else {
    const n = Math.round(SW / UNIT)
    for (let i = 0; i < n; i++) glass.box(m.curtain, UNIT, ST, GLASS, PLATE.x1 - UNIT * (i + 0.5), s.floor, PLATE.z1 - GLASS / 2)
    for (let i = 0; i < n; i++) glass.box(m.curtain, GLASS, ST, UNIT, PLATE.x0 + GLASS / 2, s.floor, PLATE.z1 - UNIT * (i + 0.5))
    for (let i = 0; i < n; i++) glass.box(m.curtain, UNIT, ST, GLASS, PLATE.x0 + UNIT * (i + 0.5), s.floor, PLATE.z0 + GLASS / 2)
  }
  const units = tag(glass.build(), 'joinery')

  const trim = new Builder()
  const bandAt = (y: number) => {
    for (const z of [PLATE.z1 + 0.035, PLATE.z0 - 0.035]) trim.box(m.alu, SW + 0.14, 0.12, 0.07, SX, y - 0.06, z, flat)
    trim.box(m.alu, 0.07, 0.12, SD, PLATE.x0 - 0.035, y - 0.06, 0, flat)
  }
  bandAt(s.floor)
  if (s.top >= TOP - 0.01) bandAt(TOP)
  // What carries the storeys over the lobby shows on its terrace, behind its rail of glass, under the floor that sails over it.
  if (s.lobby) skyLobby(trim, m.alu, m.railGlass, s.floor, s.top)
  const band = trim.build()

  const blades = new Builder()
  for (let k = 0; k <= 10; k++) {
    blades.box(m.alu, 0.6, ST, 0.11, PLATE.x0 - 0.3, s.floor, PLATE.z0 + k * UNIT, flat)
    blades.box(m.alu, 0.11, ST, 0.6, PLATE.x0 + k * UNIT, s.floor, PLATE.z0 - 0.3, flat)
  }
  const fins = blades.build()

  const first = s.index === 0
  return {
    root: group(units, band, fins),
    duration: first ? 4.5 : 1.8,
    lead: first ? 0.97 : 0.55,
    stage: 'facade',
    captions: [{ at: 0, key: 'joinery' }, { at: 0.45, key: 'glazing' }, { at: 0.8 }],
    tracks: [
      { from: 0.02, to: 0.8, show: inOrder(units) },
      { from: 0.78, to: 0.88, show: inOrder(band) },
      { from: 0.86, to: 1, show: inOrder(fins) },
    ],
  }
}

/** Where the hall's glass is divided, along its two long sides: on the colonnade's columns, up to the core. */
const HALL_X = [-(PW - 1.4) / 2, -7.5, -4.5, -1.5, 1.5, 4.5, CORE.x0]
const HALL_Z = (PD - 1.4) / 2
const HALL_TOP = GROUND + PH - 1.2

/**
 * The banking hall's own glass, behind the colonnade: the stone of its
 * plinth, the mullions, the panes in two heights with the band of the
 * mezzanine between them, the revolving door and the canopy over the way in.
 */
export function hall(w: BankWorks): Spec {
  const { m } = w
  const flat = { cast: false }
  const stone = new Builder()
  ring(stone, m.base, WALK, GROUND - WALK + 0.02, PW / 2 + 0.43, PD / 2 + 0.43, 0.03, flat)
  ring(stone, m.base, GROUND, 0.02, PW / 2 + 0.4, PD / 2 + 0.4, 1.1, flat)
  const plinth = stone.build()

  const bars = new Builder()
  const panes = new Builder()
  const south = HALL_X[0]
  const tiers: [number, number][] = [[GROUND + 0.02, MEZZ - 0.06], [MEZZ + 0.06, HALL_TOP]]
  // The two long sides, bay by bay; the bay of the car lift's door (on the back street) and the revolving door's (on the avenue) are theirs.
  for (const s of [1, -1]) {
    for (let i = 0; i < HALL_X.length - 1; i++) {
      const a = HALL_X[i]
      const c = HALL_X[i + 1]
      bars.box(m.darkAlu, 0.08, HALL_TOP - GROUND, 0.14, c, GROUND, s * HALL_Z, flat)
      tiers.forEach(([y0, y1], tier) => {
        const door = tier === 0 && ((s < 0 && a === -7.5) || (s > 0 && a === -1.5))
        if (!door) panes.box(m.hall, c - a - 0.08, y1 - y0, 0.08, (a + c) / 2, y0, s * HALL_Z, flat)
      })
    }
  }
  // The short side, on the insurer's.
  const nz = 6
  for (let i = 0; i <= nz; i++) bars.box(m.darkAlu, 0.14, HALL_TOP - GROUND, 0.08, south, GROUND, -HALL_Z + ((2 * HALL_Z) / nz) * i, flat)
  for (let i = 0; i < nz; i++) for (const [y0, y1] of tiers) panes.box(m.hall, 0.08, y1 - y0, (2 * HALL_Z) / nz - 0.08, south, y0, -HALL_Z + ((2 * HALL_Z) / nz) * (i + 0.5), flat)
  // Over the car lift's door, the rest of its bay.
  panes.box(m.hall, 2.92, MEZZ - 0.06 - GROUND - DOOR, 0.08, -6, GROUND + DOOR, -HALL_Z, flat)
  const mullions = tag(bars.build(), 'joinery')
  const glass = tag(panes.build(), 'glazing')

  const strip = new Builder()
  for (const s of [1, -1]) strip.box(m.darkAlu, CORE.x0 - south + 0.1, 0.12, 0.2, (CORE.x0 + south) / 2, MEZZ - 0.06, s * HALL_Z, flat)
  strip.box(m.darkAlu, 0.2, 0.12, 2 * HALL_Z, south, MEZZ - 0.06, 0, flat)
  const band = strip.build()

  // The way in: the revolving door in its bay, and the canopy on two columns.
  const way = new Builder()
  way.cyl(m.pane, 2.3, 2.9, 0, GROUND, HALL_Z + 0.3, flat)
  way.cyl(m.darkAlu, 2.5, 0.16, 0, GROUND + 2.9, HALL_Z + 0.3, flat)
  way.box(m.hall, 2.92, MEZZ - 0.06 - GROUND - 3.06, 0.08, 0, GROUND + 3.06, HALL_Z, flat)
  for (const x of [-1.285, 1.285]) way.box(m.hall, 0.35, 3.04, 0.08, x, GROUND + 0.02, HALL_Z, flat)
  const door = tag(way.build(), 'joinery')
  const over = new Builder()
  for (const x of [-3.6, 3.6]) over.cyl(m.alu, 0.24, 4.2 - WALK - 0.05, x, WALK + 0.05, PD / 2 + 3.7)
  over.box(m.white, 8, 0.28, 4.2, 0, 4.2, PD / 2 + 2)
  const canopy = over.build()

  return {
    root: group(plinth, mullions, glass, band, door, canopy),
    duration: 6,
    lead: 0.96,
    stage: 'facade',
    captions: [{ at: 0 }, { at: 0.15, key: 'joinery' }, { at: 0.35, key: 'glazing' }, { at: 0.82, key: 'joinery' }, { at: 0.9 }],
    tracks: [
      { from: 0, to: 0.15, show: inOrder(plinth) },
      { from: 0.15, to: 0.35, show: inOrder(mullions) },
      { from: 0.35, to: 0.75, show: inOrder(glass) },
      { from: 0.75, to: 0.82, show: inOrder(band) },
      { from: 0.82, to: 0.9, show: inOrder(door) },
      { from: 0.9, to: 1, show: inOrder(canopy) },
    ],
  }
}

// ── The roofs ──────────────────────────────────────────────────────────

/** The plate, as a hole in the podium's terrace. */
const PLATE_VOID: Void = { x0: PLATE.x0, x1: PLATE.x1, z0: PLATE.z0, z1: PLATE.z1 }
const TERRACE_XS = [-11.5, PLATE.x0, -7, -4.5, -2, 0.5, 3, CORE.x0, 8, CORE.x1 + OUT, 11.5]
const TERRACE_Z = 9.5
/** The core in its façade, as a hole in the terrace. */
const CORE_HOLE: Void = { ...CORE_VOID, x1: CORE.x1 + OUT, z0: CORE.z0 - OUT, z1: CORE.z1 + OUT }
/** The tower's roof inside its kerb, and the sky lobby's terrace round its glass. */
const ROOFTOP_XS = [PLATE.x0 + 0.45, -7, -4.5, -2, 0.5, 3, PLATE.x1]
const ROOFTOP_Z = PLATE.z1 - 0.45
const LOBBY_XS = [PLATE.x0 + EDGE, PLATE.x0 + BACK, PLATE.x1 - BACK, PLATE.x1]
const LOBBY_VOID: Void = { x0: PLATE.x0 + BACK, x1: PLATE.x1 - BACK, z0: PLATE.z0 + BACK, z1: PLATE.z1 - BACK }

/**
 * The flat roofs, layer by layer: the membrane, the water of the tightness
 * test standing on it, then the insulation and what protects it (pavers on
 * the terraces, gravel on the tower's roof), and the terrace's rail and
 * planters. `lobby` is where the sky lobby's terrace is.
 */
export function roofs(w: BankWorks, lobby: number): Spec {
  const { m } = w
  const flat = { cast: false }
  const y = DECK_TOP
  // The kerb the terrace's membrane turns up against, on the podium's edge.
  const upstand = new Builder()
  ring(upstand, m.white, DECK_TOP, 0.24, FASCIA.x - 0.03, FASCIA.z - 0.03, 0.16, flat)
  const kerb = upstand.build()

  const layer = (material: Material, podiumY: number, t: number, topY: number, coreY: number | null, lobbyY: number | null) => {
    const b = new Builder()
    layStrips(b, material, TERRACE_XS, -TERRACE_Z, TERRACE_Z, podiumY, t, [PLATE_VOID, CORE_HOLE], flat)
    if (lobbyY !== null) layStrips(b, material, LOBBY_XS, PLATE.z0 + EDGE, PLATE.z1 - EDGE, lobbyY, t, [LOBBY_VOID], flat)
    layStrips(b, material, ROOFTOP_XS, -ROOFTOP_Z, ROOFTOP_Z, topY, t, [], flat)
    if (coreY !== null) b.box(material, CW - 0.2, t, CD - 0.2, CX, coreY, 0, flat)
    return b.build()
  }
  const membrane = tag(layer(m.membrane, y, 0.02, TOP, CT, lobby), 'waterproofing')
  const xps = tag(layer(m.xps, y + 0.02, 0.08, TOP + 0.02, null, null), 'insulation')
  const pavers = new Builder()
  layStrips(pavers, m.pavers, TERRACE_XS, -TERRACE_Z, TERRACE_Z, y + 0.1, 0.1, [PLATE_VOID, CORE_HOLE], flat)
  layStrips(pavers, m.pavers, LOBBY_XS, PLATE.z0 + EDGE, PLATE.z1 - EDGE, lobby + 0.02, 0.06, [LOBBY_VOID], flat)
  const paving = tag(pavers.build(), 'terraces')
  const stones = new Builder()
  layStrips(stones, m.gravel, ROOFTOP_XS, -ROOFTOP_Z, ROOFTOP_Z, TOP + 0.1, 0.08, [], flat)
  stones.box(m.gravel, CW - 0.2, 0.06, CD - 0.2, CX, CT + 0.02, 0, flat)
  const gravel = tag(stones.build(), 'roof_protection')

  // The water of the test: on the terrace and on the tower's roof, a few centimetres deep. Each sheet rises from its own roof.
  const sheet = (at: number, fill: (b: Builder) => void) => {
    const b = new Builder()
    fill(b)
    const g = tag(b.build(), 'flood_test')
    g.position.y = at
    return g
  }
  const water = [
    sheet(y + 0.02, (b) => layStrips(b, m.water, TERRACE_XS, -TERRACE_Z + 0.02, TERRACE_Z - 0.02, 0, 0.07, [PLATE_VOID, CORE_HOLE], flat)),
    sheet(TOP + 0.02, (b) => layStrips(b, m.water, ROOFTOP_XS, -ROOFTOP_Z, ROOFTOP_Z, 0, 0.07, [], flat)),
  ]

  // The terrace's rail of glass, and its planters.
  const rails = new Builder()
  ring(rails, m.railGlass, PH + 0.1, 1.05, PW / 2 + 0.62, PD / 2 + 0.62, 0.04, flat)
  for (const z of [PD / 2 - 0.4, -PD / 2 + 0.4]) {
    rails.box(m.base, 8, 0.55, 1, -6.4, PH + 0.08, z)
    rails.box(m.leaves, 7.7, 0.5, 0.8, -6.4, PH + 0.58, z, { tint: '#DCEBC8', cast: false })
  }
  const dressing = rails.build()
  // And on the tower's roof, once it is finished, the cradle that will clean its glass.
  const hung = new Builder()
  cradle(hung, m.steel)
  const gondola = hung.build()

  const rising: Reveal = (k) => {
    for (const one of water) {
      one.visible = k > 0.001
      one.scale.y = Math.max(0.0001, clamp01(k))
    }
  }
  return {
    root: group(kerb, membrane, ...water, xps, paving, gravel, dressing, gondola),
    duration: 9,
    lead: 0.96,
    stage: 'roof',
    captions: [{ at: 0, key: 'waterproofing' }, { at: 0.28, key: 'flood_test' }, { at: 0.56, key: 'insulation' }, { at: 0.68, key: 'roof_protection' }, { at: 0.8, key: 'terraces' }, { at: 0.96 }],
    tracks: [
      { from: 0, to: 0.05, show: inOrder(kerb) },
      { from: 0.05, to: 0.26, show: inOrder(membrane) },
      { from: 0.28, to: 0.4, show: rising, out: [0.5, 0.56] },
      { from: 0.56, to: 0.68, show: inOrder(xps) },
      { from: 0.68, to: 0.8, show: inOrder(gravel) },
      { from: 0.72, to: 0.9, show: inOrder(paving) },
      { from: 0.9, to: 0.96, show: inOrder(dressing) },
      { from: 0.96, to: 1, show: inOrder(gondola) },
    ],
  }
}

/** The façade's own test: water sprayed on the glass from a bar hung off the roof, while someone looks for it inside. */
export function spray(w: BankWorks): Group {
  const { m } = w
  const b = new Builder()
  const z = PLATE.z1 + 0.6
  const y = PH + 5 * ST
  rod(b, m.cold, [PLATE.x0 + 0.5, y, z], [PLATE.x1 - 0.5, y, z], 0.1, false)
  for (const x of [PLATE.x0 + 2, PLATE.x1 - 2]) rod(b, m.dark, [x, y, z], [x, TOP + 0.4, PLATE.z1 - 0.2], 0.04, false)
  rod(b, m.cold, [PLATE.x1 - 0.5, y, z], [PLATE.x1 - 0.5, PH + 0.3, z + 0.4], 0.07, false)
  for (let x = PLATE.x0 + 1; x < PLATE.x1 - 0.5; x += 1) rod(b, m.water, [x, y, z], [x, y - 1.4, PLATE.z1 + 0.05], 0.06, false)
  b.box(m.water, SW - 1, 3 * ST, 0.03, SX, y - 1.4 - 3 * ST, PLATE.z1 + 0.03, { cast: false })
  return tag(b.build(), 'flood_test')
}
