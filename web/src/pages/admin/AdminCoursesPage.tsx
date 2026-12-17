import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Controller, useForm } from 'react-hook-form'
import { Layers, MoreHorizontal, Pencil, Plus, Trash2 } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Badge } from '@/components/ui/badge'
import { Textarea } from '@/components/ui/textarea'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { formatNumber, formatPrice } from '@/lib/utils'
import { readWholeEuros } from '@/lib/sheet'
import type { Locale } from '@/i18n/locales'
import {
  useAdminCourses,
  useCreateCourse,
  useDeleteCourse,
  useUpdateCourse,
  type AdminCourse,
  type CoursePayload,
  type CourseStatus,
} from '@/api/admin'
import { useDiscardGuard } from '@/hooks/useDiscardGuard'
import { applyServerErrors, formatDate } from './lib'
import { ConfirmDeleteDialog } from './ConfirmDeleteDialog'
import { LanguageTabs, READ_ONLY_FIELD } from './LanguageTabs'
import { AUTHORED, localizedKeys, localizedPayload, localizedValues, textIn } from './languages'

type CourseFormValues = Record<`title_${Locale}` | `description_${Locale}`, string> & {
  slug: string
  price_eur: string
  status: CourseStatus
}

/** The fields that show their own message: anything else the server says goes at the foot of the dialog. */
const COURSE_FIELDS = [...localizedKeys('title'), ...localizedKeys('description'), 'slug', 'price_eur', 'status']

const emptyValues: CourseFormValues = {
  ...localizedValues('title', null),
  ...localizedValues('description', null),
  slug: '',
  price_eur: '',
  status: 'draft',
}

function courseToValues(course: AdminCourse): CourseFormValues {
  return {
    ...localizedValues('title', course),
    ...localizedValues('description', course),
    slug: course.slug,
    price_eur: String(course.price_eur),
    status: course.status,
  }
}

