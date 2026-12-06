import { CanvasTexture, NoColorSpace, RepeatWrapping, SRGBColorSpace } from 'three'

/**
 * What the world's surfaces are made of, painted on canvases when a surface is
 * first asked for: asphalt, paving, brick, cast concrete, curtain wall… Nothing
 * is downloaded. Every texture tiles, and `tile` says how many metres one
 * repeat covers, so a brick is a brick on any wall (kit.ts maps them in metres).
 */

export type SurfaceKind =
  | 'asphalt'
  | 'paving'
  | 'plaza'
  | 'kerb'
  | 'concrete'
  | 'slab'
  | 'brick'
  | 'facebrick'
  | 'blockwork'
  | 'render'
  | 'stone'
  | 'granite'
  | 'wood'
  | 'slats'
  | 'formwork'
  | 'insulation'
  | 'xps'
  | 'plasterboard'
  | 'membrane'
  | 'gravel'
  | 'rooftile'
  | 'grass'
  | 'soil'
  | 'earth'
  | 'water'
  | 'cladding'
  | 'curtain'
  | 'facade'
  | 'tiles'
  | 'pavers'
  | 'ballast'
  | 'louvre'
  | 'leaves'
  | 'track'
  | 'rebar'
  | 'mesh'
  | 'scaffold'
  | 'net'
  | 'bars'
  | 'fence'

export interface SurfaceDef {
  /** Metres one repeat covers: along the wall (or x on the ground), and up (or z). */
  tile: [number, number]
  size?: number
  rough: number
  metal?: number
  bumpScale?: number
  color(p: Paint): void
  bump?(p: Paint): void
  /** What glows at night (windows): white where lit. */
  emissive?(p: Paint): void
  /** Drawn on nothing (bars, nets, tubes): the gaps are see-through. */
  alpha?: boolean
}

/** A small seeded generator: the same town on every visit. */
function mulberry(seed: number): () => number {
  let a = seed >>> 0
  return () => {
    a = (a + 0x6d2b79f5) >>> 0
    let t = a
    t = Math.imul(t ^ (t >>> 15), t | 1)
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61)
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296
  }
}

function rgb(hex: string): [number, number, number] {
  const v = parseInt(hex.slice(1), 16)
  return [(v >> 16) & 255, (v >> 8) & 255, v & 255]
}

/** A colour made lighter (amount > 0) or darker, as CSS. */
export function shade(hex: string, amount: number): string {
  const [r, g, b] = rgb(hex)
  const f = (c: number) => Math.max(0, Math.min(255, Math.round(amount >= 0 ? c + (255 - c) * amount : c * (1 + amount))))
  return `rgb(${f(r)},${f(g)},${f(b)})`
}

export class Paint {
  constructor(
    public ctx: CanvasRenderingContext2D,
    public w: number,
    public h: number,
    public rnd: () => number,
  ) {}

  pick<T>(list: readonly T[]): T {
    return list[Math.floor(this.rnd() * list.length) % list.length]
  }

  fill(color: string) {
    this.ctx.fillStyle = color
    this.ctx.fillRect(0, 0, this.w, this.h)
  }

  /** Fine grain: every pixel a little lighter or darker. */
  grain(amount: number) {
    const img = this.ctx.getImageData(0, 0, this.w, this.h)
    const d = img.data
    for (let i = 0; i < d.length; i += 4) {
      const n = (this.rnd() - 0.5) * 2 * amount
      d[i] += n
      d[i + 1] += n
      d[i + 2] += n
    }
    this.ctx.putImageData(img, 0, 0)
  }

  /** Something drawn at (x, y) and again across the edges it touches, so the texture tiles. */
  wrap(x: number, y: number, r: number, draw: (x: number, y: number) => void) {
    for (const dx of [-this.w, 0, this.w]) {
      for (const dy of [-this.h, 0, this.h]) {
        const px = x + dx
        const py = y + dy
        if (px + r < 0 || px - r > this.w || py + r < 0 || py - r > this.h) continue
        draw(px, py)
      }
    }
  }

  /** Soft round stains. */
  blots(n: number, rMin: number, rMax: number, colors: readonly string[], alpha: number) {
    const { ctx } = this
    for (let i = 0; i < n; i++) {
      const r = (rMin + this.rnd() * (rMax - rMin)) * this.w
      const color = this.pick(colors)
      this.wrap(this.rnd() * this.w, this.rnd() * this.h, r, (x, y) => {
        // Fading to the same colour, not to black: a stain has no dark rim.
        const [cr, cg, cb] = rgb(color)
        const g = ctx.createRadialGradient(x, y, 0, x, y, r)
        g.addColorStop(0, color)
        g.addColorStop(1, `rgba(${cr},${cg},${cb},0)`)
        ctx.globalAlpha = alpha
        ctx.fillStyle = g
        ctx.fillRect(x - r, y - r, r * 2, r * 2)
      })
    }
    ctx.globalAlpha = 1
  }

