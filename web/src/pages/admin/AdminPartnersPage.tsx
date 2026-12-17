import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useForm } from 'react-hook-form'
import { Globe, Mail, Pencil, Phone, Plus, Search, Trash2 } from 'lucide-react'
import {
  PARTNER_CATEGORIES,
  useAdminPartners,
  useCreatePartner,
  useDeletePartner,
  useUpdatePartner,
  type AdminPartner,
  type PartnerCategory,
  type PartnerPayload,
} from '@/api/admin'
import { useProvinces, provinceLabel } from '@/api/provinces'
import { ProvinceCoverageBadges, ProvinceCoveragePicker } from '@/components/admin/ProvinceCoveragePicker'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { useDiscardGuard } from '@/hooks/useDiscardGuard'
import type { Locale } from '@/i18n/locales'
import { applyServerErrors, useDebouncedValue } from './lib'
import { ConfirmDeleteDialog } from './ConfirmDeleteDialog'
import { formatNumber } from '@/lib/utils'
import { LanguageTabs } from './LanguageTabs'
import { localizedKeys, localizedPayload, localizedValues } from './languages'

/** The fields that show their own message: anything else the server says goes at the foot of the dialog. */
const PARTNER_FIELDS = ['name', 'email', 'website', ...localizedKeys('description')]

/** Sentinel for the "no province filter" option (Radix forbids an empty value). */
const ALL = 'all'

type PartnerFormValues = Record<`description_${Locale}`, string> & {
  name: string
  category: PartnerCategory
  website: string
  phone: string
  email: string
  is_active: boolean
  is_national: boolean
  province_ids: number[]
}

const emptyValues: PartnerFormValues = {
  ...localizedValues('description', null),
  name: '',
  category: 'notario',
  website: '',
  phone: '',
  email: '',
  is_active: true,
  is_national: false,
  province_ids: [],
}

