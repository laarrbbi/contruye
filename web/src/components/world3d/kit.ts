import {
  BoxGeometry,
  Color,
  CylinderGeometry,
  DoubleSide,
  Euler,
  Group,
  InstancedMesh,
  Matrix4,
  Mesh,
  MeshStandardMaterial,
  Quaternion,
  Vector2,
  Vector3,
  type BufferGeometry,
  type Material,
  type Object3D,
} from 'three'
import type { Term } from './terms'
import { surfaceTextures, type SurfaceKind } from './textures'

/**
 * What every model of the 3D world is made of: a palette in CONSTRUYE's
 * colours, a few primitives placed from their base (a box standing on y),
 * shared materials, easings, and the «piece»: anything that can appear in the
 * world, popping up from the ground, and go again.
 *
 * Units are metres. x runs along the plot's street, z towards the viewer, y up.
 */

export const PALETTE = {
  navy: '#0B1A2E',
  navy2: '#12253F',
  navy3: '#1F3A5F',
  brand: '#006FFE',
  gold: '#E8A33D',
  creme: '#F6F2EA',
  creme2: '#EFE9DE',
  ink: '#141A22',
  board: '#E6E9EF',
  boardEdge: '#1F3A5F',
  road: '#A7AEBB',
  roadLine: '#F4F5F7',
  sidewalk: '#D5D9E1',
  grass: '#B9D3A0',
  grassDark: '#93B57A',
  soil: '#B98E62',
  soilDark: '#8C6A47',
  stone: '#E9E1D3',
  stoneDark: '#CFC3AE',
  brick: '#C9875F',
  white: '#FBFBFA',
  plaster: '#F1EEE8',
  concrete: '#B8BCC2',
  concreteDark: '#9097A0',
  glass: '#8FB8DD',
  glassDark: '#4E7EA8',
  wood: '#B07C4F',
  roof: '#7D8691',
  tile: '#B5583A',
  water: '#6FA8D6',
  steel: '#69727D',
  crane: '#F2B632',
  red: '#C8102E',
  yellow: '#F1BF00',
  green: '#2E9E6B',
  lit: '#FFD9A0',
} as const

export type PaletteKey = keyof typeof PALETTE

const materials = new Map<string, MeshStandardMaterial>()

export interface MatFinish {
  rough?: number
  metal?: number
  emissive?: string
  opacity?: number
  /** A material of its own under this name, not the one every model shares: it can be cut or faded alone. */
  id?: string
}

/** One material per colour and finish, shared by every model. */
export function mat(color: PaletteKey | string, finish: MatFinish = {}): MeshStandardMaterial {
  const hex = color in PALETTE ? PALETTE[color as PaletteKey] : color
  const key = `${hex}|${finish.rough ?? 0.85}|${finish.metal ?? 0}|${finish.emissive ?? ''}|${finish.opacity ?? 1}|${finish.id ?? ''}`
  let material = materials.get(key)
  if (!material) {
    material = new MeshStandardMaterial({
      color: new Color(hex),
      roughness: finish.rough ?? 0.85,
      metalness: finish.metal ?? 0,
      emissive: finish.emissive ? new Color(finish.emissive) : new Color(0x000000),
      emissiveIntensity: finish.emissive ? 1 : 0,
      transparent: (finish.opacity ?? 1) < 1,
      opacity: finish.opacity ?? 1,
      depthWrite: (finish.opacity ?? 1) >= 1,
    })
    materials.set(key, material)
  }
  return material
}

/** Window glass: dark from above, where it mirrors the town; the sky near the horizon. */
export const glass = (tint: string = '#5B7C97') => mat(tint, { rough: 0.06, metal: 0.7 })

// ── Surfaces: what things are made of ──────────────────────────────────

