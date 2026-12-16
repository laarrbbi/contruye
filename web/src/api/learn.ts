import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query'
import { api, API_URL } from './client'

export interface LearnAttachment {
  name: string
  index: number
}

export interface LearnLesson {
  id: number
  order: number
  /** Its number in the instructor's package («1.3», «F.2»); null for a lesson the admin made. */
  number: string | null
  title: string
  duration_seconds: number
  is_free_preview: boolean
  /** True for lessons in a module the student doesn't own (free previews stay unlocked). */
  is_locked: boolean
  /** The lesson's text, Markdown as written; null when the lesson is locked. */
  content: string | null
  /** The same text rendered (safe HTML from the server); null when locked. */
  content_html: string | null
  /** The language the text is in: the student's, or Spanish while its translation is pending. */
  content_locale: string
  /** The lesson's bullet points (empty when locked). */
  key_points: string[]
  /** Tagged blocks attached to the lesson (empty when locked). */
  blocks: LearnContentBlock[]
  /** True for a printable safety sheet. */
  has_reflex_sheet: boolean
  /** False while the lesson's video has not been produced yet. */
  has_video: boolean
  is_completed: boolean
  last_position_seconds: number
  attachments: LearnAttachment[]
  /** Teaser count shown for locked lessons, whose attachments array is empty. */
  attachments_count: number
}

export type PartnerCategory =
  | 'notario'
  | 'asesor_fiscal'
  | 'banco'
  | 'arquitectura'
  | 'aseguradora'
  | 'constructora'
  | 'abogado'
  | 'marketing'
  | 'inmobiliaria'
  | 'otro'

/** A recommended provider for this module. Only sent for owned modules. */
export interface LearnPartner {
  id: number
  name: string
  category: PartnerCategory
  description: string | null
  website: string | null
  phone: string | null
  email: string | null
  /** Covers every province — `provinces` is then empty. */
  is_national: boolean
  provinces: { id: number; code: number; name: string }[]
  /** Why this partner matters for this specific module. */
  note: string | null
}

export type ContentBlockType = 'text' | 'legal' | 'partner_slot' | 'expert_tip' | 'overview' | 'section'

/** A tagged block of course content (legal reference, expert tip, partner slot). */
export interface LearnContentBlock {
  id: number
  type: ContentBlockType
  body: string | null
  /** The body rendered from Markdown (safe HTML from the server). */
  body_html: string | null
  /** The language the body is in (Spanish while its translation is pending). */
  body_locale: string
  /** "Leyes que aplican" / "Dónde ir" (overview), "Partners en tu provincia" or "Resumen del módulo" (section), shown apart by the player. */
  role?: 'laws' | 'where' | 'partners' | 'summary' | null
  /** partner_slot only: which kind of provider the slot is asking for. */
  partner_category?: string | null
  /** Always sent: lets a locked slot tease what it holds without listing it. */
  partners_count?: number
  /** partner_slot only: real attached partners. Empty → show the placeholder. */
  partners?: LearnPartner[]
}

/** What the player shows about a quiz before it is opened: never its questions. */
export interface LearnQuizSummary {
  id: number
  title: string
  pass_mark: number
  questions_count: number
  attempts_count: number
  best_score: number | null
  passed: boolean
}

export type ModuleKind = 'phase' | 'financials'

export interface LearnModule {
  id: number
  /** Where it is shown in the list. */
  order: number
  /** Its number in the instructor's package (1–12, 13 for Financials): what its files, templates and Anexo A rows belong to. Null for a module the admin made. */
  number: number | null
  /** A phase of the promotion (numbered), or the Financials section. */
  kind: ModuleKind
  title: string
  /** True when the student doesn't own this module — its lessons are teased but not playable. */
  is_locked: boolean
  price_eur: number | null
  /** The module's introductory text ("Objetivo / Duración / Resultado"). */
  description: string | null
  description_html: string | null
  /** The language the description is in (Spanish while its translation is pending). */
  description_locale: string
  /** The quiz that closes the module. */
  quiz: LearnQuizSummary | null
  /** Tagged blocks attached to the module (empty when locked). */
  blocks: LearnContentBlock[]
  /** Empty for locked modules — the contacts are a paid perk. */
  partners: LearnPartner[]
  /** Always present, so a locked module can tease how many contacts it unlocks. */
  partners_count: number
  /** Visible companies of the directory this module sends the promoter to. */
  companies_count: number
  /** The small template the module carries (Plantilla 1 to 5), whose calculator is the module's. */
  template: { number: number; title: string } | null
  /** The professional's calculators the module carries beside its own template (the «números gordos», Module 1). */
  professional_templates: { key: string; title: string }[]
  lessons: LearnLesson[]
}

