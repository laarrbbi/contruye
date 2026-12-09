import {
  CircleGeometry,
  ConeGeometry,
  DoubleSide,
  ExtrudeGeometry,
  Group,
  Mesh,
  MeshStandardMaterial,
  PlaneGeometry,
  Shape,
  SphereGeometry,
  type BufferGeometry,
  type Object3D,
} from 'three'
import { signTexture } from './brand'
import { CD, CH, CT, CW, CX, LOBBY, LOWER, PD, PH, PW, SD, ST, SW, SX, TOP, UPPER } from './bankGrid'
import { BACK, carDoor, coreMachine, covers, cowl, cradle, crownPosts, LOOP, machine, MACHINES, pvPanels, ring, roofLoop, SHAFT, skyLobby } from './bankParts'
import { EAST, flatRoof, NORTH, PARTS, sideOf, SOUTH, tileRoof, WEST, windowAt, type Dir, type WindowStyle } from './buildings'
import { Builder, glass, glows, mat, PALETTE, seeded, surf } from './kit'

/**
 * The places the course sends a promoter to, each one a building a student
 * recognises in a Spanish town: the town hall with its arcade, its clock and
 * its flags, the property registry behind its columns, the notary's brass
 * plate in an old brick house, the bank's glass tower over its plaza… The
 * old institutions are of stone and brick; the offices of today are what is
 * built now: glass between white slab edges, anthracite joinery, fins against
 * the sun, timber slats, a set-back ground floor.
 *
 * Every model is drawn facing +z (local), centred on its footprint, standing
 * on y = 0, then turned to face its street. Signs are in Spanish, as the
 * student will find them in Spain; the labels over them (worldScene) are in
 * the student's language.
 */

export type PlaceKey =
  | 'site'
  | 'promotor'
  | 'ayuntamiento'
  | 'registro_propiedad'
  | 'registro_mercantil'
  | 'catastro'
  | 'notaria'
  | 'hacienda'
  | 'banco'
  | 'aseguradora'
  | 'estudio_arquitectura'
  | 'colegio_profesional'
  | 'constructora'
  | 'laboratorio_oct'
  | 'organismo_sectorial'
  | 'suministros'
  | 'oficina_ventas'
  | 'autoridad_laboral'

export interface PlaceDef {
  key: PlaceKey
  x: number
  z: number
  /** Which way its front looks: +z (south) or +x (east). */
  facing: 'z' | 'x'
  /** How tall it stands: where its pin and label sit. */
  height: number
  /** How far the camera stands when it flies here. */
  distance: number
  build(): Group
}

// ── What they are made of ────────────────────────────────────────────

const M = {
  stone: () => surf('stone'),
  stoneDark: () => surf('stone', { tint: '#CFC6B6' }),
  limestone: () => surf('stone', { tint: '#F1EEE8', scale: 1.5 }),
  granite: () => surf('granite'),
  brick: () => surf('brick'),
  concrete: () => surf('concrete'),
  white: () => surf('render', { tint: '#F8F7F4' }),
  panel: () => surf('cladding'),
  panelWarm: () => surf('cladding', { tint: '#F3EFE6' }),
  panelDark: () => surf('cladding', { tint: '#4D535B' }),
  slats: () => surf('slats'),
  pavers: () => surf('pavers'),
  gravel: () => surf('gravel'),
  /** Brushed aluminium: fins, fascias, mullions. */
  alu: () => mat('#DDE0E3', { rough: 0.32, metal: 0.75 }),
  dark: () => PARTS.frameDark(),
  /** Glass seen from outside by day: it mirrors more than it shows. */
  glass: () => glass('#33495C'),
  /** A glazed hall with its lights on when the day ends. */
  hall: () => glows(mat('#3A5063', { rough: 0.06, metal: 0.6, emissive: '#FFE3B0' }), 0.6),
  /** The floors of an office seen through its ribbon of glass. */
  ribbon: () => glows(mat('#3F566B', { rough: 0.07, metal: 0.65, emissive: '#FFE9C4' }), 0.35),
  hollow: () => mat('#22272E', { rough: 0.8 }),
  door: () => PARTS.door(),
  steel: () => mat('#69727D', { rough: 0.45, metal: 0.6 }),
  green: () => surf('leaves'),
}

function sign(lines: string[], w: number, h: number, options: Parameters<typeof signTexture>[1] & { glow?: number } = {}): Mesh {
  const map = signTexture(lines, options)
  const material = new MeshStandardMaterial({ map, roughness: 0.6, side: DoubleSide })
  if (options.glow) {
    // Lit from inside once the day ends.
    material.emissiveMap = map
    material.emissive.set('#FFFFFF')
    glows(material, options.glow)
  }
  const m = new Mesh(new PlaneGeometry(w, h), material)
  m.castShadow = false
  m.receiveShadow = false
  return m
}

/** A sign on the front (z), or turned onto another side. */
function placed(s: Mesh, x: number, y: number, z: number, rot = 0): Mesh {
  s.position.set(x, y, z)
  s.rotation.y = rot
  return s
}

/** The model: everything the builder laid, and what has a picture of its own (signs, a clock). */
function model(b: Builder, ...extras: Object3D[]): Group {
  const g = b.build()
  for (const e of extras) g.add(e)
  return g
}

/** A triangular prism, `w` wide, `h` high, `d` deep, its base on y = 0: a pediment, a pitched roof. */
function prism(w: number, h: number, d: number): BufferGeometry {
  const shape = new Shape()
  shape.moveTo(-w / 2, 0)
  shape.lineTo(w / 2, 0)
  shape.lineTo(0, h)
  shape.closePath()
  return new ExtrudeGeometry(shape, { depth: d, bevelEnabled: false }).translate(0, 0, -d / 2)
}

/** A pyramid of one by one by one, standing on y = 0: a tower's roof. */
const pyramid = new ConeGeometry(Math.SQRT1_2, 1, 4).rotateY(Math.PI / 4).translate(0, 0.5, 0)
const ball = new SphereGeometry(0.5, 16, 12)

interface Rows {
  floors: number
  /** The sill of the lowest row. */
  y: number
  floorH: number
  pitch: number
  style: WindowStyle
  margin?: number
  /** How many have someone in at dusk. */
  lit?: number
  skip?(i: number, f: number, n: number): boolean
  each?(i: number, f: number, n: number): Partial<WindowStyle>
}

/** Rows of windows on one wall of a block whose plan is (x0, z0)–(x1, z1). */
function windows(b: Builder, x0: number, x1: number, z0: number, z1: number, dir: Dir, rnd: () => number, o: Rows) {
  const side = sideOf(x0, x1, z0, z1, dir)
  const n = Math.max(1, Math.floor((side.length - (o.margin ?? 0.6) * 2) / o.pitch))
  const start = -((n - 1) * o.pitch) / 2
  for (let f = 0; f < o.floors; f++) {
    for (let i = 0; i < n; i++) {
      if (o.skip?.(i, f, n)) continue
      const blind = o.style.blind ?? (rnd() < 0.7 ? 0.1 + rnd() * 0.5 : 0)
      windowAt(b, side.x, side.z, dir, start + i * o.pitch, o.y + f * o.floorH, { ...o.style, blind, lit: rnd() < (o.lit ?? 0.4), ...o.each?.(i, f, n) })
    }
  }
}

