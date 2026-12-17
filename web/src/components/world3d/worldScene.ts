import {
  ACESFilmicToneMapping,
  type BufferGeometry,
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
  type Material,
  type Object3D,
  type Texture,
} from 'three'
import { OrbitControls } from 'three/addons/controls/OrbitControls.js'
import { CSS2DObject, CSS2DRenderer } from 'three/addons/renderers/CSS2DRenderer.js'
import { BANK_VIEWS, buildBank, type Bank, type BankView, type BankViewSpec } from './bank'
import { BANK, CUT, LEVELS, LOT_TOWN, type Level } from './bankGrid'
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
  /** 0 the whole building, 1 a floor of it opened from above: the plot's homes, or a level of the bank (`level`). */
  plan: number
}

/**
 * How the works are looked at: the plot's building in plan, or the bank's
 * works from one of their views (bank.ts) or in one of their plans.
 */
export type WorldView = 'plan' | BankView | Level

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
  /**
   * `view: 'plan'` looks at the plot's building from above, its street at the
   * bottom; on the bank, a view of its works by name, or one of its plans.
   */
  focus(key: PlaceKey | null, options?: { instant?: boolean; view?: WorldView }): void
  setActive(keys: PlaceKey[]): void
  /** `level`: which of the bank's floors the plan opens. */
  setMode(mode: Partial<WorldMode>, options?: { instant?: boolean; level?: Level }): void
  emit(from: PlaceKey, kind: 'paper' | 'tax' | 'stamp'): void
  zoom(factor: number): void
  overview(): void
  setLabels(visible: boolean): void
  /** The camera turns slowly round what it looks at (the tour of the promotion). */
  setAutoRotate(on: boolean): void
  /**
   * How much of the canvas the panels cover, in CSS pixels, and how far above
   * its foot the subtitle stands (`caption`; on the bottom inset when not said).
   * `right` is the step's panel (negative when it stands on the left), `top`
   * the header's height and `left` its width where it leaves room beside it
   * (negative when it stands on the right).
   */
  setInsets(insets: { right: number; bottom: number; top?: number; left?: number; caption?: number }): void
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
  /** How low the eye may come: almost level with the street. */
  const LOW_EYE = 1.36
  controls.maxPolarAngle = LOW_EYE
  /** How low what it looks at may be: the street, or the basement a plan of the bank's is open on. */
  let floor = 0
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

  // The bank's works are another works, on the bank's own lot: raised the first
  // time a step asks for one of their pieces, and shown in place of its model.
  let bank: Bank | null = null
  let bankOn = false
  let level: Level = 'garage'
  const pieceOf = new Map<Object3D, Piece>()
  const raiseBank = () => {
    if (bank) return
    bank = buildBank(town.forecourt)
    bank.root.visible = false
    scene.add(bank.root)
    for (const piece of bank.pieces.values()) {
      motions.set(piece.key, still(piece))
      pieceOf.set(piece.root, piece)
    }
  }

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
    const on = active !== null && !(active === 'site' && underWay) && !(active === 'banco' && bankOn)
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
  // While a floor of the bank is open, only what is the bank's casts a shadow:
  // the block next door would lay its own across the plan.
  let unlit: Object3D[] | null = null
  const applyMode = () => {
    const alone = bankOn && mode.plan > 0.5
    if (!alone && unlit) {
      for (const o of unlit) o.castShadow = true
      unlit = null
    }
    // Seen through and cut open: the works that are being shown, not the other.
    site.setCutaway(bankOn ? 0 : mode.cutaway)
    site.setPlan(bankOn ? 0 : mode.plan)
    bank?.setCutaway(bankOn ? mode.cutaway : 0)
    bank?.setPlan(bankOn ? mode.plan : 0, level)
    if (alone && bank) {
      if (!unlit) {
        const found: Object3D[] = []
        const walk = (o: Object3D) => {
          if (o === bank!.root) return
          if (o.castShadow && (o as Mesh).isMesh) found.push(o)
          for (const child of o.children) walk(child)
        }
        walk(scene)
        unlit = found
      }
      for (const o of unlit) o.castShadow = false
    }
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

  // Papers, taxes and stamps rising out of a door. Every one of a kind is the same
  // sheet or coin: nothing is made for one that has to be freed when it lands.
  const floaters: { mesh: Mesh; age: number; life: number; from: Vector3 }[] = []
  const paperGeometry = new PlaneGeometry(2.4, 3.2)
  const sheet = (color: string) => new MeshBasicMaterial({ map: paperTexture(color), transparent: true, side: DoubleSide })
  const paperMats = { paper: sheet(PALETTE.brand), stamp: sheet(PALETTE.green) }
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
    controls.target.y = Math.max(floor, Math.min(70, controls.target.y))
    // Looking into a basement, the eye itself stays over the street.
    controls.maxPolarAngle =
      controls.target.y < -0.5 ? Math.min(LOW_EYE, Math.acos(Math.min(1, (1.5 - controls.target.y) / Math.max(1, camera.position.distanceTo(controls.target))))) : LOW_EYE
    const moved = controls.update(dt)
    if (moved || controls.autoRotate) busy = true

    renderer.render(scene, camera)
    labels.render(scene, camera)
    stepAside()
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
  for (const m of motions.values()) pieceOf.set(m.piece.root, m.piece)
  /** There to be touched: neither hidden, nor faded by the X-ray. */
  const touchable = (hit: Intersection) => {
    for (let o: Object3D | null = hit.object; o; o = o.parent) if (!o.visible) return false
    const material = (hit.object as Mesh).material
    const one = Array.isArray(material) ? material[0] : material
    return !one || (one.visible && !(mode.cutaway > 0.5 && isShell(one)))
  }
  /** The course's name for what was touched on the works: the part, within its stage. */
  const nameOf = (object: Object3D): string | null => {
    let part: string | null = null
    let stage: string | null = null
    for (let o: Object3D | null = object; o && o !== site.root && o !== bank?.root; o = o.parent) {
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
    const hits = raycaster.intersectObjects(bank && bankOn ? [...placeObjects.values(), site.root, bank.root] : [...placeObjects.values(), site.root], true)
    // A tap on the works goes there; once there, what is touched says what it
    // is. What the course does not name (a scaffold, a net, a machine) lets the
    // finger through to what stands behind it.
    // The street is not asked what was touched, so the finger would go through
    // it into the works' ground: what lies under the street is not there.
    const ray = raycaster.ray
    const ground = ray.direction.y < 0 ? ray.origin.clone().addScaledVector(ray.direction, -ray.origin.y / ray.direction.y) : null
    const into = (lot: { x0: number; x1: number; z0: number; z1: number }) => ground !== null && ground.x > lot.x0 && ground.x < lot.x1 && ground.z > lot.z0 && ground.z < lot.z1
    const below = into(PLOT) || (bankOn && into(LOT_TOWN))
    let on: PlaceKey | null = null
    for (const hit of hits) {
      if (hit.point.y < -0.02 && !below) break
      if (!touchable(hit)) continue
      let o: Object3D | null = hit.object
      while (o && !o.userData.place && o.name !== 'site' && o.name !== 'bank') o = o.parent
      if (!o) continue
      if (o.userData.place) {
        if (on) break
        return options.onPick(o.userData.place as PlaceKey)
      }
      const where: PlaceKey = o.name === 'bank' ? 'banco' : 'site'
      // What the plan has cut away is not there to be touched.
      if (hit.point.y > (where === 'banco' ? bank!.cut() : site.cut()) && !hit.object.userData.whole) continue
      if (on && on !== where) break
      on = where
      // On the works that are being looked at; with no step, on the plot's.
      if (active !== where && !(active === null && where === 'site')) break
      const name = nameOf(hit.object)
      if (name) return say(name, hit.point)
    }
    if (on) options.onPick(on)
  }
  canvas.addEventListener('pointerdown', onDown)
  canvas.addEventListener('pointerup', onUp)

  // ── The panels over the canvas, and the room they leave ───────────────
  // The scene's centre moves into the free part, so what the step points at is
  // not hidden behind them. Free are two rooms: the one under the header, wide
  // (every place is shown there), and the one beside it, tall, which a view of
  // the bank's works takes when it shows them bigger.
  type Room = 'under' | 'beside'
  const size = { w: 1, h: 1 }
  const insets = { right: 0, left: 0, bottom: 0, top: 0, caption: 0 }
  let room: Room = 'under'
  /** How far the picture is moved off the canvas's middle, in CSS pixels. */
  const shift = { x: 0, y: 0 }
  /** What the panels cover of each side in a room. The panel's side is the sign of `right`, the header's the sign of `left`. */
  const covered = (which: Room) => {
    const beside = which === 'beside' && insets.left !== 0
    const panel = Math.abs(insets.right)
    const header = beside ? Math.abs(insets.left) : 0
    const mirrored = insets.right < 0 || (insets.right === 0 && insets.left < 0)
    return { l: mirrored ? panel : header, r: mirrored ? header : panel, t: beside ? 0 : insets.top, b: insets.bottom }
  }
  const shiftOf = (which: Room) => {
    const c = covered(which)
    return { x: (c.r - c.l) / 2, y: (c.b - c.t) / 2 }
  }
  const applyShift = () => {
    if (shift.x === 0 && shift.y === 0) camera.clearViewOffset()
    else camera.setViewOffset(size.w, size.h, shift.x, shift.y, size.w, size.h)
    camera.updateProjectionMatrix()
  }
  /** The panels moved, or the canvas changed: the picture stays in its room. */
  const applyInsets = () => {
    Object.assign(shift, shiftOf(room))
    applyShift()
    caption.style.left = `${(size.w - insets.right) / 2}px`
    caption.style.bottom = `${Math.max(14, insets.caption)}px`
  }

  /** How far the camera stands for something that reaches `across` to a side of what it looks at and `up` over it to fit in a room. */
  const reach = (which: Room, across: number, up: number) => {
    const c = covered(which)
    const half = Math.tan((camera.fov * Math.PI) / 360)
    const freeW = Math.max(0.3, 1 - (c.l + c.r) / size.w)
    const freeH = Math.max(0.3, 1 - (c.t + c.b) / size.h)
    return Math.max(across / (half * camera.aspect * freeW), up / (half * freeH))
  }
  /** The same for something `width` across and `depth` up the screen, under the header. */
  const fitting = (width: number, depth: number) => reach('under', width / 2, depth / 2)

  // ── The camera's flights ───────────────────────────────────────────────
  /** The flight under way: one that starts takes the camera from the one before it. */
  let flight = 0
  const fly = (position: Vector3, target: Vector3, instant: boolean, into: Room = 'under') => {
    const p0 = camera.position.clone()
    const t0 = controls.target.clone()
    const s0 = { ...shift }
    const mine = ++flight
    room = into
    if (instant || options.reduced) {
      camera.position.copy(position)
      controls.target.copy(target)
      floor = Math.min(0, target.y)
      applyInsets()
      controls.update()
      wake()
      return
    }
    const distance = p0.distanceTo(position)
    tween(0, 1, Math.min(2.4, 1.1 + distance / 220), (v) => {
      if (mine !== flight) return
      const k = easeInOutCubic(v)
      // A little arc: rise over the town between two places.
      const lift = Math.sin(k * Math.PI) * Math.min(40, distance * 0.18)
      camera.position.lerpVectors(p0, position, k).y += lift
      controls.target.lerpVectors(t0, target, k)
      // Under the street only as far as this flight goes: a basement's plan, and back.
      floor = Math.min(0, controls.target.y)
      // From one room to the other with the flight; where the panels are is asked each time, they may have moved.
      const s1 = shiftOf(room)
      shift.x = lerp(s0.x, s1.x, k)
      shift.y = lerp(s0.y, s1.y, k)
      applyShift()
    })
  }

  /**
   * A view of the bank's works: its box in the picture, seen from so high and
   * so far round, as near as it fits. The room is the one that shows it
   * bigger; the one the picture is already in is kept unless the other gains
   * an eighth, so that two steps alike do not move it sideways.
   */
  const boxView = ({ box, elevation, turn }: BankViewSpec) => {
    const [x0, y0, z0, x1, y1, z1] = box
    // The bank's own space, in the town: its front looks east.
    const town = (x: number, y: number, z: number) => new Vector3(BANK.x + z, y, BANK.z - x)
    const target = town((x0 + x1) / 2, (y0 + y1) / 2, (z0 + z1) / 2)
    const back = new Vector3(Math.cos(turn) * Math.cos(elevation), Math.sin(elevation), Math.sin(turn) * Math.cos(elevation))
    const side = new Vector3(0, 1, 0).cross(back).normalize()
    const over = back.clone().cross(side)
    const corners = [x0, x1].flatMap((x) => [y0, y1].flatMap((y) => [z0, z1].map((z) => town(x, y, z).sub(target))))
    // A corner nearer the eye than the middle is bigger in the picture: each asks for its own distance.
    const needs = (which: Room) => Math.max(...corners.map((c) => c.dot(back) + reach(which, Math.abs(c.dot(side)), Math.abs(c.dot(over)))))
    const other: Room = room === 'under' ? 'beside' : 'under'
    const into = needs(other) < needs(room) * 0.875 ? other : room
    const distance = Math.min(controls.maxDistance, Math.max(controls.minDistance, needs(into)))
    return { position: target.clone().addScaledVector(back, distance), target, room: into, corners: corners.map((c) => c.add(target)) }
  }

  // ── Names that step aside ──────────────────────────────────────────────
  /** What is being looked at, when it is the bank's works: the corners of its box. */
  let watch: Vector3[] | null = null
  const shy = new Set<PlaceKey>()
  const halves = new Map<PlaceKey, number>()
  const seen = new Vector3()
  const onScreen = (at: Vector3) => {
    seen.copy(at).project(camera)
    return { x: ((seen.x + 1) / 2) * size.w, y: ((1 - seen.y) / 2) * size.h }
  }
  /** The names of the places that would stand over the works being shown are put away, and come back when they would not. */
  const stepAside = () => {
    if (!watch) {
      for (const key of shy) labelObjects.get(key)!.element.classList.remove('is-shy')
      shy.clear()
      return
    }
    let x0 = Infinity
    let x1 = -Infinity
    let y0 = Infinity
    let y1 = -Infinity
    for (const corner of watch) {
      const p = onScreen(corner)
      x0 = Math.min(x0, p.x)
      x1 = Math.max(x1, p.x)
      y0 = Math.min(y0, p.y)
      y1 = Math.max(y1, p.y)
    }
    for (const [key, label] of labelObjects) {
      const p = onScreen(label.object.position)
      let half = halves.get(key)
      if (half === undefined) {
        half = label.element.offsetWidth / 2
        if (half > 0) halves.set(key, half)
      }
      const over = p.x > x0 - half - 8 && p.x < x1 + half + 8 && p.y > y0 - 20 && p.y < y1 + 20
      if (over === shy.has(key)) continue
      label.element.classList.toggle('is-shy', over)
      if (over) shy.add(key)
      else shy.delete(key)
    }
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

  /** The plot's building from above, its street at the bottom: far enough for a whole floor to fit in the free part. */
  const planView = () => {
    const target = new Vector3(PLAN_VIEW.x, PLAN_VIEW.y, PLAN_VIEW.z)
    const distance = fitting(PLAN_VIEW.width, PLAN_VIEW.depth)
    const e = PLAN_VIEW.elevation
    return { position: target.clone().add(new Vector3(0, Math.sin(e) * distance, Math.cos(e) * distance)), target }
  }

  /** A floor of the bank from above, the avenue at the bottom. */
  const levelView = (which: Level) => {
    const plan = LEVELS[which]
    return boxView({ box: [-plan.width / 2, plan.y - CUT, -plan.depth / 2, plan.width / 2, plan.y, plan.depth / 2], elevation: 1.2, turn: 0 })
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

      // The bank's works stand in place of its model while a step asks for them.
      const works = [...wanted.keys()].some((key) => key.startsWith('bank.'))
      if (works) raiseBank()
      if (bank && works !== bankOn) {
        bankOn = works
        bank.root.visible = works
        placeObjects.get('banco')!.visible = !works
        labelObjects.get('banco')!.object.visible = !works
        if (!works) {
          // Put away at once: the model is back, and the town's forecourt with it.
          for (const piece of bank.pieces.values()) {
            const m = motions.get(piece.key)!
            m.t = m.target = m.rush = m.delay = 0
            piece.set(0)
          }
          bank.rest()
        }
        applyMode()
      }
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
      const v = opts.view
      if (key === 'banco' && v && (v in LEVELS || v in BANK_VIEWS)) {
        const view = v in LEVELS ? levelView(v as Level) : boxView(BANK_VIEWS[v as BankView])
        watch = view.corners
        return fly(view.position, view.target, !!opts.instant, view.room)
      }
      watch = null
      const view = key === 'site' && v === 'plan' ? planView() : viewOf(key)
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
      if (opts.level && opts.level !== level) {
        level = opts.level
        applyMode()
      }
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
      const meshObject = kind === 'tax' ? new Mesh(coinGeometry, coinMat) : new Mesh(paperGeometry, paperMats[kind])
      if (kind === 'tax') meshObject.rotation.x = Math.PI / 2
      scene.add(meshObject)
      floaters.push({ mesh: meshObject, age: options.reduced ? 1.4 : 0, life: 2.2, from: origin })
      wake()
    },
    zoom(factor) {
      const offset = camera.position.clone().sub(controls.target)
      const length = Math.min(controls.maxDistance, Math.max(controls.minDistance, offset.length() * factor))
      fly(controls.target.clone().add(offset.setLength(length)), controls.target.clone(), false, room)
    },
    overview() {
      watch = null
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
      insets.right = next.right
      insets.left = next.left ?? 0
      insets.bottom = next.bottom
      insets.top = next.top ?? 0
      insets.caption = next.caption ?? next.bottom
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
      // What the scene holds goes back to the GPU: each object's own (an instanced
      // mesh's places, the sun's shadow map), the geometries, the materials and their
      // pictures, before the renderer that holds them. The shared ones too (the
      // painted surfaces are kept for the next visit, which uploads them again):
      // otherwise each would keep this renderer alive through its listeners.
      const geometries = new Set<BufferGeometry>([paperGeometry, coinGeometry])
      const materials = new Set<Material>([coinMat, ...Object.values(paperMats)])
      scene.traverse((o) => {
        o.dispose()
        const { geometry, material } = o as Mesh
        if (geometry) geometries.add(geometry)
        if (material) for (const m of [material].flat()) materials.add(m)
      })
      const textures = new Set<Texture>()
      for (const m of materials) for (const value of Object.values(m)) if ((value as Texture | null)?.isTexture) textures.add(value as Texture)
      for (const g of geometries) g.dispose()
      for (const m of materials) m.dispose()
      for (const t of textures) t.dispose()
      sky.dispose()
      renderer.dispose()
      // Once the page has gone, its context goes too, now rather than whenever the
      // browser collects it (it keeps only a few: a student who comes back to the town
      // would hold two). A canvas still on the page keeps it: the development server
      // runs the page's effect again on the same canvas, whose lost context cannot be
      // had back at once.
      if (!canvas.isConnected) renderer.forceContextLoss()
    },
  }
  handle.resize()
  wake()
  if (import.meta.env.DEV) (window as unknown as { __w3d: unknown }).__w3d = { pieces: motions, scene, camera, controls, renderer, sun, hemi, bank: () => bank }
  return handle
}

function nullWorld(): WorldHandle {
  const noop = () => {}
  return { setPieces: noop, focus: noop, setActive: noop, setMode: noop, emit: noop, zoom: noop, overview: noop, setLabels: noop, setAutoRotate: noop, setInsets: noop, resize: noop, dispose: noop }
}