export interface LearnData {
  course: {
    id: number
    slug: string
    title: string
    progress_percent: number
    full_access: boolean
    owned_modules_count: number
    total_modules_count: number
    /** Course-level texts: introduction, resources, annexes. */
    documents: { slug: string; title: string; access: 'enrolled' | 'full'; is_locked: boolean }[]
    /** Files of the course and whether this student may download them; `module` is the phase a `module` file belongs to. */
    files: CourseFile[]
    final_exam: (LearnQuizSummary & { duration_minutes: number | null; is_locked: boolean }) | null
  }
  modules: LearnModule[]
  next_lesson_id: number | null
}

export function useLearn(slug: string | undefined) {
  return useQuery<LearnData>({
    queryKey: ['learn', slug],
    enabled: !!slug,
    retry: false,
    queryFn: async () => {
      const { data } = await api.get(`/courses/${slug}/learn`)
      return data.data as LearnData
    },
  })
}

/** One lesson's text, bullets and blocks: fetched when the lesson is opened, never with the outline. */
export interface LessonContent {
  id: number
  content_html: string | null
  content_locale: string
  key_points: string[]
  blocks: LearnContentBlock[]
  /** Under the text: the websites the lesson names, and the kinds of partner it calls on. */
  resources?: LessonResourcesView
}

/** What a lesson sends the student to (config/lesson_resources.php on the server). */
export interface LessonResourcesView {
  /** Each website the lesson names, at its official address. */
  links: { name: string; url: string }[]
  /** Kinds of company of the directory (agencias_inmobiliarias…), and how many there are. */
  companies: string[]
  companies_count: number
  /** Kinds of the academy's own partners (inmobiliaria, banco…). */
  partners: PartnerCategory[]
  /** The lesson names a template of its module: the player offers them under the text. */
  templates?: boolean
}

/** One module's introduction and (for an owned module) its sections, with their text. */
export interface ModuleContent {
  id: number
  description_html: string | null
  description_locale: string
  blocks: LearnContentBlock[]
}

/**
 * The texts come one page at a time (the outline from useLearn has none), so
 * the whole course is never in one response. Kept a while once read, so going
 * back and forth between two lessons asks the server once.
 */
export function useLessonContent(slug: string | undefined, lessonId: number | null) {
  return useQuery<LessonContent>({
    queryKey: ['lesson-content', slug, lessonId],
    enabled: !!slug && lessonId !== null,
    retry: false,
    staleTime: 10 * 60 * 1000,
    queryFn: async () => {
      const { data } = await api.get(`/courses/${slug}/lessons/${lessonId}/content`)
      return data.data as LessonContent
    },
  })
}

export function useModuleContent(slug: string | undefined, moduleId: number | null) {
  return useQuery<ModuleContent>({
    queryKey: ['module-content', slug, moduleId],
    enabled: !!slug && moduleId !== null,
    retry: false,
    staleTime: 10 * 60 * 1000,
    queryFn: async () => {
      const { data } = await api.get(`/courses/${slug}/modules/${moduleId}/content`)
      return data.data as ModuleContent
    },
  })
}

export interface ProgressResponse {
  lesson_id: number
  last_position_seconds: number
  is_completed: boolean
}

/**
 * Store where the lesson's video is, to resume it there (`lib/watchPosition`).
 * `keepalive`: sent as the page goes away, so the browser finishes the request.
 */
export async function sendProgress(lessonId: number, positionSeconds: number, keepalive = false) {
  const { data } = await api.post(
    `/lessons/${lessonId}/progress`,
    { position_seconds: positionSeconds },
    keepalive ? { adapter: 'fetch', fetchOptions: { keepalive: true } } : undefined,
  )
  return data.data as ProgressResponse
}

/**
 * The stored position into the cached outline, so a lesson visited again in
 * the same visit resumes there: it resumed at the position of when the
 * outline was loaded, and the next heartbeat stored that older one (C103).
 */
export function rememberPosition(qc: QueryClient, slug: string | undefined, progress: ProgressResponse) {
  qc.setQueryData<LearnData>(['learn', slug], (old) =>
    old
      ? {
          ...old,
          modules: old.modules.map((module) =>
            module.lessons.some((lesson) => lesson.id === progress.lesson_id)
              ? {
                  ...module,
                  lessons: module.lessons.map((lesson) =>
                    lesson.id === progress.lesson_id ? { ...lesson, last_position_seconds: progress.last_position_seconds } : lesson,
                  ),
                }
              : module,
          ),
        }
      : old,
  )
}

/**
 * Toggle a lesson's completed flag with an optimistic update of the cached
 * learn payload, then re-sync from the server (progress_percent changes too).
 */
