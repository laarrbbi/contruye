import {
  ACESFilmicToneMapping,
  Color,
  ConeGeometry,
  CylinderGeometry,
  DirectionalLight,
  DoubleSide,
  Fog,
  Group,
  HemisphereLight,
  Mesh,
  MeshBasicMaterial,
  MeshStandardMaterial,
  PCFSoftShadowMap,
  PerspectiveCamera,
  PlaneGeometry,
  Raycaster,
  RingGeometry,
  Scene,
  SphereGeometry,
  SRGBColorSpace,
  Vector2,
  Vector3,
  WebGLRenderer,
  type Intersection,
  type Object3D,
} from 'three'
import { OrbitControls } from 'three/addons/controls/OrbitControls.js'
import { CSS2DObject, CSS2DRenderer } from 'three/addons/renderers/CSS2DRenderer.js'
import { paperTexture } from './brand'
import { clamp01, easeInOutCubic, easeOutBack, easeOutCubic, lerp, PALETTE, popPiece, setNight, type Piece } from './kit'
import { buildPlace, placeDef, PLACES, type PlaceKey } from './places'
import { buildSite, PLAN_VIEW } from './site'
import { createSky, HAZE } from './sky'
import { isShell } from './siteMats'
import { setTextureQuality } from './textures'
import { buildTown, PLOT } from './town'

/**
 * The 3D world: one board, one camera, the town, its institutions and the
 * plot. The page (World3D) drives it with what the course's step says:
 * which pieces stand, where the camera goes, which place is lit, which paper
 * comes out of which door. Rendering stops when nothing moves.
 */

export interface WorldMode {
  /** 0 the façade solid, 1 see-through (installations, homes). */
  cutaway: number
  /** 0 day, 1 dusk with the homes lit. */
  dusk: number
  /** 0 the whole building, 1 a floor of homes opened from above. */
  plan: number
}

export interface WorldOptions {
  reduced: boolean
  maxPixelRatio: number
  /** A place's name in the student's language, for its label. */
  placeName(key: PlaceKey): string
  /** The course's own words for something the works name (a stage, an operation, a part); null where it has none. */
  term(key: string): string | null
  onPick(key: PlaceKey): void
  onFirstFrame(): void
  onFail(reason: 'context'): void
}

export interface WorldHandle {
  /**
   * What stands on the plot: a piece by its key, or a piece and where its
   * film stops (`site.facade.2@0.72`). What arrives is built in the order of
   * the works, in `within` seconds at most (a far jump is a time-lapse).
   */
  setPieces(keys: string[], options?: { instant?: boolean; within?: number }): void
  /** `view: 'plan'` looks at the plot's building from above, its street at the bottom. */
  focus(key: PlaceKey | null, options?: { instant?: boolean; view?: 'plan' }): void
  setActive(keys: PlaceKey[]): void
  setMode(mode: Partial<WorldMode>, options?: { instant?: boolean }): void
  emit(from: PlaceKey, kind: 'paper' | 'tax' | 'stamp'): void
  zoom(factor: number): void
  overview(): void
  setLabels(visible: boolean): void
  /** The camera turns slowly round what it looks at (the tour of the promotion). */
  setAutoRotate(on: boolean): void
  /**
   * How much of the canvas the panels cover, in CSS pixels, and how far above
   * its foot the subtitle stands (`caption`; on the bottom inset when not said).
   * Only what is given changes.
   */
  setInsets(insets: { right?: number; bottom?: number; top?: number; caption?: number }): void
  resize(): void
  dispose(): void
}

interface Tween {
  from: number
  to: number
  t: number
  duration: number
  delay: number
  apply(value: number): void
  done?(): void
}

/** A piece on its way: where it is, where it is going, and how. */
interface Motion {
  piece: Piece
  t: number
  target: number
  /** Seconds before it moves, and how much of itself it covers in a second. */
  delay: number
  speed: number
  /** Up to here it does not wait and goes fast: what an earlier step was still bringing. */
  rush: number
  rushSpeed: number
}

