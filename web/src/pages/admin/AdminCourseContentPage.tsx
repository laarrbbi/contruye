import { useEffect, useState } from 'react'
import { LOCALES, LOCALE_NAMES, type Locale } from '@/i18n/locales'
import { Link, useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { useFieldArray, useForm } from 'react-hook-form'
import {
  DndContext,
  KeyboardSensor,
  PointerSensor,
  closestCenter,
  useSensor,
  useSensors,
  type DragEndEvent,
} from '@dnd-kit/core'
import {
  SortableContext,
  arrayMove,
  sortableKeyboardCoordinates,
  useSortable,
  verticalListSortingStrategy,
} from '@dnd-kit/sortable'
import { CSS } from '@dnd-kit/utilities'
import { ArrowLeft, GripVertical, Handshake, Paperclip, Pencil, Plus, Trash2, Video } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Badge } from '@/components/ui/badge'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { Card, CardContent, CardHeader } from '@/components/ui/card'
import { Separator } from '@/components/ui/separator'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { durationMinutesShown, lessonDurationSeconds } from '@/lib/forms'
import { cn, formatDuration } from '@/lib/utils'
import {
  useAdminCourse,
  useCreateLesson,
  useCreateModule,
  useDeleteLesson,
  useDeleteModule,
  useReorderLessons,
  useReorderModules,
  useUpdateLesson,
  useUpdateModule,
  type AdminLesson,
  type AdminModule,
  type LessonPayload,
} from '@/api/admin'
import { apiErrorMessage } from '@/api/orders'
import { useDiscardGuard } from '@/hooks/useDiscardGuard'
import { applyServerErrors } from './lib'
import { ConfirmDeleteDialog } from './ConfirmDeleteDialog'
import { ModulePartnersDialog } from './ModulePartnersDialog'
import { LanguageTabs, READ_ONLY_FIELD } from './LanguageTabs'
import { AUTHORED, localizedKeys, localizedPayload, localizedValues, textIn } from './languages'

// ---------------------------------------------------------------------------
// Module form dialog
// ---------------------------------------------------------------------------

type ModuleFormValues = Record<`title_${Locale}`, string>

