import { useRef, useState, type ReactNode } from 'react'
import * as Popover from '@radix-ui/react-popover'
import { useTranslation } from 'react-i18next'
import { ArrowRight } from 'lucide-react'
import type { CellHelpText } from '@/api/templates'
import { useCourseReferences } from '@/components/course/references'
import { isRtl } from '@/i18n'
import { cn } from '@/lib/utils'

/**
 * The «?» beside a value of a template: what the value is, told to someone
 * who has never built anything, and Nicolás's own figure for it with the
 * lesson that tells it (TemplateHelp on the server). The words are ours; the
 * label they stand beside is the template's, in Spanish, and stays as it is.
 *
 * The professional template has no Nicolás: the example is named for what it
 * is (`exampleTitle`), the lesson is the one that explains the value's block,
 * so its link goes under the explanation (`lessonWith`), and a note the
 * professional left on the cell is shown as his, in his Spanish (`note`).
 *
 * It opens on a click, a tap or Enter, beside its «?», and closes on Escape,
 * on a click outside or on a second click. The card is drawn outside the
 * sheet (a table that scrolls would cut it), so it carries what the sheet
 * gives its contents: the text's own language and direction, and the course's
 * protection.
 */
export function CellHelp({
  label,
  help,
  language,
  exampleTitle,
  lessonWith = 'example',
  note,
}: {
  /** The value's name on the sheet, as the template writes it. */
  label: string
  /** `que` is read paragraph by paragraph where it has more than one line. */
  help: CellHelpText
  /** The language the explanation is in: the reader's, or Spanish while theirs is not complete. */
  language: string
  /** Whose example it is, where it is not Nicolás's. */
  exampleTitle?: string
  /** Where the lesson's link goes: with the example it tells, or under the explanation of a value it explains. */
  lessonWith?: 'example' | 'explanation'
  /** The professional's own note on the value, as he wrote it. */
  note?: string | null
}) {
  const { t, i18n } = useTranslation()
  const openReference = useCourseReferences()
  const [open, setOpen] = useState(false)
  const card = useRef<HTMLDivElement>(null)
  const rtl = isRtl(language)

  const lesson = help.leccion && (
    <p lang={i18n.language} dir={i18n.dir()} className="mt-1.5 text-xs">
      {openReference ? (
        <button
          type="button"
          className="cell-help-lesson relative inline-flex min-h-6 items-center gap-1 rounded-sm font-medium text-or-fonce underline decoration-or/50 underline-offset-2 outline-none hover:decoration-or-fonce focus-visible:ring-2 focus-visible:ring-ring"
          onClick={() => openReference({ lesson: help.leccion ?? undefined }) && setOpen(false)}
        >
          {t('templates.help.lesson', { number: help.leccion })}
          <ArrowRight aria-hidden className={cn('h-3 w-3', isRtl(i18n.language) && 'rotate-180')} />
        </button>
      ) : (
        <span className="text-muted-foreground">{t('templates.help.lesson', { number: help.leccion })}</span>
      )}
    </p>
  )

  return (
    <Popover.Root open={open} onOpenChange={setOpen}>
      <Popover.Trigger
        type="button"
        aria-label={t('templates.help.about', { label })}
        // The page's own control inside a Spanish sheet.
        lang={i18n.language}
        className="cell-help relative ms-1.5 inline-flex h-[1.125rem] w-[1.125rem] shrink-0 cursor-help select-none items-center justify-center rounded-full border border-foreground/25 align-middle font-sans text-[0.6875rem] font-semibold normal-case leading-none tracking-normal text-foreground/60 outline-none transition-[color,background-color,border-color,transform] duration-150 ease-out hover:border-or hover:text-or-fonce focus-visible:ring-2 focus-visible:ring-ring active:scale-90 data-[state=open]:border-or data-[state=open]:bg-or data-[state=open]:text-[#141a22]"
      >
        <span aria-hidden>?</span>
      </Popover.Trigger>
      <Popover.Portal>
        <Popover.Content
          ref={card}
          side="bottom"
          align="start"
          sideOffset={6}
          collisionPadding={12}
          tabIndex={-1}
          lang={language}
          dir={rtl ? 'rtl' : 'ltr'}
          // The card itself takes the focus: its text is read at once, and the lesson's link is one Tab away.
          onOpenAutoFocus={(event) => {
            event.preventDefault()
            card.current?.focus()
          }}
          className="course-protected z-50 max-h-[var(--radix-popover-content-available-height)] w-[min(21rem,calc(100vw-1.5rem))] origin-[var(--radix-popover-content-transform-origin)] overflow-y-auto overscroll-contain rounded-xl border border-foreground/[0.08] bg-white p-4 text-sm font-normal normal-case leading-relaxed tracking-normal text-foreground shadow-[0_16px_40px_-12px_rgb(20_26_34/0.35)] outline-none duration-150 ease-out-strong data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 data-[side=bottom]:slide-in-from-top-1 data-[side=top]:slide-in-from-bottom-1 data-[state=closed]:duration-100"
        >
          <p lang="es" dir="ltr" className={cn('font-medium leading-snug', rtl && 'text-right')}>
            {label}
          </p>
          {help.que.split('\n').map((paragraph, index) => (
            <p key={index} className={cn('text-foreground/80', index === 0 ? 'mt-1.5' : 'mt-1')}>
              {paragraph}
            </p>
          ))}
          {/* The lesson that explains the value; with no example to tell, the lesson stands on its own too. */}
          {(lessonWith === 'explanation' || !help.ejemplo) && lesson}
          {help.ejemplo && (
            <div className="mt-3 rounded-lg bg-or/[0.1] px-3 py-2.5">
              <p lang={i18n.language} dir={i18n.dir()} className="text-xs font-semibold text-or-fonce">
                {exampleTitle ?? t('templates.help.example')}
              </p>
              <p className="mt-1">{help.ejemplo}</p>
              {lessonWith === 'example' && lesson}
            </div>
          )}
          {note && (
            <div className="mt-3 border-s-2 border-or/50 ps-3">
              <p lang={i18n.language} dir={i18n.dir()} className="text-xs font-semibold text-foreground/70">
                {t('financials.help.note')}
              </p>
              {/* His words, in his Spanish, on a page of any language. */}
              <p lang="es" dir="ltr" className={cn('mt-0.5 text-foreground/80', rtl && 'text-right')}>
                {note}
              </p>
            </div>
          )}
          {language !== i18n.language && (
            <p lang={i18n.language} dir={i18n.dir()} className="mt-3 text-xs text-muted-foreground">
              {t('content.inSpanish')}
            </p>
          )}
        </Popover.Content>
      </Popover.Portal>
    </Popover.Root>
  )
}

/**
 * A name with its «?»: the «?» never goes to a line of its own, it keeps the
 * name's last word beside it.
 */
export function WithHelp({ text, children }: { text: string; children: ReactNode }) {
  const cut = text.trimEnd().lastIndexOf(' ')
  if (cut < 0) {
    return (
      <span className="whitespace-nowrap">
        {text}
        {children}
      </span>
    )
  }
  return (
    <>
      {text.slice(0, cut + 1)}
      <span className="whitespace-nowrap">
        {text.slice(cut + 1)}
        {children}
      </span>
    </>
  )
}