const SPAIN = [PALETTE.red, PALETTE.yellow, PALETTE.yellow, PALETTE.red]
const EUROPE = ['#1F4FA0']

/** A flag on its pole, flying towards +x (turned by `rot`). */
function flag(b: Builder, colors: readonly string[], x: number, y: number, z: number, h = 3.4, rot = 0) {
  b.cyl(PARTS.metal(), 0.1, h, x, y, z, { cast: false })
  const c = Math.cos(rot)
  const s = Math.sin(rot)
  const band = 1.2 / colors.length
  colors.forEach((color, i) => b.box(mat(color, { rough: 0.7 }), 1.8, band, 0.04, x + 0.95 * c, y + h - 1.3 + (colors.length - 1 - i) * band, z - 0.95 * s, { rot, cast: false }))
}

/** Slab edges round a block: the white bands of a building of today. */
function bands(b: Builder, w: number, d: number, ys: number[], h: number, out = 0.25, x = 0, z = 0, material = M.white()) {
  for (const y of ys) b.box(material, w + out * 2, h, d + out * 2, x, y, z)
}

// ── The old town: stone, brick, columns ──────────────────────────────

function ayuntamiento(): Group {
  const b = new Builder()
  const rnd = seeded(101)
  const W = 22
  const D = 10
  const stone = M.stone()
  const trim = M.stoneDark()
  b.box(trim, W + 1.4, 0.5, D + 1.4, 0, 0, 0)
  b.box(stone, W, 11, D, 0, 0.5, 0)
  // The arcade of the ground floor: seven openings between their piers.
  for (let i = -3; i <= 3; i++) {
    b.box(M.hollow(), 2.1, 3.1, 0.1, i * 3, 0.5, D / 2 + 0.02, { cast: false })
    b.box(trim, 2.5, 0.28, 0.24, i * 3, 3.6, D / 2 + 0.1, { cast: false })
  }
  b.box(M.door(), 1.7, 2.7, 0.08, 0, 0.5, D / 2 + 0.08, { cast: false })
  b.box(trim, W + 0.5, 0.32, D + 0.5, 0, 4.25, 0)
  // The main floor, its balcony where the mayor speaks, and the floor above it.
  windows(b, -W / 2, W / 2, -D / 2, D / 2, SOUTH, rnd, { floors: 1, y: 4.85, floorH: 0, pitch: 3, margin: 0.4, style: { w: 1.3, h: 2.35 }, each: (i) => (i >= 2 && i <= 4 ? {} : { balcony: 'bars' }) })
  b.box(trim, 9.6, 0.26, 1.5, 0, 4.57, D / 2 + 0.75)
  for (const [w, x, z, turn] of [[9.6, 0, D / 2 + 1.48, 0], [1.46, -4.78, D / 2 + 0.75, 1], [1.46, 4.78, D / 2 + 0.75, 1]] as const) b.box(PARTS.bars(), turn ? 0.04 : w, 1, turn ? w : 0.04, x, 4.83, z, { cast: false })
  windows(b, -W / 2, W / 2, -D / 2, D / 2, SOUTH, rnd, { floors: 1, y: 8.55, floorH: 0, pitch: 3, margin: 0.4, style: { w: 1.2, h: 1.5, sill: true } })
  for (const dir of [EAST, WEST, NORTH] as const) windows(b, -W / 2, W / 2, -D / 2, D / 2, dir, rnd, { floors: 2, y: 5.4, floorH: 3.4, pitch: 3.2, style: { w: 1.2, h: 1.6, sill: true } })
  flag(b, SPAIN, -2.2, 4.83, D / 2 + 1.3)
  flag(b, EUROPE, 1.4, 4.83, D / 2 + 1.3)
  b.box(trim, W + 0.9, 0.5, D + 0.9, 0, 11.5, 0)
  tileRoof(b, -W / 2 - 0.2, W / 2 + 0.2, -D / 2 - 0.2, D / 2 + 0.2, 12)
  // The clock tower.
  b.box(stone, 5, 8, 5, 0, 12, 1.4)
  b.box(trim, 5.5, 0.4, 5.5, 0, 20, 1.4)
  for (const [x, z, w, d] of [[0, 3.93, 1.5, 0.08], [0, -1.13, 1.5, 0.08], [2.53, 1.4, 0.08, 1.5], [-2.53, 1.4, 0.08, 1.5]] as const) b.box(M.hollow(), w, 2.1, d, x, 17.3, z, { cast: false })
  b.put(pyramid, surf('rooftile'), 5.9, 3.6, 5.9, 0, 20.4, 1.4)
  b.cyl(PARTS.metal(), 0.08, 2.2, 0, 23.8, 1.4, { cast: false })
  const face = new Mesh(new CircleGeometry(1.25, 40), mat('#FBFAF6', { rough: 0.5 }))
  face.position.set(0, 14.9, 3.93)
  b.box(mat(PALETTE.ink), 0.1, 0.95, 0.05, 0, 14.9, 3.96, { cast: false })
  b.box(mat(PALETTE.ink), 0.7, 0.1, 0.05, 0.3, 14.85, 3.96, { cast: false })
  b.box(trim, 9, 0.22, 2.6, 0, 0.3, D / 2 + 1.9)
  return model(b, face, placed(sign(['AYUNTAMIENTO'], 8, 0.85, { bg: '#DDD2BE', fg: PALETTE.navy }), 0, 10.85, D / 2 + 0.06))
}

function registroPropiedad(): Group {
  const b = new Builder()
  const rnd = seeded(102)
  const W = 12
  const stone = M.stone()
  const trim = M.stoneDark()
  b.box(trim, W + 1.2, 0.6, 11.4, 0, 0, 0)
  b.box(trim, 8.4, 0.3, 1.4, 0, 0.18, 6.2)
  b.box(stone, W, 8, 8.4, 0, 0.6, -0.8)
  // The portico: six columns, their entablature and the pediment over it.
  for (let i = 0; i < 6; i++) {
    const x = -5 + i * 2
    b.box(trim, 1.05, 0.25, 1.05, x, 0.6, 4.4)
    b.cyl(M.limestone(), 0.78, 6.3, x, 0.85, 4.4)
    b.box(trim, 1.05, 0.25, 1.05, x, 7.15, 4.4)
  }
  b.box(stone, W + 0.4, 1.1, 2.9, 0, 7.4, 3.75)
  b.box(trim, W + 0.9, 0.25, 3.3, 0, 8.5, 3.75)
  b.put(prism(W + 0.9, 2.3, 0.7), stone, 1, 1, 1, 0, 8.75, 4.9)
  b.put(prism(W + 1.3, 2.5, 11.2), surf('rooftile'), 1, 1, 1, 0, 8.72, -0.9)
  b.box(M.door(), 2.3, 3.9, 0.12, 0, 0.6, 3.46, { cast: false })
  for (const x of [-3.9, 3.9]) windowAt(b, 0, 3.4, SOUTH, x, 2.2, { w: 1.3, h: 2.6, blind: 0.2, lit: true })
  for (const dir of [EAST, WEST] as const) windows(b, -W / 2, W / 2, -5, 3.4, dir, rnd, { floors: 2, y: 1.9, floorH: 3.3, pitch: 2.7, style: { w: 1.2, h: 1.7, sill: true } })
  return model(b, placed(sign(['REGISTRO DE LA PROPIEDAD'], 9.2, 0.7, { bg: '#DDD2BE', fg: PALETTE.navy }), 0, 7.95, 5.22))
}