function CourseFormDialog({
  open,
  course,
  onOpenChange,
}: {
  open: boolean
  course: AdminCourse | null
  onOpenChange: (open: boolean) => void
}) {
  const { t } = useTranslation()
  const createCourse = useCreateCourse()
  const updateCourse = useUpdateCourse()
  const [genericError, setGenericError] = useState<string | null>(null)

  const {
    register,
    handleSubmit,
    control,
    reset,
    setError,
    watch,
    formState: { errors, isDirty },
  } = useForm<CourseFormValues>({ defaultValues: emptyValues })
  const values = watch()

  useEffect(() => {
    if (open) {
      reset(course ? courseToValues(course) : emptyValues)
      setGenericError(null)
    }
  }, [open, course, reset])

  const isPending = createCourse.isPending || updateCourse.isPending
  const { requestClose, prompt } = useDiscardGuard(isDirty, () => onOpenChange(false))

  const onSubmit = (values: CourseFormValues) => {
    setGenericError(null)
    // The field's own check refuses anything else: no price is ever guessed.
    const price = readWholeEuros(values.price_eur)
    if (price === null) return
    const files = course?.locales_from_files
    const payload: CoursePayload = {
      // Blank sends null: that language's visitors then read the Spanish.
      ...localizedPayload('title', values, files),
      ...localizedPayload('description', values, files),
      title_es: values.title_es.trim(),
      price_eur: price,
      status: values.status,
    }
    const slug = values.slug.trim()
    if (slug) payload.slug = slug

    const options = {
      onSuccess: () => onOpenChange(false),
      onError: (error: unknown) => {
        setGenericError(applyServerErrors(error, setError, t('common.error'), undefined, COURSE_FIELDS))
      },
    }

    if (course) {
      updateCourse.mutate({ id: course.id, ...payload }, options)
    } else {
      createCourse.mutate(payload, options)
    }
  }

  const fieldError = (message?: string) =>
    message ? <p className="text-sm text-destructive">{message}</p> : null

  return (
    <Dialog open={open} onOpenChange={(next) => !next && !isPending && requestClose()}>
      <DialogContent className="max-w-xl">
        <DialogHeader>
          <DialogTitle>{course ? t('admin.courses.form.editTitle') : t('admin.courses.form.createTitle')}</DialogTitle>
          <DialogDescription>{t('admin.courses.form.subtitle')}</DialogDescription>
        </DialogHeader>

        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
          <LanguageTabs
            files={course?.locales_from_files}
            filled={(locale) => Boolean(values[`title_${locale}`] || values[`description_${locale}`])}
            invalid={(locale) => Boolean(errors[`title_${locale}`] || errors[`description_${locale}`])}
          >
            {({ locale, dir, readOnly }) => (
              <>
                <div className="space-y-2">
                  <Label htmlFor={`course-title-${locale}`}>{t('admin.courses.form.title')}</Label>
                  <Input
                    id={`course-title-${locale}`}
                    lang={locale}
                    dir={dir}
                    maxLength={255}
                    readOnly={readOnly}
                    className={readOnly ? READ_ONLY_FIELD : undefined}
                    {...register(`title_${locale}`, locale === AUTHORED ? { required: t('validation.required') } : {})}
                  />
                  {fieldError(errors[`title_${locale}`]?.message)}
                </div>
                <div className="space-y-2">
                  <Label htmlFor={`course-description-${locale}`}>{t('admin.courses.form.description')}</Label>
                  <Textarea
                    id={`course-description-${locale}`}
                    lang={locale}
                    dir={dir}
                    rows={4}
                    readOnly={readOnly}
                    className={readOnly ? READ_ONLY_FIELD : undefined}
                    {...register(`description_${locale}`)}
                  />
                  {fieldError(errors[`description_${locale}`]?.message)}
                </div>
              </>
            )}
          </LanguageTabs>

          <div className="space-y-2">
            <Label htmlFor="course-slug">{t('admin.courses.form.slug')}</Label>
            {/* The package's course keeps its address: a package update finds the course by it. */}
            <Input
              id="course-slug"
              dir="ltr"
              placeholder={t('admin.courses.form.slugHint')}
              readOnly={course?.from_package}
              className={course?.from_package ? 'bg-muted text-muted-foreground' : undefined}
              aria-describedby={course?.from_package ? 'course-slug-package' : undefined}
              {...register('slug')}
            />
            {course?.from_package && (
              <p id="course-slug-package" className="text-xs text-muted-foreground">
                {t('admin.courses.form.slugPackage')}
              </p>
            )}
            {fieldError(errors.slug?.message)}
          </div>

          <div className="space-y-2">
            <Label htmlFor="course-price-eur">{t('admin.courses.form.priceEur')}</Label>
            {/* Text, read as it is typed in Spain: a number field took «1.250» for 1,25 and «1,5» for 15. */}
            <Input
              id="course-price-eur"
              inputMode="numeric"
              dir="ltr"
              className="sm:max-w-[50%]"
              {...register('price_eur', {
                required: t('validation.required'),
                validate: (value) => readWholeEuros(value) !== null || t('admin.form.wholeEuros'),
              })}
            />
            {fieldError(errors.price_eur?.message)}
          </div>

          <div className="space-y-2">
            <Label htmlFor="course-status">{t('admin.courses.form.status')}</Label>
            <Controller
              control={control}
              name="status"
              render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="course-status">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="draft">{t('admin.courses.status.draft')}</SelectItem>
                    <SelectItem value="published">{t('admin.courses.status.published')}</SelectItem>
                  </SelectContent>
                </Select>
              )}
            />
            {fieldError(errors.status?.message)}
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