  /** Small hard dots: aggregate, pebbles, tufts. */
  dots(n: number, rMin: number, rMax: number, colors: readonly string[], alpha = 1, squash = 1) {
    const { ctx } = this
    ctx.globalAlpha = alpha
    for (let i = 0; i < n; i++) {
      const r = (rMin + this.rnd() * (rMax - rMin)) * this.w
      ctx.fillStyle = this.pick(colors)
      const turn = this.rnd() * Math.PI
      this.wrap(this.rnd() * this.w, this.rnd() * this.h, r, (x, y) => {
        ctx.beginPath()
        ctx.ellipse(x, y, r, r * squash, turn, 0, Math.PI * 2)
        ctx.fill()
      })
    }
    ctx.globalAlpha = 1
  }

  /**
   * Units laid in courses (bricks, slabs, pavers), `shift` of a unit along on
   * every other course. `paint` gets each unit's box and its number, the same
   * for the two halves of a unit cut by the texture's edge.
   */
  courses(cols: number, rows: number, shift: number, paint: (x: number, y: number, w: number, h: number, id: number) => void) {
    const uw = this.w / cols
    const uh = this.h / rows
    for (let r = 0; r < rows; r++) {
      const off = r % 2 ? uw * shift : 0
      for (let c = -1; c <= cols; c++) paint(c * uw + off, r * uh, uw, uh, r * 97 + ((c + cols) % cols))
    }
  }
}

/** The same choice for the same unit, whichever half is being painted. */
function byId<T>(list: readonly T[], id: number, salt = 0): T {
  const x = Math.sin((id + 1) * 12.9898 + salt * 78.233) * 43758.5453
  return list[Math.floor((x - Math.floor(x)) * list.length) % list.length]
}
function unit(id: number, salt = 0): number {
  const x = Math.sin((id + 1) * 12.9898 + salt * 78.233) * 43758.5453
  return x - Math.floor(x)
}

const BRICKS = ['#B5654A', '#A8573F', '#C07254', '#9C4F3A', '#B86A4E', '#AD5E44', '#BB6F55'] as const
/** Light facing brick, the clay of today's blocks of flats. */
const FACEBRICKS = ['#EFE8D8', '#E8E0CE', '#F2ECDD', '#E5DCC9', '#ECE5D4', '#EAE1CF', '#F4EEE1'] as const
const BLOCKS = ['#C8683F', '#BC5E38', '#D07248', '#C2643C', '#B85A36'] as const
const STONES = ['#DDD2BE', '#D5C9B3', '#E3D9C6', '#CFC3AC', '#D9CDB8'] as const
const PAVERS = ['#BDBAB4', '#B4B1AB', '#C4C1BB', '#B9B6AF', '#AFACA6'] as const
const PLAZA = ['#D8CBB2', '#CFC1A7', '#DED2BA', '#D3C6AD', '#C9BBA1'] as const

function jointed(p: Paint, cols: number, rows: number, shift: number, joint: string, units: readonly string[], gap: number, grain: number) {
  p.fill(joint)
  const j = Math.max(1, (gap * p.w) / 512)
  p.courses(cols, rows, shift, (x, y, w, h, id) => {
    p.ctx.fillStyle = shade(byId(units, id), (unit(id, 3) - 0.5) * 0.12)
    p.ctx.fillRect(x + j / 2, y + j / 2, w - j, h - j)
  })
  p.grain(grain)
}

function jointedBump(p: Paint, cols: number, rows: number, shift: number, gap: number) {
  p.fill('#2E2E2E')
  const j = Math.max(1, (gap * p.w) / 512)
  p.courses(cols, rows, shift, (x, y, w, h, id) => {
    const v = 170 + Math.round(unit(id, 5) * 50)
    p.ctx.fillStyle = `rgb(${v},${v},${v})`
    p.ctx.fillRect(x + j / 2, y + j / 2, w - j, h - j)
  })
  p.grain(8)
}