function notaria(): Group {
  const b = new Builder()
  const rnd = seeded(103)
  const W = 10
  const D = 10
  const G = 3.8
  const H = G + 9
  b.box(M.stone(), W + 0.12, G, D + 0.12, 0, 0, 0)
  b.box(M.brick(), W, H - G, D, 0, G, 0)
  b.box(M.stoneDark(), W + 0.4, 0.26, D + 0.4, 0, G - 0.06, 0)
  b.box(M.stoneDark(), W + 0.7, 0.45, D + 0.7, 0, H, 0)
  windows(b, -W / 2, W / 2, -D / 2, D / 2, SOUTH, rnd, { floors: 3, y: G + 0.25, floorH: 3, pitch: 3, margin: 0.4, style: { w: 1.25, h: 2.25, balcony: 'bars', reach: 0.45 } })
  for (const dir of [EAST, WEST, NORTH] as const) windows(b, -W / 2, W / 2, -D / 2, D / 2, dir, rnd, { floors: 3, y: G + 1, floorH: 3, pitch: 3, margin: 0.4, style: { w: 1.15, h: 1.45, sill: true } })
  // The way in, and the brass plate beside it.
  b.box(M.door(), 1.9, 2.9, 0.1, 0, 0.18, D / 2 + 0.08, { cast: false })
  b.box(M.stoneDark(), 2.5, 0.3, 0.3, 0, 3.1, D / 2 + 0.16, { cast: false })
  for (const x of [-3.1, 3.1]) {
    windowAt(b, 0, D / 2 + 0.06, SOUTH, x, 1.25, { w: 1.3, h: 1.7, blind: 0.25, lit: true })
    b.box(PARTS.bars(), 1.4, 1.75, 0.04, x, 1.22, D / 2 + 0.2, { cast: false })
  }
  flatRoof(b, -W / 2, W / 2, -D / 2, D / 2, H + 0.45, { parapet: M.brick(), rnd, machines: 2 })
  return model(b, placed(sign(['NOTARÍA'], 2.4, 0.62, { bg: '#B8913A', fg: PALETTE.navy }), 1.9, 2.25, D / 2 + 0.2))
}

function registroMercantil(): Group {
  const b = new Builder()
  const rnd = seeded(104)
  const W = 12
  const D = 10
  const stone = M.stone()
  const trim = M.stoneDark()
  b.box(trim, W + 0.8, 0.5, D + 2.4, 0, 0, 0.6)
  b.box(stone, W, 8.5, D, 0, 0.5, 0)
  for (let i = 0; i < 4; i++) {
    const x = -4.5 + i * 3
    b.box(trim, 1, 0.22, 1, x, 0.5, D / 2 + 1)
    b.cyl(M.limestone(), 0.7, 5.4, x, 0.72, D / 2 + 1)
    b.box(trim, 1, 0.22, 1, x, 6.12, D / 2 + 1)
  }
  b.box(stone, W + 0.3, 0.9, 2.2, 0, 6.34, D / 2 + 0.6)
  b.box(trim, W + 0.8, 0.5, D + 0.8, 0, 9, 0)
  b.box(M.door(), 2, 3.2, 0.1, 0, 0.5, D / 2 + 0.06, { cast: false })
  windows(b, -W / 2, W / 2, -D / 2, D / 2, SOUTH, rnd, { floors: 1, y: 1.6, floorH: 0, pitch: 3, margin: 0.4, style: { w: 1.2, h: 2.2 }, skip: (i, _f, n) => n % 2 === 1 && i === (n - 1) / 2 })
  windows(b, -W / 2, W / 2, -D / 2, D / 2, SOUTH, rnd, { floors: 1, y: 7.25, floorH: 0, pitch: 3, margin: 0.4, style: { w: 1.2, h: 1.2, sill: true } })
  for (const dir of [EAST, WEST, NORTH] as const) windows(b, -W / 2, W / 2, -D / 2, D / 2, dir, rnd, { floors: 2, y: 1.8, floorH: 3.9, pitch: 3, style: { w: 1.2, h: 1.7, sill: true } })
  flatRoof(b, -W / 2, W / 2, -D / 2, D / 2, 9.5, { parapet: stone, rnd, machines: 2 })
  return model(b, placed(sign(['REGISTRO MERCANTIL'], 8.6, 0.66, { bg: '#DDD2BE', fg: PALETTE.navy }), 0, 6.8, D / 2 + 1.72))
}

function colegioProfesional(): Group {
  const b = new Builder()
  const rnd = seeded(105)
  const W = 11
  const D = 9
  const H = 8.6
  const wall = surf('render', { tint: '#EAD9BC' })
  b.box(M.stone(), W + 0.1, 1.1, D + 0.1, 0, 0, 0)
  b.box(wall, W, H, D, 0, 0, 0)
  b.box(M.stoneDark(), W + 0.3, 0.24, D + 0.3, 0, 4.3, 0)
  b.box(M.stoneDark(), W + 0.6, 0.45, D + 0.6, 0, H, 0)
  for (const dir of [SOUTH, EAST, WEST, NORTH] as const) {
    windows(b, -W / 2, W / 2, -D / 2, D / 2, dir, rnd, { floors: 1, y: 1.5, floorH: 0, pitch: 3, margin: 0.5, style: { w: 1.2, h: 1.9, sill: true, green: true }, skip: (i, _f, n) => dir === SOUTH && i === Math.floor(n / 2) })
    windows(b, -W / 2, W / 2, -D / 2, D / 2, dir, rnd, { floors: 1, y: 4.95, floorH: 0, pitch: 3, margin: 0.5, style: dir === SOUTH ? { w: 1.2, h: 2.3, balcony: 'bars', green: true } : { w: 1.2, h: 1.8, sill: true, green: true } })
  }
  b.box(M.door(), 1.7, 2.8, 0.1, 0, 0.18, D / 2 + 0.07, { cast: false })
  b.box(M.stoneDark(), 2.3, 0.3, 0.26, 0, 3, D / 2 + 0.14, { cast: false })
  tileRoof(b, -W / 2 - 0.2, W / 2 + 0.2, -D / 2 - 0.2, D / 2 + 0.2, H + 0.45)
  return model(b, placed(sign(['COLEGIO PROFESIONAL'], 6.2, 0.55, { bg: PALETTE.navy3, fg: '#FFFFFF' }), 0, 3.72, D / 2 + 0.09))
}