export function AdminCoursesPage() {
  const { t, i18n } = useTranslation()
  const navigate = useNavigate()
  const { data: courses, isLoading, isError } = useAdminCourses()
  const deleteCourse = useDeleteCourse()

  const [dialogOpen, setDialogOpen] = useState(false)
  const [editingCourse, setEditingCourse] = useState<AdminCourse | null>(null)
  const [deleteTarget, setDeleteTarget] = useState<AdminCourse | null>(null)

  const openCreate = () => {
    setEditingCourse(null)
    setDialogOpen(true)
  }

  const openEdit = (course: AdminCourse) => {
    setEditingCourse(course)
    setDialogOpen(true)
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <h1 className="text-2xl font-bold">{t('admin.courses.title')}</h1>
        <Button onClick={openCreate}>
          <Plus className="h-4 w-4" />
          {t('admin.courses.new')}
        </Button>
      </div>

      {isLoading ? (
        <p className="py-12 text-center text-muted-foreground">{t('common.loading')}</p>
      ) : isError ? (
        <p className="py-12 text-center text-destructive">{t('common.error')}</p>
      ) : !courses || courses.length === 0 ? (
        <div className="rounded-lg border border-dashed py-16 text-center text-muted-foreground">
          <p>{t('admin.courses.empty')}</p>
          <Button variant="outline" className="mt-4" onClick={openCreate}>
            <Plus className="h-4 w-4" />
            {t('admin.courses.new')}
          </Button>
        </div>
      ) : (
        <div className="rounded-lg border bg-card">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{t('admin.courses.table.title')}</TableHead>
                <TableHead>{t('admin.courses.table.price')}</TableHead>
                <TableHead>{t('admin.courses.table.status')}</TableHead>
                <TableHead className="text-center">{t('admin.courses.table.modules')}</TableHead>
                <TableHead className="text-center">{t('admin.courses.table.lessons')}</TableHead>
                <TableHead className="text-center">{t('admin.courses.table.enrollments')}</TableHead>
                <TableHead>{t('admin.courses.table.createdAt')}</TableHead>
                <TableHead className="w-12">
                  <span className="sr-only">{t('admin.common.actions')}</span>
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {courses.map((course) => (
                <TableRow
                  key={course.id}
                  className="cursor-pointer"
                  onClick={() => navigate(`/admin/courses/${course.id}/content`)}
                >
                  <TableCell className="font-medium">
                    <div>{textIn(course, 'title', i18n.language)}</div>
                    <div className="text-xs text-muted-foreground">
                      <span dir="ltr">/{course.slug}</span>
                    </div>
                  </TableCell>
                  <TableCell className="whitespace-nowrap">
                    {formatPrice(course.price_eur, 'EUR', i18n.language)}
                  </TableCell>
                  <TableCell>
                    <Badge variant={course.status === 'published' ? 'success' : 'secondary'}>
                      {t(`admin.courses.status.${course.status}`)}
                    </Badge>
                  </TableCell>
                  <TableCell className="text-center">{course.modules_count}</TableCell>
                  <TableCell className="text-center">{course.lessons_count}</TableCell>
                  <TableCell className="text-center">{course.enrollments_count}</TableCell>
                  <TableCell className="whitespace-nowrap text-muted-foreground">
                    {formatDate(course.created_at, i18n.language)}
                  </TableCell>
                  <TableCell onClick={(event) => event.stopPropagation()}>
                    <DropdownMenu>
                      <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="icon" aria-label={t('admin.common.actions')}>
                          <MoreHorizontal className="h-4 w-4" />
                        </Button>
                      </DropdownMenuTrigger>
                      <DropdownMenuContent align="end">
                        <DropdownMenuItem onClick={() => navigate(`/admin/courses/${course.id}/content`)}>
                          <Layers className="h-4 w-4" />
                          {t('admin.courses.manageContent')}
                        </DropdownMenuItem>
                        <DropdownMenuItem onClick={() => openEdit(course)}>
                          <Pencil className="h-4 w-4" />
                          {t('admin.common.edit')}
                        </DropdownMenuItem>
                        {/* The instructor's package's course is unpublished, never deleted. */}
                        {!course.from_package && (
                          <>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                              className="text-destructive focus:text-destructive"
                              onClick={() => setDeleteTarget(course)}
                            >
                              <Trash2 className="h-4 w-4" />
                              {t('common.delete')}
                            </DropdownMenuItem>
                          </>
                        )}
                      </DropdownMenuContent>
                    </DropdownMenu>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}

      <CourseFormDialog open={dialogOpen} course={editingCourse} onOpenChange={setDialogOpen} />

      <ConfirmDeleteDialog
        open={deleteTarget !== null}
        description={t('admin.courses.deleteConfirm', {
          title: textIn(deleteTarget, 'title', i18n.language),
          modules: formatNumber(deleteTarget?.modules_count ?? 0, i18n.language),
          lessons: formatNumber(deleteTarget?.lessons_count ?? 0, i18n.language),
        })}
        onClose={() => setDeleteTarget(null)}
        onConfirm={() => (deleteTarget ? deleteCourse.mutateAsync(deleteTarget.id) : Promise.resolve())}
      />
    </div>
  )
}
