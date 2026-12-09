import {
  BoxGeometry,
  BufferGeometry,
  CylinderGeometry,
  EdgesGeometry,
  Float32BufferAttribute,
  Group,
  IcosahedronGeometry,
  LineBasicMaterial,
  LineSegments,
  Mesh,
  MeshStandardMaterial,
  Plane,
  PlaneGeometry,
  SphereGeometry,
  TorusGeometry,
  Vector3,
  type InstancedMesh,
  type Material,
  type Object3D,
  type Texture,
} from 'three'
import { hoardingTexture, signTexture } from './brand'
import { box, Builder, clamp01, cylinder, easeInOutCubic, easeOutBack, film, group, inOrder, lerp, mesh, PALETTE, popPiece, risePiece, seeded, slice, spreading, unitCylinder, type Piece } from './kit'
import { finishes, installations, photovoltaic, urbanisation } from './siteFitout'
import { BACK, BUILDING_TOP, FLOORS, FRONT, FRONTAGE, HALF, HOMES, LINES, PIT, ROOF, ROWS, SHOWN, SLAB, columnsOf } from './siteGrid'
import { hang, isOwn, own, pop, pumpTruck, rod, sm, ss, tag, tipper, towerCrane, type Point } from './siteKit'
import { isShell, isSolidShell, setOpened, setXray, siteMaterials } from './siteMats'
import { earthworks, facade, foundation, LORRY, PLAN_CUT, roof, structure, type Works } from './siteWorks'
import { DEPTH, PLOT } from './town'

/**
 * The plot and everything that happens on it, from the «SE VENDE» sign to
 * the keys. Each stage is a piece (kit.ts) the course's steps call by key,
 * and a step can stop a stage part-way (`site.facade.2@0.72`).
 *
 * The building is the course's own example (siteGrid.ts): a B+5 of 18 homes
 * between party walls, with no basement, in reinforced concrete cast in
 * place, facing brick with insulation and lining, a flat roof. The works are
 * films (siteWorks.ts, siteFitout.ts): each builds its part before the eyes,
 * in the order it is built. What ties one stage to another lives here: the
 * hoarding that moves out onto the pavement when the works start, the nets on
 * a slab's edge until the storey over it is closed, the scaffolds that go up
 * with the façades and come down with the finishes, the one concrete pump.
 */

export { BUILDING_TOP, FLOORS, FRONTAGE }

export interface Site {
  root: Group
  pieces: Map<string, Piece>
  /** 0 the building as built, 1 seen through: the installations show. */
  setCutaway(t: number): void
  /** 0 the whole building, 1 cut over the second floor's doors: its homes from above. */
  setPlan(t: number): void
  /** The height the plan cuts the building at; Infinity while it is whole. */
  cut(): number
}

/** Everything above this plane is cut away: nothing, until the plan is asked for. */
const LID = new Plane(new Vector3(0, -1, 0), 1000)
const PLAN_Y = SHOWN.floor + PLAN_CUT + 0.006
/** What the plan is looked at from: over the shown floor, wide and deep enough for the whole of it. */
export const PLAN_VIEW = { x: 0, y: SHOWN.floor + 1, z: (FRONT + BACK) / 2, width: FRONTAGE + 3, depth: FRONT - BACK + 3.5, elevation: 1.2 }

/** The top of the plot's soil before the works, and of the pavement in front of it. */
const SOIL = 0.16
const WALK = 0.18
/** Where the hoarding stands: on the plot's line, and out on the pavement once the works start. */
const FENCE = { home: PLOT.z1 + 0.06, out: 10.62 }
/** The gate in the hoarding. */
const GATE_X = { x0: 0.5, x1: 5.5 }

/** A material that carries a picture: a sign, the hoarding. */
const printed = (map: Texture, rough = 0.6) => own(new MeshStandardMaterial({ map, roughness: rough }))

/** A model built round the origin, stood where it goes: it pops up from its own foot. */
function stood(b: Builder, x: number, y: number, z: number): Group {
  const g = b.build()
  g.position.set(x, y, z)
  return g
}

/** A box that grows from its west end: a scaffold's face keeps its standards where they are. */
const fromWest = new BoxGeometry(1, 1, 1).translate(0.5, 0.5, 0)
/** A box that grows from its north end. */
const fromNorth = new BoxGeometry(1, 1, 1).translate(0, 0.5, 0.5)
const tuft = new IcosahedronGeometry(0.5, 1).translate(0, 0.3, 0)