// ── The offices of today ─────────────────────────────────────────────

/** The roof of an office: a low parapet, its deck, the machines of its air. */
function plantRoof(b: Builder, w: number, d: number, y: number, rnd: () => number, x = 0, z = 0, machines = 3) {
  flatRoof(b, x - w / 2, x + w / 2, z - d / 2, z + d / 2, y, { parapet: M.white(), deck: M.gravel(), head: false, machines, rnd })
}

function catastro(): Group {
  const b = new Builder()
  const rnd = seeded(106)
  const W = 12
  const D = 10
  const G = 3.4
  const F = 3.2
  // A glazed ground floor set back behind its columns; three floors of panels and ribbons of glass over it.
  b.box(M.hall(), W - 1.6, G - 0.18, D - 1.6, 0, 0.18, 0, { cast: false })
  for (const x of [-5.6, -1.9, 1.9, 5.6]) for (const z of [-4.6, 4.6]) b.box(M.white(), 0.45, G, 0.45, x, 0, z)
  b.box(M.panel(), W, 3 * F + 0.5, D, 0, G, 0)
  for (let f = 0; f < 3; f++) {
    b.box(M.ribbon(), W + 0.08, 1.45, D + 0.08, 0, G + 1.05 + f * F, 0, { cast: false })
    for (let x = -4.5; x <= 4.51; x += 1.5) for (const z of [D / 2 + 0.06, -D / 2 - 0.06]) b.box(M.dark(), 0.07, 1.45, 0.06, x, G + 1.05 + f * F, z, { cast: false })
    for (let z = -3; z <= 3.01; z += 1.5) for (const x of [W / 2 + 0.06, -W / 2 - 0.06]) b.box(M.dark(), 0.06, 1.45, 0.07, x, G + 1.05 + f * F, z, { cast: false })
  }
  const top = G + 3 * F + 0.5
  // The parcels of the town on its roof: what the Catastro keeps.
  b.box(M.white(), W + 0.2, 0.5, D + 0.2, 0, top, 0)
  const parcels = ['#BFD5A2', '#E8DFC8', '#D9C79A', '#A9C48C', '#EFE7D6', '#CDB98A']
  for (let i = 0; i < 4; i++) for (let j = 0; j < 3; j++) b.box(mat(parcels[(i * 2 + j * 3) % parcels.length], { rough: 0.9 }), 2.6, 0.08, 2.75, -4.2 + i * 2.8, top + 0.5, -2.9 + j * 2.9, { cast: false })
  b.box(M.white(), 6.6, 0.12, 2.2, 0, G - 0.1, D / 2 + 0.5)
  rnd()
  return model(b, placed(sign(['CATASTRO'], 5.2, 0.9, { bg: PALETTE.brand, fg: '#FFFFFF', glow: 0.5 }), 0, top - 0.75, D / 2 + 0.07))
}

function hacienda(): Group {
  const b = new Builder()
  const rnd = seeded(107)
  const W = 14
  const D = 12
  const G = 4
  const F = 3.2
  const H = G + 4 * F
  const stone = M.limestone()
  // A frame of pale stone; in it, glass behind a row of fins that keep the sun off.
  b.box(M.granite(), W + 0.2, 0.9, D + 0.2, 0, 0, 0)
  b.box(stone, W, H, D, 0, 0, 0)
  b.box(surf('curtain', { scale: F / 3.75, night: 0.9 }), W - 2, 4 * F, 0.3, 0, G, D / 2 - 0.02, { cast: false })
  for (let x = -6; x <= 6.01; x += 1.5) b.box(stone, 0.34, 4 * F, 0.95, x, G, D / 2 + 0.42)
  b.box(stone, W + 0.5, 0.5, 1.5, 0, G - 0.5, D / 2 + 0.5)
  b.box(stone, W + 0.5, 0.6, D + 0.5, 0, H, 0)
  // The way in: three bays of glass under the fins.
  for (const x of [-3, 0, 3]) b.box(M.hall(), 2.5, G - 1.4, 0.1, x, 0.9, D / 2 + 0.03, { cast: false })
  b.box(M.granite(), 9.6, 0.3, 2.2, 0, 0.3, D / 2 + 1.1)
  for (const dir of [EAST, WEST, NORTH] as const) windows(b, -W / 2, W / 2, -D / 2, D / 2, dir, rnd, { floors: 5, y: 1.5, floorH: F, pitch: 2.4, margin: 0.9, style: { w: 1.5, h: 1.7, dark: true }, lit: 0.3 })
  plantRoof(b, W - 0.6, D - 0.6, H + 0.6, rnd, 0, 0, 4)
  flag(b, SPAIN, 4.6, H + 0.6, D / 2 - 1, 5)
  flag(b, EUROPE, 2.6, H + 0.6, D / 2 - 1, 5)
  return model(b, placed(sign(['HACIENDA'], 5.6, 0.95, { bg: PALETTE.navy, fg: PALETTE.gold, glow: 0.4 }), 0, G - 0.52 + 0.02, D / 2 + 1.27))
}

function autoridadLaboral(): Group {
  const b = new Builder()
  const rnd = seeded(108)
  const W = 10
  const D = 9
  const F = 3.3
  const H = 3 * F + 0.4
  // Brick between bands of concrete: a public office of the eighties.
  b.box(M.brick(), W, H, D, 0, 0, 0)
  for (let f = 0; f <= 3; f++) b.box(M.concrete(), W + 0.24, 0.42, D + 0.24, 0, Math.max(0, f * F - 0.1), 0)
  for (const dir of [SOUTH, EAST, WEST, NORTH] as const) windows(b, -W / 2, W / 2, -D / 2, D / 2, dir, rnd, { floors: 3, y: 1.25, floorH: F, pitch: 2.4, margin: 0.7, style: { w: 1.7, h: 1.5, sill: true }, skip: (i, f, n) => dir === SOUTH && f === 0 && i === Math.floor(n / 2) })
  b.box(M.hall(), 2, 2.6, 0.1, 0, 0.18, D / 2 + 0.06, { cast: false })
  b.box(M.concrete(), 4.4, 0.3, 2.4, 0, 3, D / 2 + 1.2)
  for (const x of [-1.9, 1.9]) b.cyl(M.concrete(), 0.3, 2.85, x, 0.18, D / 2 + 2.1)
  flatRoof(b, -W / 2, W / 2, -D / 2, D / 2, H, { parapet: M.brick(), rnd })
  return model(b, placed(sign(['SEGURIDAD SOCIAL'], 4.2, 0.5, { bg: '#1F4FA0', fg: '#FFFFFF' }), 0, 3.15, D / 2 + 2.42))
}

