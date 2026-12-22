import { useMutation, useQuery } from '@tanstack/react-query'
import { api } from './client'
import type { SolarLimits } from '@/lib/solarBounds'

/** What the public calculator offers: the template's communities and defaults, and the rates in force. */
export interface SolarOptions {
  template: { number: number; title: string }
  communities: string[]
  defaults: { community: string; price: number; seller_company: boolean; buildable_m2: number; notary_rate: number; due_diligence: number }
  /** The plusvalía: the template's default, which the full template lets you change. */
  defaulted: { label: string; value: number; type: string }[]
  /** The general VAT rate in force; null when there is none to give. */
  vat: number | null
  regions: { name: string; itp: number; ajd: number; note: string | null }[]
  /** The bounds the server holds the notary's share and the due diligence to. */
  limits: SolarLimits
  reviewed_at: string | null
}

export interface SolarInput {
  community: string
  price: number
  seller_company: boolean
  buildable_m2: number
  notary_rate: number
  due_diligence: number
}

/** The results of Plantilla 1 the sample gives; the VAT line and the money on the day are Module 1's. */
export interface SolarResult {
  land_cost: number
  per_m2: number
  tax_rate: number
  tax: 'ITP' | 'AJD'
  tax_amount: number
  notary: number
  price: number
  due_diligence: number
}

export function useSolarOptions() {
  return useQuery<SolarOptions>({
    queryKey: ['solar-options'],
    staleTime: 10 * 60 * 1000,
    queryFn: async () => {
      const { data } = await api.get('/public/solar-calculator')
      return data.data as SolarOptions
    },
  })
}

export function useSolarCalculation() {
  return useMutation({
    mutationFn: async (input: SolarInput) => {
      const { data } = await api.post('/public/solar-calculator', input)
      return data.data as SolarResult
    },
  })
}