export function buildSite(): Site {
  const root = new Group()
  root.name = 'site'
  const m = siteMaterials()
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

  const plotW = PLOT.x1 - PLOT.x0
  const plotD = PLOT.z1 - PLOT.z0
  const flat = { cast: false }

  // ── The ground under the plot: what is there whatever stands on it ────
  const ground = new Group()
  const pitZ = (PIT.z0 + PIT.z1) / 2
  ground.add(box(plotW, DEPTH + PIT.y, plotD, 0, -DEPTH, 0, m.earth, flat))
  ground.add(box(plotW, -PIT.y, PIT.z0 - PLOT.z0, 0, PIT.y, (PLOT.z0 + PIT.z0) / 2, m.earth, flat))
  ground.add(box(plotW, -PIT.y, PLOT.z1 - PIT.z1, 0, PIT.y, (PLOT.z1 + PIT.z1) / 2, m.earth, flat))
  for (const sx of [-1, 1]) ground.add(box(PIT.x0 - PLOT.x0, -PIT.y, PIT.z1 - PIT.z0, (sx * (PLOT.x1 + PIT.x1)) / 2, PIT.y, pitZ, m.earth, flat))
  root.add(ground)

  // The site's one concrete pump goes wherever a film says it is pouring.
  const pump = pumpTruck([5.2, 0, 12.4])
  pump.to(null)
  root.add(pump.root)
  const pours = new Map<string, Point>()
  const works: Works = {
    m,
    ground,
    pour(who, where) {
      pours.delete(who)
      if (where) pours.set(who, where)
    },
  }

  // ── The bare plot ────────────────────────────────────────────────────
  // Its top soil, with the tufts and stones of a plot nobody has built on: the works clear it.
  const soil = group(box(plotW, SOIL, plotD, 0, 0, 0, m.soil, flat))
  const scrub = new Builder()
  const wild = seeded(7)
  for (let i = 0; i < 36; i++) {
    const x = PLOT.x0 + 0.8 + wild() * (plotW - 1.6)
    const z = PLOT.z0 + 0.8 + wild() * (plotD - 1.6)
    const s = 0.5 + wild() * 0.6
    if (i % 4 === 0) scrub.box(m.rock, 0.3 + wild() * 0.4, 0.12 + wild() * 0.14, 0.3 + wild() * 0.3, x, SOIL, z, { rot: wild() * 3, cast: false })
    else scrub.put(tuft, m.tuft, s, s * 0.7, s, x, SOIL, z, { cast: false })
  }
  soil.add(scrub.build())
  add({
    key: 'plot.ground',
    root: soil,
    duration: 1.6,
    set(t) {
      soil.visible = t > 0.001
      soil.scale.y = Math.max(0.0001, easeInOutCubic(t))
    },
  })

  // «SE VENDE» on its posts at the front.
  const forSale = new Group()
  const timber = sm('wood')
  forSale.add(cylinder(0.14, 3.2, -1.3, 0, 0, timber), cylinder(0.14, 3.2, 1.3, 0, 0, timber))
  forSale.add(mesh(new PlaneGeometry(3.2, 1.6), printed(signTexture(['SE VENDE', 'SOLAR'], { bg: PALETTE.gold, fg: PALETTE.navy, width: 512, height: 256 })), 0, 2.4, 0.08, flat))
  forSale.add(box(3.3, 1.7, 0.1, 0, 1.55, 0, sm('navy')))
  forSale.position.set(4, SOIL, PLOT.z1 - 0.6)
  add(popPiece('plot.forsale', group(forSale), { duration: 0.9 }))

  // ── What can be built: the envelope, see-through ───────────────────
  const envelope = new Group()
  const veil = sm('brand', { opacity: 0.16, rough: 0.4 })
  const edge = own(new LineBasicMaterial({ color: PALETTE.brand, transparent: true, opacity: 0.85 }))
  for (const f of FLOORS) {
    const b = box(FRONTAGE, f.h - 0.04, f.depth, 0, f.y + SLAB, f.zc, veil, { cast: false, receive: false })
    const edges = new LineSegments(new EdgesGeometry(new BoxGeometry(FRONTAGE, f.h - 0.04, f.depth).translate(0, (f.h - 0.04) / 2, 0)), edge)
    edges.position.copy(b.position)
    envelope.add(group(b, edges))
  }
  add(risePiece('plot.envelope', envelope, { duration: 1.8, stagger: 0.6 }))

  // ── Due diligence on the ground: survey poles, a level, the services ──
  const survey = new Group()
  for (const [x, z] of [[PLOT.x0 + 0.4, PLOT.z0 + 0.4], [PLOT.x1 - 0.4, PLOT.z0 + 0.4], [PLOT.x0 + 0.4, PLOT.z1 - 0.4], [PLOT.x1 - 0.4, PLOT.z1 - 0.4]]) {
    const pole = new Group()
    for (let k = 0; k < 4; k++) pole.add(cylinder(0.12, 0.5, 0, k * 0.5, 0, sm(k % 2 ? 'white' : 'red')))
    pole.position.set(x, SOIL, z)
    survey.add(pole)
  }
  const tripod = new Group()
  for (let k = 0; k < 3; k++) {
    const leg = cylinder(0.06, 1.6, 0, 0, 0, sm('crane'))
    leg.rotation.z = 0.25
    leg.rotation.y = (k * Math.PI * 2) / 3
    tripod.add(leg)
  }
  tripod.add(box(0.4, 0.35, 0.3, 0, 1.55, 0, sm('navy')))
  tripod.position.set(-3, SOIL, 3)
  survey.add(tripod)
  add(popPiece('plot.survey', survey, { duration: 1 }))

  const services = new Group()
  const cover = sm('steel', { metal: 0.6, rough: 0.4 })
  services.add(cylinder(1, 0.06, -6, WALK, PLOT.z1 + 1.6, cover, flat))
  services.add(cylinder(1, 0.06, 3.5, WALK, PLOT.z1 + 1.6, cover, flat))
  services.add(box(0.9, 1.4, 0.5, PLOT.x1 - 1.2, WALK, PLOT.z1 + 0.6, sm('#D9DEE6')))
  for (const [x, c] of [[-6, PALETTE.water], [3.5, PALETTE.gold], [PLOT.x1 - 1.2, PALETTE.brand]] as const) services.add(mesh(new SphereGeometry(0.35, 12, 8), sm(c, { emissive: c }), x, 2.6, PLOT.z1 + 1.4, flat))
  add(popPiece('plot.services', services, { duration: 0.9 }))

  // The air above: AESA's ceiling over the plot, a red sheet.
  const ceiling = group(box(plotW + 8, 0.06, plotD + 8, 0, 34, 0, sm('red', { opacity: 0.22 }), { cast: false, receive: false }))
  add(popPiece('plot.easement', ceiling, { duration: 0.9, lift: 6 }))

  // ── The hoarding: CONSTRUYE's colours across the front and the back ──
  const hoarding = hoardingTexture()
  const navy = sm('navy')
  /** A panel of hoarding: with the name on it so many times, or plain. */
  const panel = (length: number, names: number) => {
    const map = hoarding.clone()
    map.needsUpdate = true
    if (names > 0) map.repeat.set(names, 1)
    else {
      map.repeat.set(0.18, 1)
      map.offset.set(0.78, 0)
    }
    const face = printed(map, 0.7)
    const p = new Mesh(new BoxGeometry(length, 2.2, 0.12).translate(0, 1.1, 0), [navy, navy, navy, navy, face, face])
    p.castShadow = true
    p.receiveShadow = true
    return p
  }
  const frontWest = panel(GATE_X.x0 - PLOT.x0, 1)
  frontWest.position.x = (PLOT.x0 + GATE_X.x0) / 2
  const gate = panel(GATE_X.x1 - GATE_X.x0, 0)
  const frontEast = panel(PLOT.x1 - GATE_X.x1, 0)
  frontEast.position.x = (GATE_X.x1 + PLOT.x1) / 2
  const fenceFront = group(frontWest, gate, frontEast)
  fenceFront.position.y = WALK
  // Where it comes out onto the pavement, a return at each end back to the party walls.
  const returns = new Group()
  for (const sx of [-1, 1]) {
    const r = new Mesh(fromNorth, navy)
    r.scale.set(0.12, 2.2, 1)
    r.position.set(sx * (HALF - 0.06), WALK, PLOT.z1)
    r.castShadow = true
    returns.add(r)
  }
  const fenceBack = panel(plotW, 2)
  fenceBack.position.set(0, WALK, PLOT.z0 - 0.06)
  const fence = tag(group(fenceFront, group(returns), fenceBack), 'fence')
  add({ ...popPiece('plot.fence', fence, { duration: 1.2, stagger: 0.4, lift: 2.4 }), stage: 'previos', captions: [{ at: 0, key: 'fence' }] })

  // ── The product, sketched: the massing in a pale ghost ──────────────
  const ghost = new Group()
  const pale = sm('#FFFFFF', { opacity: 0.55, rough: 0.6 })
  for (const f of FLOORS) ghost.add(box(FRONTAGE - 0.4, f.h - 0.2, f.depth - 0.2, 0, f.y + 0.4, f.zc, pale, flat))
  add(risePiece('site.ghost', ghost, { duration: 1.6, stagger: 0.55 }))

  // ── The project: the building drawn in lines ────────────────────────
  const lines: number[] = []
  const seg = (ax: number, ay: number, az: number, bx: number, by: number, bz: number) => lines.push(ax, ay, az, bx, by, bz)
  for (const f of FLOORS) {
    const y0 = f.floor
    const y1 = f.top + SLAB
    for (const y of [y0, y1]) {
      seg(-HALF, y, f.z0, HALF, y, f.z0)
      seg(-HALF, y, f.z1, HALF, y, f.z1)
      seg(-HALF, y, f.z0, -HALF, y, f.z1)
      seg(HALF, y, f.z0, HALF, y, f.z1)
    }
    for (let i = 0; i <= 6; i++) {
      const x = -HALF + (FRONTAGE * i) / 6
      seg(x, y0, f.z1, x, y1, f.z1)
      seg(x, y0, f.z0, x, y1, f.z0)
    }
  }
  const blueprintGeometry = new BufferGeometry()
  blueprintGeometry.setAttribute('position', new Float32BufferAttribute(lines, 3))
  const blueprint = group(new LineSegments(blueprintGeometry, own(new LineBasicMaterial({ color: PALETTE.brand, transparent: true, opacity: 0.95 }))))
  const segments = lines.length / 6
  add({
    key: 'site.blueprint',
    root: blueprint,
    duration: 2.6,
    set(t) {
      blueprint.visible = t > 0.001
      blueprintGeometry.setDrawRange(0, Math.floor(segments * clamp01(t)) * 2)
    },
  })

  // The geotechnical survey's drilling rig.
  const rig = new Group()
  rig.add(box(2.4, 1, 1.6, 0, 0, 0, sm('crane', { rough: 0.5 })))
  rig.add(box(0.4, 7, 0.4, 0.9, 1, 0, sm('steel', { metal: 0.5, rough: 0.4 })))
  rig.add(cylinder(0.25, 3, 0.9, -2, 0, sm('ink')))
  rig.position.set(3, SOIL, -2)
  add(popPiece('site.geotech', group(rig), { duration: 1 }))

  // ── Opening the works: the licence board, the huts, the setting-out ──
  const noticeBoard = new Group()
  const post = sm('steel')
  noticeBoard.add(box(0.15, 4.9, 0.15, -1.6, 0, 0, post), box(0.15, 4.9, 0.15, 1.6, 0, 0, post))
  noticeBoard.add(mesh(new PlaneGeometry(3.6, 2.2), printed(signTexture(['LICENCIA', 'DE OBRAS'], { bg: '#FFFFFF', fg: PALETTE.navy, width: 512, height: 320 })), 0, 3.75, 0.1, flat))
  noticeBoard.add(box(3.7, 2.3, 0.08, 0, 2.6, 0, navy))
  noticeBoard.position.set((GATE_X.x1 + PLOT.x1) / 2, WALK, FENCE.home + 0.16)
  add(popPiece('site.notice', group(noticeBoard), { duration: 0.9 }))

  // The huts, on the street's parking strip in front of the plot, behind a fence of their own.
  const huts = new Group()
  const hutWhite = sm('#F1F2F0', { rough: 0.6 })
  const hutGlass = sm('#22303B', { rough: 0.06, metal: 0.7 })
  const cabins = new Builder()
  for (const k of [0, 1]) {
    const y = k * 2.6
    cabins.box(hutWhite, 4.8, 2.5, 2.4, 0, y, 0)
    cabins.box(sm('#C9CED6', { rough: 0.6 }), 4.9, 0.1, 2.5, 0, y + 2.5, 0)
    cabins.box(hutGlass, 1.7, 0.9, 0.04, -1.1, y + 1.0, 1.2, flat)
    cabins.box(sm('brand', { rough: 0.5 }), 0.9, 2.0, 0.04, 1.5, y + 0.05, 1.2, flat)
  }
  // The stair up to the upper one.
  for (let k = 0; k < 9; k++) cabins.box(post, 0.9, 0.05, 0.3, 2.95, 0.29 * (k + 1), 1.9 - k * 0.3, flat)
  cabins.box(post, 1.0, 0.06, 1.1, 2.95, 2.6, -0.75, flat)
  huts.add(stood(cabins, -7, 0, 12.5))
  const wc = new Builder()
  wc.box(sm('brand', { rough: 0.5 }), 1.2, 2.25, 1.2, 0, 0, 0)
  wc.box(hutWhite, 1.3, 0.1, 1.3, 0, 2.25, 0)
  huts.add(stood(wc, -2.9, 0, 12.3))
  const skip = new Builder()
  skip.box(sm('#C79A2B', { rough: 0.7, metal: 0.2 }), 2.4, 1.1, 1.6, 0, 0, 0)
  skip.box(sm('#6B6359', { rough: 1 }), 2.2, 0.12, 1.4, 0, 1.06, 0, flat)
  huts.add(stood(skip, -0.7, 0, 12.4))
  const pen = new Builder()
  const wire = ss('fence')
  pen.box(wire, 10.3, 2, 0.04, -4.75, 0, 13.85, flat)
  for (const x of [-9.9, 0.4]) pen.box(wire, 0.04, 2, 2.75, x, 0, 12.475, flat)
  for (let x = -9.9; x <= 0.41; x += 2.575) pen.box(post, 0.07, 2.05, 0.07, x, 0, 13.85, flat)
  huts.add(pen.build())
  tag(huts, 'huts')
  add({ ...popPiece('site.huts', huts, { duration: 1.1 }), stage: 'previos', captions: [{ at: 0, key: 'huts' }] })

  // The setting-out: the building's lines pulled in string between stakes, each column marked on the ground.
  const setout = new Group()
  const stakes = new Builder()
  const string: number[] = []
  const taut = SOIL + 0.6
  for (const x of [-HALF + 0.05, ...LINES, HALF - 0.05]) {
    for (const z of [BACK - 0.25, FRONT + 0.05]) stakes.box(timber, 0.09, 0.8, 0.09, x, SOIL, z, flat)
    string.push(x, taut, BACK - 0.25, x, taut, FRONT + 0.05)
  }
  for (const z of [BACK, ...ROWS, FRONT]) {
    for (const x of [-HALF + 0.05, HALF - 0.05]) stakes.box(timber, 0.09, 0.8, 0.09, x, SOIL, z, flat)
    string.push(-HALF + 0.05, taut, z, HALF - 0.05, taut, z)
  }
  const lime = sm('#FBFBFA', { rough: 0.9 })
  for (const c of columnsOf(FLOORS[0])) {
    stakes.box(lime, 0.7, 0.012, 0.07, c.x, SOIL + 0.004, c.z, flat)
    stakes.box(lime, 0.07, 0.012, 0.7, c.x, SOIL + 0.004, c.z, flat)
  }
  const stringGeometry = new BufferGeometry()
  stringGeometry.setAttribute('position', new Float32BufferAttribute(string, 3))
  setout.add(stakes.build(), new LineSegments(stringGeometry, own(new LineBasicMaterial({ color: '#FFFFFF' }))))
  tag(setout, 'setout')
  add({ ...popPiece('site.setout', setout, { duration: 0.9 }), stage: 'previos', captions: [{ at: 0, key: 'setout' }] })

  // ── The tower crane: at the back, between the building and the plot's rear line ──
  const crane = towerCrane(27, 24, 1.0)
  crane.root.position.set(6.5, 0, -7.95)
  const craneRoot = group(crane.root)
  const mastUp = inOrder(crane.mast)
  /** Its jib over the plot, slewing either side of it. */
  const overPlot = -2.23
  let slew = 0.4
  const swing = () => {
    crane.head.rotation.y = overPlot + Math.sin(slew) * 0.8
    crane.trolley.position.x = 24 * (0.45 + 0.25 * Math.sin(slew * 1.7))
    hang(crane, 4 + 2 * Math.sin(slew * 1.3))
  }
  swing()
  add({
    key: 'site.crane',
    root: craneRoot,
    duration: 2.4,
    set(t) {
      craneRoot.visible = t > 0.001
      mastUp(slice(t, 0, 0.78))
      const h = slice(t, 0.78, 1)
      crane.head.visible = h > 0.001
      crane.head.scale.setScalar(Math.max(0.0001, easeOutBack(h)))
    },
    tick(dt) {
      slew += dt * 0.12
      swing()
    },
  })

  // ── The works' own supplies: electricity from the street to the site's board, water to its tap ──
  const supplies = new Group()
  const orange = sm('#F27B1B', { rough: 0.6 })
  const power = new Builder()
  for (const dx of [-0.3, 0.3]) power.box(post, 0.06, 0.8, 0.06, dx, 0, 0, flat)
  power.box(orange, 0.8, 1.0, 0.34, 0, 0.75, 0)
  power.box(sm('#C9CED6', { rough: 0.6 }), 0.96, 0.05, 0.5, 0, 1.75, 0, flat)
  power.box(m.dark, 0.02, 0.5, 0.2, 0.41, 1.0, 0, flat)
  power.cyl(timber, 0.16, 6, -0.62, 0, 0.05)
  power.box(m.cabinet, 0.3, 0.4, 0.2, -0.62, 3.2, 0.16, flat)
  const board = stood(power, 1.3, WALK, 10.15)
  const tap = new Builder()
  tap.cyl(m.cold, 0.1, 1.1, 0, 0, 0)
  tap.box(m.cold, 0.34, 0.1, 0.1, 0.12, 1.0, 0, flat)
  tap.box(m.cabinet, 0.4, 0.4, 0.25, 0, 0.1, -0.3, flat)
  tap.put(unitCylinder, m.dark, 0.6, 0.14, 0.6, 0.5, 0, 0.1, flat)
  const standpipe = stood(tap, 0.95, WALK, 9.3)
  // The line overhead, from its pole to the huts.
  const overhead = new Builder()
  rod(overhead, m.dark, [0.68, WALK + 5.9, 10.2], [-2.6, 5.3, 11.4], 0.05, false)
  rod(overhead, m.dark, [-2.6, 5.3, 11.4], [-4.7, 5.2, 12.3], 0.05, false)
  const line = overhead.build()
  supplies.add(board, standpipe, line)
  tag(supplies, 'supplies')
  const boardIn = pop(board)
  const tapIn = pop(standpipe)
  add({
    key: 'site.supplies',
    root: supplies,
    duration: 2,
    stage: 'previos',
    captions: [{ at: 0, key: 'fence' }, { at: 0.45, key: 'supplies' }],
    set(t) {
      supplies.visible = t > 0.001
      boardIn(slice(t, 0.45, 0.7))
      line.visible = t > 0.7
      tapIn(slice(t, 0.72, 1))
    },
  })

  // The neighbours' party walls, sheeted before anything is dug beside them.
  const tarp = sm('#8DBFA8', { rough: 0.85 })
  const sheets = [box(0.02, 12.6, 16.8, -9.99, 0, 0, tarp, flat), box(0.02, 15.6, 16.8, 9.99, 0, 0, tarp, flat)]
  const protection = tag(group(...sheets), 'protection')
  const unrolled = sheets.map((sheet) => spreading(sheet, 'y'))
  add({
    key: 'site.protection',
    root: protection,
    duration: 1.8,
    stage: 'previos',
    captions: [{ at: 0, key: 'protection' }],
    set(t) {
      protection.visible = t > 0.001
      unrolled[0](slice(t, 0, 0.6))
      unrolled[1](slice(t, 0.35, 1))
    },
  })

  // ── The works ────────────────────────────────────────────────────────
  add(film({ key: 'site.excavation', ...earthworks(works) }))

  // Water in the bottom of the hole, pumped to a tank where it settles before it leaves.
  const wet = new Group()
  wet.add(tag(box(4.4, 0.05, 3.6, -7.7, PIT.y + 0.03, -5.6, m.water, { cast: false, receive: false }), 'groundwater'))
  const sump = new Builder()
  sump.box(m.dark, 0.45, 0.5, 0.45, 0, 0, 0)
  rod(sump, m.cold, [0, 0.45, 0], [0, 1.65, -1.2], 0.12)
  rod(sump, m.cold, [0, 1.65, -1.2], [2.2, 1.9, -1.45], 0.12)
  wet.add(stood(sump, -8.8, PIT.y + 0.03, -6.5))
  const tank = new Builder()
  tank.box(sm('#4E6E8E', { rough: 0.6, metal: 0.3 }), 2.2, 1.2, 0.9, 0, 0, 0)
  tank.box(m.water, 2.0, 0.04, 0.7, 0, 1.17, 0, flat)
  rod(tank, m.cold, [1.1, 0.3, 0], [3.4, 0.08, 0.2], 0.12)
  wet.add(stood(tank, -5.6, 0, -8.07))
  add({ ...popPiece('site.dewatering', wet, { duration: 1.2 }), stage: 'earthworks', captions: [{ at: 0, key: 'groundwater' }] })

  // The earth that leaves: a loaded lorry under its sheet, on its way to the authorised manager.
  const haul = tipper()
  haul.load.scale.y = 1.2
  haul.root.add(box(4.8, 0.07, 2.36, -1.15, 2.3, 0, sm('#2F6B4F', { rough: 0.8 })))
  haul.root.position.set(LORRY[0], LORRY[1], LORRY[2])
  tag(haul.root, 'earth')
  add({ ...popPiece('site.haul', group(haul.root), { duration: 1 }), stage: 'earthworks', captions: [{ at: 0, key: 'earth' }] })

  add(film({ key: 'site.foundation', ...foundation(works) }))

  // The structure, storey after storey: each slab's edge is netted until the storey over it is closed.
  const nets: Object3D[] = []
  for (const f of FLOORS) {
    const spec = structure(works, f)
    nets.push(spec.root.getObjectByName('nets')!)
    add(film({ key: `site.structure.${f.index}`, ...spec }))
  }
  for (const f of FLOORS) add(film({ key: `site.facade.${f.index}`, ...facade(works, f) }))
  add(film({ key: 'site.roof', ...roof(works) }))
  const fitted = installations(works)
  add(film({ key: 'site.mep', ...fitted }))

  const solar = photovoltaic(m)
  const panelsIn = inOrder(solar)
  add({ key: 'site.solar', root: solar, duration: 1.6, stage: 'installations', captions: [{ at: 0, key: 'photovoltaic' }], set: panelsIn })

  // The building's name over its door comes with what everyone shares.
  const made = finishes(works)
  const name = mesh(new PlaneGeometry(2.6, 0.43), printed(signTexture(['EDIFICIO CONSTRUYE'], { bg: PALETTE.navy, fg: '#FFFFFF', width: 768, height: 128, mark: true }), 0.5), 0, FLOORS[0].floor + 3.07, FRONT - 0.022, flat)
  made.root.add(name)
  made.tracks.push({ from: 0.86, to: 0.92, show: pop(name) })
  add(film({ key: 'site.finishes', ...made }))
  add(film({ key: 'site.street', ...urbanisation(works) }))

  // ── The scaffolds: up with the façades, down with the finishes ───────
  const scaffold = (x0: number, x1: number, zIn: number, zOut: number, base: number, height: number, gaps: [number, number][]) => {
    const faces = [zIn, zOut].map((z) => {
      const face = new Mesh(fromWest, m.scaffold)
      face.position.set(x0, base, z)
      face.scale.set(x1 - x0, height, 0.04)
      face.receiveShadow = false
      return face
    })
    // A platform on every lift, in boards a bay long, less where something stands through them.
    const boards = new Builder()
    const levels = Math.floor(height / 2)
    let perLevel = 0
    for (let k = 1; k <= levels; k++) {
      let n = 0
      for (let x = x0; x < x1 - 0.01; x += 2.5) {
        let spans: [number, number][] = [[x, Math.min(x1, x + 2.5)]]
        for (const [g0, g1] of gaps) spans = spans.flatMap(([a, c]) => (g1 <= a || g0 >= c ? [[a, c]] : [[a, g0], [g1, c]]).filter(([p, q]) => q - p > 0.05) as [number, number][])
        for (const [a, c] of spans) {
          boards.box(m.plank, c - a - 0.04, 0.05, Math.abs(zOut - zIn) - 0.08, (a + c) / 2, base + k * 2 - 0.05, (zIn + zOut) / 2)
          n++
        }
      }
      perLevel = n
    }
    const planks = boards.build()
    const laid = planks.children[0] as InstancedMesh
    const all = group(...faces, planks)
    return {
      root: all,
      /** How high it stands now. */
      set(h: number) {
        const up = Math.min(height, h)
        all.visible = up > 0.3
        for (const face of faces) face.scale.y = Math.max(0.0001, up)
        laid.count = perLevel * Math.min(levels, Math.floor(up / 2 + 0.02))
      },
    }
  }
  /** The street front: over the pavement, as high as the storeys that stand on the street line. */
  const frontTop = Math.floor((FLOORS[2].top + SLAB + 1.2 - WALK) / 2) * 2 + 2
  const scaffolds = [
    // A lamp post of the town stands through its platforms.
    scaffold(-HALF, HALF, 9.6, 10.42, WALK, frontTop, [[5.7, 6.3]]),
    // The back, either side of the crane.
    scaffold(-HALF, 5, BACK - 0.15, BACK - 1.05, 0, 20, []),
    scaffold(7.5, HALF, BACK - 0.15, BACK - 1.05, 0, 20, []),
  ]
  for (const s of scaffolds) root.add(s.root)

  // ── The homes: the horizontal division, sold one by one ───────────────
  const tints = ['#9CC4F5', '#F5C99C', '#A6DCC0', '#E6B3D9']
  const unitsRoot = new Group()
  const soldRoot = new Group()
  const snags = new Group()
  HOMES.forEach((home, k) => {
    const f = home.floor
    const xc = (home.x0 + home.x1) / 2
    const zc = (home.z0 + home.z1) / 2
    unitsRoot.add(box(home.x1 - home.x0 - 0.3, f.h - 0.7, home.z1 - home.z0 - 0.3, xc, f.floor + 0.2, zc, sm(tints[(home.i + f.index) % 4], { opacity: 0.85, rough: 0.6 }), flat))
    // On the street front, a mark for each home of the storey: those on the street and those on the patio.
    const x = home.count === 2 ? (home.i === 0 ? -5 : 5) : [-7.5, 2.5, -2.5, 7.5][home.i]
    const out = f.z1 + (f.index === 1 || f.index === 2 ? 1.35 : 0.5)
    soldRoot.add(mesh(new SphereGeometry(0.42, 16, 12), sm('green', { emissive: '#1B7A4E', rough: 0.3 }), x, f.floor + 2.3, out, flat))
    if (k % 3 === 0) snags.add(mesh(new SphereGeometry(0.3, 12, 8), sm('gold', { emissive: '#B8771B' }), x + 0.9, f.floor + 1.4, out, flat))
  })
  add(popPiece('site.units', unitsRoot, { duration: 1.6, stagger: 0.8, lift: 0.4 }))
  add(popPiece('site.sold', soldRoot, { duration: 2.4, stagger: 0.9, lift: 0.6 }))
  // Snags: marks on the homes before handing them over.
  add(popPiece('site.snags', snags, { duration: 1.4, stagger: 0.8 }))

  // ── The keys: CONSTRUYE's closing image, a brass key over the building ──
  const key = new Group()
  const brass = sm('#C9A24A', { rough: 0.3, metal: 0.85 })
  key.add(mesh(new TorusGeometry(1.4, 0.38, 16, 40), brass, 0, 0, 0))
  key.add(mesh(new CylinderGeometry(0.28, 0.28, 5, 16).rotateZ(Math.PI / 2), brass, 3.9, 0, 0))
  key.add(box(0.5, 1.2, 0.56, 5.6, -1.2, 0, brass))
  key.add(box(0.5, 0.8, 0.56, 4.6, -1, 0, brass))
  const keyY = ROOF + 11
  key.position.set(0, keyY, 2)
  const keyRoot = group(key)
  let spin = 0
  add({
    key: 'site.keys',
    root: keyRoot,
    duration: 1.4,
    set(t) {
      keyRoot.visible = t > 0.001
      key.scale.setScalar(Math.max(0.0001, easeOutBack(t)))
    },
    tick(dt) {
      spin += dt
      key.rotation.y = spin * 0.8
      key.position.y = keyY + Math.sin(spin * 1.6) * 0.6
    },
  })

  // ── What one stage does to another ───────────────────────────────────
  const structureKeys = FLOORS.map((f) => `site.structure.${f.index}`)
  const facadeKeys = FLOORS.map((f) => `site.facade.${f.index}`)
  const underWay = ['site.excavation', 'site.foundation', ...structureKeys, ...facadeKeys, 'site.roof', 'site.mep', 'site.finishes']
  refresh = () => {
    // The hoarding: out onto the pavement when the works start, its gate open while they last.
    const started = underWay.some((k) => at(k) > 0) ? 1 : 0
    const out = easeInOutCubic(Math.max(started, slice(at('site.supplies'), 0, 0.42)))
    const z = lerp(FENCE.home, FENCE.out, out)
    fenceFront.position.z = z
    noticeBoard.position.z = z + 0.16
    for (const r of returns.children) {
      r.visible = out > 0.01
      r.scale.z = Math.max(0.0001, z - PLOT.z1)
    }
    const open = slice(out, 0.6, 1)
    gate.position.set(lerp((GATE_X.x0 + GATE_X.x1) / 2, GATE_X.x0 - (GATE_X.x1 - GATE_X.x0) / 2, open), 0, -0.14 * clamp01(open * 5))

    // The nets on each slab's edge: from the pour until the storey over it gets its walls (the roof, its parapet).
    FLOORS.forEach((_, i) => {
      const next = i < FLOORS.length - 1 ? at(facadeKeys[i + 1]) : at('site.roof')
      nets[i].visible = at(structureKeys[i]) >= 0.9 && next < 0.05
    })

    // The scaffolds: as high as the highest storey being closed, taken down as the finishes end.
    let high = 0
    FLOORS.forEach((f, i) => {
      const t = at(facadeKeys[i])
      if (t > 0) high = lerp(high, f.top + SLAB + 1.2, clamp01(t / 0.15))
    })
    high *= 1 - slice(at('site.finishes'), 0.74, 0.92)
    for (const s of scaffolds) s.set(high)

    // The pump: wherever the last film to say so is pouring.
    let pouring: Point | null = null
    for (const where of pours.values()) pouring = where
    pump.to(pouring)
  }
  refresh()

  // ── Seen through, cut open ───────────────────────────────────────────
  // Every material here is the site's own: it can be cut without the town losing its roofs.
  const casters: Object3D[] = []
  root.traverse((o) => {
    const material = (o as Mesh).material as Material | Material[] | undefined
    if (!material) return
    const list = Array.isArray(material) ? material : [material]
    for (const one of list) {
      if (import.meta.env.DEV && !isOwn(one, 'site')) console.error('site.ts: a material that is not the site\'s own', o)
      one.clippingPlanes = [LID]
      one.clipShadows = true
    }
    // The solid shell is drawn before what is really see-through (rails, water, the homes' blocks).
    if (list.some(isSolidShell)) o.renderOrder = -1
    if (list.some(isShell) && o.castShadow) casters.push(o)
  })

  return {
    root,
    pieces,
    setCutaway(t) {
      setXray(clamp01(t))
      for (const o of casters) o.castShadow = t <= 0.5
    },
    setPlan(t) {
      const k = clamp01(t)
      LID.constant = k <= 0.001 ? 1000 : lerp(ROOF + 4, PLAN_Y, easeInOutCubic(k))
      setOpened(k > 0.001)
      fitted.park(k > 0.5)
    },
    cut: () => (LID.constant >= 999 ? Infinity : LID.constant),
  }
}