function promotor(): Group {
  const b = new Builder()
  const rnd = seeded(109)
  // A glazed ground floor; over it, flying past it, a white box with one long window and a screen of timber.
  b.box(M.granite(), 12.4, 0.3, 9.4, -0.3, 0, 0)
  b.box(M.hall(), 11.4, 3.3, 8.4, -0.3, 0.3, 0, { cast: false })
  for (let x = -6; x <= 5.41; x += 1.9) b.box(M.dark(), 0.08, 3.3, 0.08, x, 0.3, 4.22, { cast: false })
  b.box(M.white(), 13.4, 3.7, 10, 0.4, 3.6, -0.2)
  b.box(M.dark(), 8.5, 2, 0.14, 2.3, 4.35, 4.78, { cast: false })
  b.box(M.ribbon(), 8.3, 1.8, 0.08, 2.3, 4.45, 4.84, { cast: false })
  b.box(M.slats(), 3.6, 3.1, 0.14, -4.2, 3.9, 4.8, { cast: false })
  b.box(M.slats(), 0.14, 3.1, 6, -6.32, 3.9, 1.6, { cast: false })
  plantRoof(b, 13.2, 9.8, 7.3, rnd, 0.4, -0.2, 2)
  // Desks behind the glass: where the search for the plot begins.
  b.box(surf('wood'), 3.2, 0.8, 1.2, -2, 0.3, 2.2, { cast: false })
  return model(b, placed(sign(['OFICINA DEL PROMOTOR'], 6.4, 0.62, { bg: '#FFFFFF', fg: PALETTE.navy, mark: true, glow: 0.35 }), 2.3, 6.78, 4.82))
}

function aseguradora(): Group {
  const b = new Builder()
  const rnd = seeded(110)
  const W = 12
  const D = 10
  const G = 3.8
  const F = 3.2
  const H = G + 3 * F
  // Glass from floor to ceiling between the white edges of its slabs; the ground floor stands back.
  b.box(M.hall(), W - 1.8, G - 0.18, D - 1.8, 0, 0.18, 0, { cast: false })
  for (const x of [-5.5, -1.85, 1.85, 5.5]) for (const z of [-4.5, 4.5]) b.cyl(M.white(), 0.5, G, x, 0, z)
  b.box(M.ribbon(), W, 3 * F, D, 0, G, 0)
  bands(b, W, D, [G - 0.45, G + F - 0.45, G + 2 * F - 0.45], 0.9, 0.35)
  b.box(M.white(), W + 0.7, 1.3, D + 0.7, 0, H - 0.45, 0)
  for (let f = 0; f < 3; f++) {
    const y = G + f * F + 0.45
    for (let x = -4.5; x <= 4.51; x += 1.5) for (const z of [D / 2 + 0.05, -D / 2 - 0.05]) b.box(M.dark(), 0.07, F - 0.9, 0.07, x, y, z, { cast: false })
    for (let z = -3; z <= 3.01; z += 1.5) for (const x of [W / 2 + 0.05, -W / 2 - 0.05]) b.box(M.dark(), 0.07, F - 0.9, 0.07, x, y, z, { cast: false })
  }
  plantRoof(b, W, D, H + 0.85, rnd, 0, 0, 3)
  // The shield of an insurer, on its mast.
  const shape = new Shape()
  shape.moveTo(0, 1.5)
  shape.lineTo(1.25, 1.05)
  shape.lineTo(1.05, -0.4)
  shape.lineTo(0, -1.35)
  shape.lineTo(-1.05, -0.4)
  shape.lineTo(-1.25, 1.05)
  shape.closePath()
  b.put(new ExtrudeGeometry(shape, { depth: 0.3, bevelEnabled: false }), glows(mat(PALETTE.brand, { rough: 0.4, emissive: '#1C5FD8' }), 0.8), 1, 1, 1, 0, H + 3.3, D / 2 - 0.5)
  b.cyl(PARTS.metal(), 0.14, 1.2, 0, H + 0.85, D / 2 - 0.35, { cast: false })
  return model(b, placed(sign(['SEGUROS'], 4.6, 0.8, { bg: '#FFFFFF', fg: PALETTE.brand, glow: 0.4 }), 0, H + 0.2, D / 2 + 0.37))
}