/**
 * The texture coordinates of a surface come from where it is, in metres, not
 * from its geometry: a box stretched to a wall of any size shows bricks of one
 * size, and a wall that grows shows its courses appear. By default metres are
 * counted on the object itself (it carries its bricks with it); `world` counts
 * them on the ground, so that pavements laid side by side meet without a seam.
 */
const METRIC_PARS = /* glsl */ `
uniform vec2 metricScale;
uniform vec2 metricOffset;
`
const METRIC_VERTEX = /* glsl */ `
{
  mat4 metricM = modelMatrix;
  #ifdef USE_INSTANCING
    metricM = modelMatrix * instanceMatrix;
  #endif
  #ifdef METRIC_WORLD
    vec3 metricP = ( metricM * vec4( transformed, 1.0 ) ).xyz;
    vec3 metricN = abs( normalize( mat3( metricM ) * objectNormal ) );
  #else
    vec3 metricP = transformed * vec3( length( metricM[0].xyz ), length( metricM[1].xyz ), length( metricM[2].xyz ) );
    vec3 metricN = abs( objectNormal );
  #endif
  vec2 metricSt = metricN.y > 0.5 ? metricP.xz : ( metricN.x > metricN.z ? metricP.zy : metricP.xy );
  metricSt = metricSt * metricScale + metricOffset;
  #ifdef USE_MAP
    vMapUv = metricSt;
  #endif
  #ifdef USE_BUMPMAP
    vBumpMapUv = metricSt;
  #endif
  #ifdef USE_EMISSIVEMAP
    vEmissiveMapUv = metricSt;
  #endif
  #ifdef USE_ALPHAMAP
    vAlphaMapUv = metricSt;
  #endif
}
`

/**
 * A plane cuts where it says. Three's cut for see-through textures (alpha to
 * coverage) is softened over the plane's slope on the screen, which a face
 * parallel to the plane does not have: a slab's steel under a level cut was
 * left there, or not, as the graphics card pleased.
 */
const HARD_CLIP = /* glsl */ `
#if NUM_CLIPPING_PLANES > 0
  #pragma unroll_loop_start
  for ( int i = 0; i < UNION_CLIPPING_PLANES; i ++ ) {
    if ( dot( vClipPosition, clippingPlanes[ i ].xyz ) > clippingPlanes[ i ].w ) discard;
  }
  #pragma unroll_loop_end
#endif
`

interface MetricUniforms {
  scale: { value: Vector2 }
  offset: { value: Vector2 }
}

/** One function for every surface, so that they share their compiled programs. */
function metricCompile(this: Material, shader: { uniforms: Record<string, unknown>; vertexShader: string; fragmentShader: string }) {
  const metric = this.userData.metric as MetricUniforms
  shader.uniforms.metricScale = metric.scale
  shader.uniforms.metricOffset = metric.offset
  shader.vertexShader = shader.vertexShader.replace('#include <common>', `#include <common>${METRIC_PARS}`).replace('#include <fog_vertex>', `${METRIC_VERTEX}#include <fog_vertex>`)
  shader.fragmentShader = shader.fragmentShader.replace('#include <clipping_planes_fragment>', HARD_CLIP)
}

function metric(material: MeshStandardMaterial, tile: [number, number], world: boolean, offset: [number, number] = [0, 0]) {
  material.userData.metric = { scale: { value: new Vector2(1 / tile[0], 1 / tile[1]) }, offset: { value: new Vector2(offset[0], offset[1]) } } satisfies MetricUniforms
  material.defines = { ...material.defines, ...(world ? { METRIC_WORLD: '' } : {}) }
  material.onBeforeCompile = metricCompile as unknown as MeshStandardMaterial['onBeforeCompile']
  material.customProgramCacheKey = () => (world ? 'metric-world' : 'metric')
}

