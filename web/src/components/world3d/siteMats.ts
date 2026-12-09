import { type Material, type MeshStandardMaterial } from 'three'
import { glows, lerp } from './kit'
import { ownerNow, sm, ss } from './siteKit'

/**
 * What a building under works is made of. Its shell (walls, slabs, glass,
 * roofs) can be seen through: in the X-ray each material fades to a share of
 * itself and stops hiding what is behind it, so the installations show; what
 * is inside the homes goes altogether. Each works (the plot's building, the
 * bank's tower) is seen through and cut open on its own.
 */

interface Scope {
  shells: Map<MeshStandardMaterial, { base: number; xray: number }>
  /** The steel cast into the concrete. A cut that crosses a slab or a column would show it inside: while the building is cut open it is left out. */
  cast: Set<MeshStandardMaterial>
  xray: number
  opened: boolean
}
const scopes = new Map<string, Scope>()
const scopeOf = (who: string): Scope => {
  let scope = scopes.get(who)
  if (!scope) {
    scope = { shells: new Map(), cast: new Set(), xray: 0, opened: false }
    scopes.set(who, scope)
  }
  return scope
}
const shellOf = (material: Material) => {
  for (const scope of scopes.values()) {
    const s = scope.shells.get(material as MeshStandardMaterial)
    if (s) return s
  }
  return undefined
}

/** A material of the building's shell: in the X-ray it keeps `xray` of its opacity. */
export function shell<T extends MeshStandardMaterial>(material: T, xray: number): T {
  const { shells } = scopeOf(ownerNow())
  if (!shells.has(material)) {
    shells.set(material, { base: material.opacity, xray })
    // Always blended, so that fading it never needs its program built again.
    material.transparent = true
  }
  return material
}
/** Steel that stays in the concrete: left out while the building is cut open. */
export function inConcrete<T extends MeshStandardMaterial>(material: T): T {
  scopeOf(ownerNow()).cast.add(material)
  return material
}
/** A shell that is solid in the day: drawn before what is really see-through. */
export const isSolidShell = (material: Material) => (shellOf(material)?.base ?? 0) >= 1
export const isShell = (material: Material) => shellOf(material) !== undefined

function show(scope: Scope) {
  for (const [material, s] of scope.shells) {
    const opacity = s.base * lerp(1, s.xray, scope.xray)
    material.opacity = opacity
    material.depthWrite = s.base >= 1 && scope.xray < 0.02
    material.visible = opacity > 0.01 && !(scope.opened && scope.cast.has(material))
  }
}

/** 0 the building as built, 1 seen through. */
export function setXray(t: number, who = 'site') {
  const scope = scopeOf(who)
  scope.xray = t
  show(scope)
}

/** Whether the building is cut open from above (the plan). */
export function setOpened(open: boolean, who = 'site') {
  const scope = scopeOf(who)
  if (open === scope.opened) return
  scope.opened = open
  show(scope)
}