function PartnerFormDialog({
  open,
  partner,
  onOpenChange,
}: {
  open: boolean
  partner: AdminPartner | null
  onOpenChange: (open: boolean) => void
}) {
  const { t } = useTranslation()
  const createPartner = useCreatePartner()
  const updatePartner = useUpdatePartner()
  const [genericError, setGenericError] = useState<string | null>(null)

  const {
    register,
    handleSubmit,
    reset,
    setError,
    watch,
    setValue,
    getValues,
    formState: { errors, isDirty },
  } = useForm<PartnerFormValues>({ defaultValues: emptyValues })

  useEffect(() => {
    if (!open) return
    setGenericError(null)
    reset(
      partner
        ? {
            ...localizedValues('description', partner),
            name: partner.name,
            category: partner.category,
            website: partner.website ?? '',
            phone: partner.phone ?? '',
            email: partner.email ?? '',
            is_active: partner.is_active,
            is_national: partner.is_national,
            province_ids: partner.provinces.map((province) => province.id),
          }
        : emptyValues,
    )
  }, [open, partner, reset])

  const isPending = createPartner.isPending || updatePartner.isPending
  const { requestClose, prompt } = useDiscardGuard(isDirty, () => onOpenChange(false))

  const onSubmit = (values: PartnerFormValues) => {
    setGenericError(null)
    const blankToNull = (value: string) => (value.trim() === '' ? null : value.trim())
    const payload: PartnerPayload = {
      ...localizedPayload('description', values),
      name: values.name.trim(),
      category: values.category,
      website: blankToNull(values.website),
      phone: blankToNull(values.phone),
      email: blankToNull(values.email),
      is_active: values.is_active,
      is_national: values.is_national,
      province_ids: values.is_national ? [] : values.province_ids,
    }
    const options = {
      onSuccess: () => onOpenChange(false),
      onError: (error: unknown) =>
        setGenericError(applyServerErrors(error, setError, t('common.error'), undefined, PARTNER_FIELDS)),
    }
    if (partner) {
      updatePartner.mutate({ id: partner.id, ...payload }, options)
    } else {
      createPartner.mutate(payload, options)
    }
  }

  return (
    <Dialog open={open} onOpenChange={(next) => !next && !isPending && requestClose()}>
      <DialogContent className="max-h-[85dvh] max-w-2xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>
            {partner ? t('admin.partners.form.editTitle') : t('admin.partners.form.createTitle')}
          </DialogTitle>
          <DialogDescription>{t('admin.partners.form.subtitle')}</DialogDescription>
        </DialogHeader>

        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-2">
              <Label htmlFor="partner-name">{t('admin.partners.form.name')}</Label>
              <Input id="partner-name" maxLength={255} {...register('name', { required: t('validation.required') })} />
              {errors.name && <p className="text-sm text-destructive">{errors.name.message}</p>}
            </div>
            <div className="space-y-2">
              <Label htmlFor="partner-category">{t('admin.partners.form.category')}</Label>
              <Select
                value={watch('category')}
                onValueChange={(value) => setValue('category', value as PartnerCategory, { shouldDirty: true })}
              >
                <SelectTrigger id="partner-category">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {PARTNER_CATEGORIES.map((category) => (
                    <SelectItem key={category} value={category}>
                      {t(`partners.category.${category}`)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          </div>

          <LanguageTabs
            filled={(locale) => Boolean(watch(`description_${locale}`))}
            invalid={(locale) => Boolean(errors[`description_${locale}`])}
          >
            {({ locale, dir }) => (
              <div className="space-y-2">
                <Label htmlFor={`partner-desc-${locale}`}>{t('admin.partners.form.description')}</Label>
                <Textarea
                  id={`partner-desc-${locale}`}
                  lang={locale}
                  dir={dir}
                  rows={2}
                  maxLength={2000}
                  {...register(`description_${locale}`)}
                />
                {errors[`description_${locale}`] && (
                  <p className="text-sm text-destructive">{errors[`description_${locale}`]?.message}</p>
                )}
              </div>
            )}
          </LanguageTabs>

          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-2">
              <Label htmlFor="partner-phone">{t('admin.partners.form.phone')}</Label>
              <Input id="partner-phone" dir="ltr" maxLength={40} {...register('phone')} />
            </div>
            <div className="space-y-2">
              <Label htmlFor="partner-email">{t('admin.partners.form.email')}</Label>
              <Input id="partner-email" type="email" dir="ltr" {...register('email')} />
              {errors.email && <p className="text-sm text-destructive">{errors.email.message}</p>}
            </div>
            <div className="space-y-2">
              <Label htmlFor="partner-website">{t('admin.partners.form.website')}</Label>
              <Input id="partner-website" dir="ltr" placeholder="https://" {...register('website')} />
              {errors.website && <p className="text-sm text-destructive">{errors.website.message}</p>}
            </div>
          </div>

          <ProvinceCoveragePicker
            value={watch('province_ids')}
            onChange={(updater) =>
              setValue('province_ids', updater(getValues('province_ids') ?? []), { shouldDirty: true })
            }
            isNational={watch('is_national')}
            onNationalChange={(next) => setValue('is_national', next, { shouldDirty: true })}
          />

          <div className="flex items-center justify-between gap-3 rounded-md border p-3">
            <Label htmlFor="partner-active" className="cursor-pointer">
              {t('admin.partners.form.isActive')}
            </Label>
            <Switch
              id="partner-active"
              checked={watch('is_active')}
              onCheckedChange={(checked) => setValue('is_active', checked, { shouldDirty: true })}
            />
          </div>

          {genericError && <p className="text-sm text-destructive">{genericError}</p>}

          <DialogFooter>
            <Button type="button" variant="outline" onClick={requestClose} disabled={isPending}>
              {t('common.cancel')}
            </Button>
            <Button type="submit" disabled={isPending}>
              {isPending ? t('common.loading') : t('common.save')}
            </Button>
          </DialogFooter>
        </form>
        {prompt}
      </DialogContent>
    </Dialog>
  )
}

export function AdminPartnersPage() {
  const { t, i18n } = useTranslation()
  const [search, setSearch] = useState('')
  const [provinceFilter, setProvinceFilter] = useState<string>(ALL)
  const debouncedSearch = useDebouncedValue(search)
  const provinceId = provinceFilter === ALL ? undefined : Number(provinceFilter)
  const { data, isLoading, isError, isFetching } = useAdminPartners(debouncedSearch || undefined, provinceId)
  const partners = data?.data
  // Kept previous data while refetching means `gaps` can still describe the
  // province we just navigated away from — don't attribute it to the new one.
  const gaps = isFetching ? [] : (data?.meta?.gaps ?? [])
  const { data: provinces } = useProvinces()
  const deletePartner = useDeletePartner()

  const [dialogOpen, setDialogOpen] = useState(false)
  const [editing, setEditing] = useState<AdminPartner | null>(null)
  const [deleteTarget, setDeleteTarget] = useState<AdminPartner | null>(null)

  const openCreate = () => {
    setEditing(null)
    setDialogOpen(true)
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <h1 className="text-2xl font-bold">{t('admin.partners.title')}</h1>
        <Button onClick={openCreate}>
          <Plus className="h-4 w-4" />
          {t('admin.partners.new')}
        </Button>
      </div>

      <p className="rounded-lg border bg-secondary/40 p-3 text-sm text-muted-foreground">
        {t('admin.partners.intro')}
      </p>

      <div className="flex flex-wrap items-center gap-3">
        <div className="relative w-full sm:max-w-sm sm:flex-1">
          <Search className="pointer-events-none absolute inset-y-0 start-3 my-auto h-4 w-4 text-muted-foreground" />
          <Input
            type="search"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
            placeholder={t('admin.partners.searchPlaceholder')}
            className="ps-9"
          />
        </div>
        <Select value={provinceFilter} onValueChange={setProvinceFilter}>
          <SelectTrigger className="w-full sm:w-[220px]" aria-label={t('admin.partners.filterProvince')}>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value={ALL}>{t('admin.partners.allProvinces')}</SelectItem>
            {(provinces ?? []).map((province) => (
              <SelectItem key={province.id} value={String(province.id)}>
                {provinceLabel(province)}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      {provinceId !== undefined && gaps.length > 0 && (
        <div className="rounded-lg border border-dashed border-amber-500/50 bg-amber-500/5 p-3 text-sm">
          <p className="font-medium">{t('admin.partners.gapsTitle')}</p>
          <div className="mt-2 flex flex-wrap gap-1.5">
            {gaps.map((category) => (
              <Badge key={category} variant="secondary">
                {t(`partners.category.${category}`)}
              </Badge>
            ))}
          </div>
        </div>
      )}

      {isLoading ? (
        <p className="py-12 text-center text-muted-foreground">{t('common.loading')}</p>
      ) : isError ? (
        <p className="py-12 text-center text-destructive">{t('common.error')}</p>
      ) : !partners || partners.length === 0 ? (
        <div className="rounded-lg border border-dashed py-16 text-center text-muted-foreground">
          <p>{t('admin.partners.empty')}</p>
          <Button variant="outline" className="mt-4" onClick={openCreate}>
            <Plus className="h-4 w-4" />
            {t('admin.partners.new')}
          </Button>
        </div>
      ) : (
        <div className="overflow-x-auto rounded-lg border bg-card">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{t('admin.partners.table.name')}</TableHead>
                <TableHead>{t('admin.partners.table.category')}</TableHead>
                <TableHead>{t('admin.partners.table.contact')}</TableHead>
                <TableHead>{t('admin.partners.table.province')}</TableHead>
                <TableHead className="text-center">{t('admin.partners.table.modules')}</TableHead>
                <TableHead className="w-24">
                  <span className="sr-only">{t('admin.common.actions')}</span>
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {partners.map((partner) => (
                <TableRow key={partner.id} className={partner.is_active ? undefined : 'opacity-60'}>
                  <TableCell>
                    <div className="font-medium leading-tight">{partner.name}</div>
                    {!partner.is_active && (
                      <Badge variant="secondary" className="mt-1">
                        {t('admin.partners.inactive')}
                      </Badge>
                    )}
                  </TableCell>
                  <TableCell>
                    <Badge variant="secondary">{t(`partners.category.${partner.category}`)}</Badge>
                  </TableCell>
                  <TableCell>
                    <div className="flex flex-col gap-0.5 text-xs text-muted-foreground" dir="ltr">
                      {partner.phone && (
                        <span className="flex items-center gap-1">
                          <Phone className="h-3 w-3 shrink-0" />
                          {partner.phone}
                        </span>
                      )}
                      {partner.email && (
                        <span className="flex items-center gap-1">
                          <Mail className="h-3 w-3 shrink-0" />
                          {partner.email}
                        </span>
                      )}
                      {partner.website && (
                        <span className="flex items-center gap-1">
                          <Globe className="h-3 w-3 shrink-0" />
                          {partner.website.replace(/^https?:\/\//, '')}
                        </span>
                      )}
                    </div>
                  </TableCell>
                  <TableCell>
                    <ProvinceCoverageBadges provinces={partner.provinces} isNational={partner.is_national} />
                  </TableCell>
                  <TableCell className="text-center">
                    <Badge variant="secondary">{partner.modules_count}</Badge>
                  </TableCell>
                  <TableCell>
                    <div className="flex justify-end gap-1">
                      <Button
                        variant="ghost"
                        size="icon"
                        aria-label={t('admin.common.edit')}
                        onClick={() => {
                          setEditing(partner)
                          setDialogOpen(true)
                        }}
                      >
                        <Pencil className="h-4 w-4" />
                      </Button>
                      <Button
                        variant="ghost"
                        size="icon"
                        aria-label={t('common.delete')}
                        onClick={() => setDeleteTarget(partner)}
                      >
                        <Trash2 className="h-4 w-4 text-destructive" />
                      </Button>
                    </div>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}

      <PartnerFormDialog open={dialogOpen} partner={editing} onOpenChange={setDialogOpen} />

      <ConfirmDeleteDialog
        open={deleteTarget !== null}
        description={
          deleteTarget && deleteTarget.modules_count > 0
            ? t('admin.partners.deleteConfirmModules', { name: deleteTarget.name, modules: formatNumber(deleteTarget.modules_count, i18n.language) })
            : t('admin.partners.deleteConfirm', { name: deleteTarget?.name ?? '' })
        }
        onClose={() => setDeleteTarget(null)}
        onConfirm={() => (deleteTarget ? deletePartner.mutateAsync(deleteTarget.id) : Promise.resolve())}
      />
    </div>
  )
}
