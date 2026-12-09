import { BufferGeometry, Float32BufferAttribute, Group, IcosahedronGeometry, LineBasicMaterial, LineSegments, Plane, Vector3, type Material, type Mesh, type Object3D } from 'three'
import { B1, B2, BANK, COLUMNS, CORE, CT, CUT, GATE, GROUND, INNER, LEVELS, LOBBY, LOT, PH, PIT, SOIL, STOREYS, TOP, WALK, WALL, WALL_FOOT, YARD, type Level } from './bankGrid'
import { climate, fire, garage, lifts, METER_ROOM, offices, plaza, power, solar, water } from './bankFitout'
import { bankMaterials } from './bankMats'
import { cladding, crane, frame, hall, head, podium, roofs, sate, skin, spray } from './bankTower'
import { basement, BAY, dig, piles, raft, walls, type BankWorks } from './bankWorks'
import { box, Builder, clamp01, easeInOutCubic, film, group, inOrder, lerp, popPiece, seeded, type Piece } from './kit'
import { bankDressing } from './places'
import { isOwn, madeFor, own, pumpTruck, rod, sm, tag, tipper, worker, type Point } from './siteKit'
import { isShell, isSolidShell, setOpened, setXray } from './siteMats'

/**
 * The works of the bank's tower: the town's big modern building, built step
 * by step where it stands. It is the second works the construction lessons
 * are shown on. The plot's building is the course's own example (site.ts): a
 * B+5 with no basement, footings, facing brick. This one has what the same
 * lessons name and that building does not: diaphragm walls, two basements, a
 * raft on piles, a core cast in place and floors of steel, a ventilated
 * façade and a skin of glass, a garage with its extraction and its car lift.
 *
 * It is built in the bank's own space (bankGrid.ts) and stood where the
 * finished model stands (places.ts), which the scene hides while these works
 * are shown. Each stage is a piece the script calls by key (`bank.walls`),
 * and can stop part-way (`bank.cladding@0.34`). Its materials are its own
 * (`madeFor`): seen through and cut open apart from the plot's.
 */

export interface Bank {
  root: Group
  pieces: Map<string, Piece>
  /** 0 the building as built, 1 seen through: what is in the ground and in the building shows. */
  setCutaway(t: number): void
  /** 0 the whole building, 1 cut over the doors of one of its floors. */
  setPlan(t: number, level: Level): void
  /** The height the plan cuts the building at; Infinity while it is whole. */
  cut(): number
  /** The works put away: the town has its forecourt back. */
  rest(): void
}

/**
 * How the bank's works are looked at: what must be in the picture (a box of
 * the bank's own space: x0, y0, z0, x1, y1, z1), from how high, and how far
 * round from the bank's front (east) towards the south. The scene stands as
 * near as the box fits in what its panels leave free (worldScene.ts).
 */
export interface BankViewSpec {
  box: readonly [number, number, number, number, number, number]
  elevation: number
  turn: number
}
export const BANK_VIEWS = {
  lot: { box: [YARD.x0 - 0.5, 0, YARD.z0 - 0.5, YARD.x1 + 0.5, 4, YARD.z1 + 0.5], elevation: 0.86, turn: 0.5 },
  pit: { box: [LOT.x0 - 1, PIT, LOT.z0 - 1, LOT.x1 + 1, 4, 15], elevation: 1.04, turn: 0.4 },
  base: { box: [LOT.x0 - 1, B2 - 0.7, LOT.z0 - 1, LOT.x1 + 1, 16, YARD.z1], elevation: 0.62, turn: 0.55 },
  tower: { box: [LOT.x0 - 1, B2 - 0.7, LOT.z0 - 1, LOT.x1 + 1, CT, 13], elevation: 0.44, turn: 0.55 },
  top: { box: [-12, TOP - 10.5, -10.5, 12.5, CT + 1, 10.5], elevation: 0.74, turn: 0.55 },
  west: { box: [-10.5, 0, -14, -1.5, 5, -5], elevation: 0.92, turn: 2.66 },
  court: { box: [LOT.x0 - 1, 0, 6, LOT.x1 + 1, PH + 0.5, YARD.z1 + 1.7], elevation: 0.99, turn: 0.3 },
  core: { box: [3, 0, -9.5, 11.5, CT + 0.6, 9.5], elevation: 0.4, turn: -0.8 },
  meters: { box: [METER_ROOM.x0 - 0.6, B1, METER_ROOM.z0 - 2.2, METER_ROOM.x1 + 0.6, B1 + CUT, INNER.z1], elevation: 1.2, turn: 0 },
} as const satisfies Record<string, BankViewSpec>
export type BankView = keyof typeof BANK_VIEWS