export const SURFACES: Record<SurfaceKind, SurfaceDef> = {
  asphalt: {
    tile: [9, 9],
    rough: 0.94,
    bumpScale: 0.6,
    color(p) {
      p.fill('#494B50')
      p.blots(26, 0.08, 0.3, ['#404247', '#53555A', '#45474C'], 0.2)
      p.dots(900, 0.0012, 0.003, ['#6A6C70', '#7C7E82', '#33353A'], 0.55)
      // Old repairs and a few cracks.
      p.ctx.strokeStyle = 'rgba(30,31,34,0.55)'
      p.ctx.lineWidth = Math.max(1, p.w / 400)
      for (let i = 0; i < 5; i++) {
        let x = p.rnd() * p.w
        let y = p.rnd() * p.h
        p.ctx.beginPath()
        p.ctx.moveTo(x, y)
        for (let k = 0; k < 7; k++) {
          x += (p.rnd() - 0.5) * p.w * 0.12
          y += (p.rnd() - 0.2) * p.h * 0.07
          p.ctx.lineTo(x, y)
        }
        p.ctx.stroke()
      }
      p.grain(11)
    },
    bump(p) {
      p.fill('#808080')
      p.dots(1400, 0.0012, 0.003, ['#9A9A9A', '#666666', '#B0B0B0'], 0.8)
      p.grain(26)
    },
  },
  paving: {
    tile: [2.4, 2.4],
    rough: 0.9,
    bumpScale: 0.5,
    color: (p) => jointed(p, 6, 6, 0, '#8F8C86', PAVERS, 5, 7),
    bump: (p) => jointedBump(p, 6, 6, 0, 5),
  },
  plaza: {
    tile: [4.8, 3.2],
    rough: 0.82,
    bumpScale: 0.4,
    color: (p) => jointed(p, 6, 8, 0.5, '#A99C84', PLAZA, 4, 6),
    bump: (p) => jointedBump(p, 6, 8, 0.5, 4),
  },
  kerb: {
    tile: [2, 2],
    size: 128,
    rough: 0.85,
    color(p) {
      p.fill('#A3A29E')
      p.dots(260, 0.004, 0.012, ['#8E8D89', '#B5B4B0', '#7C7B78'], 0.6)
      p.grain(10)
    },
  },
  concrete: {
    tile: [2.5, 2.5],
    rough: 0.88,
    bumpScale: 0.35,
    color(p) {
      p.fill('#ADADA9')
      p.blots(22, 0.1, 0.32, ['#9E9E9A', '#BABAB6', '#A4A39E'], 0.4)
      // The formwork's boards and the holes of its ties.
      p.ctx.fillStyle = 'rgba(70,70,68,0.42)'
      const t = Math.max(1, p.w / 256)
      for (const y of [0, p.h / 2]) p.ctx.fillRect(0, y, p.w, t)
      p.ctx.fillRect(0, 0, t, p.h)
      p.ctx.fillStyle = 'rgba(60,60,58,0.6)'
      for (const x of [0.25, 0.75]) for (const y of [0.25, 0.75]) {
        p.ctx.beginPath()
        p.ctx.arc(x * p.w, y * p.h, p.w / 110, 0, Math.PI * 2)
        p.ctx.fill()
      }
      p.grain(7)
    },
    bump(p) {
      p.fill('#909090')
      p.ctx.fillStyle = '#505050'
      const t = Math.max(1, p.w / 256)
      for (const y of [0, p.h / 2]) p.ctx.fillRect(0, y, p.w, t)
      p.ctx.fillRect(0, 0, t, p.h)
      for (const x of [0.25, 0.75]) for (const y of [0.25, 0.75]) {
        p.ctx.beginPath()
        p.ctx.arc(x * p.w, y * p.h, p.w / 110, 0, Math.PI * 2)
        p.ctx.fill()
      }
      p.grain(10)
    },
  },
  slab: {
    tile: [5, 5],
    size: 256,
    rough: 0.9,
    color(p) {
      p.fill('#B4B4B0')
      p.blots(30, 0.08, 0.3, ['#A5A5A1', '#C0C0BC', '#ACABA6'], 0.45)
      p.grain(8)
    },
  },
  brick: {
    tile: [1.25, 1.2],
    rough: 0.9,
    bumpScale: 0.7,
    color: (p) => jointed(p, 5, 20, 0.5, '#CFC8BC', BRICKS, 5, 9),
    bump: (p) => jointedBump(p, 5, 20, 0.5, 5),
  },
  facebrick: {
    tile: [1.25, 1.2],
    rough: 0.88,
    bumpScale: 0.6,
    color: (p) => jointed(p, 5, 20, 0.5, '#D6D0C4', FACEBRICKS, 5, 6),
    bump: (p) => jointedBump(p, 5, 20, 0.5, 5),
  },
  blockwork: {
    tile: [1.2, 1.2],
    rough: 0.95,
    bumpScale: 0.8,
    color(p) {
      jointed(p, 4, 6, 0.5, '#B7AFA2', BLOCKS, 9, 10)
      // The grooves of a block made to be rendered over.
      p.ctx.fillStyle = 'rgba(120,50,25,0.3)'
      const rows = 6
      for (let r = 0; r < rows; r++) for (const k of [0.25, 0.5, 0.75]) p.ctx.fillRect(0, ((r + k) * p.h) / rows, p.w, Math.max(1, p.h / 260))
    },
    bump: (p) => jointedBump(p, 4, 6, 0.5, 9),
  },
  render: {
    tile: [4, 4],
    size: 256,
    rough: 0.93,
    color(p) {
      p.fill('#F1EEE8')
      p.blots(26, 0.08, 0.3, ['#E6E2DA', '#F8F6F1', '#EAE6DE'], 0.4)
      p.grain(5)
    },
  },
  stone: {
    tile: [2.4, 2.4],
    rough: 0.86,
    bumpScale: 0.45,
    color: (p) => jointed(p, 3, 6, 0.5, '#B9AD97', STONES, 4, 7),
    bump: (p) => jointedBump(p, 3, 6, 0.5, 4),
  },
  granite: {
    tile: [2, 2],
    size: 256,
    rough: 0.7,
    color(p) {
      p.fill('#6E7074')
      p.dots(900, 0.003, 0.009, ['#5A5C60', '#86888C', '#4A4C50', '#9A9C9F'], 0.7)
      p.grain(9)
    },
  },
  wood: {
    tile: [1.6, 2.4],
    size: 256,
    rough: 0.75,
    color(p) {
      const planks = 8
      const pw = p.w / planks
      for (let i = 0; i < planks; i++) {
        p.ctx.fillStyle = shade('#A9774A', (unit(i, 1) - 0.5) * 0.22)
        p.ctx.fillRect(i * pw, 0, pw, p.h)
        p.ctx.fillStyle = 'rgba(60,35,15,0.5)'
        p.ctx.fillRect(i * pw, 0, Math.max(1, p.w / 256), p.h)
      }
      p.ctx.strokeStyle = 'rgba(70,40,18,0.16)'
      for (let i = 0; i < 90; i++) {
        const x = p.rnd() * p.w
        p.ctx.beginPath()
        p.ctx.moveTo(x, 0)
        p.ctx.lineTo(x + (p.rnd() - 0.5) * 6, p.h)
        p.ctx.stroke()
      }
      p.grain(6)
    },
  },
  slats: {
    tile: [0.9, 2],
    size: 256,
    rough: 0.7,
    bumpScale: 1,
    color(p) {
      p.fill('#2A2019')
      const n = 6
      const sw = p.w / n
      for (let i = 0; i < n; i++) {
        p.ctx.fillStyle = shade('#B8875A', (unit(i, 2) - 0.5) * 0.16)
        p.ctx.fillRect(i * sw + sw * 0.16, 0, sw * 0.68, p.h)
      }
      p.grain(5)
    },
    bump(p) {
      p.fill('#202020')
      const n = 6
      const sw = p.w / n
      p.ctx.fillStyle = '#D0D0D0'
      for (let i = 0; i < n; i++) p.ctx.fillRect(i * sw + sw * 0.16, 0, sw * 0.68, p.h)
    },
  },
  formwork: {
    // The yellow three-ply board of a Spanish site.
    tile: [2, 1],
    size: 256,
    rough: 0.7,
    color(p) {
      p.fill('#E2B43C')
      p.ctx.strokeStyle = 'rgba(150,100,20,0.25)'
      for (let i = 0; i < 70; i++) {
        const y = p.rnd() * p.h
        p.ctx.beginPath()
        p.ctx.moveTo(0, y)
        p.ctx.lineTo(p.w, y + (p.rnd() - 0.5) * 5)
        p.ctx.stroke()
      }
      p.ctx.fillStyle = 'rgba(110,70,10,0.55)'
      const t = Math.max(1, p.w / 128)
      p.ctx.fillRect(0, 0, p.w, t)
      p.ctx.fillRect(0, 0, t, p.h)
      p.ctx.fillRect(p.w / 2, 0, t, p.h)
      p.blots(10, 0.05, 0.18, ['#C99A2C', '#9E9E98'], 0.3)
      p.grain(6)
    },
  },
  insulation: {
    // Mineral wool in boards.
    tile: [1.2, 1.2],
    size: 256,
    rough: 1,
    color(p) {
      p.fill('#E3C54A')
      p.blots(40, 0.03, 0.12, ['#D4B53C', '#EDD46A', '#DCBE46'], 0.5)
      p.ctx.fillStyle = 'rgba(120,95,20,0.5)'
      const t = Math.max(1, p.w / 128)
      p.ctx.fillRect(0, 0, t, p.h)
      p.ctx.fillRect(0, 0, p.w, t)
      p.ctx.fillRect(0, p.h / 2, p.w, t)
      p.grain(12)
    },
  },
  xps: {
    tile: [1.25, 1.2],
    size: 256,
    rough: 0.8,
    color(p) {
      p.fill('#A9CBE2')
      p.blots(14, 0.08, 0.25, ['#9CC0D8', '#B7D5E9'], 0.4)
      p.ctx.fillStyle = 'rgba(60,100,130,0.55)'
      const t = Math.max(1, p.w / 128)
      p.ctx.fillRect(0, 0, t, p.h)
      p.ctx.fillRect(0, 0, p.w, t)
      p.ctx.fillRect(0, p.h / 2, p.w, t)
      p.grain(4)
    },
  },
  plasterboard: {
    tile: [1.2, 2.6],
    size: 256,
    rough: 0.9,
    color(p) {
      p.fill('#DDDEDA')
      p.ctx.fillStyle = 'rgba(245,245,242,0.9)'
      p.ctx.fillRect(0, 0, p.w * 0.06, p.h)
      p.ctx.fillRect(p.w * 0.94, 0, p.w * 0.06, p.h)
      p.ctx.fillStyle = 'rgba(120,120,116,0.7)'
      for (let y = 0.06; y < 1; y += 0.11) for (const x of [0.1, 0.5, 0.9]) {
        p.ctx.beginPath()
        p.ctx.arc(x * p.w, y * p.h, Math.max(1, p.w / 160), 0, Math.PI * 2)
        p.ctx.fill()
      }
      p.grain(4)
    },
  },
  membrane: {
    // Bituminous sheets, a metre wide, lapped.
    tile: [2, 2],
    size: 256,
    rough: 0.96,
    color(p) {
      p.fill('#3C3E42')
      p.dots(700, 0.002, 0.005, ['#4C4E52', '#2E3034', '#5A5C60'], 0.6)
      p.ctx.fillStyle = 'rgba(15,15,17,0.7)'
      const t = Math.max(1, p.w / 100)
      p.ctx.fillRect(0, 0, t, p.h)
      p.ctx.fillRect(p.w / 2, 0, t, p.h)
      p.grain(8)
    },
  },
  gravel: {
    tile: [2, 2],
    rough: 0.97,
    bumpScale: 0.9,
    size: 256,
    color(p) {
      p.fill('#8E8A82')
      p.dots(2600, 0.006, 0.014, ['#B5B0A6', '#9C978D', '#7A766E', '#C4BFB5', '#6C6861', '#A8A092'], 1, 0.75)
      p.grain(8)
    },
    bump(p) {
      p.fill('#404040')
      p.dots(2600, 0.006, 0.014, ['#C0C0C0', '#909090', '#E0E0E0'], 1, 0.75)
    },
  },
  rooftile: {
    tile: [1.6, 1.6],
    rough: 0.85,
    bumpScale: 1,
    size: 256,
    color(p) {
      p.fill('#7E3A22')
      const cols = 8
      const rows = 6
      const cw = p.w / cols
      const rh = p.h / rows
      for (let r = 0; r < rows; r++) {
        for (let c = 0; c < cols; c++) {
          const g = p.ctx.createLinearGradient(c * cw, 0, (c + 1) * cw, 0)
          const base = shade('#B5583A', (unit(r * 31 + c, 1) - 0.5) * 0.28)
          g.addColorStop(0, shade('#B5583A', -0.45))
          g.addColorStop(0.5, base)
          g.addColorStop(1, shade('#B5583A', -0.45))
          p.ctx.fillStyle = g
          p.ctx.fillRect(c * cw, r * rh, cw, rh - Math.max(1, rh * 0.08))
        }
      }
      p.grain(7)
    },
    bump(p) {
      const cols = 8
      const cw = p.w / cols
      for (let c = 0; c < cols; c++) {
        const g = p.ctx.createLinearGradient(c * cw, 0, (c + 1) * cw, 0)
        g.addColorStop(0, '#202020')
        g.addColorStop(0.5, '#E0E0E0')
        g.addColorStop(1, '#202020')
        p.ctx.fillStyle = g
        p.ctx.fillRect(c * cw, 0, cw, p.h)
      }
    },
  },
  grass: {
    tile: [7, 7],
    rough: 1,
    size: 256,
    color(p) {
      p.fill('#7FA65B')
      p.blots(34, 0.06, 0.24, ['#6F9850', '#8DB466', '#789F54', '#94B56C'], 0.5)
      p.dots(1800, 0.002, 0.005, ['#6A9048', '#9ABF72', '#5E8442'], 0.5)
      p.grain(9)
    },
  },
  soil: {
    tile: [5, 5],
    rough: 1,
    size: 256,
    bumpScale: 0.6,
    color(p) {
      p.fill('#A98157')
      p.blots(30, 0.06, 0.25, ['#987049', '#B89068', '#A07850'], 0.5)
      p.dots(500, 0.003, 0.01, ['#8A6A48', '#C2A27C', '#7C6044', '#9C9488'], 0.75, 0.7)
      p.grain(12)
    },
    bump(p) {
      p.fill('#707070')
      p.dots(500, 0.003, 0.01, ['#B0B0B0', '#404040'], 0.8, 0.7)
      p.grain(30)
    },
  },
  earth: {
    // Freshly dug.
    tile: [5, 5],
    rough: 1,
    size: 256,
    color(p) {
      p.fill('#7C5C3F')
      p.blots(34, 0.05, 0.22, ['#6A4D34', '#8E6C4C', '#735438'], 0.55)
      p.dots(600, 0.003, 0.011, ['#5E4530', '#9A7A58', '#8C8478'], 0.7, 0.7)
      p.grain(13)
    },
  },
  water: {
    tile: [14, 14],
    rough: 0.1,
    metal: 0.35,
    bumpScale: 0.35,
    size: 256,
    color(p) {
      p.fill('#4A6B70')
      p.blots(20, 0.1, 0.35, ['#42625F', '#58797C', '#3F5F66'], 0.45)
    },
    bump(p) {
      p.fill('#808080')
      p.ctx.lineWidth = Math.max(1.5, p.w / 120)
      for (let i = 0; i < 130; i++) {
        const y = p.rnd() * p.h
        const x = p.rnd() * p.w
        const len = (0.05 + p.rnd() * 0.16) * p.w
        const v = p.rnd() > 0.5 ? 200 : 60
        p.ctx.strokeStyle = `rgba(${v},${v},${v},0.5)`
        p.wrap(x, y, len, (px, py) => {
          p.ctx.beginPath()
          p.ctx.moveTo(px - len / 2, py)
          p.ctx.quadraticCurveTo(px, py + (p.w / 60) * (v > 100 ? 1 : -1), px + len / 2, py)
          p.ctx.stroke()
        })
      }
    },
  },
  cladding: {
    // Composite panels on a modern front.
    tile: [3, 1.5],
    size: 256,
    rough: 0.45,
    metal: 0.35,
    color(p) {
      p.fill('#E9EAEA')
      p.courses(2, 2, 0.5, (x, y, w, h, id) => {
        p.ctx.fillStyle = shade('#E9EAEA', (unit(id, 2) - 0.6) * 0.07)
        p.ctx.fillRect(x + 1, y + 1, w - 2, h - 2)
      })
      p.ctx.fillStyle = 'rgba(70,74,80,0.75)'
      const t = Math.max(1, p.w / 200)
      p.courses(2, 2, 0.5, (x, y, w, h) => {
        p.ctx.fillRect(x, y, w, t)
        p.ctx.fillRect(x, y, t, h)
      })
    },
  },
  curtain: {
    // A unitised curtain wall: eight modules of 1.5 m, four storeys of 3.75 m.
    tile: [12, 15],
    rough: 0.1,
    metal: 0.82,
    color(p) {
      curtain(p, false)
    },
    emissive(p) {
      curtain(p, true)
    },
  },
  facade: {
    // A plain residential front for the town beyond the centre: four bays of 3 m, four storeys of 3 m.
    tile: [12, 12],
    rough: 0.9,
    color(p) {
      facade(p, false)
    },
    emissive(p) {
      facade(p, true)
    },
  },
  tiles: {
    // Porcelain floor tiles indoors.
    tile: [1.2, 1.2],
    size: 128,
    rough: 0.5,
    color: (p) => jointed(p, 2, 2, 0, '#B7AE9F', ['#D9D0C0', '#D4CBBA', '#DDD5C6'], 6, 3),
  },
  pavers: {
    // Terrace pavers.
    tile: [1.2, 1.2],
    size: 128,
    rough: 0.8,
    color: (p) => jointed(p, 2, 2, 0, '#8E8C88', ['#C9C7C2', '#C2C0BB', '#CFCDC8'], 5, 5),
  },
  ballast: {
    tile: [2, 2],
    size: 256,
    rough: 1,
    color(p) {
      p.fill('#77726B')
      p.dots(2400, 0.006, 0.013, ['#8E8980', '#655F58', '#9C968C', '#57524C'], 1, 0.7)
      p.grain(8)
    },
  },
  leaves: {
    tile: [3, 3],
    size: 128,
    rough: 0.95,
    color(p) {
      p.fill('#5C8747')
      p.dots(520, 0.02, 0.06, ['#4C7A3C', '#6E9A52', '#42702F', '#7FA860', '#557F3F'], 0.8, 0.8)
      p.grain(8)
    },
  },
  track: {
    // One sleeper of a railway line on its ballast, seen from above: 0.65 m along, 4 m across.
    tile: [0.65, 4],
    size: 256,
    rough: 1,
    color(p) {
      p.fill('#77726B')
      p.dots(1800, 0.008, 0.018, ['#8E8980', '#655F58', '#9C968C', '#57524C'], 1, 0.7)
      p.ctx.fillStyle = '#6B5A48'
      p.ctx.fillRect(p.w * 0.3, p.h * 0.17, p.w * 0.4, p.h * 0.66)
      p.grain(8)
    },
  },
  louvre: {
    tile: [1, 1],
    size: 128,
    rough: 0.5,
    metal: 0.5,
    color(p) {
      p.fill('#9AA2AA')
      for (let i = 0; i < 8; i++) {
        const y = (i * p.h) / 8
        const g = p.ctx.createLinearGradient(0, y, 0, y + p.h / 8)
        g.addColorStop(0, '#C3C9CF')
        g.addColorStop(1, '#565D65')
        p.ctx.fillStyle = g
        p.ctx.fillRect(0, y, p.w, p.h / 8)
      }
    },
  },
  rebar: {
    // The cage of a column or a footing: main bars and stirrups.
    tile: [0.4, 1],
    size: 128,
    rough: 0.7,
    metal: 0.3,
    alpha: true,
    color: (p) => lattice(p, '#8A4B32', [0.07, 0.5, 0.93], [0.1, 0.3, 0.5, 0.7, 0.9], 0.11, 0.035),
  },
  mesh: {
    // The mesh of a slab before it is poured.
    tile: [0.5, 0.5],
    size: 64,
    rough: 0.7,
    metal: 0.3,
    alpha: true,
    color: (p) => lattice(p, '#7C4630', [0.5], [0.5], 0.2, 0.2),
  },
  scaffold: {
    // One bay and one lift of a façade scaffold: standards, ledgers, a guard rail, a brace.
    tile: [2.5, 2],
    size: 256,
    rough: 0.5,
    metal: 0.6,
    alpha: true,
    color(p) {
      lattice(p, '#8E99A5', [0.015, 0.985], [0.03, 0.5], 0.035, 0.03)
      p.ctx.fillStyle = '#C9A227'
      p.ctx.fillRect(0, p.h * 0.9, p.w, p.h * 0.08)
      p.ctx.strokeStyle = '#8E99A5'
      p.ctx.lineWidth = p.w * 0.025
      p.ctx.beginPath()
      p.ctx.moveTo(0, p.h)
      p.ctx.lineTo(p.w, 0)
      p.ctx.stroke()
    },
  },
  net: {
    // The orange mesh that closes the edge of a slab.
    tile: [0.5, 0.5],
    size: 64,
    rough: 0.9,
    alpha: true,
    color(p) {
      p.ctx.strokeStyle = '#F2742A'
      p.ctx.lineWidth = p.w * 0.14
      for (const k of [-1, 0, 1, 2]) {
        p.ctx.beginPath()
        p.ctx.moveTo(k * p.w, 0)
        p.ctx.lineTo((k + 1) * p.w, p.h)
        p.ctx.moveTo((k + 1) * p.w, 0)
        p.ctx.lineTo(k * p.w, p.h)
        p.ctx.stroke()
      }
    },
  },
  bars: {
    // A balcony rail: a hand rail, a foot rail, the bars between them.
    tile: [1.2, 1],
    size: 128,
    rough: 0.5,
    metal: 0.5,
    alpha: true,
    color: (p) => lattice(p, '#2E3238', [0.05, 0.15, 0.25, 0.35, 0.45, 0.55, 0.65, 0.75, 0.85, 0.95], [0.04, 0.93], 0.035, 0.07),
  },
  fence: {
    tile: [0.5, 0.5],
    size: 64,
    rough: 0.6,
    metal: 0.5,
    alpha: true,
    color(p) {
      p.ctx.strokeStyle = '#8C949C'
      p.ctx.lineWidth = p.w * 0.09
      for (const k of [-1, 0, 1, 2]) {
        p.ctx.beginPath()
        p.ctx.moveTo(k * p.w, 0)
        p.ctx.lineTo((k + 1) * p.w, p.h)
        p.ctx.moveTo((k + 1) * p.w, 0)
        p.ctx.lineTo(k * p.w, p.h)
        p.ctx.stroke()
      }
    },
  },
}