function banco(): Group {
  const b = new Builder()
  const rnd = seeded(111)
  const granite = M.granite()
  const white = M.white()
  const alu = M.alu()
  const curtain = surf('curtain', { night: 1.1 })
  // What its works leave on it (bankParts.ts) is drawn here as they draw it, in what they make it of.
  const steel = mat('#B9BEC4', { rough: 0.3, metal: 0.8 })
  const unit = mat('#F1F2F0', { rough: 0.5, metal: 0.1 })
  const duct = mat('#B9C0C7', { rough: 0.35, metal: 0.7 })
  const pipe = (color: string) => mat(color, { rough: 0.45, metal: 0.15 })
  // The podium: the banking hall, two storeys of glass behind a colonnade, under one deep white edge.
  b.box(granite, PW + 0.8, 0.45, PD + 0.8, 0, 0, 0)
  b.box(M.hall(), PW - 1.4, PH - 1.2, PD - 1.4, 0, 0.45, 0, { cast: false })
  for (let x = -PW / 2 + 0.5; x <= PW / 2 - 0.49; x += 3) for (const z of [PD / 2 - 0.4, -PD / 2 + 0.4]) b.box(white, 0.6, PH - 1.4, 0.6, x, 0.45, z)
  for (let k = 1; k < 6; k++) for (const x of [PW / 2 - 0.4, -PW / 2 + 0.4]) b.box(white, 0.6, PH - 1.4, 0.6, x, 0.45, -PD / 2 + 0.4 + (k * (PD - 0.8)) / 6)
  b.box(M.dark(), PW - 1.3, 0.12, PD - 1.3, 0, 4.1, 0, { cast: false })
  b.box(white, PW + 1.4, 1.5, PD + 1.4, 0, PH - 1.5, 0)
  // The way in: a canopy on two columns, the revolving door under it.
  b.box(white, 8, 0.28, 3.6, 0, 4.2, PD / 2 + 2.3)
  for (const x of [-3.6, 3.6]) b.cyl(alu, 0.24, 3.75, x, 0.45, PD / 2 + 3.7)
  b.cyl(M.glass(), 2.6, 2.9, 0, 0.45, PD / 2 - 0.3, { cast: false })
  b.cyl(M.dark(), 2.8, 0.16, 0, 3.35, PD / 2 - 0.3, { cast: false })
  // The way in for the cars: the lift's door on the back street, and the covers of its connections by the avenue's kerb.
  carDoor(b, surf('louvre', { tint: '#B4BBC3', scale: 0.6 }), M.dark(), granite)
  covers(b, mat('#24272B', { rough: 0.6 }))
  // Its roof is a terrace: pavers, planters, a rail of glass.
  b.box(M.pavers(), PW + 1.2, 0.08, PD + 1.2, 0, PH, 0, { cast: false })
  for (const [w, d, x, z] of [[PW + 1.2, 0.05, 0, PD / 2 + 0.6], [PW + 1.2, 0.05, 0, -PD / 2 - 0.6], [0.05, PD + 1.2, PW / 2 + 0.6, 0], [0.05, PD + 1.2, -PW / 2 - 0.6, 0]] as const) b.box(PARTS.railGlass(), w, 1.1, d, x, PH, z, { cast: false })
  for (const z of [PD / 2 - 0.4, -PD / 2 + 0.4]) {
    b.box(granite, 8, 0.55, 1, -6.4, PH, z)
    b.box(M.green(), 7.7, 0.5, 0.8, -6.4, PH + 0.5, z, { tint: '#DCEBC8' })
  }

  // The tower: an office plate of glass, and beside it the core that carries it, clad in pale panels.
  const lower = LOWER
  const upper = UPPER
  const lobby = LOBBY
  const top = TOP
  b.box(curtain, SW, lower * ST, SD, SX, PH, 0)
  // Two thirds up, a floor set back: the sky lobby and its terrace.
  b.box(M.hall(), SW - 2 * BACK, ST, SD - 2 * BACK, SX, lobby, 0, { cast: false })
  b.box(M.pavers(), SW - 0.16, 0.06, SD - 0.32, SX + 0.08, lobby + 0.02, 0, { cast: false })
  skyLobby(b, alu, PARTS.railGlass(), lobby, lobby + ST)
  b.box(curtain, SW, upper * ST, SD, SX, lobby + ST, 0)
  // Slab edges in aluminium, storey after storey.
  for (let f = 0; f <= lower; f++) b.box(alu, SW + 0.14, 0.12, SD + 0.14, SX, PH + f * ST - 0.06, 0, { cast: false })
  for (let f = 0; f <= upper; f++) b.box(alu, SW + 0.14, 0.12, SD + 0.14, SX, lobby + ST + f * ST - 0.06, 0, { cast: false })
  // Fins on the sides the sun reaches: the south and the west.
  for (let k = 0; k <= 10; k++) {
    b.box(alu, 0.6, top - PH, 0.11, SX - SW / 2 - 0.3, PH, -SD / 2 + k * 1.5, { cast: false })
    b.box(alu, 0.11, top - PH, 0.6, SX - SW / 2 + k * 1.5, PH, -SD / 2 - 0.3, { cast: false })
  }
  // The crown: a screen round the machines of the roof, on its posts.
  for (const [w, d, x, z] of [[SW, 0.3, 0, SD / 2 - 0.15], [SW, 0.3, 0, -SD / 2 + 0.15], [0.3, SD - 0.6, SW / 2 - 0.15, 0], [0.3, SD - 0.6, -SW / 2 + 0.15, 0]] as const) b.box(M.panelDark(), w, CH, d, SX + x, top, z)
  crownPosts(b, steel)
  b.box(M.gravel(), SW - 0.6, 0.1, SD - 0.6, SX, top, 0, { cast: false })
  // The machines, their flow and return on the way to the core, and the cradle that cleans the glass.
  for (const [x, z] of MACHINES) machine(b, unit, PARTS.louvre(), steel, x, z)
  roofLoop(b, pipe('#E8503A'), LOOP.hot)
  roofLoop(b, pipe('#2F80ED'), LOOP.cold)
  cradle(b, steel)

  b.box(M.panelWarm(), CW, CT, CD, CX, 0, 0)
  b.box(M.dark(), 0.5, CT - 9, CD + 0.02, CX - CW / 2 - 0.2, 8, 0, { cast: false })
  b.box(M.ribbon(), 1.1, top - 12, 0.1, CX, 10, CD / 2 + 0.03, { cast: false })
  b.box(M.ribbon(), 1.1, top - 12, 0.1, CX, 10, -CD / 2 - 0.03, { cast: false })
  // Its roof, inside a cap of aluminium: gravel, the panels of the sun, a machine, the garage's air going out, the mast and its light.
  ring(b, alu, CT, 0.3, (CW + 0.3) / 2, (CD + 0.3) / 2, 0.5, {}, CX)
  b.box(M.gravel(), CW - 0.2, 0.06, CD - 0.2, CX, CT + 0.02, 0, { cast: false })
  pvPanels(b, mat('#1D2B45', { rough: 0.2, metal: 0.6 }), steel)
  coreMachine(b, unit)
  b.box(duct, 0.7, 0.3, 0.5, SHAFT[0], CT, SHAFT[1], { cast: false })
  cowl(b, duct)
  b.cyl(steel, 0.16, 7.8, CX, CT, 4.6, { cast: false })
  b.put(ball, glows(mat('#B4161C', { rough: 0.4, emissive: '#FF2A2A' }), 2.5), 0.5, 0.5, 0.5, CX, CT + 7.9, 4.6, { cast: false })
  rnd()
  bankFlags(b)
  return model(b, ...bankSigns())
}

/** The bank's flags on the plaza, by the avenue. */
function bankFlags(b: Builder) {
  flag(b, SPAIN, 2.4, 0.2, 16.6, 9)
  flag(b, EUROPE, 0, 0.2, 16.6, 9)
  flag(b, [PALETTE.navy, '#FFFFFF', PALETTE.navy], -2.4, 0.2, 16.6, 9)
}

/** Its name: on the crown's two faces towards the town, and over the door. */
function bankSigns(): Mesh[] {
  return [
    placed(sign(['BANCO'], 6.2, 1.5, { bg: '#4D535B', fg: '#FFFFFF', glow: 1.2 }), SX, TOP + CH / 2, SD / 2 + 0.02),
    placed(sign(['BANCO'], 6.2, 1.5, { bg: '#4D535B', fg: '#FFFFFF', glow: 1.2 }), SX - SW / 2 - 0.02, TOP + CH / 2, 0, -Math.PI / 2),
    placed(sign(['BANCO'], 4.6, 0.95, { bg: '#F8F7F4', fg: PALETTE.navy, glow: 0.5 }), 0, PH - 0.75, PD / 2 + 0.72),
  ]
}

/** What the bank's works end with (bank.ts), as its finished model has it: the flags and the name, in the bank's own space. */
export function bankDressing(): { flags: Group; signs: Group } {
  const b = new Builder()
  bankFlags(b)
  const signs = new Group()
  signs.add(...bankSigns())
  return { flags: b.build(), signs }
}

function estudioArquitectura(): Group {
  const b = new Builder()
  const rnd = seeded(112)
  // A wall of board-marked concrete, a glass room beside it, and a white box laid across both.
  b.box(M.granite(), 16.6, 0.3, 10, 0.3, 0, 0)
  b.box(M.hall(), 11.6, 3.5, 8, -1.2, 0.3, 0, { cast: false })
  for (let x = -7; x <= 4.61; x += 1.93) b.box(M.dark(), 0.08, 3.5, 0.08, x, 0.3, 4.02, { cast: false })
  b.box(M.concrete(), 3.4, 3.5, 9.2, 6.6, 0.3, 0)
  b.box(M.white(), 17, 4.2, 10.4, 0.6, 3.8, 0)
  // One big window in a deep frame, and timber beside it.
  b.box(M.dark(), 9.8, 2.9, 0.5, -1.6, 4.4, 5.05)
  b.box(M.ribbon(), 9.4, 2.5, 0.1, -1.6, 4.6, 5.28, { cast: false })
  b.box(M.slats(), 4.6, 3.6, 0.14, 6.2, 4.1, 5.24, { cast: false })
  // A drafting table and the model of a building, behind the glass.
  b.box(surf('wood'), 3, 0.9, 1.6, -3, 0.3, 2, { cast: false })
  b.box(M.white(), 0.9, 1.3, 0.9, -3, 1.2, 2, { cast: false })
  // A planted roof.
  flatRoof(b, -7.9, 9.1, -5.2, 5.2, 8, { parapet: M.white(), deck: surf('grass', { tint: '#DCE8C2' }), head: false, machines: 1, rnd })
  return model(b, placed(sign(['ESTUDIO DE ARQUITECTURA'], 7.6, 0.5, { bg: '#F8F7F4', fg: PALETTE.ink }), -1.6, 7.6, 5.22))
}

