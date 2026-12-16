import { useRef, useState, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'

/**
 * Keeps what was typed in a dialog from being lost by a slip: a click outside
 * it, Escape, its close button or «Cancelar» closed a news piece or a lesson
 * with no word, and the text was gone. With changes not saved, `requestClose`
 * asks «¿Cerrar sin guardar?» first; with none it closes at once.
 *
 * Route every close of the dialog through `requestClose` (its `onOpenChange`
 * and its cancel button), except the one after a save, and render `prompt`
 * inside the dialog's content, where Radix counts it as part of the dialog.
 * `dirty` can be a function, read when the close is asked for: a form that
 * lives in a child component tells its parent through a ref, never a render
 * late.
 */
export function useDiscardGuard(
  dirty: boolean | (() => boolean),
  close: () => void,
): { requestClose: () => void; prompt: ReactNode } {
  const { t } = useTranslation()
  const [asking, setAsking] = useState(false)
  // The field the person was typing in, to go back to with «Seguir editando».
  const typingIn = useRef<HTMLElement | null>(null)

  const requestClose = () => {
    if (!(typeof dirty === 'function' ? dirty() : dirty)) {
      close()
      return
    }
    typingIn.current = document.activeElement instanceof HTMLElement ? document.activeElement : null
    setAsking(true)
  }

  const prompt = (
    <AlertDialog open={asking} onOpenChange={setAsking}>
      <AlertDialogContent
        onCloseAutoFocus={(event) => {
          event.preventDefault()
          typingIn.current?.focus()
          typingIn.current = null
        }}
      >
        <AlertDialogHeader>
          <AlertDialogTitle>{t('common.discard.title')}</AlertDialogTitle>
          <AlertDialogDescription>{t('common.discard.body')}</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>{t('common.discard.keep')}</AlertDialogCancel>
          <AlertDialogAction
            className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
            onClick={() => {
              typingIn.current = null
              setAsking(false)
              close()
            }}
          >
            {t('common.discard.confirm')}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  )

  return { requestClose, prompt }
}