function curtain(p: Paint, night: boolean) {
  const { ctx } = p
  const cols = 8
  const floors = 4
  const mw = p.w / cols
  const fh = p.h / floors
  const sill = fh * 0.17
  const head = fh * 0.07
  p.fill(night ? '#000000' : '#2C4054')
  for (let f = 0; f < floors; f++) {
    const top = p.h - (f + 1) * fh
    // A whole storey working late, now and then.
    const late = unit(f, 21) < 0.3
    for (let c = 0; c < cols; c++) {
      const id = f * 17 + c
      const x = c * mw
      const y = top + head
      const h = fh - sill - head
      if (night) {
        const k = unit(id, 9)
        if (late ? k < 0.85 : k < 0.24) {
          ctx.fillStyle = unit(id, 5) < 0.7 ? '#FFE2B4' : '#E6EEFF'
          ctx.globalAlpha = 0.5 + unit(id, 4) * 0.5
          ctx.fillRect(x, y, mw, h)
        } else if (k < 0.5) {
          ctx.fillStyle = '#FFDFAE'
          ctx.globalAlpha = 0.1
          ctx.fillRect(x, y, mw, h)
        }
        ctx.globalAlpha = 1
        continue
      }
      const g = ctx.createLinearGradient(0, y, 0, y + h)
      g.addColorStop(0, shade('#6F90AB', -0.34 + (unit(id, 1) - 0.5) * 0.1))
      g.addColorStop(1, shade('#6F90AB', (unit(id, 1) - 0.5) * 0.16))
      ctx.fillStyle = g
      ctx.fillRect(x, y, mw, h)
      // A blind half drawn behind some panes.
      if (unit(id, 6) < 0.28) {
        ctx.fillStyle = 'rgba(218,224,230,0.5)'
        ctx.fillRect(x, y, mw, h * (0.18 + unit(id, 7) * 0.5))
      }
    }
    if (night) continue
    // The spandrel in front of the slab, darker, and the transoms either side of it.
    ctx.fillStyle = '#25384A'
    ctx.fillRect(0, top + fh - sill, p.w, sill + 1)
    ctx.fillStyle = '#B4BCC3'
    const t = Math.max(1.5, p.h / 300)
    ctx.fillRect(0, top + head - t / 2, p.w, t)
    ctx.fillRect(0, top + fh - sill - t / 2, p.w, t)
  }
  // Mullions.
  ctx.fillStyle = night ? '#000000' : '#C6CDD3'
  const m = Math.max(2, p.w / 200)
  for (let c = 0; c <= cols; c++) ctx.fillRect(c * mw - m / 2, 0, m, p.h)
}

