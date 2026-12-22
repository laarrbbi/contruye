import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { ArrowDown, ArrowUp, Plus, X } from 'lucide-react'
import {
  useAdminPartners,
  useSyncModulePartners,
  type AdminModule,
  type ModulePartnerInput,
} from '@/api/admin'
import { LoadFailed } from '@/components/LoadFailed'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Badge } from '@/components/ui/badge'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { apiErrorMessage } from '@/api/orders'
import { useDiscardGuard } from '@/hooks/useDiscardGuard'
import { formChanged } from '@/lib/forms'
import type { Locale } from '@/i18n/locales'
import { LanguageTabs } from './LanguageTabs'
import { localizedPayload, localizedValues } from './languages'

type Row = Record<`note_${Locale}`, string> & {
  partner_id: number
  name: string
}

/**
 * Attach vetted partners to a module, in the order students will see them.
 * The list is sent as a whole (sync), so removing a row detaches that partner.
 */
export function ModulePartnersDialog({
  open,
  module,
  courseId,
  onOpenChange,
}: {
  open: boolean
  module: AdminModule | null
  courseId: number
  onOpenChange: (open: boolean) => void
}) {
  const { t } = useTranslation()
  const partnerList = useAdminPartners()
  const partners = partnerList.data?.data
  const sync = useSyncModulePartners(courseId)

  const [rows, setRows] = useState<Row[]>([])
  // The list as it was opened: closing asks first once it differs.
  const [opened, setOpened] = useState<Row[]>([])
  const [toAdd, setToAdd] = useState<string>('')
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    if (!open) return
    setError(null)
    setToAdd('')
    const initial = (module?.partners ?? [])
      .slice()
      .sort((a, b) => a.order - b.order)
      .map((p) => ({ ...localizedValues('note', p), partner_id: p.partner_id, name: p.name }))
    setRows(initial)
    setOpened(initial)
  }, [open, module])

  const { requestClose, prompt } = useDiscardGuard(formChanged(rows, opened), () => onOpenChange(false))

  const available = (partners ?? []).filter((p) => !rows.some((r) => r.partner_id === p.id))

  const addPartner = () => {
    const id = Number(toAdd)
    const partner = (partners ?? []).find((p) => p.id === id)
    if (!partner) return
    setRows((prev) => [...prev, { ...localizedValues('note', null), partner_id: partner.id, name: partner.name }])
    setToAdd('')
  }

  const move = (index: number, delta: number) => {
    setRows((prev) => {
      const next = [...prev]
      const target = index + delta
      if (target < 0 || target >= next.length) return prev
      ;[next[index], next[target]] = [next[target], next[index]]
      return next
    })
  }

  const submit = () => {
    if (!module) return
    setError(null)
    sync.mutate(
      {
        moduleId: module.id,
        partners: rows.map((r): ModulePartnerInput => ({ ...localizedPayload('note', r), partner_id: r.partner_id })),
      },
      {
        onSuccess: () => onOpenChange(false),
        onError: (err) => setError(apiErrorMessage(err) ?? t('common.error')),
      },
    )
  }

  return (
    <Dialog open={open} onOpenChange={(next) => !next && !sync.isPending && requestClose()}>
      <DialogContent className="max-h-[85dvh] max-w-2xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{t('admin.content.partners.title')}</DialogTitle>
          <DialogDescription>
            {module?.title_es} — {t('admin.content.partners.subtitle')}
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-4">
          {!partners && partnerList.isError ? (
            // Not loaded is not «none available».
            <LoadFailed error={partnerList.error} onRetry={() => void partnerList.refetch()} retrying={partnerList.isFetching} />
          ) : (
            <div className="flex items-end gap-2">
              <div className="flex-1 space-y-2">
                <Label htmlFor="add-partner">{t('admin.content.partners.add')}</Label>
                <Select value={toAdd} onValueChange={setToAdd} disabled={!partners}>
                  <SelectTrigger id="add-partner">
                    <SelectValue placeholder={t('admin.content.partners.choose')} />
                  </SelectTrigger>
                  <SelectContent>
                    {available.length === 0 ? (
                      <SelectItem value="none" disabled>
                        {t('admin.content.partners.noneAvailable')}
                      </SelectItem>
                    ) : (
                      available.map((p) => (
                        <SelectItem key={p.id} value={String(p.id)}>
                          {p.name} — {t(`partners.category.${p.category}`)}
                        </SelectItem>
                      ))
                    )}
                  </SelectContent>
                </Select>
              </div>
              <Button type="button" variant="outline" onClick={addPartner} disabled={!toAdd || toAdd === 'none'}>
                <Plus className="h-4 w-4" />
              </Button>
            </div>
          )}

          {rows.length === 0 ? (
            <p className="rounded-lg border border-dashed py-8 text-center text-sm text-muted-foreground">
              {t('admin.content.partners.empty')}
            </p>
          ) : (
            // The list, with each partner's note in the language of the tab.
            <LanguageTabs filled={(locale) => rows.some((row) => row[`note_${locale}`].trim() !== '')}>
              {({ locale, dir }) => (
                <ul className="space-y-3">
                  {rows.map((row, index) => (
                    <li key={row.partner_id} className="space-y-2 rounded-lg border p-3">
                      <div className="flex items-center gap-2">
                        <Badge variant="secondary">{index + 1}</Badge>
                        <span className="min-w-0 flex-1 truncate font-medium">{row.name}</span>
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon"
                          aria-label={t('admin.content.partners.moveUp')}
                          disabled={index === 0}
                          onClick={() => move(index, -1)}
                        >
                          <ArrowUp className="h-4 w-4" />
                        </Button>
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon"
                          aria-label={t('admin.content.partners.moveDown')}
                          disabled={index === rows.length - 1}
                          onClick={() => move(index, 1)}
                        >
                          <ArrowDown className="h-4 w-4" />
                        </Button>
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon"
                          aria-label={t('common.delete')}
                          onClick={() => setRows((prev) => prev.filter((_, i) => i !== index))}
                        >
                          <X className="h-4 w-4 text-destructive" />
                        </Button>
                      </div>
                      <Input
                        lang={locale}
                        dir={dir}
                        maxLength={255}
                        aria-label={`${t('admin.content.partners.note')} — ${row.name}`}
                        placeholder={t('admin.content.partners.note')}
                        value={row[`note_${locale}`]}
                        onChange={(e) =>
                          setRows((prev) =>
                            prev.map((r, i) => (i === index ? { ...r, [`note_${locale}`]: e.target.value } : r)),
                          )
                        }
                      />
                    </li>
                  ))}
                </ul>
              )}
            </LanguageTabs>
          )}

          {error && <p className="text-sm text-destructive">{error}</p>}
        </div>

        <DialogFooter>
          <Button variant="outline" onClick={requestClose} disabled={sync.isPending}>
            {t('common.cancel')}
          </Button>
          <Button onClick={submit} disabled={sync.isPending}>
            {sync.isPending ? t('common.loading') : t('common.save')}
          </Button>
        </DialogFooter>
        {prompt}
      </DialogContent>
    </Dialog>
  )
}