function laboratorio(): Group {
  const b = new Builder()
  const rnd = seeded(113)
  // A shed of panels with a ribbon of glass: the laboratory that breaks the concrete's test cylinders.
  b.box(M.concrete(), 10.3, 0.5, 8.3, 0, 0, 0)
  b.box(M.panel(), 10, 5, 8, 0, 0.3, 0)
  b.box(M.ribbon(), 10.06, 1.2, 8.06, 0, 2.7, 0, { cast: false })
  b.box(M.dark(), 2.6, 2.4, 0.1, 3, 0.3, 4.03, { cast: false })
  b.box(surf('louvre'), 2.4, 2.9, 0.1, -3.2, 0.3, 4.04, { cast: false })
  plantRoof(b, 10, 8, 5.3, rnd, 0, 0, 2)
  // Test cylinders curing in front of it.
  for (let i = 0; i < 6; i++) b.cyl(M.concrete(), 0.3, 0.6, -1 + (i % 3) * 0.5, 0.18, 5.2 + Math.floor(i / 3) * 0.5, { cast: false })
  return model(b, placed(sign(['LABORATORIO · OCT'], 5.6, 0.6, { bg: PALETTE.green, fg: '#FFFFFF' }), 0, 4.55, 4.05))
}

function constructora(): Group {
  const b = new Builder()
  const rnd = seeded(114)
  // The builder's yard: containers, the site office, a lorry, materials waiting.
  b.box(surf('gravel', { tint: '#D2C4A8' }), 22, 0.06, 11, 0, 0.18, 0, { cast: false })
  for (const [x, c] of [[-7.4, '#1F5FA8'], [-1.2, '#E0A21E'], [5, '#B5BCC4']] as const) {
    b.box(surf('cladding', { tint: c, scale: 0.34, rough: 0.6 }), 6, 2.6, 2.45, x, 0.24, -3.6)
    b.box(M.dark(), 0.06, 2.3, 2.2, x + 3.01, 0.4, -3.6, { cast: false })
  }
  b.box(surf('cladding', { tint: '#B5BCC4', scale: 0.34, rough: 0.6 }), 6, 2.6, 2.45, -7.4, 2.84, -3.6)
  // The office.
  b.box(M.white(), 6.4, 2.9, 3.2, 6.4, 0.24, 2.4)
  b.box(M.ribbon(), 6.44, 1, 3.24, 6.4, 1.4, 2.4, { cast: false })
  b.box(M.panelDark(), 6.7, 0.16, 3.5, 6.4, 3.14, 2.4)
  // A lorry.
  b.box(mat('#E0A21E', { rough: 0.45, metal: 0.3 }), 2.4, 2.3, 2.4, -7.6, 0.6, 3)
  b.box(M.glass(), 0.1, 0.9, 2, -8.82, 1.8, 3, { cast: false })
  b.box(M.steel(), 5.4, 1.5, 2.4, -3.4, 0.9, 3)
  for (const x of [-8, -4.6, -2.2]) b.box(mat('#1A1C1F', { rough: 0.9 }), 0.95, 0.95, 2.5, x, 0.2, 3)
  // Pallets of brick, a bundle of bars, pipes.
  for (const x of [0.6, 2.2]) {
    b.box(surf('wood'), 1.2, 0.14, 1, x, 0.24, 2.6, { cast: false })
    b.box(M.brick(), 1.1, 0.9, 0.9, x, 0.38, 2.6)
  }
  for (let i = 0; i < 5; i++) b.box(mat('#7A4B33', { rough: 0.7, metal: 0.4 }), 6, 0.07, 0.07, 0, 0.3 + (i % 2) * 0.08, 4.4 + i * 0.1, { cast: false })
  for (let i = 0; i < 3; i++) b.cyl(mat('#C2562E', { rough: 0.7 }), 0.4, 3, 1.4 + i * 0.45, 0.44, 0.6, { rx: Math.PI / 2, cast: false })
  // Its fence.
  for (const [w, d, x, z] of [[22, 0.05, 0, 5.45], [22, 0.05, 0, -5.45], [0.05, 10.9, -11, 0], [0.05, 10.9, 11, 0]] as const) b.box(surf('fence'), w, 2, d, x, 0.2, z, { cast: false })
  rnd()
  return model(b, placed(sign(['CONSTRUCTORA'], 5, 0.75, { bg: PALETTE.crane, fg: PALETTE.ink }), 6.4, 3.75, 4.02))
}

function organismoSectorial(): Group {
  const b = new Builder()
  const rnd = seeded(115)
  const W = 12
  const D = 8
  // The water authority, on the river it looks after.
  b.box(M.white(), W, 7.2, D, 0, 0, 0)
  b.box(surf('stone', { tint: '#D9D5CC' }), W + 0.1, 1, D + 0.1, 0, 0, 0)
  bands(b, W, D, [3.5], 0.3, 0.12, 0, 0, M.concrete())
  for (const dir of [SOUTH, EAST, WEST, NORTH] as const) windows(b, -W / 2, W / 2, -D / 2, D / 2, dir, rnd, { floors: 2, y: 1.3, floorH: 3.5, pitch: 2.4, margin: 0.7, style: { w: 1.5, h: 1.6, dark: true, sill: true }, skip: (i, f, n) => dir === SOUTH && f === 0 && i === Math.floor(n / 2) })
  b.box(M.hall(), 1.9, 2.5, 0.1, 1.2, 0.18, D / 2 + 0.06, { cast: false })
  plantRoof(b, W, D, 7.2, rnd, 0, 0, 2)
  // Its gauge in the river.
  for (let k = 0; k < 6; k++) b.box(mat(k % 2 ? '#FFFFFF' : PALETTE.red, { rough: 0.6 }), 0.3, 0.5, 0.08, 4, -1.5 + k * 0.5, -5.6, { cast: false })
  // AESA's control tower, further along the bank.
  const tx = -36
  const tz = -1
  b.cyl(M.white(), 2.6, 13, tx, 0, tz)
  b.cyl(M.concrete(), 3.4, 0.5, tx, 0, tz)
  b.cyl(M.dark(), 5.4, 0.35, tx, 13, tz)
  b.cyl(M.ribbon(), 4.8, 2.3, tx, 13.35, tz, { cast: false })
  b.cyl(M.white(), 5.6, 0.45, tx, 15.65, tz)
  b.cyl(PARTS.metal(), 0.1, 3, tx, 16.1, tz, { cast: false })
  b.put(ball, glows(mat('#B4161C', { rough: 0.4, emissive: '#FF2A2A' }), 2.5), 0.4, 0.4, 0.4, tx, 19.2, tz, { cast: false })
  return model(
    b,
    placed(sign(['CONFEDERACIÓN', 'HIDROGRÁFICA'], 5.4, 1.15, { bg: '#1F6FA0', fg: '#FFFFFF' }), -2.6, 5.2, D / 2 + 0.06),
    placed(sign(['AESA'], 2.2, 0.7, { bg: PALETTE.navy, fg: '#FFFFFF' }), tx, 9.5, tz + 1.34),
  )
}

