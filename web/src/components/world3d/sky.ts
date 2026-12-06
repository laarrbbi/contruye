import {
  BackSide,
  Color,
  Mesh,
  PMREMGenerator,
  Scene,
  ShaderMaterial,
  SphereGeometry,
  Vector3,
  type Texture,
  type WebGLRenderer,
} from 'three'

/**
 * The sky over the town: a dome that goes from the haze of the horizon to the
 * blue overhead, a few clouds, the sun. The same sky, seen from the ground,
 * is what every window and the river mirror: it is baked once for the day and
 * once for the dusk into the scene's environment. Under the horizon the dome
 * is the colour of a town seen from above, which is what a glass front
 * reflects when it is looked at from the air.
 */

interface Palette {
  zenith: string
  horizon: string
  ground: string
  cloud: string
  sun: string
  /** Where the sun stands. */
  at: [number, number, number]
  clouds: number
  glare: number
}

/** Where the day's sun stands: a little east of south, half-way up. The town's shadows fall from it. */
export const SUN_AT: [number, number, number] = [12, 100, 96]

const DAY: Palette = { zenith: '#3F7FD2', horizon: '#D3E3F2', ground: '#8793A1', cloud: '#FFFFFF', sun: '#FFF1D6', at: SUN_AT, clouds: 1, glare: 1 }
const DUSK: Palette = { zenith: '#0C1836', horizon: '#E0906A', ground: '#1A2130', cloud: '#5B4A6B', sun: '#FF9A5A', at: [-120, 9, 40], clouds: 0.8, glare: 0.5 }

/** What the fog and the far end of every street fade to. */
export const HAZE = { day: new Color('#CFDDEA'), dusk: new Color('#2A3350') }

const VERTEX = /* glsl */ `
varying vec3 vDir;
void main() {
  vDir = position;
  // Only the camera's turn, not its place: the dome is always round the eye.
  vec4 p = viewMatrix * vec4( position, 0.0 );
  gl_Position = projectionMatrix * vec4( p.xyz, 1.0 );
  gl_Position.z = gl_Position.w;
}
`

const FRAGMENT = /* glsl */ `
uniform vec3 uZenith;
uniform vec3 uHorizon;
uniform vec3 uGround;
uniform vec3 uCloud;
uniform vec3 uSunColor;
uniform vec3 uSun;
uniform float uClouds;
uniform float uGlare;
varying vec3 vDir;

float hash( vec2 p ) { return fract( sin( dot( p, vec2( 127.1, 311.7 ) ) ) * 43758.5453 ); }
float noise( vec2 p ) {
  vec2 i = floor( p );
  vec2 f = fract( p );
  f = f * f * ( 3.0 - 2.0 * f );
  return mix( mix( hash( i ), hash( i + vec2( 1.0, 0.0 ) ), f.x ), mix( hash( i + vec2( 0.0, 1.0 ) ), hash( i + vec2( 1.0, 1.0 ) ), f.x ), f.y );
}
float fbm( vec2 p ) {
  float a = 0.5;
  float s = 0.0;
  for ( int i = 0; i < 4; i++ ) { s += a * noise( p ); p = p * 2.03 + 11.0; a *= 0.5; }
  return s;
}

void main() {
  vec3 d = normalize( vDir );
  vec3 col;
  if ( d.y >= 0.0 ) {
    col = mix( uZenith, uHorizon, pow( 1.0 - d.y, 3.2 ) );
    vec2 uv = d.xz / ( d.y + 0.22 ) * 1.3;
    float c = smoothstep( 0.5, 0.82, fbm( uv + 3.7 ) ) * smoothstep( 0.03, 0.3, d.y ) * uClouds;
    col = mix( col, uCloud, c * 0.8 );
    float s = max( dot( d, normalize( uSun ) ), 0.0 );
    col += uSunColor * ( pow( s, 900.0 ) * 5.0 + pow( s, 14.0 ) * 0.22 ) * uGlare;
  } else {
    col = mix( uGround, uHorizon, pow( 1.0 + d.y, 8.0 ) );
  }
  gl_FragColor = vec4( col, 1.0 );
  #include <tonemapping_fragment>
  #include <colorspace_fragment>
}
`

export interface Sky {
  dome: Mesh
  /** The direction the day's sun shines from. */
  sun: Vector3
  /** 0 day, 1 dusk: the dome, and what the windows mirror. */
  set(dusk: number): void
  dispose(): void
}

function uniformsOf(p: Palette) {
  return {
    uZenith: { value: new Color(p.zenith) },
    uHorizon: { value: new Color(p.horizon) },
    uGround: { value: new Color(p.ground) },
    uCloud: { value: new Color(p.cloud) },
    uSunColor: { value: new Color(p.sun) },
    uSun: { value: new Vector3(...p.at).normalize() },
    uClouds: { value: p.clouds },
    uGlare: { value: p.glare },
  }
}

export function createSky(renderer: WebGLRenderer, scene: Scene): Sky {
  const geometry = new SphereGeometry(10, 32, 20)
  const material = new ShaderMaterial({ uniforms: uniformsOf(DAY), vertexShader: VERTEX, fragmentShader: FRAGMENT, side: BackSide, depthTest: false, depthWrite: false, fog: false })
  const dome = new Mesh(geometry, material)
  dome.frustumCulled = false
  dome.renderOrder = -1000
  dome.name = 'sky'

  // The two skies as the town's surfaces see them.
  const pmrem = new PMREMGenerator(renderer)
  const bake = (p: Palette): Texture => {
    const s = new Scene()
    const m = new ShaderMaterial({ uniforms: uniformsOf(p), vertexShader: VERTEX, fragmentShader: FRAGMENT, side: BackSide, depthTest: false, depthWrite: false, fog: false, toneMapped: false })
    const sphere = new Mesh(geometry, m)
    sphere.frustumCulled = false
    s.add(sphere)
    const target = pmrem.fromScene(s, 0, 0.1, 100)
    m.dispose()
    return target.texture
  }
  const day = bake(DAY)
  const dusk = bake(DUSK)
  pmrem.dispose()
  scene.environment = day

  const a = uniformsOf(DAY)
  const b = uniformsOf(DUSK)
  const u = material.uniforms as ReturnType<typeof uniformsOf>
  return {
    dome,
    sun: new Vector3(...DAY.at).normalize(),
    set(t) {
      for (const k of ['uZenith', 'uHorizon', 'uGround', 'uCloud', 'uSunColor'] as const) u[k].value.copy(a[k].value).lerp(b[k].value, t)
      u.uSun.value.copy(a.uSun.value).lerp(b.uSun.value, t).normalize()
      u.uClouds.value = a.uClouds.value + (b.uClouds.value - a.uClouds.value) * t
      u.uGlare.value = a.uGlare.value + (b.uGlare.value - a.uGlare.value) * t
      // The mirrored sky changes hands half-way, as dim as it gets.
      scene.environment = t < 0.5 ? day : dusk
      scene.environmentIntensity = t < 0.5 ? 1 - t * 1.3 : 0.35 + (t - 0.5) * 0.5
    },
    dispose() {
      geometry.dispose()
      material.dispose()
      day.dispose()
      dusk.dispose()
    },
  }
}