export function useToggleComplete(slug: string | undefined) {
  const qc = useQueryClient()

  return useMutation({
    mutationFn: async ({ lessonId, completed }: { lessonId: number; completed: boolean }) => {
      const { data } = await api.post(`/lessons/${lessonId}/complete`, { completed })
      return data.data as ProgressResponse
    },
    onMutate: async ({ lessonId, completed }) => {
      await qc.cancelQueries({ queryKey: ['learn', slug] })
      const previous = qc.getQueryData<LearnData>(['learn', slug])
      if (previous) {
        qc.setQueryData<LearnData>(['learn', slug], {
          ...previous,
          modules: previous.modules.map((module) => ({
            ...module,
            lessons: module.lessons.map((lesson) =>
              lesson.id === lessonId ? { ...lesson, is_completed: completed } : lesson,
            ),
          })),
        })
      }
      return { previous }
    },
    onError: (_error, _vars, context) => {
      if (context?.previous) {
        qc.setQueryData(['learn', slug], context.previous)
      }
    },
    onSettled: () => {
      qc.invalidateQueries({ queryKey: ['learn', slug] })
      // A finished module or the passed exam can open an offer.
      qc.invalidateQueries({ queryKey: ['offers'] })
    },
  })
}

/**
 * Absolute URL for an attachment download. Opened via browser navigation so
 * the Sanctum session cookie rides along.
 */
export function attachmentUrl(lessonId: number, index: number) {
  return `${API_URL}/api/lessons/${lessonId}/attachments/${index}`
}

/** Printable safety sheet PDF, same cookie-auth navigation. */
export function reflexSheetUrl(lessonId: number) {
  return `${API_URL}/api/lessons/${lessonId}/reflex-sheet`
}

/** A file of the course package (template, directory, course PDF), same cookie-auth navigation. */
export interface CourseFile {
  key: string
  name: string
  access: 'financials' | 'full' | 'module'
  module: number | null
  is_locked: boolean
}

/** The instructor's templates that belong to a phase module, by its number in the package (none for a module the admin made). */
export function moduleFiles(data: LearnData, number: number | null): CourseFile[] {
  return number === null ? [] : data.course.files.filter((file) => file.access === 'module' && file.module === number)
}

export function courseFileUrl(slug: string, key: string) {
  return `${API_URL}/api/courses/${slug}/files/${key}`
}

/** An official page: a law's text (BOE, regional bulletin), a tax agency, a housing department. */
export interface OfficialLink {
  kind: 'planning' | 'taxes' | 'housing'
  url: string
  /** The page's own title, as the official site writes it. */
  title: string
  /** The title's language: Spanish, or Catalan on some regional pages. */
  lang: 'es' | 'ca'
}

export interface CourseDocument {
  slug: string
  title: string
  access: 'enrolled' | 'full'
  body_html: string | null
  /** The language the body is in (Spanish while its translation is pending). */
  body_locale: string
  /** Anexo B only: each community's official pages. */
  regions: { key: string; name: string; links: OfficialLink[] }[] | null
}

export function useCourseDocument(slug: string | undefined, documentSlug: string | undefined) {
  return useQuery<CourseDocument>({
    queryKey: ['course-document', slug, documentSlug],
    enabled: !!slug && !!documentSlug,
    retry: false,
    queryFn: async () => {
      const { data } = await api.get(`/courses/${slug}/documents/${documentSlug}`)
      return data.data as CourseDocument
    },
  })
}

/** Anexo A for one province: its rows for each phase the student owns. */
export interface ProvinceDirectory {
  province: { id: number; code: number; name: string }
  /** The language of the purposes and facts (Spanish until translated); names of institutions and laws are as written. */
  data_locale: string
  name: string
  capital: string
  ccaa: string
  urban_law: string
  /** The same texts with their laws linked to the official pages. */
  urban_law_html: string | null
  first_occupation: string
  first_occupation_html: string | null
  habitability_certificate: string | null
  itp: string
  itp_html: string | null
  ajd: string
  sale_tax: string
  foral: string | null
  /** The community's planning law, tax agency (ITP, AJD) and protected-housing prices. */
  official_links: OfficialLink[]
  phases: {
    phase: number
    module_id: number
    is_locked: boolean
    rows_count: number
    rows: { name: string; purpose: string; purpose_html: string | null }[]
  }[]
  /** The province's whole section of the annex, with full access only. */
  section_html: string | null
}

export function useProvinceDirectory(slug: string | undefined, provinceId: number | null) {
  return useQuery<ProvinceDirectory>({
    queryKey: ['province-directory', slug, provinceId],
    enabled: !!slug && provinceId !== null,
    retry: false,
    staleTime: 10 * 60 * 1000,
    queryFn: async () => {
      const { data } = await api.get(`/courses/${slug}/directory/${provinceId}`)
      return data.data as ProvinceDirectory
    },
  })
}