export interface SurfOptions {
  /** A colour over the texture: the same brick in another clay, the same render in another paint. */
  tint?: string
  rough?: number
  metal?: number
  /** Metres counted on the ground rather than on the object. */
  world?: boolean
  /** The pattern this many times bigger. */
  scale?: number
  /** Where the pattern starts, in repeats. */
  offset?: [number, number]
  opacity?: number
  /** How bright its lit windows are at night (kinds with windows). */
  night?: number
  /** How much of the sky and the town it mirrors. */
  env?: number
  /** A material of its own under this name, not the one every model shares: it can be cut or faded alone. */
  id?: string
}

const surfaces = new Map<string, MeshStandardMaterial>()

/** A material that looks like what it is: asphalt, brick, cast concrete, a curtain wall. */
export function surf(kind: SurfaceKind, options: SurfOptions = {}): MeshStandardMaterial {
  const key = `${kind}|${options.tint ?? ''}|${options.rough ?? ''}|${options.metal ?? ''}|${options.world ? 'w' : 'l'}|${options.scale ?? 1}|${options.offset ?? ''}|${options.opacity ?? 1}|${options.night ?? ''}|${options.env ?? ''}|${options.id ?? ''}`
  let material = surfaces.get(key)
  if (material) return material
  const { def, map, bump, emissive } = surfaceTextures(kind)
  const opacity = options.opacity ?? 1
  material = new MeshStandardMaterial({
    color: new Color(options.tint ?? '#FFFFFF'),
    map,
    bumpMap: bump,
    bumpScale: def.bumpScale ?? 1,
    roughness: options.rough ?? def.rough,
    metalness: options.metal ?? def.metal ?? 0,
    transparent: opacity < 1,
    opacity,
    depthWrite: opacity >= 1,
  })
  if (def.alpha) {
    // Bars and nets: the gaps are see-through, softened by the multisampling.
    material.alphaToCoverage = true
    material.side = DoubleSide
  }
  if (emissive) {
    material.emissiveMap = emissive
    material.emissive = new Color('#FFFFFF')
    material.emissiveIntensity = 0
    glows(material, options.night ?? 1)
  }
  if (options.env !== undefined) material.envMapIntensity = options.env
  const k = options.scale ?? 1
  metric(material, [def.tile[0] * k, def.tile[1] * k], !!options.world, options.offset)
  surfaces.set(key, material)
  return material
}

// ── Night: everything that glows when the day ends ────────────────────

const night = new Map<MeshStandardMaterial, number>()
let nightNow = 0

/** A material whose light comes on at dusk, up to `max`. */
export function glows<T extends MeshStandardMaterial>(material: T, max: number): T {
  night.set(material, max)
  material.emissiveIntensity = max * nightNow
  return material
}

export function setNight(t: number) {
  nightNow = t
  for (const [material, max] of night) material.emissiveIntensity = max * t
}

export const unitBox = new BoxGeometry(1, 1, 1).translate(0, 0.5, 0)
export const unitCylinder = new CylinderGeometry(0.5, 0.5, 1, 16).translate(0, 0.5, 0)

interface Placement {
  cast?: boolean
  receive?: boolean
}

/** A box of w × h × d standing on (x, y, z): its base, not its centre. */
export function box(w: number, h: number, d: number, x: number, y: number, z: number, material: Material, place: Placement = {}): Mesh {
  const mesh = new Mesh(unitBox, material)
  mesh.scale.set(w, h, d)
  mesh.position.set(x, y, z)
  mesh.castShadow = place.cast ?? true
  mesh.receiveShadow = place.receive ?? true
  return mesh
}

/** A cylinder of diameter `diameter` and height h standing on (x, y, z). */
export function cylinder(diameter: number, h: number, x: number, y: number, z: number, material: Material, place: Placement = {}): Mesh {
  const mesh = new Mesh(unitCylinder, material)
  mesh.scale.set(diameter, h, diameter)
  mesh.position.set(x, y, z)
  mesh.castShadow = place.cast ?? true
  mesh.receiveShadow = place.receive ?? true
  return mesh
}