function suministros(): Group {
  const b = new Builder()
  const rnd = seeded(116)
  // The companies that bring water, power and telecoms: a substation and the town's tank.
  b.box(M.gravel(), 14, 0.06, 8, -2, 0.18, 0, { cast: false })
  for (const x of [-6, -2, 2]) {
    b.box(M.concrete(), 2.9, 0.3, 2.5, x, 0.2, 0)
    b.box(mat('#7E8791', { rough: 0.5, metal: 0.5 }), 2.4, 2.4, 2, x, 0.5, 0)
    for (const dx of [-0.7, 0, 0.7]) {
      b.cyl(mat('#C9B48F', { rough: 0.5 }), 0.26, 1.1, x + dx, 2.9, 0, { cast: false })
      b.cyl(M.steel(), 0.4, 0.08, x + dx, 3.4, 0, { cast: false })
    }
    for (let k = 0; k < 5; k++) b.box(M.steel(), 0.05, 1.8, 1.9, x - 1.25 + 0.001 * k, 0.8, 0, { cast: false })
  }
  b.box(M.steel(), 9, 0.08, 0.08, -2, 4, 0, { cast: false })
  for (const [w, d, x, z] of [[14, 0.05, -2, 4], [14, 0.05, -2, -4], [0.05, 8, -9, 0], [0.05, 8, 5, 0]] as const) b.box(surf('fence'), w, 2.2, d, x, 0.2, z, { cast: false })
  // A telecoms cabinet at the gate.
  b.box(mat('#D9DEE2', { rough: 0.5, metal: 0.3 }), 1.4, 1.6, 0.6, 3.4, 0.2, 4.6)
  // The water tank.
  b.cyl(M.concrete(), 2.2, 9.4, 9, 0, 0)
  b.cyl(M.white(), 6, 3.6, 9, 9.4, 0)
  b.cyl(M.concrete(), 6.3, 0.3, 9, 13, 0)
  rnd()
  return model(b, placed(sign(['AGUA · LUZ · TELECOM'], 6, 0.7, { bg: PALETTE.navy3, fg: '#FFFFFF' }), -2, 2.9, 4.08))
}

function oficinaVentas(): Group {
  const b = new Builder()
  // A pavilion of glass on a timber deck: where the homes are sold off plan.
  b.box(surf('wood'), 6.2, 0.14, 4.6, 0, 0.18, 0, { cast: false })
  b.box(M.hall(), 5, 2.9, 3.6, 0, 0.32, 0, { cast: false })
  for (const x of [-2.5, -0.83, 0.83, 2.5]) for (const z of [-1.8, 1.8]) b.box(M.dark(), 0.08, 2.9, 0.08, x, 0.32, z, { cast: false })
  b.box(M.white(), 6.2, 0.4, 4.8, 0, 3.22, 0)
  b.box(M.dark(), 6.3, 0.06, 4.9, 0, 3.2, 0, { cast: false })
  return model(b, placed(sign(['OFICINA DE VENTAS'], 5, 0.7, { bg: PALETTE.navy, fg: '#FFFFFF', mark: true, glow: 0.6 }), 0, 4.05, 0))
}

/** The site itself has no building of its own: site.ts dresses it, step after step. */
function site(): Group {
  return new Group()
}

/**
 * Where everything stands. The west column and the east column face east (the
 * avenue and the camera), the south row faces south onto its plaza and park,
 * the north strip faces the back street. The bank's tower stands north of the
 * insurer, so that it hides nothing from where the town is first seen.
 */
export const PLACES: PlaceDef[] = [
  { key: 'site', x: 0, z: 0, facing: 'z', height: 20, distance: 84, build: site },
  { key: 'ayuntamiento', x: -14.5, z: 32, facing: 'z', height: 25, distance: 78, build: ayuntamiento },
  { key: 'notaria', x: 8, z: 30, facing: 'z', height: 14, distance: 60, build: notaria },
  { key: 'registro_propiedad', x: 21.5, z: 30, facing: 'z', height: 12, distance: 60, build: registroPropiedad },
  { key: 'catastro', x: -52, z: -18, facing: 'x', height: 14, distance: 62, build: catastro },
  { key: 'hacienda', x: -52, z: 2, facing: 'x', height: 19, distance: 68, build: hacienda },
  { key: 'registro_mercantil', x: -51, z: 27, facing: 'x', height: 10, distance: 60, build: registroMercantil },
  { key: 'autoridad_laboral', x: -51, z: 42, facing: 'x', height: 11, distance: 60, build: autoridadLaboral },
  { key: 'promotor', x: -51, z: 58, facing: 'x', height: 9, distance: 60, build: promotor },
  { key: 'aseguradora', x: 51, z: 3, facing: 'x', height: 17, distance: 68, build: aseguradora },
  { key: 'banco', x: 48, z: -17, facing: 'x', height: 68, distance: 150, build: banco },
  { key: 'estudio_arquitectura', x: 51, z: 29, facing: 'x', height: 9, distance: 60, build: estudioArquitectura },
  { key: 'colegio_profesional', x: 51, z: 45, facing: 'x', height: 11, distance: 57, build: colegioProfesional },
  { key: 'laboratorio_oct', x: 51, z: 58.5, facing: 'x', height: 6, distance: 52, build: laboratorio },
  { key: 'constructora', x: -50, z: -45, facing: 'z', height: 6, distance: 62, build: constructora },
  { key: 'organismo_sectorial', x: 12, z: -46, facing: 'z', height: 9, distance: 78, build: organismoSectorial },
  { key: 'suministros', x: 52, z: -46, facing: 'z', height: 14, distance: 68, build: suministros },
  { key: 'oficina_ventas', x: -1, z: 24, facing: 'z', height: 5, distance: 44, build: oficinaVentas },
]

export function placeDef(key: PlaceKey): PlaceDef {
  return PLACES.find((p) => p.key === key) ?? PLACES[0]
}

/** The place built and set on its block. */
export function buildPlace(def: PlaceDef): Object3D {
  const g = def.build()
  g.position.set(def.x, 0, def.z)
  g.rotation.y = def.facing === 'x' ? Math.PI / 2 : 0
  g.name = `place:${def.key}`
  g.userData.place = def.key
  return g
}
