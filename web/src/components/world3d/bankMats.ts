import { PH } from './bankGrid'
import { glows } from './kit'
import { sm, ss } from './siteKit'
import { shell, siteMaterials } from './siteMats'

/**
 * What the bank's tower is made of: everything a building site has
 * (siteMats.ts), in materials of the bank's own, and what this building adds
 * to it: the ground under the lot, which is seen through to show the walls and
 * the piles in it; structural steel; the skin of glass, counted on the town so
 * that the units meet as one curtain; the panels of a ventilated façade.
 * Call it inside `madeFor('bank', …)`.
 */
export function bankMaterials() {
  const m = siteMaterials()
  return {
    ...m,
    // The ground of the lot does not hide what is cast in it: seen through, the walls and the piles show.
    soil: shell(ss('soil', { world: true }), 0.1),
    earth: shell(ss('earth', { world: true }), 0.1),
    deep: shell(ss('earth', { world: true, tint: '#E2D6C4' }), 0.12),
    bottom: shell(ss('soil', { world: true, tint: '#D8C7A8' }), 0.1),
    lean: shell(ss('slab', { world: true, tint: '#D4D1C8' }), 0.15),
    // What is cast against the ground stays solid when the building is seen through.
    wall: ss('concrete', { world: true, tint: '#E6E3DC' }),
    raft: shell(ss('concrete', { world: true, tint: '#E6E3DC' }), 0.22),
    mud: sm('#8A7256', { rough: 0.35 }),
    // Structural steel in its primer, and the sheet its floors are poured on.
    steelwork: shell(sm('#9A4030', { rough: 0.55, metal: 0.3 }), 0.3),
    sheet: shell(ss('louvre', { tint: '#D5D9DD' }), 0.2),
    strut: sm('#3F6FA8', { rough: 0.5, metal: 0.4 }),
    // The tower's skin: units of glass in aluminium, a storey high.
    curtain: shell(ss('curtain', { world: true, offset: [0, -PH / 15], night: 1.1 }), 0.1),
    hall: shell(glows(sm('#3A5063', { rough: 0.06, metal: 0.6, emissive: '#FFE3B0' }), 0.6), 0.12),
    ribbon: shell(glows(sm('#3F566B', { rough: 0.07, metal: 0.65, emissive: '#FFE9C4' }), 0.35), 0.12),
    alu: shell(sm('#DDE0E3', { rough: 0.32, metal: 0.75 }), 0.2),
    darkAlu: shell(sm('#2E3136', { rough: 0.45, metal: 0.5 }), 0.2),
    // The core's ventilated façade, and the podium's render on its insulation.
    wool: shell(ss('insulation', { world: true, tint: '#F0DC8C' }), 0.1),
    profile: shell(sm('#AEB4BA', { rough: 0.4, metal: 0.7 }), 0.12),
    panelWarm: shell(ss('cladding', { world: true, tint: '#F3EFE6' }), 0.1),
    panelDark: shell(ss('cladding', { tint: '#4D535B' }), 0.15),
    white: shell(ss('render', { tint: '#F8F7F4' }), 0.15),
    eps: shell(ss('insulation', { world: true, tint: '#D9DCDF' }), 0.1),
    base: shell(ss('granite'), 0.25),
    // Indoors.
    carpet: shell(ss('tiles', { world: true, tint: '#8FA0B3', scale: 0.5 }), 0),
    board: shell(ss('plasterboard', { world: true }), 0),
    stud: shell(sm('#C4C9CE', { rough: 0.4, metal: 0.7 }), 0),
    glassWall: shell(sm('#BFD6E4', { opacity: 0.35, rough: 0.05, metal: 0.4 }), 0),
    desk: shell(ss('wood', { tint: '#E3D2B8' }), 0),
    hallFloor: shell(ss('granite', { world: true, tint: '#EDE9E0' }), 0),
    epoxy: ss('slab', { world: true, tint: '#B9C2BC' }),
    line: sm('#F4F4F0', { rough: 0.8 }),
    yellowLine: sm('#F2C230', { rough: 0.8 }),
    car: sm('#C9CCD0', { rough: 0.35, metal: 0.45 }),
    shutter: shell(ss('louvre', { tint: '#B4BBC3', scale: 0.6 }), 0.2),
    // The hoarding of someone else's works: plain sheet.
    sheeting: ss('louvre', { tint: '#EEF1F4', scale: 0.6 }),
    post: sm('#69727D', { rough: 0.45, metal: 0.6 }),
  }
}

export type BankMats = ReturnType<typeof bankMaterials>
