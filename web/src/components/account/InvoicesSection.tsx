import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { FileDown } from 'lucide-react'
import { useOrders } from '@/api/orders'
import { LoadFailed } from '@/components/LoadFailed'
import { Button } from '@/components/ui/button'
import { intlLocale } from '@/lib/utils'
import { BUSINESS_TIMEZONE } from '@/lib/businessDate'
import { AccountPanel } from './AccountPanel'

/** Every invoice issued to the student, newest first, each as its PDF. */
export function InvoicesSection() {
  const { t, i18n } = useTranslation()
  const { data: orders, isLoading, isError, error, refetch, isFetching } = useOrders()
  const locale = intlLocale(i18n.language)
  // An invoice's date is its day in Madrid, wherever it is read.
  const date = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeZone: BUSINESS_TIMEZONE })
  // Invoices are in cents and show them: an invoice is exact to the cent.
  const money = new Intl.NumberFormat(locale, { style: 'currency', currency: 'EUR' })

  const invoices = (orders ?? [])
    .filter((order) => order.invoice)
    .map((order) => ({ order, invoice: order.invoice! }))
    .sort((a, b) => b.invoice.issued_at.localeCompare(a.invoice.issued_at))

  return (
    <AccountPanel title={t('account.invoices.title')} lead={t('account.invoices.lead')}>
      {isLoading ? (
        <p className="text-sm text-foreground/60">{t('common.loading')}</p>
      ) : isError && !orders ? (
        // Not "you have no invoices": the list did not arrive.
        <LoadFailed error={error} onRetry={() => void refetch()} retrying={isFetching} />
      ) : invoices.length === 0 ? (
        <p className="text-sm text-foreground/60">{t('account.invoices.empty')}</p>
      ) : (
        <ul className="divide-y divide-foreground/10">
          {invoices.map(({ order, invoice }) => (
            <li key={invoice.number} className="flex flex-wrap items-center gap-x-6 gap-y-2 py-4 first:pt-0 last:pb-0">
              {/* At least 12rem: on a phone the button takes the next line,
                  rather than the number breaking at each hyphen. */}
              <div className="min-w-[min(100%,12rem)] flex-1">
                <p className="whitespace-nowrap font-medium tabular-nums">
                  <span dir="ltr">{invoice.number}</span>
                </p>
                <p className="bidi-auto truncate text-sm text-foreground/60">
                  {date.format(new Date(invoice.issued_at))} ·{' '}
                  {order.scope === 'full' ? order.course.title : t('orders.scopeModules', { count: order.modules?.length ?? 0 })}
                </p>
              </div>
              <p className="font-semibold tabular-nums">{money.format(invoice.total_gross_c / 100)}</p>
              <Button size="sm" variant="outline" asChild>
                {/* Plain navigation so the session cookie rides along. */}
                <a href={invoice.url}>
                  <FileDown className="h-4 w-4" aria-hidden />
                  {t('account.invoices.download')}
                </a>
              </Button>
            </li>
          ))}
        </ul>
      )}
      <p className="mt-6 text-sm leading-relaxed text-foreground/60">
        {t('account.invoices.hint')}{' '}
        <Link to="/account/billing" className="font-medium text-primary underline-offset-2 hover:underline">
          {t('account.nav.billing')}
        </Link>
      </p>
    </AccountPanel>
  )
}