function facade(p: Paint, night: boolean) {
  const { ctx } = p
  const bays = 4
  const floors = 4
  const bw = p.w / bays
  const fh = p.h / floors
  p.fill(night ? '#000000' : '#F3F0EA')
  if (!night) {
    p.blots(18, 0.08, 0.3, ['#E8E4DC', '#FAF8F4'], 0.35)
    p.grain(4)
  }
  for (let f = 0; f < floors; f++) {
    const top = p.h - (f + 1) * fh
    for (let b = 0; b < bays; b++) {
      const id = f * 13 + b
      const ww = bw * 0.44
      const wh = fh * 0.52
      const x = b * bw + (bw - ww) / 2
      const y = top + fh * 0.2
      if (night) {
        const k = unit(id, 9)
        if (k < 0.42) {
          ctx.fillStyle = k < 0.3 ? '#FFD9A0' : '#DCE8FF'
          ctx.globalAlpha = 0.55 + unit(id, 4) * 0.45
          ctx.fillRect(x, y, ww, wh)
          ctx.globalAlpha = 1
        }
        continue
      }
      // The surround, the glass, a blind part of the way down.
      ctx.fillStyle = '#FBFAF7'
      ctx.fillRect(x - 3, y - 3, ww + 6, wh + 7)
      const g = ctx.createLinearGradient(0, y, 0, y + wh)
      g.addColorStop(0, '#2B3F52')
      g.addColorStop(1, '#58748D')
      ctx.fillStyle = g
      ctx.fillRect(x, y, ww, wh)
      ctx.fillStyle = unit(id, 8) < 0.2 ? '#7E9A6B' : '#E2DED6'
      ctx.fillRect(x, y, ww, wh * (0.1 + unit(id, 2) * 0.5))
      ctx.fillStyle = '#F7F6F2'
      ctx.fillRect(x + ww / 2 - 1, y, 2, wh)
      // A balcony on every other bay: its slab and its rail.
      if (b % 2 === 0) {
        const bx = x - bw * 0.16
        const bl = ww + bw * 0.32
        ctx.fillStyle = '#BDB8AE'
        ctx.fillRect(bx, y + wh + 3, bl, 5)
        ctx.strokeStyle = '#454A52'
        ctx.lineWidth = 1.4
        for (let k = 0; k <= 12; k++) {
          const rx = bx + (bl * k) / 12
          ctx.beginPath()
          ctx.moveTo(rx, y + wh + 3)
          ctx.lineTo(rx, y + wh - fh * 0.22)
          ctx.stroke()
        }
        ctx.beginPath()
        ctx.moveTo(bx, y + wh - fh * 0.22)
        ctx.lineTo(bx + bl, y + wh - fh * 0.22)
        ctx.stroke()
      }
    }
    if (!night) {
      ctx.fillStyle = 'rgba(120,112,100,0.3)'
      ctx.fillRect(0, top + fh - 2, p.w, 2)
    }
  }
}