function ModuleFormDialog({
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
  const createModule = useCreateModule(courseId)
  const updateModule = useUpdateModule(courseId)
  const [genericError, setGenericError] = useState<string | null>(null)

  const {
    register,
    handleSubmit,
    reset,
    setError,
    watch,
    formState: { errors, isDirty },
  } = useForm<ModuleFormValues>({ defaultValues: localizedValues('title', null) })
  const values = watch()

  useEffect(() => {
    if (open) {
      reset(localizedValues('title', module))
      setGenericError(null)
    }
  }, [open, module, reset])

  const isPending = createModule.isPending || updateModule.isPending
  const { requestClose, prompt } = useDiscardGuard(isDirty, () => onOpenChange(false))

  const onSubmit = (values: ModuleFormValues) => {
    setGenericError(null)
    // Empty means 'not translated yet', which is null — not an empty string
    // that would defeat the Spanish fallback.
    const payload = {
      ...localizedPayload('title', values, module?.locales_from_files),
      title_es: values.title_es.trim(),
    }
    const options = {
      onSuccess: () => onOpenChange(false),
      onError: (error: unknown) => {
        setGenericError(applyServerErrors(error, setError, t('common.error'), undefined, localizedKeys('title')))
      },
    }
    if (module) {
      updateModule.mutate({ id: module.id, ...payload }, options)
    } else {
      createModule.mutate(payload, options)
    }
  }

  return (
    <Dialog open={open} onOpenChange={(next) => !next && !isPending && requestClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{module ? t('admin.content.editModule') : t('admin.content.addModule')}</DialogTitle>
          <DialogDescription>{t('admin.content.moduleFormSubtitle')}</DialogDescription>
        </DialogHeader>
        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
          <LanguageTabs
            files={module?.locales_from_files}
            filled={(locale) => Boolean(values[`title_${locale}`])}
            invalid={(locale) => Boolean(errors[`title_${locale}`])}
          >
            {({ locale, dir, readOnly }) => (
              <div className="space-y-2">
                <Label htmlFor={`module-title-${locale}`}>{t('admin.courses.form.title')}</Label>
                <Input
                  id={`module-title-${locale}`}
                  lang={locale}
                  dir={dir}
                  maxLength={255}
                  readOnly={readOnly}
                  className={readOnly ? READ_ONLY_FIELD : undefined}
                  {...register(`title_${locale}`, locale === AUTHORED ? { required: t('validation.required') } : {})}
                />
                {errors[`title_${locale}`] && (
                  <p className="text-sm text-destructive">{errors[`title_${locale}`]?.message}</p>
                )}
              </div>
            )}
          </LanguageTabs>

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

// ---------------------------------------------------------------------------
// Lesson form dialog
// ---------------------------------------------------------------------------

/** The server's name for a field the form shows under another. */
const LESSON_FIELD_MAP = { duration_seconds: 'duration_minutes' } as const

/** The fields that show their own message: anything else the server says goes at the foot of the dialog. */
const LESSON_FIELDS = [...localizedKeys('title'), ...localizedKeys('content'), 'bunny_video_id', 'duration_minutes']

/** The languages a lesson can have its own video in: all but the authored one (the first, Spanish). */
const VIDEO_LOCALES = LOCALES.filter((l) => l !== LOCALES[0])

type LessonFormValues = Record<`title_${Locale}` | `content_${Locale}`, string> & {
  bunny_video_id: string
  bunny_video_ids: Record<string, string>
  duration_minutes: string
  is_free_preview: boolean
  attachments: { name: string; path: string }[]
}

const emptyLessonValues: LessonFormValues = {
  ...localizedValues('title', null),
  ...localizedValues('content', null),
  bunny_video_id: '',
  bunny_video_ids: {},
  duration_minutes: '',
  is_free_preview: false,
  attachments: [],
}

function lessonToValues(lesson: AdminLesson): LessonFormValues {
  return {
    ...localizedValues('title', lesson),
    ...localizedValues('content', lesson),
    bunny_video_id: lesson.bunny_video_id ?? '',
    bunny_video_ids: Object.fromEntries(VIDEO_LOCALES.map((l) => [l, lesson.bunny_video_ids?.[l] ?? ''])),
    duration_minutes: durationMinutesShown(lesson.duration_seconds),
    is_free_preview: lesson.is_free_preview,
    attachments: (lesson.attachments ?? []).map((a) => ({ name: a.name, path: a.path })),
  }
}

function LessonFormDialog({
  open,
  lesson,
  moduleId,
  courseId,
  onOpenChange,
}: {
  open: boolean
  lesson: AdminLesson | null
  moduleId: number | null
  courseId: number
  onOpenChange: (open: boolean) => void
}) {
  const { t } = useTranslation()
  const createLesson = useCreateLesson(courseId)
  const updateLesson = useUpdateLesson(courseId)
  const [genericError, setGenericError] = useState<string | null>(null)

  const {
    register,
    handleSubmit,
    reset,
    control,
    setError,
    setValue,
    watch,
    formState: { errors, isDirty },
  } = useForm<LessonFormValues>({ defaultValues: emptyLessonValues })

  const { fields, append, remove } = useFieldArray({ control, name: 'attachments' })
  const values = watch()
  const isFreePreview = values.is_free_preview

  useEffect(() => {
    if (open) {
      reset(lesson ? lessonToValues(lesson) : emptyLessonValues)
      setGenericError(null)
    }
  }, [open, lesson, reset])

  const isPending = createLesson.isPending || updateLesson.isPending
  const { requestClose, prompt } = useDiscardGuard(isDirty, () => onOpenChange(false))

  const onSubmit = (values: LessonFormValues) => {
    setGenericError(null)
    const attachments = values.attachments
      .map((a) => ({ name: a.name.trim(), path: a.path.trim() }))
      .filter((a) => a.name !== '' || a.path !== '')
    const files = lesson?.locales_from_files
    const payload: LessonPayload = {
      ...localizedPayload('title', values, files),
      ...localizedPayload('content', values, files),
      title_es: values.title_es.trim(),
      bunny_video_id: values.bunny_video_id.trim() || null,
      bunny_video_ids: Object.fromEntries(VIDEO_LOCALES.map((l) => [l, (values.bunny_video_ids[l] ?? '').trim()]).filter(([, id]) => id !== '')),
      duration_seconds: lessonDurationSeconds(values.duration_minutes, lesson ? lesson.duration_seconds : undefined),
      is_free_preview: values.is_free_preview,
      attachments: attachments.length > 0 ? attachments : null,
    }
    const options = {
      onSuccess: () => onOpenChange(false),
      onError: (error: unknown) => {
        setGenericError(applyServerErrors(error, setError, t('common.error'), LESSON_FIELD_MAP, LESSON_FIELDS))
      },
    }
    if (lesson) {
      updateLesson.mutate({ id: lesson.id, ...payload }, options)
    } else if (moduleId !== null) {
      createLesson.mutate({ moduleId, ...payload }, options)
    }
  }

  return (
    <Dialog open={open} onOpenChange={(next) => !next && !isPending && requestClose()}>
      <DialogContent className="max-w-xl">
        <DialogHeader>
          <DialogTitle>{lesson ? t('admin.content.editLesson') : t('admin.content.addLesson')}</DialogTitle>
          <DialogDescription>{t('admin.content.lessonFormSubtitle')}</DialogDescription>
        </DialogHeader>
        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
          {/* The title and the written notes shown under the video, in each language. */}
          <LanguageTabs
            files={lesson?.locales_from_files}
            filled={(locale) => Boolean(values[`title_${locale}`] || values[`content_${locale}`])}
            invalid={(locale) => Boolean(errors[`title_${locale}`] || errors[`content_${locale}`])}
          >
            {({ locale, dir, readOnly }) => (
              <>
                <div className="space-y-2">
                  <Label htmlFor={`lesson-title-${locale}`}>{t('admin.courses.form.title')}</Label>
                  <Input
                    id={`lesson-title-${locale}`}
                    lang={locale}
                    dir={dir}
                    maxLength={255}
                    readOnly={readOnly}
                    className={readOnly ? READ_ONLY_FIELD : undefined}
                    {...register(`title_${locale}`, locale === AUTHORED ? { required: t('validation.required') } : {})}
                  />
                  {errors[`title_${locale}`] && (
                    <p className="text-sm text-destructive">{errors[`title_${locale}`]?.message}</p>
                  )}
                </div>
                <div className="space-y-2">
                  <Label htmlFor={`lesson-content-${locale}`}>{t('admin.content.form.lessonContent')}</Label>
                  <Textarea
                    id={`lesson-content-${locale}`}
                    lang={locale}
                    dir={dir}
                    rows={6}
                    maxLength={50000}
                    readOnly={readOnly}
                    className={readOnly ? READ_ONLY_FIELD : undefined}
                    {...register(`content_${locale}`)}
                  />
                  {errors[`content_${locale}`] && (
                    <p className="text-sm text-destructive">{errors[`content_${locale}`]?.message}</p>
                  )}
                </div>
              </>
            )}
          </LanguageTabs>

          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-2">
              <Label htmlFor="lesson-bunny">{t('admin.content.form.bunnyVideoId')}</Label>
              <Input id="lesson-bunny" dir="ltr" {...register('bunny_video_id')} />
              {errors.bunny_video_id && <p className="text-sm text-destructive">{errors.bunny_video_id.message}</p>}
            </div>
            <div className="space-y-2">
              <Label htmlFor="lesson-duration">{t('admin.content.form.durationMinutes')}</Label>
              <Input
                id="lesson-duration"
                type="number"
                min="0"
                step="1"
                dir="ltr"
                {...register('duration_minutes', {
                  validate: (value) =>
                    value.trim() === '' || Number(value) >= 0 || t('admin.form.invalidNumber'),
                })}
              />
              {errors.duration_minutes && (
                <p className="text-sm text-destructive">{errors.duration_minutes.message}</p>
              )}
            </div>
          </div>

          {/* The same lesson's video in the other languages: empty means the Spanish video is played. */}
          <fieldset className="space-y-3 rounded-lg border p-3">
            <legend className="px-1 text-sm font-medium">{t('admin.content.form.videoByLanguage')}</legend>
            <p className="text-xs text-muted-foreground">{t('admin.content.form.videoByLanguageHelp')}</p>
            <div className="grid gap-3 sm:grid-cols-2">
              {VIDEO_LOCALES.map((l) => (
                <div key={l} className="space-y-1">
                  <Label htmlFor={`lesson-bunny-${l}`} className="text-xs">{LOCALE_NAMES[l]}</Label>
                  <Input id={`lesson-bunny-${l}`} dir="ltr" {...register(`bunny_video_ids.${l}` as const)} />
                </div>
              ))}
            </div>
          </fieldset>

          <div className="flex items-center justify-between rounded-md border p-3">
            <Label htmlFor="lesson-free-preview" className="cursor-pointer">
              {t('admin.content.form.freePreview')}
            </Label>
            <Switch
              id="lesson-free-preview"
              checked={isFreePreview}
              onCheckedChange={(checked) => setValue('is_free_preview', checked)}
            />
          </div>

          <Separator />

          <div className="space-y-3">
            <div className="flex items-center justify-between">
              <Label>{t('admin.content.form.attachments')}</Label>
              <Button type="button" variant="outline" size="sm" onClick={() => append({ name: '', path: '' })}>
                <Plus className="h-4 w-4" />
                {t('admin.content.form.addAttachment')}
              </Button>
            </div>
            {fields.length === 0 && (
              <p className="text-sm text-muted-foreground">{t('admin.content.form.noAttachments')}</p>
            )}
            {fields.map((field, index) => (
              <div key={field.id} className="flex items-start gap-2">
                <div className="grid flex-1 gap-2 sm:grid-cols-2">
                  {/* A row needs both or neither: the server refuses a name without its file, and the reverse. */}
                  <div className="space-y-1">
                    <Input
                      aria-label={t('admin.content.form.attachmentName')}
                      placeholder={t('admin.content.form.attachmentName')}
                      maxLength={255}
                      {...register(`attachments.${index}.name`, {
                        validate: (value, values) =>
                          value.trim() !== '' || values.attachments[index]?.path.trim() === '' || t('validation.required'),
                      })}
                    />
                    {errors.attachments?.[index]?.name && (
                      <p className="text-sm text-destructive">{errors.attachments[index]?.name?.message}</p>
                    )}
                  </div>
                  <div className="space-y-1">
                    <Input
                      aria-label={t('admin.content.form.attachmentPath')}
                      placeholder={t('admin.content.form.attachmentPath')}
                      dir="ltr"
                      maxLength={2048}
                      {...register(`attachments.${index}.path`, {
                        validate: (value, values) =>
                          value.trim() !== '' || values.attachments[index]?.name.trim() === '' || t('validation.required'),
                      })}
                    />
                    {errors.attachments?.[index]?.path && (
                      <p className="text-sm text-destructive">{errors.attachments[index]?.path?.message}</p>
                    )}
                  </div>
                </div>
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  aria-label={t('common.delete')}
                  onClick={() => remove(index)}
                >
                  <Trash2 className="h-4 w-4 text-destructive" />
                </Button>
              </div>
            ))}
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

// ---------------------------------------------------------------------------
// Sortable rows / cards
// ---------------------------------------------------------------------------

function SortableLessonRow({
  lesson,
  movable,
  onEdit,
  onDelete,
}: {
  lesson: AdminLesson
  /** False in a module of the instructor's package: its lessons' order is the package's. */
  movable: boolean
  onEdit: () => void
  onDelete: () => void
}) {
  const { t, i18n } = useTranslation()
  const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({
    id: lesson.id,
    disabled: !movable,
  })

  const title = textIn(lesson, 'title', i18n.language)
  const attachmentsCount = lesson.attachments?.length ?? 0

  return (
    <li
      ref={setNodeRef}
      style={{ transform: CSS.Transform.toString(transform), transition }}
      className={cn(
        'flex items-center gap-2 rounded-md border bg-background px-2 py-2',
        isDragging && 'z-10 opacity-70 shadow-md',
      )}
    >
      {movable && (
        <button
          type="button"
          className="relative cursor-grab touch-none rounded p-1 text-muted-foreground before:absolute before:-inset-2 before:content-[''] hover:bg-secondary active:cursor-grabbing"
          aria-label={t('admin.content.dragToReorder')}
          {...attributes}
          {...listeners}
        >
          <GripVertical className="h-4 w-4" />
        </button>
      )}

      <div className="min-w-0 flex-1">
        <p className="line-clamp-2 text-sm font-medium">{title}</p>
        <div className="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
          {/* Under the title, not beside it: on a phone the title kept four letters. */}
          {lesson.is_free_preview && <Badge variant="success">{t('admin.content.freePreviewBadge')}</Badge>}
          {lesson.bunny_video_id && (
            <span className="inline-flex items-center gap-1">
              <Video className="h-3 w-3" />
              <span dir="ltr">{lesson.bunny_video_id}</span>
            </span>
          )}
          {lesson.duration_seconds ? <span>{formatDuration(lesson.duration_seconds, t)}</span> : null}
          {attachmentsCount > 0 && (
            <span className="inline-flex items-center gap-1">
              <Paperclip className="h-3 w-3" />
              {attachmentsCount}
            </span>
          )}
        </div>
      </div>

      <Button variant="ghost" size="icon" className="h-9 w-9 shrink-0" aria-label={t('admin.common.edit')} onClick={onEdit}>
        <Pencil className="h-4 w-4" />
      </Button>
      {/* A lesson of the instructor's package is not deleted here: it comes, and goes, with a package. */}
      {lesson.number === null && (
        <Button
          variant="ghost"
          size="icon"
          className="h-9 w-9 shrink-0"
          aria-label={t('common.delete')}
          onClick={onDelete}
        >
          <Trash2 className="h-4 w-4 text-destructive" />
        </Button>
      )}
    </li>
  )
}

function SortableModuleCard({
  module,
  index,
  movable,
  onEdit,
  onDelete,
  onAddLesson,
  onEditLesson,
  onDeleteLesson,
  onReorderLessons,
  onManagePartners,
}: {
  module: AdminModule
  index: number
  /** False in the instructor's package's course: its modules' order is the package's. */
  movable: boolean
  onEdit: () => void
  onDelete: () => void
  onAddLesson: () => void
  onManagePartners: () => void
  onEditLesson: (lesson: AdminLesson) => void
  onDeleteLesson: (lesson: AdminLesson) => void
  onReorderLessons: (lessonIds: number[]) => void
}) {
  const { t, i18n } = useTranslation()
  const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({
    id: module.id,
    disabled: !movable,
  })
  // A module of the instructor's package: its lessons are the package's, in the package's order.
  const fromPackage = module.number !== null

  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 5 } }),
    useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
  )

  const title = textIn(module, 'title', i18n.language)

  // Admin-only editorial signal: how many passages of this module still await
  // a notary / jurist sign-off. Students never see this.
  const pendingValidation =
    (module.description_needs_validation ? 1 : 0) +
    (module.blocks ?? []).filter((b) => b.needs_validation).length +
    module.lessons.reduce(
      (total, lesson) => total + (lesson.key_points ?? []).filter((p) => p.needs_validation).length,
      0,
    )

  const handleLessonDragEnd = (event: DragEndEvent) => {
    const { active, over } = event
    if (!over || active.id === over.id) return
    const ids = module.lessons.map((l) => l.id)
    const oldIndex = ids.indexOf(Number(active.id))
    const newIndex = ids.indexOf(Number(over.id))
    if (oldIndex < 0 || newIndex < 0) return
    onReorderLessons(arrayMove(ids, oldIndex, newIndex))
  }

  return (
    <Card
      ref={setNodeRef}
      style={{ transform: CSS.Transform.toString(transform), transition }}
      className={cn(isDragging && 'z-10 opacity-70 shadow-lg')}
    >
      <CardHeader className="flex-row items-center gap-2 space-y-0 p-4">
        {movable && (
          <button
            type="button"
            className="relative cursor-grab touch-none rounded p-1 text-muted-foreground before:absolute before:-inset-2 before:content-[''] hover:bg-secondary active:cursor-grabbing"
            aria-label={t('admin.content.dragToReorder')}
            {...attributes}
            {...listeners}
          >
            <GripVertical className="h-5 w-5" />
          </button>
        )}
        <div className="min-w-0 flex-1">
          <h2 className="line-clamp-2 font-semibold">
            <span className="text-muted-foreground">{index + 1}.</span> {title}
          </h2>
          {/* div, not p: the A VALIDER Badge renders a div and cannot nest in a <p>. */}
          <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
            {t('admin.content.lessonsCount', { count: module.lessons.length })}
            {(module.partners?.length ?? 0) > 0 &&
              ` · ${t('admin.content.partners.count', { count: module.partners?.length ?? 0 })}`}
            {pendingValidation > 0 && (
              <Badge variant="warning" className="uppercase">
                {t('admin.content.needsValidation', { count: pendingValidation })}
              </Badge>
            )}
          </div>
        </div>
        <Button variant="ghost" size="icon" aria-label={t('admin.common.edit')} onClick={onEdit}>
          <Pencil className="h-4 w-4" />
        </Button>
        {!fromPackage && (
          <Button variant="ghost" size="icon" aria-label={t('common.delete')} onClick={onDelete}>
            <Trash2 className="h-4 w-4 text-destructive" />
          </Button>
        )}
      </CardHeader>
      <CardContent className="p-4 pt-0">
        {module.lessons.length === 0 ? (
          <p className="rounded-md border border-dashed py-4 text-center text-sm text-muted-foreground">
            {t('admin.content.noLessons')}
          </p>
        ) : (
          <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={handleLessonDragEnd}>
            <SortableContext items={module.lessons.map((l) => l.id)} strategy={verticalListSortingStrategy}>
              <ul className="space-y-2">
                {module.lessons.map((lesson) => (
                  <SortableLessonRow
                    key={lesson.id}
                    lesson={lesson}
                    movable={!fromPackage}
                    onEdit={() => onEditLesson(lesson)}
                    onDelete={() => onDeleteLesson(lesson)}
                  />
                ))}
              </ul>
            </SortableContext>
          </DndContext>
        )}
        <div className="mt-3 flex flex-wrap gap-2">
          {!fromPackage && (
            <Button variant="outline" size="sm" onClick={onAddLesson}>
              <Plus className="h-4 w-4" />
              {t('admin.content.addLesson')}
            </Button>
          )}
          <Button variant="outline" size="sm" onClick={onManagePartners}>
            <Handshake className="h-4 w-4" />
            {t('admin.content.partners.manage')}
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}

// ---------------------------------------------------------------------------
// Page
// ---------------------------------------------------------------------------

export function AdminCourseContentPage() {
  const { t, i18n } = useTranslation()
  const { id } = useParams()
  const courseId = Number(id)

  const { data: course, isLoading, isError } = useAdminCourse(courseId)
  const reorderModules = useReorderModules(courseId)
  const reorderLessons = useReorderLessons(courseId)
  const deleteModule = useDeleteModule(courseId)
  const deleteLesson = useDeleteLesson(courseId)

  const [moduleDialog, setModuleDialog] = useState<{ open: boolean; module: AdminModule | null }>({
    open: false,
    module: null,
  })
  const [partnersDialog, setPartnersDialog] = useState<{ open: boolean; module: AdminModule | null }>({
    open: false,
    module: null,
  })
  const [lessonDialog, setLessonDialog] = useState<{
    open: boolean
    moduleId: number | null
    lesson: AdminLesson | null
  }>({ open: false, moduleId: null, lesson: null })
  const [moduleToDelete, setModuleToDelete] = useState<AdminModule | null>(null)
  const [lessonToDelete, setLessonToDelete] = useState<AdminLesson | null>(null)
  // What the server answered when it refused a reorder: the list goes back, and says why.
  const [reorderError, setReorderError] = useState<string | null>(null)
  const refusal = (error: unknown) => apiErrorMessage(error) ?? t('common.error')

  const moduleSensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 5 } }),
    useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
  )

  const handleModuleDragEnd = (event: DragEndEvent) => {
    const { active, over } = event
    if (!over || active.id === over.id || !course) return
    const ids = course.modules.map((m) => m.id)
    const oldIndex = ids.indexOf(Number(active.id))
    const newIndex = ids.indexOf(Number(over.id))
    if (oldIndex < 0 || newIndex < 0) return
    setReorderError(null)
    reorderModules.mutate(arrayMove(ids, oldIndex, newIndex), {
      onError: (error) => setReorderError(refusal(error)),
    })
  }

  if (isLoading) {
    return <p className="py-12 text-center text-muted-foreground">{t('common.loading')}</p>
  }

  if (isError || !course) {
    return <p className="py-12 text-center text-destructive">{t('common.error')}</p>
  }

  const courseTitle = textIn(course, 'title', i18n.language)

  return (
    <div className="space-y-6">
      <div>
        <Button variant="ghost" size="sm" asChild className="-ms-2 mb-2 text-muted-foreground">
          <Link to="/admin/courses">
            <ArrowLeft className="h-4 w-4 rtl:rotate-180" />
            {t('admin.content.back')}
          </Link>
        </Button>
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div className="flex items-center gap-3">
            <h1 className="text-2xl font-bold">{courseTitle}</h1>
            <Badge variant={course.status === 'published' ? 'success' : 'secondary'}>
              {t(`admin.courses.status.${course.status}`)}
            </Badge>
          </div>
          {!course.from_package && (
            <Button onClick={() => setModuleDialog({ open: true, module: null })}>
              <Plus className="h-4 w-4" />
              {t('admin.content.addModule')}
            </Button>
          )}
        </div>
        <p className="mt-1 text-sm text-muted-foreground">
          {t(course.from_package ? 'admin.content.packageSubtitle' : 'admin.content.subtitle')}
        </p>
        {reorderError && (
          <p role="alert" className="mt-2 text-sm text-destructive">
            {reorderError}
          </p>
        )}
      </div>

      {course.modules.length === 0 ? (
        <div className="rounded-lg border border-dashed py-16 text-center text-muted-foreground">
          <p>{t('admin.content.noModules')}</p>
          {!course.from_package && (
            <Button
              variant="outline"
              className="mt-4"
              onClick={() => setModuleDialog({ open: true, module: null })}
            >
              <Plus className="h-4 w-4" />
              {t('admin.content.addModule')}
            </Button>
          )}
        </div>
      ) : (
        <DndContext sensors={moduleSensors} collisionDetection={closestCenter} onDragEnd={handleModuleDragEnd}>
          <SortableContext items={course.modules.map((m) => m.id)} strategy={verticalListSortingStrategy}>
            <div className="space-y-4">
              {course.modules.map((module, index) => (
                <SortableModuleCard
                  key={module.id}
                  module={module}
                  index={index}
                  movable={!course.from_package}
                  onEdit={() => setModuleDialog({ open: true, module })}
                  onDelete={() => setModuleToDelete(module)}
                  onAddLesson={() => setLessonDialog({ open: true, moduleId: module.id, lesson: null })}
                  onEditLesson={(lesson) => setLessonDialog({ open: true, moduleId: module.id, lesson })}
                  onDeleteLesson={(lesson) => setLessonToDelete(lesson)}
                  onReorderLessons={(lessonIds) => {
                    setReorderError(null)
                    reorderLessons.mutate(
                      { moduleId: module.id, lessonIds },
                      { onError: (error) => setReorderError(refusal(error)) },
                    )
                  }}
                  onManagePartners={() => setPartnersDialog({ open: true, module })}
                />
              ))}
            </div>
          </SortableContext>
        </DndContext>
      )}

      <ModulePartnersDialog
        open={partnersDialog.open}
        module={partnersDialog.module}
        courseId={courseId}
        onOpenChange={(open) => setPartnersDialog((state) => ({ ...state, open }))}
      />

      <ModuleFormDialog
        open={moduleDialog.open}
        module={moduleDialog.module}
        courseId={courseId}
        onOpenChange={(open) => setModuleDialog((state) => ({ ...state, open }))}
      />

      <LessonFormDialog
        open={lessonDialog.open}
        lesson={lessonDialog.lesson}
        moduleId={lessonDialog.moduleId}
        courseId={courseId}
        onOpenChange={(open) => setLessonDialog((state) => ({ ...state, open }))}
      />

      <ConfirmDeleteDialog
        open={moduleToDelete !== null}
        description={t('admin.content.deleteModuleConfirm', {
          title: textIn(moduleToDelete, 'title', i18n.language),
        })}
        onClose={() => setModuleToDelete(null)}
        onConfirm={() => (moduleToDelete ? deleteModule.mutateAsync(moduleToDelete.id) : Promise.resolve())}
      />

      <ConfirmDeleteDialog
        open={lessonToDelete !== null}
        description={t('admin.content.deleteLessonConfirm', {
          title: textIn(lessonToDelete, 'title', i18n.language),
        })}
        onClose={() => setLessonToDelete(null)}
        onConfirm={() => (lessonToDelete ? deleteLesson.mutateAsync(lessonToDelete.id) : Promise.resolve())}
      />
    </div>
  )
}