const tuft = new IcosahedronGeometry(0.5, 1).translate(0, 0.3, 0)

export function buildBank(forecourt: Object3D): Bank {
  return madeFor('bank', () => make(forecourt))
}

function make(forecourt: Object3D): Bank {
  const root = new Group()
  root.name = 'bank'
  root.position.set(BANK.x, 0, BANK.z)
  root.rotation.y = Math.PI / 2
  const m = bankMaterials()
  const flat = { cast: false }
  /** Everything above this plane is cut away: nothing, until a plan is asked for. */
  const LID = new Plane(new Vector3(0, -1, 0), 1000)

  const pieces = new Map<string, Piece>()
  /** How far each piece has got: what one stage needs to know of another. */
  const progress = new Map<string, number>()
  const at = (key: string) => progress.get(key) ?? 0
  let refresh = () => {}
  const add = (piece: Piece) => {
    const set = piece.set.bind(piece)
    piece.set = (t) => {
      set(t)
      progress.set(piece.key, t)
      refresh()
    }
    set(0)
    progress.set(piece.key, 0)
    root.add(piece.root)
    pieces.set(piece.key, piece)
  }

  // ── The ground under the lot: what is there before any work ───────────
  // The town's ground is hollow here (town.ts). The top of it, and the earth
  // on the walls' line, are put by the films that dig them.
  const ground = new Group()
  const deep = WALL_FOOT - 9
  ground.add(box(LOT.x1 - LOT.x0, WALL_FOOT - deep, LOT.z1 - LOT.z0, 0, deep, 0, m.deep, flat))
  ground.add(box(INNER.x1 - INNER.x0, PIT - WALL_FOOT, INNER.z1 - INNER.z0, 0, WALL_FOOT, 0, m.deep, flat))
  root.add(ground)

  // The works' one concrete pump stands in the yard and reaches wherever a film says it is pouring.
  const pump = pumpTruck([-1.5, WALK, 12.3])
  pump.to(null)
  root.add(pump.root)
  const pours = new Map<string, Point>()
  const works: BankWorks = {
    m,
    ground,
    pour(who, where) {
      pours.delete(who)
      if (where) pours.set(who, where)
    },
  }

  // ── The lot as it is found: scrub and stones on its soil ──────────────
  const scrub = new Builder()
  const wild = seeded(48)
  for (let i = 0; i < 40; i++) {
    const x = LOT.x0 + 0.8 + wild() * (LOT.x1 - LOT.x0 - 1.6)
    const z = LOT.z0 + 0.8 + wild() * (LOT.z1 - LOT.z0 - 1.6)
    const s = 0.5 + wild() * 0.6
    if (i % 4 === 0) scrub.box(m.rock, 0.3 + wild() * 0.4, 0.12 + wild() * 0.14, 0.3 + wild() * 0.3, x, SOIL, z, { rot: wild() * 3, cast: false })
    else scrub.put(tuft, m.tuft, s, s * 0.7, s, x, SOIL, z, { cast: false })
  }
  add({ ...popPiece('bank.lot', tag(new Group().add(scrub.build()), 'clearing'), { duration: 1 }), stage: 'previos', captions: [{ at: 0, key: 'clearing' }] })

  // ── The hoarding: round the lot, and the yard on the avenue's side ────
  const fence = new Group()
  const side = (x0: number, z0: number, x1: number, z1: number) => {
    const b = new Builder()
    const length = Math.hypot(x1 - x0, z1 - z0)
    const alongX = Math.abs(x1 - x0) > Math.abs(z1 - z0)
    b.box(m.sheeting, alongX ? length : 0.05, 2.1, alongX ? 0.05 : length, (x0 + x1) / 2, WALK + 0.06, (z0 + z1) / 2)
    const n = Math.max(1, Math.round(length / 2.4))
    for (let i = 0; i <= n; i++) b.box(m.post, 0.09, 2.3, 0.09, lerp(x0, x1, i / n), WALK, lerp(z0, z1, i / n), flat)
    fence.add(b.build())
  }
  side(YARD.x1, YARD.z1, YARD.x1, YARD.z0)
  side(YARD.x1, YARD.z0, YARD.x0, YARD.z0)
  side(YARD.x0, YARD.z0, YARD.x0, YARD.z1)
  side(YARD.x0, YARD.z1, GATE.x0, YARD.z1)
  side(GATE.x1, YARD.z1, YARD.x1, YARD.z1)
  // Its gate, open while the works last.
  const leaves = new Builder()
  const leaf = (GATE.x1 - GATE.x0) / 2
  for (const [x, turn] of [[GATE.x0, -1.25], [GATE.x1, 1.25 + Math.PI]] as const) {
    leaves.box(m.sheeting, leaf, 2, 0.05, x + (Math.cos(turn) * leaf) / 2, WALK + 0.1, YARD.z1 - (Math.sin(turn) * leaf) / 2, { rot: turn })
  }
  fence.add(leaves.build())
  add({ ...popPiece('bank.fence', tag(fence, 'fence'), { duration: 1.4, stagger: 0.6, lift: 2.4 }), stage: 'previos', captions: [{ at: 0, key: 'fence' }] })

  // ── The huts, in the yard: offices over changing rooms, a toilet, a skip ──
  const huts = new Group()
  const hutWhite = sm('#F1F2F0', { rough: 0.6 })
  const hutGlass = sm('#22303B', { rough: 0.06, metal: 0.7 })
  const blue = sm('brand', { rough: 0.5 })
  const stood = (b: Builder, x: number, z: number) => {
    const g = b.build()
    g.position.set(x, WALK, z)
    return g
  }
  const cabins = new Builder()
  for (const k of [0, 1]) {
    const y = k * 2.6
    cabins.box(hutWhite, 4.8, 2.5, 2.4, 0, y, 0)
    cabins.box(sm('#C9CED6', { rough: 0.6 }), 4.9, 0.1, 2.5, 0, y + 2.5, 0)
    cabins.box(hutGlass, 1.7, 0.9, 0.04, -1.1, y + 1.0, -1.2, flat)
    cabins.box(blue, 0.9, 2.0, 0.04, 1.5, y + 0.05, -1.2, flat)
  }
  for (let k = 0; k < 9; k++) cabins.box(m.post, 0.9, 0.05, 0.3, -2.95, 0.29 * (k + 1), -1.9 + k * 0.3, flat)
  cabins.box(m.post, 1.0, 0.06, 1.1, -2.95, 2.6, 0.75, flat)
  huts.add(stood(cabins, 6.6, 15.4))
  const wc = new Builder()
  wc.box(blue, 1.2, 2.25, 1.2, 0, 0, 0)
  wc.box(hutWhite, 1.3, 0.1, 1.3, 0, 2.25, 0)
  huts.add(stood(wc, 10.8, 15.6))
  const skip = new Builder()
  skip.box(sm('#C79A2B', { rough: 0.7, metal: 0.2 }), 2.4, 1.1, 1.6, 0, 0, 0)
  skip.box(sm('#6B6359', { rough: 1 }), 2.2, 0.12, 1.4, 0, 1.06, 0, flat)
  huts.add(stood(skip, 1.2, 15.6))
  add({ ...popPiece('bank.huts', tag(huts, 'huts'), { duration: 1.1 }), stage: 'previos', captions: [{ at: 0, key: 'huts' }] })

  // ── The works' own supplies: electricity to their board, water to their tap ──
  const supplies = new Group()
  const board = new Builder()
  for (const dx of [-0.3, 0.3]) board.box(m.post, 0.06, 0.8, 0.06, dx, 0, 0, flat)
  board.box(sm('#F27B1B', { rough: 0.6 }), 0.8, 1.0, 0.34, 0, 0.75, 0)
  board.box(sm('#C9CED6', { rough: 0.6 }), 0.96, 0.05, 0.5, 0, 1.75, 0, flat)
  board.cyl(m.trunk, 0.16, 6, 0.75, 0, 0)
  supplies.add(stood(board, -2.6, 16.2))
  const tap = new Builder()
  tap.cyl(m.cold, 0.1, 1.1, 0, 0, 0)
  tap.box(m.cold, 0.34, 0.1, 0.1, 0.12, 1.0, 0, flat)
  tap.box(m.cabinet, 0.4, 0.4, 0.25, 0, 0.1, 0.3, flat)
  supplies.add(stood(tap, -3.7, 16.3))
  const overhead = new Builder()
  rod(overhead, m.dark, [-1.85, WALK + 5.9, 16.2], [4.4, WALK + 5.3, 15.4], 0.05, false)
  supplies.add(overhead.build())
  add({ ...popPiece('bank.supplies', tag(supplies, 'supplies'), { duration: 1.2 }), stage: 'previos', captions: [{ at: 0, key: 'supplies' }] })

  // ── The setting-out: the walls' line and the structure's, in string between stakes ──
  const setout = new Group()
  const stakes = new Builder()
  const string: number[] = []
  const taut = SOIL + 0.6
  const axis = WALL / 2
  const lines: [number, number, number, number][] = [
    [LOT.x0 + axis, LOT.z0, LOT.x0 + axis, LOT.z1],
    [LOT.x1 - axis, LOT.z0, LOT.x1 - axis, LOT.z1],
    [LOT.x0, LOT.z0 + axis, LOT.x1, LOT.z0 + axis],
    [LOT.x0, LOT.z1 - axis, LOT.x1, LOT.z1 - axis],
    ...[-9, -2, CORE.x0].map((x): [number, number, number, number] => [x, LOT.z0, x, LOT.z1]),
    ...[-7, 0, 7].map((z): [number, number, number, number] => [LOT.x0, z, LOT.x1, z]),
  ]
  for (const [x0, z0, x1, z1] of lines) {
    stakes.box(m.trunk, 0.09, 0.8, 0.09, x0, SOIL, z0, flat)
    stakes.box(m.trunk, 0.09, 0.8, 0.09, x1, SOIL, z1, flat)
    string.push(x0, taut, z0, x1, taut, z1)
  }
  const lime = sm('#FBFBFA', { rough: 0.9 })
  for (const c of COLUMNS) {
    stakes.box(lime, 0.9, 0.012, 0.08, c.x, SOIL + 0.004, c.z, flat)
    stakes.box(lime, 0.08, 0.012, 0.9, c.x, SOIL + 0.004, c.z, flat)
  }
  const stringGeometry = new BufferGeometry()
  stringGeometry.setAttribute('position', new Float32BufferAttribute(string, 3))
  setout.add(stakes.build(), new LineSegments(stringGeometry, own(new LineBasicMaterial({ color: '#FFFFFF' }))))
  add({ ...popPiece('bank.setout', tag(setout, 'setout'), { duration: 0.9 }), stage: 'previos', captions: [{ at: 0, key: 'setout' }] })

  // ── Below ground ─────────────────────────────────────────────────────
  add(film({ key: 'bank.walls', ...walls(works, [LEVELS.plant.y, LEVELS.garage.y]) }))
  const dug = dig(works)
  add(film({ key: 'bank.dig', ...dug }))

  // Water in the bottom of the dig, pumped up to a tank in the yard where it settles before it leaves.
  const wet = new Group()
  wet.add(tag(box(7, 0.05, 5.4, 1.5, PIT + 0.03, -1.5, m.water, { cast: false, receive: false }), 'groundwater'))
  const sump = new Builder()
  const hose = INNER.x1 - 0.12
  sump.box(m.dark, 0.45, 0.5, 0.45, 5.2, PIT + 0.03, 0.4)
  rod(sump, m.cold, [5.2, PIT + 0.45, 0.4], [hose, PIT + 0.9, 6.9], 0.12)
  rod(sump, m.cold, [hose, PIT + 0.9, 6.9], [hose, WALK + 1.5, 6.9], 0.12)
  rod(sump, m.cold, [hose, WALK + 1.5, 6.9], [10.9, WALK + 1.25, 9.9], 0.12)
  sump.box(sm('#4E6E8E', { rough: 0.6, metal: 0.3 }), 0.9, 1.2, 2.2, 10.9, WALK, 10.7)
  sump.box(m.water, 0.7, 0.04, 2.0, 10.9, WALK + 1.17, 10.7, flat)
  rod(sump, m.cold, [11.2, WALK + 0.3, 11.8], [11.65, WALK + 0.08, 16.5], 0.12)
  wet.add(tag(sump.build(), 'pumping'))
  add({ ...popPiece('bank.dewatering', wet, { duration: 1.2 }), stage: 'earthworks', captions: [{ at: 0, key: 'groundwater' }, { at: 0.5, key: 'pumping' }] })

  // The earth that leaves: a loaded lorry under its sheet, out on the avenue.
  const haul = tipper()
  haul.load.scale.y = 1.2
  haul.root.add(box(4.8, 0.07, 2.36, -1.15, 2.3, 0, sm('#2F6B4F', { rough: 0.8 })))
  haul.root.position.set(-1, 0, 22.4)
  add({ ...popPiece('bank.haul', new Group().add(tag(haul.root, 'earth')), { duration: 1 }), stage: 'earthworks', captions: [{ at: 0, key: 'earth' }] })

  add(film({ key: 'bank.piles', ...piles(works) }))
  add(film({ key: 'bank.raft', ...raft(works) }))
  add(film({ key: 'bank.basement', ...basement(works, LEVELS.garage.y, LEVELS.plant.y) }))

  // ── Above ground ─────────────────────────────────────────────────────
  const tower = crane(works)
  add({ key: 'bank.crane', root: tower.root, duration: tower.duration, set: tower.set, tick: tower.tick, stage: 'structure', captions: [{ at: 0 }] })
  add(film({ key: 'bank.podium', ...podium(works) }))
  const frames = STOREYS.map((s) => {
    const spec = frame(works, s, LEVELS.office.y)
    add(film({ key: `bank.frame.${s.index}`, ...spec }))
    return spec
  })
  add(film({ key: 'bank.top', ...head(works) }))
  add(film({ key: 'bank.cladding', ...cladding(works) }))
  add(film({ key: 'bank.sate', ...sate(works) }))
  for (const s of STOREYS) add(film({ key: `bank.skin.${s.index}`, ...skin(works, s) }))
  add(film({ key: 'bank.hall', ...hall(works) }))
  add(film({ key: 'bank.roofs', ...roofs(works, LOBBY) }))
  const sprayed = spray(works)
  add(film({ key: 'bank.spray', root: group(sprayed), duration: 1.6, stage: 'facade', captions: [{ at: 0, key: 'flood_test' }], tracks: [{ from: 0, to: 1, show: inOrder(sprayed) }] }))

  // ── What goes into it, and what goes round it ─────────────────────────
  add(film({ key: 'bank.water', ...water(works) }))
  add(film({ key: 'bank.climate', ...climate(works) }))
  add(film({ key: 'bank.power', ...power(works, LEVELS.garage.y) }))
  const alarm = fire(works)
  add(film({ key: 'bank.fire', ...alarm }))
  const moving = lifts(works, LEVELS.plant.y)
  add(film({ key: 'bank.lifts', ...moving }))
  const panels = solar(works)
  add(film({ key: 'bank.solar', root: group(panels), duration: 2.2, stage: 'installations', captions: [{ at: 0, key: 'photovoltaic' }], tracks: [{ from: 0, to: 1, show: inOrder(panels) }] }))
  add(film({ key: 'bank.offices', ...offices(works, LEVELS.office.y) }))
  add(film({ key: 'bank.garage', ...garage(works) }))
  // The forecourt is the town's own, and the flags and the name are the finished model's: the works end with them.
  const dress = bankDressing()
  const dressing = group(dress.flags, dress.signs)
  const court = plaza(works, forecourt, dressing)
  add(film({ key: 'bank.plaza', ...court }))

  // A banksman at the gate, while lorries come and go.
  const gateman = new Builder()
  worker(gateman, BAY[0] + 2.2, WALK, YARD.z1 - 0.8, 1.6, 1)
  const banksman = gateman.build()
  root.add(banksman)

  // ── What one stage does to another ───────────────────────────────────
  refresh = () => {
    // The props that hold the walls apart: in as each lift is dug, out as the slab at their level takes over.
    dug.props[0].visible = at('bank.dig') > 0.34 && at('bank.basement') < 0.9
    dug.props[1].visible = at('bank.dig') > 0.62 && at('bank.basement') < 0.5
    banksman.visible = at('bank.fence') > 0.9

    // The crane climbs to stay over what is built.
    let built = at('bank.podium') > 0.5 ? PH : GROUND
    for (const s of STOREYS) if (at(`bank.frame.${s.index}`) > 0.02) built = s.top
    if (at('bank.top') > 0.02) built = CT
    tower.reach(built)
    // The nets on a floor's open edges: up as it is poured, down when the storey that stands on it is glazed (the roof's, when its screen is on).
    frames.forEach((one, i) => {
      const closed = i + 1 < STOREYS.length ? at(`bank.skin.${i + 1}`) > 0.02 : at('bank.cladding') > 0.9
      one.nets.visible = at(`bank.frame.${i}`) >= 0.96 && !closed
    })

    // The pump: wherever the last film to say so is pouring.
    let pouring: Point | null = null
    for (const where of pours.values()) pouring = where
    pump.to(pouring)
  }
  refresh()

  // ── Seen through, cut open ───────────────────────────────────────────
  // Every material here is the bank's own: it can be cut without the plot's building losing its roof.
  const casters: Object3D[] = []
  root.traverse((o) => {
    // What hangs over a plan's cut and is still drawn on it is left whole.
    if (o.userData.whole) return
    const material = (o as Mesh).material as Material | Material[] | undefined
    if (!material) return
    const list = Array.isArray(material) ? material : [material]
    for (const one of list) {
      if (import.meta.env.DEV && !isOwn(one, 'bank')) console.error('bank.ts: a material that is not the bank\'s own', o)
      one.clippingPlanes = [LID]
      one.clipShadows = true
    }
    // The solid shell is drawn before what is really see-through (glass, water).
    if (list.some(isSolidShell)) o.renderOrder = -1
    if (list.some(isShell) && o.castShadow) casters.push(o)
  })

  // What is the town's and the finished model's keeps its own materials: it is not cut, it is put away while a plan is open.
  const dressed = group(dressing)
  root.add(dressed)

  return {
    root,
    pieces,
    setCutaway(t) {
      setXray(clamp01(t), 'bank')
      for (const o of casters) o.castShadow = t <= 0.5
    },
    setPlan(t, level) {
      const k = clamp01(t)
      LID.constant = k <= 0.001 ? 1000 : lerp(CT + 12, LEVELS[level].y + 0.006, easeInOutCubic(k))
      setOpened(k > 0.001, 'bank')
      moving.park(k > 0.5)
      alarm.plan(k > 0.5, level)
      dressed.visible = k <= 0.001
    },
    cut: () => (LID.constant >= 999 ? Infinity : LID.constant),
    rest() {
      court.rest()
    },
  }
}
