import { useCallback, useEffect, useMemo, useState } from 'react'
import { narrator } from './narrator'

/** Invisible characters (the reader's fingerprint) and markup out: what a voice reads. */
export function plainText(html: string | null | undefined): string {
  if (!html) return ''
  return html
    .replace(/<[^>]+>/g, ' ')
    .replace(/[\u200B-\u200F\u2060-\u2064\uFEFF]/g, '')
    .replace(/&nbsp;/g, ' ')
    .replace(/&amp;/g, '&')
    .replace(/&[a-z]+;/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
}

const LANGS: Record<string, string> = { es: 'es-ES', en: 'en-GB', fr: 'fr-FR', ar: 'ar', ru: 'ru-RU', uk: 'uk-UA' }

/**
 * The step read aloud by the device's own voice (the Web Speech API): the
 * sample's narration, until the recorded voice of each step exists (the plan,
 * docs/aprendizaje-3d.md). Nothing leaves the device. `done` hears whether the
 * step was spoken to its end (`narrator`: only the current utterance counts).
 */
export function useNarration() {
  const supported = typeof window !== 'undefined' && 'speechSynthesis' in window
  const [speaking, setSpeaking] = useState(false)
  const voice = useMemo(() => (supported ? narrator(window.speechSynthesis, setSpeaking) : null), [supported])

  const stop = useCallback(() => {
    if (voice) voice.stop()
    else setSpeaking(false)
  }, [voice])

  const speak = useCallback(
    (text: string, locale: string, done?: (spoken: boolean) => void) => {
      if (!voice || !text) {
        voice?.stop()
        done?.(false)
        return
      }
      const utterance = new SpeechSynthesisUtterance(text)
      const lang = LANGS[locale] ?? locale
      utterance.lang = lang
      utterance.rate = 1.02
      const match = window.speechSynthesis.getVoices().find((v) => v.lang.toLowerCase().startsWith(lang.slice(0, 2).toLowerCase()))
      if (match) utterance.voice = match
      voice.speak(utterance, done)
    },
    [voice],
  )

  useEffect(() => () => voice?.stop(), [voice])

  return { supported, speaking, speak, stop }
}
