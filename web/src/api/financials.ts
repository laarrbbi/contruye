import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from './client'
import type { LegalParametersView } from './templates'

/** One input cell of the template, from its own dictionary (entradas.json). */
export interface TemplateInput {
  seccion: string
  hoja: string
  celda: string
  etiqueta: string
  /** 'numero', 'porcentaje', 'fecha', 'texto', 'SI/NO', or 'lista: a/b/…' (a closed list). */
  tipo: string
  unidad: string
  defecto: number | string | null
  nota: string
  defecto_es_formula: boolean
  /** The choices of a list, when the dictionary gives them (the communities of D93). */
  opciones?: string[]
}

/**
 * The «?» of the professional template (App\\Support\\Financials\\TemplateHelp):
 * what each input and each row of the cost summary is, for someone who has
 * never built anything. Written by us, shown beside the template's own names.
 */
export interface ProfessionalHelp {
  /** The language the explanations are in: the reader's, or «es» while theirs is not complete. */
  idioma: string
  /** The explanations, by key: an input is explained by one or more of them, read in order. */
  textos: Record<string, string>
  /** By «sheet!cell»: the input's explanations, what the 24-home example gives it, the lesson of its block and, where he left one, the professional's own note (Spanish). */
  celdas: Record<string, { que: string[]; ejemplo: string; leccion: string; nota?: string }>
  /** By the row's name: what it adds up and, from its lesson, the professional's real example. */
  resumen: Record<string, { que: string; ejemplo: string | null; leccion: string }>
}

export interface TemplateInputs {
  plantilla: string
  regla: string
  fechas: string
  porcentajes: string
  entradas: TemplateInput[]
  ejemplos: { key: string; datos: InputValues }[]
  /** The legal parameters the template applies: read only. */
  legal: LegalParametersView
  /** The «?» beside each input and each row of the cost summary. */
  ayuda?: ProfessionalHelp | null
}

/** { 'Datos de Partida': { C9: 24, D79: '2027-01-01', … } } */
export type InputValues = Record<string, Record<string, number | string | null>>

export interface SheetCell {
  v: number | string | boolean | null
  nf?: string
}

export interface Sheet {
  nombre: string
  dimension: string
  celdas: Record<string, SheetCell>
}

export interface CalculationResult {
  calculo: { iteraciones: number; cambio_maximo: number; convergido: boolean }
  resumen: { concepto: string; neto: number | string | null; con_iva?: number | string | null; iva?: number | string | null; pct?: number | string | null }[]
  vista: { celda: string; texto: string | null; valor?: number | string | null }[]
  /** The calendar warning beside month zero (Datos de Partida E79): «AVISO…» when a payment falls outside the 48 months of the cash flow. */
  calendario?: string | number | null
  hojas: Record<string, Sheet>
}

export interface Scenario {
  id: number
  name: string
  inputs: InputValues
  updated_at: string
}

/** The 18 sheets of the corrected PLANTILLA_LIBRE, in the workbook's order. */
export const TEMPLATE_SHEETS = [
  'Datos de Partida',
  '2º Auxiliar',
  '3ª Terrenos',
  '3ª Construcción',
  '3ª Urbanización',
  '3ª Proyectos',
  'Direcciones',
  '3ª Licencias y Varios',
  '3ª Préstamo hipotecario',
  '3ª Gestión',
  '3ª Pólizas de Crédito',
  '3ª Coste Total Promoción',
  'Estudio Económico',
  '4º Auxiliar1',
  '5º Forma de Pago',
  '6ª Cash-flow',
  '8º Resumen',
  'Parámetros legales',
] as const

export function useTemplateInputs(slug: string | undefined) {
  return useQuery<TemplateInputs>({
    queryKey: ['financials-inputs', slug],
    enabled: !!slug,
    retry: false,
    staleTime: Infinity,
    queryFn: async () => {
      const { data } = await api.get(`/courses/${slug}/financials/inputs`)
      return data.data as TemplateInputs
    },
  })
}

export function useCalculate(slug: string | undefined) {
  return useMutation({
    mutationFn: async ({ datos, hojas = [] }: { datos: InputValues; hojas?: string[] }) => {
      const { data } = await api.post(`/courses/${slug}/financials/calculate`, { datos, hojas })
      return data.data as CalculationResult
    },
  })
}

export function useScenarios(slug: string | undefined) {
  return useQuery<Scenario[]>({
    queryKey: ['financials-scenarios', slug],
    enabled: !!slug,
    queryFn: async () => {
      const { data } = await api.get(`/courses/${slug}/financials/scenarios`)
      return data.data as Scenario[]
    },
  })
}

export function useSaveScenario(slug: string | undefined) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, name, inputs }: { id?: number; name: string; inputs: InputValues }) => {
      const { data } = id
        ? await api.put(`/courses/${slug}/financials/scenarios/${id}`, { name, inputs })
        : await api.post(`/courses/${slug}/financials/scenarios`, { name, inputs })
      return data.data as Scenario
    },
    // Whatever the answer: a scenario deleted in another window leaves the list too.
    onSettled: () => qc.invalidateQueries({ queryKey: ['financials-scenarios', slug] }),
  })
}

export function useDeleteScenario(slug: string | undefined) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      await api.delete(`/courses/${slug}/financials/scenarios/${id}`)
    },
    onSettled: () => qc.invalidateQueries({ queryKey: ['financials-scenarios', slug] }),
  })
}