/** A mesh of its own geometry, placed. */
export function mesh(geometry: BufferGeometry, material: Material, x = 0, y = 0, z = 0, place: Placement = {}): Mesh {
  const m = new Mesh(geometry, material)
  m.position.set(x, y, z)
  m.castShadow = place.cast ?? true
  m.receiveShadow = place.receive ?? true
  return m
}

export function group(...children: Object3D[]): Group {
  const g = new Group()
  for (const child of children) g.add(child)
  return g
}

// ── Building in bulk ───────────────────────────────────────────────────

export interface Put {
  /** Turned about the vertical, in radians. */
  rot?: number
  /** Tilted about x or z: a ramp, a pitched roof, a brace. */
  rx?: number
  rz?: number
  /** A colour of its own over the material's. */
  tint?: string
  cast?: boolean
}

interface Bucket {
  geometry: BufferGeometry
  material: Material
  cast: boolean
  matrices: Matrix4[]
  tints: (string | undefined)[]
  tinted: boolean
}

const _p = new Vector3()
const _q = new Quaternion()
const _s = new Vector3()
const _e = new Euler()
const _c = new Color()

/**
 * A model made of many boxes and cylinders, drawn in as few goes as it has
 * materials: every part of one shape and one material is one instanced mesh.
 * A building of two hundred windows costs what one window did.
 */
export class Builder {
  private buckets = new Map<string, Bucket>()

  put(geometry: BufferGeometry, material: Material, sx: number, sy: number, sz: number, x: number, y: number, z: number, o: Put = {}): this {
    const cast = o.cast ?? true
    const key = `${geometry.uuid}|${material.uuid}|${cast ? 1 : 0}`
    let bucket = this.buckets.get(key)
    if (!bucket) {
      bucket = { geometry, material, cast, matrices: [], tints: [], tinted: false }
      this.buckets.set(key, bucket)
    }
    _e.set(o.rx ?? 0, o.rot ?? 0, o.rz ?? 0, 'YXZ')
    bucket.matrices.push(new Matrix4().compose(_p.set(x, y, z), _q.setFromEuler(_e), _s.set(sx, sy, sz)))
    bucket.tints.push(o.tint)
    if (o.tint) bucket.tinted = true
    return this
  }

  /** A part placed by a matrix of its own: what position, turn and size cannot say (a shear). */
  raw(geometry: BufferGeometry, material: Material, matrix: Matrix4, cast = false): this {
    const key = `${geometry.uuid}|${material.uuid}|${cast ? 1 : 0}`
    let bucket = this.buckets.get(key)
    if (!bucket) {
      bucket = { geometry, material, cast, matrices: [], tints: [], tinted: false }
      this.buckets.set(key, bucket)
    }
    bucket.matrices.push(matrix)
    bucket.tints.push(undefined)
    return this
  }

  /** A box of w × h × d standing on (x, y, z): its base, not its centre. */
  box(material: Material, w: number, h: number, d: number, x: number, y: number, z: number, o: Put = {}): this {
    return this.put(unitBox, material, w, h, d, x, y, z, o)
  }

  /** A cylinder of diameter `diameter` and height h standing on (x, y, z). */
  cyl(material: Material, diameter: number, h: number, x: number, y: number, z: number, o: Put = {}): this {
    return this.put(unitCylinder, material, diameter, h, diameter, x, y, z, o)
  }

  get size(): number {
    let n = 0
    for (const b of this.buckets.values()) n += b.matrices.length
    return n
  }

  build(name?: string): Group {
    const g = new Group()
    if (name) g.name = name
    for (const bucket of this.buckets.values()) {
      const mesh = new InstancedMesh(bucket.geometry, bucket.material, bucket.matrices.length)
      bucket.matrices.forEach((m, i) => mesh.setMatrixAt(i, m))
      if (bucket.tinted) bucket.tints.forEach((t, i) => mesh.setColorAt(i, _c.set(t ?? '#FFFFFF')))
      mesh.instanceMatrix.needsUpdate = true
      if (mesh.instanceColor) mesh.instanceColor.needsUpdate = true
      mesh.castShadow = bucket.cast
      mesh.receiveShadow = true
      mesh.computeBoundingSphere()
      g.add(mesh)
    }
    this.buckets.clear()
    return g
  }
}

