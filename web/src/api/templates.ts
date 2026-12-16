import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from './client'
import type { InputValues, Sheet } from './financials'

/** One input cell of a template, from its own dictionary (entradas.json). */
export interface SmallTemplateInput {
  seccion: string
  hoja: string
  celda: string
  etiqueta: string
  tipo: string
  unidad: string
  defecto: number | string | null
  nota: string
  defecto_es_formula: boolean
  opciones?: string[]
}

/** The legal parameters every template applies: the same for everyone, set by the admin. Fractions (0.21 = 21 %). */
export interface LegalParametersView {
  parameters: {
    code: string
    label: string
    cell: string
    value: number
    original_value: number | null
    legal_basis: string
    /** legal_basis as inline HTML, its laws linked to their official texts. */
    legal_basis_html: string | null
    source: string | null
    used_in: string
  }[]
  regions: { name: string; itp: number; ajd: number; note: string | null; note_html: string | null }[]
  /** ISO date or date-time of the last review. */
  reviewed_at: string | null
}

/**
 * The «?» of one value of a template: what the value is, Nicolás's figure for
 * it and the lesson that tells it. Written by us (App\\Support\\Financials\\TemplateHelp),
 * shown beside the template's own label, never in its place.
 */
export interface CellHelpText {
  que: string
  ejemplo: string | null
  /** «1.4»: the lesson the example's figures are in. */
  leccion: string | null
}

export interface TemplateHelpView {
  /** The language the explanations are in: the reader's, or «es» while theirs is not complete. */
  idioma: string
  /** By the value's cell (B5), or by a column's heading cell in a table (C4). */
  celdas: Record<string, CellHelpText>
}

export interface SmallTemplateSummary {
  /** The number ('1' to '5') of a small template, or the id of the professional's («numeros_gordos_solar»). */
  key: string
  number: number | null
  title: string
  module_id: number | null
  module_order: number
  is_locked: boolean
}

export interface SmallTemplate {
  key: string
  /** 1 to 5; none for the professional's «números gordos». */
  number: number | null
  title: string
  module_id: number
  /** The file name of the template in Excel. */
  excel: string
  regla: string
  porcentajes: string
  entradas: SmallTemplateInput[]
  /** None for a template with no taxes in it (the «números gordos»). */
  legal: LegalParametersView | null
  /** The «?» beside each value. */
  ayuda: TemplateHelpView | null
}

export interface SmallTemplateResult {
  calculo: { iteraciones: number; convergido: boolean }
  parametros: Record<string, unknown> | null
  hoja: Sheet
}

/** The extra at the end of the course, as a student's page offers it. */
export interface ExtraView {
  on_sale: boolean
  price_eur: number | null
  owned: boolean
  module_id: number | null
}

/** A template with a calculator: a small one by its number, or the professional's by its id. */
export type TemplateKey = number | string

export function useSmallTemplate(slug: string | undefined, key: TemplateKey | undefined) {
  return useQuery<SmallTemplate>({
    queryKey: ['small-template', slug, String(key)],
    enabled: !!slug && !!key,
    retry: false,
    staleTime: 5 * 60_000,
    queryFn: async () => {
      const { data } = await api.get(`/courses/${slug}/templates/${key}`)
      return data.data as SmallTemplate
    },
  })
}

export function useCalculateSmallTemplate(slug: string | undefined, key: TemplateKey | undefined) {
  return useMutation({
    mutationFn: async (datos: InputValues) => {
      const { data } = await api.post(`/courses/${slug}/templates/${key}/calculate`, { datos })
      return data.data as SmallTemplateResult
    },
  })
}

export function useExtra(slug: string | undefined, enabled = true) {
  return useQuery<ExtraView>({
    queryKey: ['extra', slug],
    enabled: !!slug && enabled,
    retry: false,
    queryFn: async () => {
      const { data } = await api.get(`/courses/${slug}/extra`)
      return data.data as ExtraView
    },
  })
}

/** A template in Excel with the user's inputs and the legal parameters in force, saved by the browser. */
export async function downloadWorkbook(path: string, datos: InputValues, filename: string) {
  const response = await api.post(path, { datos }, { responseType: 'blob' })
  const url = URL.createObjectURL(response.data as Blob)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  document.body.appendChild(link)
  link.click()
  link.remove()
  setTimeout(() => URL.revokeObjectURL(url), 10_000)
}

// ── Admin: the «Plantillas» page ────────────────────────────────────────────

export interface LegalChange {
  id: number
  subject: string
  field: 'value' | 'itp' | 'ajd'
  old_value: number
  new_value: number
  by: string | null
  at: string | null
}

/** A value the admin keeps up to date: a 2002 tariff of the professional template, or the value an input is presented with. */
export interface ReferenceValue {
  key: string
  label: string
  type: 'porcentaje' | 'importe' | 'superficie' | 'coeficiente'
  max: number
  value: number
  package: number
  changed: boolean
  template: string
  cell: string
  note: string | null
}

export interface ReferenceGroup {
  group: string
  title: string
  description: string
  table: { columns: string[]; rows: { label: string; cells: ReferenceValue[] }[] } | null
  items: ReferenceValue[]
}

export interface ReferenceValuesView {
  note: string
  tariffs: ReferenceGroup[]
  inputs: ReferenceGroup[]
  reviewed_at: string | null
  reviewed_by: string | null
  history: { key: string; label: string; old_value: number; new_value: number; by: string | null; at: string | null }[]
}

export interface AdminTemplates {
  extra: { enabled: boolean; price_eur: number | null; on_sale: boolean; buyers: number }
  legal: LegalParametersView & { reviewed_by: string | null; history: LegalChange[] }
  reference: ReferenceValuesView
}

export function useAdminTemplates() {
  return useQuery<AdminTemplates>({
    queryKey: ['admin-templates'],
    queryFn: async () => {
      const { data } = await api.get('/admin/templates')
      return data.data as AdminTemplates
    },
  })
}

export function useUpdateExtra() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: { enabled: boolean; price_eur: number | null }) => {
      const { data } = await api.put('/admin/templates/extra', body)
      return data.data as AdminTemplates
    },
    onSuccess: (data) => qc.setQueryData(['admin-templates'], data),
  })
}

export function useUpdateReference() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (values: Record<string, number>) => {
      const { data } = await api.put('/admin/templates/reference', { values, confirmed: true })
      return data.data as AdminTemplates
    },
    onSuccess: (data) => qc.setQueryData(['admin-templates'], data),
  })
}

export function useUpdateLegal() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: {
      parameters: Record<string, number>
      regions: Record<string, { itp: number; ajd: number }>
    }) => {
      const { data } = await api.put('/admin/templates/legal', { ...body, confirmed: true })
      return data.data as AdminTemplates
    },
    onSuccess: (data) => qc.setQueryData(['admin-templates'], data),
  })
}