/** Steel drawn on nothing: what is between the bars is not there. */
function lattice(p: Paint, color: string, vertical: number[], horizontal: number[], vw: number, hw: number) {
  const { ctx } = p
  ctx.fillStyle = color
  for (const v of vertical) ctx.fillRect(v * p.w - (vw * p.w) / 2, 0, vw * p.w, p.h)
  for (const h of horizontal) ctx.fillRect(0, h * p.h - (hw * p.h) / 2, p.w, hw * p.h)
}

let quality: 'high' | 'low' = 'high'
/** A phone gets smaller textures and no relief. Call before the world is built. */
export function setTextureQuality(q: 'high' | 'low') {
  quality = q
}
export function textureQuality() {
  return quality
}

const SEEDS = new Map<string, number>()
function seedOf(kind: string): number {
  let s = SEEDS.get(kind)
  if (s === undefined) {
    s = 7
    for (let i = 0; i < kind.length; i++) s = (s * 31 + kind.charCodeAt(i)) >>> 0
    SEEDS.set(kind, s)
  }
  return s
}

const made = new Map<string, CanvasTexture | null>()
export const allTextures: CanvasTexture[] = []

function paint(kind: SurfaceKind, layer: 'color' | 'bump' | 'emissive'): CanvasTexture | null {
  const key = `${kind}|${layer}`
  if (made.has(key)) return made.get(key) ?? null
  const def = SURFACES[kind]
  const painter = layer === 'color' ? def.color : layer === 'bump' ? def.bump : def.emissive
  if (!painter || (layer === 'bump' && quality === 'low')) {
    made.set(key, null)
    return null
  }
  const size = Math.max(64, Math.round((def.size ?? 512) * (quality === 'low' ? 0.5 : 1)))
  const canvas = document.createElement('canvas')
  canvas.width = size
  canvas.height = size
  const ctx = canvas.getContext('2d', { willReadFrequently: true })
  if (!ctx) {
    made.set(key, null)
    return null
  }
  painter(new Paint(ctx, size, size, mulberry(seedOf(kind) + (layer === 'color' ? 0 : 99))))
  const texture = new CanvasTexture(canvas)
  texture.colorSpace = layer === 'bump' ? NoColorSpace : SRGBColorSpace
  texture.wrapS = RepeatWrapping
  texture.wrapT = RepeatWrapping
  texture.anisotropy = 4
  made.set(key, texture)
  allTextures.push(texture)
  return texture
}

export function surfaceTextures(kind: SurfaceKind) {
  return { def: SURFACES[kind], map: paint(kind, 'color'), bump: paint(kind, 'bump'), emissive: paint(kind, 'emissive') }
}