/** A seeded generator: the same town, the same site, on every visit. */
export function seeded(seed: number): () => number {
  let a = seed >>> 0
  return () => {
    a = (a + 0x6d2b79f5) >>> 0
    let t = a
    t = Math.imul(t ^ (t >>> 15), t | 1)
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61)
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296
  }
}

// ── Easings ────────────────────────────────────────────────────────────

export const clamp01 = (v: number) => (v < 0 ? 0 : v > 1 ? 1 : v)
export const lerp = (a: number, b: number, t: number) => a + (b - a) * t
export const easeOutCubic = (t: number) => 1 - Math.pow(1 - clamp01(t), 3)
export const easeInOutCubic = (t: number) => {
  const x = clamp01(t)
  return x < 0.5 ? 4 * x * x * x : 1 - Math.pow(-2 * x + 2, 3) / 2
}
/** Past 1 and back: the little bounce of something landing. */
export const easeOutBack = (t: number) => {
  const x = clamp01(t)
  const c1 = 1.70158
  const c3 = c1 + 1
  return 1 + c3 * Math.pow(x - 1, 3) + c1 * Math.pow(x - 1, 2)
}
/** The share of `t` that belongs to the slice [from, to]. */
export const slice = (t: number, from: number, to: number) => clamp01((t - from) / (to - from))

// ── Pieces ─────────────────────────────────────────────────────────────

/**
 * Anything that appears in the world: a sign, a fence, a storey, a crane.
 * `set(t)` draws it from 0 (not there) to 1 (in place); the scene runs t
 * over `duration` seconds when the piece arrives, and back when it goes.
 */
export interface Piece {
  key: string
  root: Object3D
  duration: number
  set(t: number): void
  /** Optional life once in place (a crane turning, a lift going up). False when nothing moved: the world may rest. */
  tick?(seconds: number): boolean | void
  /** The stage of the works it belongs to, and what is being done at each moment of its arrival, by name. */
  stage?: Term
  captions?: Caption[]
  /** The share of its arrival after which the next piece may start: 1 waits for it to end. */
  lead?: number
}

/** From `at` (0 to 1 of a piece's arrival) on, this is what is being done; nothing named when it has no key. */
export interface Caption {
  at: number
  key?: Term
}

/**
 * The default arrival: up from below the ground with a small bounce, each
 * child a moment after the previous one, so a group of things pops up in a
 * wave rather than all at once.
 */
export function popPiece(key: string, root: Object3D, options: { duration?: number; stagger?: number; lift?: number } = {}): Piece {
  const children = [...root.children]
  const base = children.map((c) => ({ y: c.position.y, scale: c.scale.clone() }))
  const stagger = options.stagger ?? 0.5
  const lift = options.lift ?? 1.2
  const n = Math.max(1, children.length)
  return {
    key,
    root,
    duration: options.duration ?? 1.1,
    set(t) {
      root.visible = t > 0.001
      children.forEach((child, i) => {
        const start = n === 1 ? 0 : (i / (n - 1)) * stagger
        const local = slice(t, start, start + (1 - stagger))
        const s = Math.max(0.0001, easeOutBack(local))
        const b = base[i]
        child.scale.set(b.scale.x * s, b.scale.y * s, b.scale.z * s)
        child.position.y = b.y - (1 - easeOutCubic(local)) * lift
        child.visible = local > 0.001
      })
    },
  }
}

/**
 * Growing out of the ground, scaling in height only: a column, a wall, a
 * storey being poured, the crane's mast.
 */
