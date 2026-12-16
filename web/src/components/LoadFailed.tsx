import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { AlertTriangle, Lock, RefreshCw, SearchX } from 'lucide-react'
import { apiErrorMessage } from '@/api/orders'
import { Button } from '@/components/ui/button'
import { refusal } from '@/lib/refusal'
import { cn } from '@/lib/utils'

/**
 * Something a page needs did not load, said as such with a way to try again.
 * Read as "nothing here", a failed request told a student they had no
 * invoices, a module that it had no laws or tasks, a good link that it was
 * not valid; or the page stayed on its skeleton (C107). The server's message
 * when it gave one (too many requests, a fault on its side), else the
 * connection.
 */
export function LoadFailed({
  error,
  onRetry,
  retrying = false,
  className,
}: {
  error: unknown
  onRetry: () => void
  retrying?: boolean
  className?: string
}) {
  const { t } = useTranslation()
  return (
    <div role="alert" className={cn('flex flex-wrap items-center gap-x-4 gap-y-2 text-sm', className)}>
      <p className="text-foreground/70">{apiErrorMessage(error) ?? t('common.notLoaded')}</p>
      <Button size="sm" variant="outline" onClick={onRetry} disabled={retrying}>
        <RefreshCw className={cn('h-3.5 w-3.5', retrying && 'animate-spin')} aria-hidden />
        {t('common.retry')}
      </Button>
    </div>
  )
}

/**
 * A whole page that did not load. Refused (`title` given, see
 * `lib/refusal`: not enrolled, a module not owned): what the page says about
 * it and the way out. Anything else failed on the way: said as such, with
 * «Reintentar».
 */
export function PageLoadFailed({
  title,
  error,
  onRetry,
  retrying = false,
  children,
}: {
  title?: string
  error?: unknown
  onRetry?: () => void
  retrying?: boolean
  children?: ReactNode
}) {
  const { t } = useTranslation()
  const refused = title !== undefined
  // Not allowed: a lock. Not there (404): a search that found nothing.
  const Icon = !refused ? AlertTriangle : refusal(error) === 404 ? SearchX : Lock
  return (
    <div className="container flex min-h-[50vh] flex-col items-center justify-center gap-4 text-center">
      <Icon className="h-10 w-10 text-muted-foreground" aria-hidden />
      <h1 role={refused ? undefined : 'alert'} className="titre max-w-xl text-2xl">
        {title ?? apiErrorMessage(error) ?? t('common.notLoaded')}
      </h1>
      <div className="flex flex-wrap justify-center gap-3">
        {!refused && onRetry && (
          <Button onClick={onRetry} disabled={retrying}>
            <RefreshCw className={cn('h-4 w-4', retrying && 'animate-spin')} aria-hidden />
            {t('common.retry')}
          </Button>
        )}
        {children}
      </div>
    </div>
  )
}