/** How long what an earlier step left half-built takes to be finished, and what leaves at most. */
const HURRY = 0.6
const LEAVE = 1.5
/** The least a part of a film is shown for, and how much quicker the second floor goes than the first. */
const SHOWN_FOR = 1.6
const REPEAT = 1.8
/** A step's works at their own pace last no longer than this. */
const WITHIN = 22

/** What a mode's change takes, in seconds. */
const MODES = ['cutaway', 'dusk', 'plan'] as const
const MODE_TIME = 1.6

/** The day's light: the sun, the sky's own, and how the camera is exposed to them. */
const SUN = 3.1
const HEMI = 0.55
const EXPOSURE = 0.92

export function createWorld(canvas: HTMLCanvasElement, labelHost: HTMLElement, options: WorldOptions): WorldHandle {
  let renderer: WebGLRenderer
  try {
    // The stencil is for the far town's shadows, drawn once however many overlap.
    renderer = new WebGLRenderer({ canvas, antialias: true, stencil: true, powerPreference: 'high-performance' })
  } catch {
    options.onFail('context')
    return nullWorld()
  }
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, options.maxPixelRatio))
  renderer.outputColorSpace = SRGBColorSpace
  renderer.toneMapping = ACESFilmicToneMapping
  renderer.toneMappingExposure = EXPOSURE
  renderer.shadowMap.enabled = true
  renderer.shadowMap.type = PCFSoftShadowMap
  // The town stands still: its shadows are drawn again only when something on it moves.
  renderer.shadowMap.autoUpdate = false
  renderer.shadowMap.needsUpdate = true
  // The plan cuts the plot's building with a plane of its own materials.
  renderer.localClippingEnabled = true

  const coarse = window.matchMedia('(pointer: coarse)').matches
  setTextureQuality(coarse ? 'low' : 'high')

  const scene = new Scene()
  scene.fog = new Fog(HAZE.day.clone(), 240, 1050)
  const sky = createSky(renderer, scene)
  scene.add(sky.dome)

  const hemi = new HemisphereLight('#DCE9FF', '#A39B8C', HEMI)
  scene.add(hemi)
  const sun = new DirectionalLight('#FFF1DC', SUN)
  sun.position.copy(sky.sun).multiplyScalar(320)
  sun.castShadow = true
  sun.shadow.mapSize.set(coarse ? 2048 : 4096, coarse ? 2048 : 4096)
  const sc = sun.shadow.camera
  sc.left = -132
  sc.right = 132
  sc.top = 132
  sc.bottom = -132
  sc.near = 60
  sc.far = 640
  sun.shadow.bias = -0.0003
  sun.shadow.normalBias = 0.16
  scene.add(sun)
  scene.add(sun.target)

  const camera = new PerspectiveCamera(30, 1, 2, 3600)
  // The whole centre from the south-east, the bank's tower included.
  const HOME_TARGET = new Vector3(6, 8, 0)
  const HOME_POS = new Vector3(104, 162, 134)
  camera.position.copy(HOME_POS)

  const controls = new OrbitControls(camera, renderer.domElement)
  controls.target.copy(HOME_TARGET)
  controls.enableDamping = !options.reduced
  controls.dampingFactor = 0.08
  controls.minDistance = 16
  controls.maxDistance = 300
  controls.minPolarAngle = 0.32
  controls.maxPolarAngle = 1.36
  controls.screenSpacePanning = false
  controls.zoomToCursor = true
  controls.update()

  // ── Labels, drawn by the browser over the canvas ──────────────────────
  const labels = new CSS2DRenderer()
  labels.domElement.className = 'w3d-labels'
  labelHost.appendChild(labels.domElement)

  // ── The world ──────────────────────────────────────────────────────────
  const town = buildTown()
  scene.add(town.root)
  const placeObjects = new Map<PlaceKey, Object3D>()
  const labelObjects = new Map<PlaceKey, { object: CSS2DObject; element: HTMLDivElement }>()
  // In the order of the works: site.ts lists its pieces as they are built.
  const motions = new Map<string, Motion>()
  const still = (piece: Piece): Motion => ({ piece, t: 0, target: 0, delay: 0, speed: 1, rush: 0, rushSpeed: 1 })

  const site = buildSite()
  scene.add(site.root)
  for (const piece of site.pieces.values()) motions.set(piece.key, still(piece))

  for (const def of PLACES) {
    const object = buildPlace(def)
    placeObjects.set(def.key, object)
    if (def.key === 'oficina_ventas') {
      // The sales office opens with the marketing, as a piece of its own.
      const holder = new Group()
      holder.add(object)
      const piece = popPiece('place.oficina_ventas', holder, { duration: 1.1 })
      piece.set(0)
      motions.set(piece.key, still(piece))
      scene.add(holder)
    } else {
      scene.add(object)
    }
    if (def.key !== 'site') {
      const element = document.createElement('div')
      element.className = 'w3d-label'
      element.textContent = options.placeName(def.key)
      element.dataset.place = def.key
      element.addEventListener('click', () => options.onPick(def.key))
      const label = new CSS2DObject(element)
      label.position.set(def.x, def.height + 2.2, def.z)
      label.visible = def.key !== 'oficina_ventas'
      scene.add(label)
      labelObjects.set(def.key, { object: label, element })
    }
  }

  // ── The pin over the place of the step, and its ring on the ground ────
  const pinMat = new MeshStandardMaterial({ color: PALETTE.brand, roughness: 0.35, metalness: 0.1, emissive: new Color('#0A3C9A'), emissiveIntensity: 0.4 })
  const pin = new Group()
  pin.add(new Mesh(new SphereGeometry(1.5, 24, 16), pinMat))
  const tip = new Mesh(new ConeGeometry(1.1, 2.6, 24), pinMat)
  tip.rotation.x = Math.PI
  tip.position.y = -2
  pin.add(tip)
  const pinDot = new Mesh(new SphereGeometry(0.6, 16, 12), new MeshBasicMaterial({ color: '#FFFFFF' }))
  pinDot.position.set(0, 0.2, 1.2)
  pin.add(pinDot)
  pin.visible = false
  scene.add(pin)
  const ring = new Mesh(new RingGeometry(2.6, 3.4, 48), new MeshBasicMaterial({ color: PALETTE.brand, transparent: true, opacity: 0.5, side: DoubleSide, depthWrite: false }))
  ring.rotation.x = -Math.PI / 2
  ring.visible = false
  scene.add(ring)

  let pinBase = new Vector3()
  /** The place of the step, if it has one. */
  let active: PlaceKey | null = null
  // Once the works are on, the plot needs no pin: the works are what is looked at.
  const WORKS = /^site\.(excavation|foundation|structure|facade|roof|mep|finishes|street)/
  let underWay = false
  const showPin = () => {
    const on = active !== null && !(active === 'site' && underWay)
    pin.visible = on
    ring.visible = on
  }

  // ── What the works are doing, said under them; what a part is, where it is touched ──
  const caption = document.createElement('div')
  caption.className = 'w3d-caption'
  caption.setAttribute('aria-live', 'polite')
  labelHost.appendChild(caption)
  let captionUntil = 0
  const tipElement = document.createElement('div')
  tipElement.className = 'w3d-tip'
  const named = new CSS2DObject(tipElement)
  named.center.set(0.5, 1.35)
  named.visible = false
  scene.add(named)
  let tipUntil = 0

  /** «Estructura · Armaduras»: the stage a piece belongs to and what is being done at this moment of it. */
  const saying = (m: Motion): string | null => {
    const stage = m.piece.stage ? options.term(m.piece.stage) : null
    let key: string | undefined
    for (const c of m.piece.captions ?? []) if (c.at <= m.t + 1e-6) key = c.key
    const doing = key ? options.term(key) : null
    if (stage && doing && doing !== stage) return `${stage} · ${doing}`
    return doing ?? stage
  }

  // ── Animation ──────────────────────────────────────────────────────────
  const tweens: Tween[] = []
  const tween = (from: number, to: number, duration: number, apply: (v: number) => void, delay = 0, done?: () => void) => {
    if (options.reduced || duration <= 0) {
      apply(to)
      done?.()
      return
    }
    tweens.push({ from, to, t: 0, duration, delay, apply, done })
    wake()
  }

  const mode: WorldMode = { cutaway: 0, dusk: 0, plan: 0 }
  const modeTarget: WorldMode = { ...mode }
  const applyMode = () => {
    site.setCutaway(mode.cutaway)
    site.setPlan(mode.plan)
    sky.set(mode.dusk)
    ;(scene.fog as Fog).color.copy(HAZE.day).lerp(HAZE.dusk, mode.dusk)
    sun.intensity = lerp(SUN, 0.3, mode.dusk)
    sun.color.set('#FFF1DC').lerp(new Color('#FF9E66'), mode.dusk)
    hemi.intensity = lerp(HEMI, 0.3, mode.dusk)
    renderer.toneMappingExposure = lerp(EXPOSURE, EXPOSURE * 0.92, mode.dusk)
    town.setDusk(mode.dusk)
    setNight(mode.dusk)
    renderer.shadowMap.needsUpdate = true
  }
  applyMode()

  // Papers, taxes and stamps rising out of a door.
  const floaters: { mesh: Mesh; age: number; life: number; from: Vector3 }[] = []
  const paperTex = { paper: paperTexture(PALETTE.brand), tax: paperTexture(PALETTE.gold), stamp: paperTexture(PALETTE.green) }
  const coinGeometry = new CylinderGeometry(1, 1, 0.25, 32)
  const coinMat = new MeshStandardMaterial({ color: '#E2B54C', metalness: 0.85, roughness: 0.3 })

  let running = false
  let idleSince = performance.now()
  let last = performance.now()
  let firstFrame = false
  let visible = true

  const frame = () => {
    const now = performance.now()
    // Real time, up to a tenth of a second a frame: a slow device still finishes
    // an animation on time, and a tab coming back does not jump to the end.
    const dt = Math.min(0.1, (now - last) / 1000)
    last = now
    let busy = false

    for (let i = tweens.length - 1; i >= 0; i--) {
      const tw = tweens[i]
      if (tw.delay > 0) {
        tw.delay -= dt
        busy = true
        continue
      }
      tw.t = Math.min(1, tw.t + dt / tw.duration)
      tw.apply(lerp(tw.from, tw.to, tw.t))
      busy = true
      if (tw.t >= 1) {
        tweens.splice(i, 1)
        tw.done?.()
      }
    }

    let turned = false
    for (const k of MODES) {
      if (mode[k] === modeTarget[k]) continue
      const step = dt / MODE_TIME
      mode[k] = modeTarget[k] > mode[k] ? Math.min(modeTarget[k], mode[k] + step) : Math.max(modeTarget[k], mode[k] - step)
      turned = true
    }
    if (turned) {
      applyMode()
      busy = true
    }

    // A piece arriving or leaving moves the shadows; the camera does not.
    let moved3d = tweens.length > 0
    let building: Motion | null = null
    for (const m of motions.values()) {
      if (m.t !== m.target) {
        busy = true
        const arriving = m.target > m.t
        const waiting = m.delay > 0
        if (waiting) m.delay -= dt
        if (m.t < m.rush) m.t = Math.min(m.rush, m.t + m.rushSpeed * dt)
        else if (waiting) continue
        else m.t = arriving ? Math.min(m.target, m.t + m.speed * dt) : Math.max(m.target, m.t - m.speed * dt)
        m.piece.set(m.t)
        moved3d = true
        // The one furthest on in the works speaks for them all.
        if (arriving) building = m
      } else if (m.t > 0.999 && m.piece.tick && m.piece.root.visible && m.piece.tick(dt) !== false) {
        busy = true
        moved3d = true
      }
    }
    if (moved3d) renderer.shadowMap.needsUpdate = true

    const words = building ? saying(building) : null
    if (words) {
      if (caption.textContent !== words) caption.textContent = words
      caption.classList.add('is-on')
      captionUntil = now + 1400
    } else if (captionUntil && now > captionUntil) {
      caption.classList.remove('is-on')
      captionUntil = 0
    }
    if (tipUntil && now > tipUntil) {
      named.visible = false
      tipUntil = 0
    }
    if (captionUntil || tipUntil) busy = true

    if (pin.visible) {
      const bob = Math.sin(now / 380) * 0.8
      pin.position.set(pinBase.x, pinBase.y + 2 + bob, pinBase.z)
      pin.rotation.y += dt * 1.2
      const k = (now / 1400) % 1
      ring.scale.setScalar(0.6 + k * 1.6)
      ;(ring.material as MeshBasicMaterial).opacity = 0.55 * (1 - k)
      busy = true
    }

    for (let i = floaters.length - 1; i >= 0; i--) {
      const f = floaters[i]
      f.age += dt
      const k = f.age / f.life
      f.mesh.position.set(f.from.x, f.from.y + easeOutCubic(k) * 9, f.from.z)
      f.mesh.quaternion.copy(camera.quaternion)
      f.mesh.scale.setScalar(Math.max(0.0001, easeOutBack(Math.min(1, k * 4)) * (1 - Math.max(0, (k - 0.75) / 0.25))))
      busy = true
      if (k >= 1) {
        scene.remove(f.mesh)
        floaters.splice(i, 1)
      }
    }

    // The eye stays over the town: it cannot be dragged out to the fields.
    controls.target.x = Math.max(-150, Math.min(150, controls.target.x))
    controls.target.z = Math.max(-150, Math.min(150, controls.target.z))
    controls.target.y = Math.max(0, Math.min(70, controls.target.y))
    const moved = controls.update(dt)
    if (moved || controls.autoRotate) busy = true

    renderer.render(scene, camera)
    labels.render(scene, camera)
    if (!firstFrame) {
      firstFrame = true
      options.onFirstFrame()
    }

    if (busy) idleSince = now
    else if (now - idleSince > 1200) stop()
  }

  function wake() {
    idleSince = performance.now()
    if (running || !visible) return
    running = true
    last = performance.now()
    renderer.setAnimationLoop(frame)
  }
  function stop() {
    if (!running) return
    running = false
    renderer.setAnimationLoop(null)
  }

  controls.addEventListener('start', wake)
  controls.addEventListener('change', wake)

  const onVisibility = () => {
    visible = document.visibilityState === 'visible'
    if (visible) wake()
    else stop()
  }
  document.addEventListener('visibilitychange', onVisibility)

  // ── Picking: a tap on a building opens what happens there; on the works, it names what is touched ──
  const raycaster = new Raycaster()
  const pointer = new Vector2()
  const pieceOf = new Map<Object3D, Piece>()
  for (const m of motions.values()) pieceOf.set(m.piece.root, m.piece)
  /** There to be touched: neither hidden, nor faded by the X-ray. */
  const touchable = (hit: Intersection) => {
    for (let o: Object3D | null = hit.object; o; o = o.parent) if (!o.visible) return false
    const material = (hit.object as Mesh).material
    const one = Array.isArray(material) ? material[0] : material
    return !one || (one.visible && !(mode.cutaway > 0.5 && isShell(one)))
  }
  /** The course's name for what was touched on the plot: the part, within its stage. */
  const nameOf = (object: Object3D): string | null => {
    let part: string | null = null
    let stage: string | null = null
    for (let o: Object3D | null = object; o && o !== site.root; o = o.parent) {
      if (!part && o.userData.part) part = options.term(o.userData.part as string)
      const piece = pieceOf.get(o)
      if (piece?.stage) stage = options.term(piece.stage)
    }
    if (part && stage && part !== stage) return `${stage} · ${part}`
    return part ?? stage
  }
  const say = (name: string, at: Vector3) => {
    tipElement.textContent = name
    named.position.copy(at)
    named.visible = true
    tipUntil = performance.now() + 2600
    wake()
  }
  let down: { x: number; y: number } | null = null
  const onDown = (e: PointerEvent) => {
    down = { x: e.clientX, y: e.clientY }
  }
  const onUp = (e: PointerEvent) => {
    if (!down || Math.hypot(e.clientX - down.x, e.clientY - down.y) > 6) return
    const rect = canvas.getBoundingClientRect()
    pointer.set(((e.clientX - rect.left) / rect.width) * 2 - 1, -((e.clientY - rect.top) / rect.height) * 2 + 1)
    raycaster.setFromCamera(pointer, camera)
    const hits = raycaster.intersectObjects([...placeObjects.values(), site.root], true)
    const cut = site.cut()
    // A tap on the works goes there; once there, what is touched says what it
    // is. What the course does not name (a scaffold, a net, a machine) lets the
    // finger through to what stands behind it.
    const naming = active === 'site' || active === null
    // The street is not asked what was touched, so the finger would go through
    // it into the plot's ground: what lies under the street is not there.
    const ray = raycaster.ray
    const ground = ray.direction.y < 0 ? ray.origin.clone().addScaledVector(ray.direction, -ray.origin.y / ray.direction.y) : null
    const intoPlot = ground !== null && ground.x > PLOT.x0 && ground.x < PLOT.x1 && ground.z > PLOT.z0 && ground.z < PLOT.z1
    let onSite = false
    for (const hit of hits) {
      if (hit.point.y < -0.02 && !intoPlot) break
      if (!touchable(hit)) continue
      let o: Object3D | null = hit.object
      while (o && !o.userData.place && o.name !== 'site') o = o.parent
      if (!o) continue
      if (o.name !== 'site') {
        if (onSite) break
        return options.onPick(o.userData.place as PlaceKey)
      }
      // What the plan has cut away is not there to be touched.
      if (hit.point.y > cut) continue
      onSite = true
      if (!naming) break
      const name = nameOf(hit.object)
      if (name) return say(name, hit.point)
    }
    if (onSite) options.onPick('site')
  }
  canvas.addEventListener('pointerdown', onDown)
  canvas.addEventListener('pointerup', onUp)

  // ── The camera's flights ───────────────────────────────────────────────
  const fly = (position: Vector3, target: Vector3, instant: boolean) => {
    const p0 = camera.position.clone()
    const t0 = controls.target.clone()
    if (instant || options.reduced) {
      camera.position.copy(position)
      controls.target.copy(target)
      controls.update()
      wake()
      return
    }
    const distance = p0.distanceTo(position)
    tween(0, 1, Math.min(2.4, 1.1 + distance / 220), (v) => {
      const k = easeInOutCubic(v)
      // A little arc: rise over the town between two places.
      const lift = Math.sin(k * Math.PI) * Math.min(40, distance * 0.18)
      camera.position.lerpVectors(p0, position, k).y += lift
      controls.target.lerpVectors(t0, target, k)
    })
  }

  const viewOf = (key: PlaceKey) => {
    const def = placeDef(key)
    const front = def.facing === 'x' ? new Vector3(1, 0, 0) : new Vector3(0, 0, 1)
    const dir = front.applyAxisAngle(new Vector3(0, 1, 0), def.facing === 'x' ? -0.55 : 0.55)
    const target = new Vector3(def.x, def.height * 0.38, def.z)
    // The plot sits between party walls: it is seen from higher up.
    const elevation = key === 'site' ? 0.92 : 0.62
    const position = target.clone().add(dir.multiplyScalar(Math.cos(elevation) * def.distance)).add(new Vector3(0, Math.sin(elevation) * def.distance, 0))
    return { position, target }
  }

  // The panels over the canvas: the scene's centre moves into the free part,
  // so what the step points at is not hidden behind them.
  const size = { w: 1, h: 1 }
  const insets: { right: number; bottom: number; top: number; caption: number | null } = { right: 0, bottom: 0, top: 0, caption: null }
  const applyInsets = () => {
    const ox = insets.right / 2
    const oy = (insets.bottom - insets.top) / 2
    if (ox === 0 && oy === 0) camera.clearViewOffset()
    else camera.setViewOffset(size.w, size.h, ox, oy, size.w, size.h)
    camera.updateProjectionMatrix()
    caption.style.left = `${(size.w - insets.right) / 2}px`
    caption.style.bottom = `${Math.max(14, insets.caption ?? insets.bottom)}px`
  }

  /** The plot's building from above, its street at the bottom: far enough for a whole floor to fit in the free part. */
  const planView = () => {
    const target = new Vector3(PLAN_VIEW.x, PLAN_VIEW.y, PLAN_VIEW.z)
    const half = Math.tan((camera.fov * Math.PI) / 360)
    const freeW = Math.max(0.3, 1 - Math.abs(insets.right) / size.w)
    const freeH = Math.max(0.3, 1 - (insets.top + insets.bottom) / size.h)
    const distance = Math.max(PLAN_VIEW.width / (2 * half * camera.aspect * freeW), PLAN_VIEW.depth / (2 * half * freeH))
    const e = PLAN_VIEW.elevation
    return { position: target.clone().add(new Vector3(0, Math.sin(e) * distance, Math.cos(e) * distance)), target }
  }

  const handle: WorldHandle = {
    setPieces(keys, opts = {}) {
      const wanted = new Map<string, number>()
      for (const entry of keys) {
        const at = entry.indexOf('@')
        wanted.set(at < 0 ? entry : entry.slice(0, at), at < 0 ? 1 : clamp01(Number(entry.slice(at + 1))))
      }
      // A place that is a piece (the sales office) shows its name only once it stands.
      const sales = labelObjects.get('oficina_ventas')
      if (sales) sales.object.visible = (wanted.get('place.oficina_ventas') ?? 0) > 0
      named.visible = false
      tipUntil = 0
      underWay = [...wanted.keys()].some((key) => WORKS.test(key))
      showPin()

      if (opts.instant || options.reduced) {
        for (const [key, m] of motions) {
          const target = wanted.get(key) ?? 0
          m.target = target
          m.delay = 0
          m.rush = 0
          if (m.t !== target) {
            m.t = target
            m.piece.set(target)
          }
        }
        renderer.shadowMap.needsUpdate = true
        wake()
        return
      }

      // What an earlier step was still bringing is finished quickly and what
      // leaves, leaves at once. Then what arrives is built in the order of the
      // works: each piece starts when the one before lets it (its `lead`), the
      // first of a stage at its own pace and the next ones, already seen, quicker.
      let rushing = false
      let leaving = false
      const arrivals: { m: Motion; from: number }[] = []
      for (const [key, m] of motions) {
        const target = wanted.get(key) ?? 0
        const shared = Math.min(m.target, target)
        m.rush = shared > m.t ? shared : 0
        if (m.rush) {
          m.rushSpeed = (m.rush - m.t) / HURRY
          rushing = true
        }
        m.target = target
        m.delay = 0
        const from = Math.max(m.t, m.rush)
        if (target < from) {
          const d = from - target
          m.speed = d / Math.min(LEAVE, Math.max(0.35, m.piece.duration * 0.55 * d))
          leaving = true
        } else if (target > from) arrivals.push({ m, from })
      }
      const start = (rushing ? HURRY : 0) + (leaving ? 0.3 : 0)
      let clock = start
      let end = start
      const seen = new Set<string>()
      for (const { m, from } of arrivals) {
        const d = m.target - from
        const stage = m.piece.lead === undefined ? undefined : m.piece.stage
        const pace = stage && seen.has(stage) ? REPEAT : 1
        if (stage) seen.add(stage)
        const time = Math.max(m.piece.duration * d, Math.min(SHOWN_FOR, m.piece.duration)) / pace
        m.delay = clock
        m.speed = d / time
        end = Math.max(end, clock + time)
        clock += time * (m.piece.lead ?? (arrivals.length > 3 ? 0.55 : 0.3))
      }
      // More than can be watched at its own pace: the same works, quicker.
      const k = (opts.within ?? WITHIN) / Math.max(0.001, end - start)
      if (k < 1) {
        for (const { m } of arrivals) {
          m.delay = start + (m.delay - start) * k
          m.speed /= k
        }
      }
      wake()
    },
    focus(key, opts = {}) {
      if (key === null) return handle.overview()
      const view = opts.view === 'plan' && key === 'site' ? planView() : viewOf(key)
      fly(view.position, view.target, !!opts.instant)
    },
    setActive(keys) {
      for (const [key, label] of labelObjects) label.element.classList.toggle('is-active', keys.includes(key))
      const first = keys[0]
      active = first ?? null
      if (first) {
        const def = placeDef(first)
        pinBase = new Vector3(def.x, (first === 'site' ? Math.max(6, def.height * 0.6) : def.height) + 4, def.z)
        ring.position.set(def.x, 0.25, def.z)
      }
      showPin()
      wake()
    },
    setMode(next, opts = {}) {
      const instant = opts.instant || options.reduced
      for (const k of MODES) {
        const target = next[k]
        if (target === undefined) continue
        modeTarget[k] = target
        if (instant) mode[k] = target
      }
      if (instant) applyMode()
      wake()
    },
    emit(from, kind) {
      const def = placeDef(from)
      const origin = new Vector3(def.x, (from === 'site' ? 8 : def.height) + 1, def.z)
      const meshObject =
        kind === 'tax'
          ? new Mesh(coinGeometry, coinMat)
          : new Mesh(new PlaneGeometry(2.4, 3.2), new MeshBasicMaterial({ map: paperTex[kind], transparent: true, side: DoubleSide }))
      if (kind === 'tax') meshObject.rotation.x = Math.PI / 2
      scene.add(meshObject)
      floaters.push({ mesh: meshObject, age: options.reduced ? 1.4 : 0, life: 2.2, from: origin })
      wake()
    },
    zoom(factor) {
      const offset = camera.position.clone().sub(controls.target)
      const length = Math.min(controls.maxDistance, Math.max(controls.minDistance, offset.length() * factor))
      fly(controls.target.clone().add(offset.setLength(length)), controls.target.clone(), false)
    },
    overview() {
      fly(HOME_POS.clone(), HOME_TARGET.clone(), false)
    },
    setAutoRotate(on) {
      controls.autoRotate = on && !options.reduced
      controls.autoRotateSpeed = 0.55
      if (on) wake()
    },
    setLabels(on) {
      labels.domElement.style.display = on ? '' : 'none'
      wake()
    },
    resize() {
      const parent = canvas.parentElement
      if (!parent) return
      size.w = parent.clientWidth
      size.h = parent.clientHeight
      renderer.setSize(size.w, size.h, false)
      labels.setSize(size.w, size.h)
      camera.aspect = size.w / Math.max(1, size.h)
      // A narrow screen sees the board from a little further.
      camera.fov = size.w < 640 ? 40 : 30
      applyInsets()
      wake()
    },
    setInsets(next) {
      if (next.right !== undefined) insets.right = next.right
      if (next.bottom !== undefined) insets.bottom = next.bottom
      if (next.top !== undefined) insets.top = next.top
      if (next.caption !== undefined) insets.caption = next.caption
      applyInsets()
      wake()
    },
    dispose() {
      stop()
      document.removeEventListener('visibilitychange', onVisibility)
      canvas.removeEventListener('pointerdown', onDown)
      canvas.removeEventListener('pointerup', onUp)
      controls.dispose()
      labels.domElement.remove()
      scene.traverse((o) => {
        const m = o as Mesh
        if (m.geometry) m.geometry.dispose()
      })
      sky.dispose()
      renderer.dispose()
    },
  }
  handle.resize()
  wake()
  if (import.meta.env.DEV) (window as unknown as { __w3d: unknown }).__w3d = { pieces: motions, scene, camera, controls, renderer, sun, hemi }
  return handle
}

function nullWorld(): WorldHandle {
  const noop = () => {}
  return { setPieces: noop, focus: noop, setActive: noop, setMode: noop, emit: noop, zoom: noop, overview: noop, setLabels: noop, setAutoRotate: noop, setInsets: noop, resize: noop, dispose: noop }
}
