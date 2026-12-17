import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { ChevronLeft, ChevronRight, Eye, EyeOff, Search } from 'lucide-react'
import { useAdminCompanies, useBulkCompanyVisibility, useSetCompanyVisibility, type AdminCompanyFilters } from '@/api/directory'
import { apiErrorMessage } from '@/api/orders'
import { provinceLabel, useProvinces } from '@/api/provinces'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Switch } from '@/components/ui/switch'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { formatNumber } from '@/lib/utils'
import { useDebouncedValue } from './lib'
import { useClampedPage } from '@/hooks/useClampedPage'
import { LoadFailed } from '@/components/LoadFailed'

const selectClass = 'h-10 rounded-md border border-input bg-background px-3 text-sm'

/**
 * The company directory, for the admin: find companies, and choose which ones
 * students see — one switch per company, or every company the filter finds
 * at once.
 */
export function AdminCompaniesPage() {
  const { t, i18n } = useTranslation()
  const [search, setSearch] = useState('')
  const q = useDebouncedValue(search.trim())
  const [category, setCategory] = useState<string | null>(null)
  const [province, setProvince] = useState<number | null>(null)
  const [visible, setVisible] = useState<'0' | '1' | null>(null)
  const [page, setPage] = useState(1)
  const [notice, setNotice] = useState<{ text: string; failed: boolean } | null>(null)
  useEffect(() => {
    setPage(1)
    setNotice(null)
  }, [q, category, province, visible])

  const filters: AdminCompanyFilters = { q, category, province, visible, page }
  const { data, isFetching, isPlaceholderData, isError, error, refetch } = useAdminCompanies(filters)
  useClampedPage(page, setPage, data?.meta.last_page)
  const { data: provinces } = useProvinces()
  const setOne = useSetCompanyVisibility()
  const bulk = useBulkCompanyVisibility()
  // «Mostrar/Ocultar todas» act on the count on screen, so only while the list
  // is the filter's: not while it is refreshed for a new one (the previous
  // filter's count still showed), nor while a search is still being typed.
  const listIsCurrent = data !== undefined && !isFetching && !isPlaceholderData && search.trim() === q

  const applyAll = (is_visible: boolean) => {
    if (!data || !listIsCurrent) return
    const total = data.meta.total
    if (!window.confirm(t(is_visible ? 'admin.companies.confirmShow' : 'admin.companies.confirmHide', { total: formatNumber(total, i18n.language) }))) return
    setNotice(null)
    bulk.mutate(
      { filters, is_visible, expected: total },
      {
        onSuccess: (r) => setNotice({ text: t('admin.companies.updated', { total: formatNumber(r.data.updated, i18n.language) }), failed: false }),
        onError: (error) => setNotice({ text: apiErrorMessage(error) ?? t('common.error'), failed: true }),
      },
    )
  }

  // One request per switch: a refusal says so (the switch stays as it was), whichever row came last.
  const setVisibility = (id: number, is_visible: boolean) => {
    setNotice(null)
    setOne.mutateAsync({ id, is_visible }).catch((failure: unknown) => setNotice({ text: apiErrorMessage(failure) ?? t('common.error'), failed: true }))
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="titre text-2xl">{t('admin.companies.title')}</h1>
        <p className="mt-1 max-w-3xl text-sm text-muted-foreground">{t('admin.companies.lead')}</p>
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <label className="relative min-w-[16rem] flex-1">
          <span className="sr-only">{t('directory.search')}</span>
          <Search aria-hidden className="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
          <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('admin.companies.searchPlaceholder')} className="ps-9" />
        </label>
        <select value={category ?? ''} onChange={(e) => setCategory(e.target.value || null)} className={selectClass} aria-label={t('directory.categories')}>
          <option value="">{t('directory.allCategories')}</option>
          {(data?.meta.categories ?? []).map((key) => (
            <option key={key} value={key}>
              {t(`directory.category.${key}`)}
            </option>
          ))}
        </select>
        <select value={province ?? ''} onChange={(e) => setProvince(e.target.value ? Number(e.target.value) : null)} className={selectClass} aria-label={t('admin.companies.province')}>
          <option value="">{t('admin.companies.allProvinces')}</option>
          {(provinces ?? []).map((p) => (
            <option key={p.id} value={p.id}>
              {provinceLabel(p)}
            </option>
          ))}
        </select>
        <select value={visible ?? ''} onChange={(e) => setVisible((e.target.value || null) as '0' | '1' | null)} className={selectClass} aria-label={t('admin.companies.visibility')}>
          <option value="">{t('admin.companies.allStates')}</option>
          <option value="1">{t('admin.companies.shown')}</option>
          <option value="0">{t('admin.companies.hidden')}</option>
        </select>
      </div>

      <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card px-4 py-3">
        {!data && isError ? (
          <LoadFailed error={error} onRetry={() => void refetch()} retrying={isFetching} />
        ) : (
          <p className="text-sm">
            {data
              ? t('admin.companies.summary', { total: formatNumber(data.meta.total, i18n.language), visible: formatNumber(data.meta.visible, i18n.language) })
              : t('common.loading')}
          </p>
        )}
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" size="sm" disabled={!listIsCurrent || !data?.meta.total || bulk.isPending} onClick={() => applyAll(true)}>
            <Eye className="h-4 w-4" /> {t('admin.companies.showAll')}
          </Button>
          <Button variant="outline" size="sm" disabled={!listIsCurrent || !data?.meta.total || bulk.isPending} onClick={() => applyAll(false)}>
            <EyeOff className="h-4 w-4" /> {t('admin.companies.hideAll')}
          </Button>
        </div>
      </div>
      {notice && (
        <p role={notice.failed ? 'alert' : 'status'} className={notice.failed ? 'text-sm text-destructive' : 'text-sm text-success'}>
          {notice.text}
        </p>
      )}

      <div className={isFetching ? 'opacity-60 transition-opacity' : undefined}>
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead className="w-20">{t('admin.companies.visibleColumn')}</TableHead>
              <TableHead>{t('admin.companies.name')}</TableHead>
              <TableHead>{t('admin.companies.category')}</TableHead>
              <TableHead>{t('admin.companies.place')}</TableHead>
              <TableHead>{t('admin.companies.contact')}</TableHead>
              <TableHead className="text-end">{t('admin.companies.employees')}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {(data?.data ?? []).map((c) => (
              <TableRow key={c.id}>
                <TableCell>
                  <Switch
                    checked={c.is_visible}
                    onCheckedChange={(next) => setVisibility(c.id, next)}
                    aria-label={t(c.is_visible ? 'admin.companies.hideOne' : 'admin.companies.showOne', { name: c.name })}
                  />
                </TableCell>
                <TableCell className="font-medium">
                  <bdi>{c.name}</bdi>
                  {c.tax_id && (
                    <span className="block text-xs text-muted-foreground">
                      <span dir="ltr">{c.tax_id}</span>
                    </span>
                  )}
                </TableCell>
                <TableCell className="text-sm">
                  {t(`directory.category.${c.category}`)}
                  {c.activity_code && <span className="block text-xs text-muted-foreground">CNAE {c.activity_code}</span>}
                </TableCell>
                <TableCell className="text-sm">{[c.city, c.province].filter(Boolean).join(' · ')}</TableCell>
                <TableCell className="text-sm">
                  <span dir="ltr">{c.phone}</span>
                  {c.website && (
                    <a href={c.website} target="_blank" rel="noopener noreferrer" dir="ltr" className="block truncate text-xs text-primary hover:underline rtl:text-end">
                      {c.website.replace(/^https?:\/\//, '')}
                    </a>
                  )}
                </TableCell>
                <TableCell className="text-end text-sm tabular-nums">{c.employees != null ? formatNumber(c.employees, i18n.language) : '—'}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      {data && data.meta.last_page > 1 && (
        <nav className="flex items-center justify-between gap-3">
          <Button variant="outline" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
            <ChevronLeft className="h-4 w-4 rtl:-scale-x-100" /> {t('directory.previous')}
          </Button>
          <span className="text-sm tabular-nums text-muted-foreground">{t('directory.page', { page: data.meta.current_page, total: data.meta.last_page })}</span>
          <Button variant="outline" disabled={page >= data.meta.last_page} onClick={() => setPage((p) => p + 1)}>
            {t('directory.next')} <ChevronRight className="h-4 w-4 rtl:-scale-x-100" />
          </Button>
        </nav>
      )}
    </div>
  )
}
