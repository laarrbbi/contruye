import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
// The site's typeface: the system's own sans first (SF Pro on a Mac, an
// iPhone or an iPad, the face of the reference screen), then Inter, the open
// face drawn on the same model, self-hosted for Windows, Android and Linux.
// The variable file carries every weight; each script's subset (Latin,
// Cyrillic for Russian and Ukrainian) is fetched only when one of its letters
// is on screen, font-display: swap. Arabic falls back to Cairo.
import '@fontsource-variable/inter/wght.css'
import '@fontsource/cairo/arabic-400.css'
import '@fontsource/cairo/arabic-600.css'
import '@fontsource/cairo/arabic-700.css'
import i18n, { i18nReady } from './i18n'
import './index.css'
import App from './App'
import { whenSignedOut } from '@/api/client'
import { prefetchBuyingPath } from '@/lib/buyingPath'
import { markSessionEnded } from '@/lib/session'
import { reloadForMissingChunk } from '@/lib/chunkReload'

// After a deploy, a tab still open on the previous release asks for page chunks
// that no longer exist. index.html is never cached, so one reload brings the
// new release; without it the visitor gets the crash screen. The guard stops a
// reload loop if a chunk is missing for some other reason.
window.addEventListener('vite:preloadError', (event) => {
  try {
    const last = Number(sessionStorage.getItem('chunkReloadAt') ?? 0)
    if (!reloadForMissingChunk(last, Date.now())) return
    sessionStorage.setItem('chunkReloadAt', String(Date.now()))
  } catch {
    return
  }
  event.preventDefault()
  window.location.reload()
})

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      refetchOnWindowFocus: false,
      retry: 1,
    },
  },
})

// A session that ended (two hours without a request, or the password changed
// on another device): the API answers 401. The reader is shown signed out,
// once, so a protected page sends them to the sign-in page, which says why,
// and back.
whenSignedOut(() => {
  if (!queryClient.getQueryData(['user'])) return
  markSessionEnded()
  queryClient.setQueryData(['user'], null)
})

// Course titles, module titles and campaign labels come localized from the API
// (Accept-Language): cached responses are in the old language after a switch,
// whether it came from the switcher or from a language URL.
i18n.on('languageChanged', () => void queryClient.invalidateQueries())

i18nReady.then(() =>
  createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <App />
    </QueryClientProvider>
  </StrictMode>,
  ),
).then(() => {
  // After the first paint, when the browser has nothing better to do.
  const idle = window.requestIdleCallback ?? ((cb: () => void) => window.setTimeout(cb, 1500))
  idle(() => prefetchBuyingPath())
})