export function siteMaterials() {
  const inside = <T extends MeshStandardMaterial>(material: T) => shell(material, 0)
  const pipe = (color: string) => sm(color, { rough: 0.45, metal: 0.15 })
  return {
    // The ground.
    soil: ss('soil', { world: true }),
    earth: ss('earth', { world: true }),
    bottom: ss('soil', { world: true, tint: '#D8C7A8' }),
    lean: ss('slab', { world: true, tint: '#D4D1C8' }),
    fill: ss('gravel', { world: true, tint: '#C7BFB0' }),
    groundSlab: ss('slab', { world: true }),
    tuft: ss('grass', { tint: '#9DB37A' }),
    rock: sm('#9A968C', { rough: 0.95 }),
    // The structure.
    below: ss('concrete', { world: true, tint: '#F2F1ED' }),
    concrete: shell(ss('concrete', { world: true }), 0.2),
    // The steel stays in the concrete: seen through, it would hide the installations.
    rebar: inConcrete(shell(ss('rebar'), 0)),
    mesh: inConcrete(shell(ss('mesh'), 0)),
    formwork: ss('formwork', { world: true }),
    prop: sm('#B5362B', { rough: 0.5, metal: 0.5 }),
    net: ss('net'),
    // The scaffolds stand in front of what the X-ray is there to show.
    scaffold: shell(ss('scaffold'), 0.1),
    plank: shell(ss('wood', { tint: '#C9B08A' }), 0.1),
    // The envelope.
    // Facing brick in a pale buff: told apart from the white bands and sills from across the street.
    brick: shell(ss('facebrick', { world: true, tint: '#EDDCC2' }), 0.1),
    brickDark: shell(ss('facebrick', { world: true, tint: '#7D6E63' }), 0.12),
    insulation: shell(ss('insulation', { world: true }), 0.1),
    lining: shell(ss('plasterboard', { world: true }), 0.1),
    band: shell(sm('#F4F3EF', { rough: 0.7 }), 0.2),
    sill: shell(sm('#D9D6CE', { rough: 0.75 }), 0.2),
    render: shell(ss('render', { world: true, tint: '#F4F2EC' }), 0.15),
    plinth: shell(ss('granite', { world: true, tint: '#A7A5A0' }), 0.2),
    frame: shell(sm('#2E3136', { rough: 0.45, metal: 0.5 }), 0.3),
    pane: shell(sm('#4F6C85', { rough: 0.07, metal: 0.65 }), 0.12),
    paneLit: shell(glows(sm('#56748E', { rough: 0.07, metal: 0.65, emissive: '#FFD9A0' }), 0.95), 0.12),
    blind: shell(sm('#C6CACE', { rough: 0.6, metal: 0.3 }), 0.1),
    railGlass: shell(sm('#CFE2EE', { opacity: 0.32, rough: 0.05, metal: 0.4 }), 0.5),
    garageDoor: shell(sm('#6B7078', { rough: 0.5, metal: 0.5 }), 0.3),
    // The roof.
    membrane: shell(ss('membrane', { world: true }), 0.18),
    xps: shell(ss('xps', { world: true }), 0.18),
    gravel: shell(ss('gravel', { world: true }), 0.18),
    pavers: shell(ss('pavers', { world: true }), 0.18),
    water: sm('#6FA3BC', { opacity: 0.62, rough: 0.04, metal: 0.3 }),
    panel: sm('#1D2B45', { rough: 0.2, metal: 0.6 }),
    // The installations: each its colour.
    cold: pipe('#2F80ED'),
    hot: pipe('#E8503A'),
    drain: pipe('#8B7D6B'),
    copper: pipe('#C77B4A'),
    cable: pipe('#F2B21F'),
    fibre: pipe('#8E5BD0'),
    fire: pipe('#D7263D'),
    duct: sm('#B9C0C7', { rough: 0.35, metal: 0.7 }),
    unit: sm('#F1F2F0', { rough: 0.5, metal: 0.1 }),
    cabinet: sm('#8D949C', { rough: 0.5, metal: 0.4 }),
    dark: sm('#24272B', { rough: 0.6 }),
    steel: sm('#B9BEC4', { rough: 0.3, metal: 0.8 }),
    // Inside the homes: the course's example is ceramic partitions and porcelain tiles.
    partition: inside(ss('brick', { world: true, tint: '#F0B48E', scale: 1.6 })),
    paint: inside(sm('#F7F5F0', { rough: 0.92 })),
    gres: inside(ss('tiles', { world: true, tint: '#F3E9D8', scale: 1.5 })),
    gresWet: inside(ss('tiles', { world: true, tint: '#DDE6EA', scale: 0.75 })),
    stone: inside(ss('granite', { world: true, tint: '#E9E5DC' })),
    wallTiles: inside(ss('tiles', { world: true, tint: '#F4F8F9', scale: 0.5 })),
    oak: inside(ss('wood', { tint: '#D9B98C' })),
    walnut: inside(ss('wood', { tint: '#8C6444' })),
    lacquer: inside(sm('#F2F1EC', { rough: 0.5 })),
    worktop: inside(sm('#3A3D42', { rough: 0.35, metal: 0.2 })),
    inox: inside(sm('#B9BEC4', { rough: 0.3, metal: 0.8 })),
    ceramic: inside(sm('#FAFAF8', { rough: 0.25 })),
    // The street.
    pavement: ss('paving', { world: true, tint: '#F2EEE6' }),
    granite: ss('granite', { world: true }),
    kerb: ss('kerb', { world: true }),
    leaves: ss('leaves'),
    trunk: sm('#6B5138', { rough: 0.9 }),
    planter: sm('#5D6B4E', { rough: 0.9 }),
    lamp: glows(sm('#FFF4DC', { rough: 0.4, emissive: '#FFD9A0' }), 1.6),
    lampPost: sm('#3A3E44', { rough: 0.5, metal: 0.6 }),
  }
}

export type Mats = ReturnType<typeof siteMaterials>