export function risePiece(key: string, root: Object3D, options: { duration?: number; stagger?: number } = {}): Piece {
  const children = [...root.children]
  const base = children.map((c) => c.scale.clone())
  const stagger = options.stagger ?? 0.35
  const n = Math.max(1, children.length)
  return {
    key,
    root,
    duration: options.duration ?? 1.4,
    set(t) {
      root.visible = t > 0.001
      children.forEach((child, i) => {
        const start = n === 1 ? 0 : (i / (n - 1)) * stagger
        const local = easeInOutCubic(slice(t, start, start + (1 - stagger)))
        child.scale.y = Math.max(0.0001, base[i].y * local)
        child.visible = local > 0.001
      })
    },
  }
}

// ── Films: a piece that is built before the eyes ─────────────────────

/** How much of something is there: 0 none of it, 1 all of it. */
export type Reveal = (k: number) => void

/**
 * Parts laid one after another, in the order they were put (Builder keeps
 * it): a wall lift by lift, a slab strip by strip, windows one by one.
 */
export function inOrder(root: Object3D): Reveal {
  const meshes: InstancedMesh[] = []
  root.traverse((o) => {
    if ((o as InstancedMesh).isInstancedMesh) meshes.push(o as InstancedMesh)
  })
  const totals = meshes.map((m) => m.count)
  return (k) => {
    root.visible = k > 0.001
    meshes.forEach((m, i) => {
      m.count = Math.ceil(totals[i] * clamp01(k))
    })
  }
}

/** Each child popping into place a moment after the previous one. */
export function popping(root: Object3D, stagger = 0.5, lift = 0.8): Reveal {
  const children = [...root.children]
  const base = children.map((c) => ({ y: c.position.y, scale: c.scale.clone() }))
  const n = Math.max(1, children.length)
  return (k) => {
    root.visible = k > 0.001
    children.forEach((child, i) => {
      const start = n === 1 ? 0 : (i / (n - 1)) * stagger
      const local = slice(k, start, start + (1 - stagger))
      const s = Math.max(0.0001, easeOutBack(local))
      const b = base[i]
      child.scale.set(b.scale.x * s, b.scale.y * s, b.scale.z * s)
      child.position.y = b.y - (1 - easeOutCubic(local)) * lift
      child.visible = local > 0.001
    })
  }
}

/** Growing from one end: poured, filled, rolled out. `from` −1 is the low end of the axis, 1 the high one. */
export function spreading(object: Object3D, axis: 'x' | 'y' | 'z', from: -1 | 1 = -1): Reveal {
  const size = object.scale[axis]
  const at = object.position[axis]
  return (k) => {
    const v = clamp01(k)
    object.visible = v > 0.001
    object.scale[axis] = Math.max(0.0001, size * v)
    // A box stands on its base: along y there is nothing to move.
    if (axis !== 'y') object.position[axis] = at + (from * size * (1 - v)) / 2
  }
}

/** One thing a film shows: there from `from` to `to` of the film and, if it is only a means, gone again over `out`. */
export interface Track {
  from: number
  to: number
  show: Reveal
  out?: [number, number]
}

export interface Film {
  key: string
  root: Object3D
  duration: number
  tracks: Track[]
  stage?: Term
  captions?: Caption[]
  lead?: number
  tick?(seconds: number): boolean | void
  /** What else moves with the film: a machine at work. */
  also?(t: number): void
}

/** A piece that arrives as it is built: each of its parts in its turn, the means of the works leaving at the end. */
export function film(spec: Film): Piece {
  return {
    key: spec.key,
    root: spec.root,
    duration: spec.duration,
    stage: spec.stage,
    captions: spec.captions,
    lead: spec.lead,
    tick: spec.tick,
    set(t) {
      const on = t > 0.001
      spec.root.visible = on
      for (const track of spec.tracks) {
        let k = on ? slice(t, track.from, track.to) : 0
        if (track.out) k *= 1 - slice(t, track.out[0], track.out[1])
        track.show(k)
      }
      spec.also?.(t)
    },
  }
}
