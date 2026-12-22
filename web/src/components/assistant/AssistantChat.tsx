import { useEffect, useLayoutEffect, useRef, useState, type FormEvent, type KeyboardEvent } from 'react'
import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { useQueryClient } from '@tanstack/react-query'
import { ArrowUp, Plus, Trash2 } from 'lucide-react'
import {
  fetchEarlierMessages,
  useAskAssistant,
  useAssistantConversation,
  useAssistantConversations,
  useDeleteAssistantConversation,
  type AssistantConversationPage,
  type AssistantMessage,
  type AssistantStatus,
} from '@/api/assistant'
import { LoadFailed } from '@/components/LoadFailed'
import { MarkdownContent } from '@/components/MarkdownContent'
import { ProtectedArea } from '@/components/protection/ProtectedArea'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { cn, intlLocale } from '@/lib/utils'
import { BUSINESS_TIMEZONE } from '@/lib/businessDate'
import { serverMessage } from '@/lib/refusal'
import { afterAnswer, belongsHere, failed, opened, restoreDraft, type Failure, type Pending } from '@/lib/assistantChat'

const SUGGESTIONS = ['one', 'two', 'three'] as const

/**
 * The conversation with Nicolás: the student's conversations on one side,
 * the thread and the box to ask on the other. Answers come rendered from the
 * server (Markdown without raw HTML, the reader's fingerprint in it) and are
 * shown inside a ProtectedArea, like the lesson they quote; each one lists
 * the pieces of the course it cites, linked to the lesson. A long
 * conversation comes a page at a time, the latest first; the earlier ones
 * are added above on request, without moving what the reader is looking at.
 * A question belongs to the conversation it was asked in: while it waits, its
 * answer and its failure are shown there, and a reader who opened another
 * conversation meanwhile is left where they are.
 */
export function AssistantChat({ status }: { status: AssistantStatus }) {
  const { t, i18n } = useTranslation()
  const [conversationId, setConversationId] = useState<number | null>(null)
  const [draft, setDraft] = useState('')
  const [pending, setPending] = useState<Pending | null>(null)
  const [failure, setFailure] = useState<Failure | null>(null)
  const [deleteFailure, setDeleteFailure] = useState<{ in: number; message: string } | null>(null)
  const [confirmDelete, setConfirmDelete] = useState(false)
  const [earlier, setEarlier] = useState<'idle' | 'loading' | 'failed'>('idle')
  const queryClient = useQueryClient()
  const conversations = useAssistantConversations(true)
  const conversation = useAssistantConversation(conversationId)
  const ask = useAskAssistant()
  const remove = useDeleteAssistantConversation()
  const thread = useRef<HTMLDivElement>(null)
  const input = useRef<HTMLTextAreaElement>(null)
  const shown = useRef<number | null>(null)
  const heightBefore = useRef<number | null>(null)

  const messages: AssistantMessage[] = conversationId === null ? [] : (conversation.data?.messages ?? [])
  const max = status.max_question_chars ?? 2000
  const latest = messages[messages.length - 1]?.id
  const waiting = belongsHere(pending, conversationId) ? pending.question : null
  const error = belongsHere(failure, conversationId) ? failure.message : null

  useEffect(() => {
    shown.current = conversationId
    setEarlier('idle')
  }, [conversationId])

  // The latest message in view, inside the thread (the page itself does not jump); not when earlier ones arrive above.
  useEffect(() => {
    const element = thread.current
    if (element) element.scrollTop = element.scrollHeight
  }, [latest, waiting])

  // Earlier messages added above: what the reader was looking at stays where it was.
  useLayoutEffect(() => {
    const element = thread.current
    if (element && heightBefore.current !== null) {
      element.scrollTop += element.scrollHeight - heightBefore.current
      heightBefore.current = null
    }
  }, [messages.length])

  const loadEarlier = async () => {
    const id = conversationId
    const oldest = messages[0]?.id
    if (id === null || oldest === undefined || earlier === 'loading') return
    setEarlier('loading')
    try {
      const page = await fetchEarlierMessages(id, oldest)
      if (shown.current !== id) return
      heightBefore.current = thread.current?.scrollHeight ?? null
      queryClient.setQueryData(['assistant-conversation', id], (old: AssistantConversationPage | undefined) =>
        old ? { ...old, messages: [...page.messages, ...old.messages], has_earlier: page.has_earlier } : old,
      )
      setEarlier('idle')
    } catch {
      if (shown.current === id) setEarlier('failed')
    }
  }

  const send = (text: string) => {
    const question = text.trim()
    if (!question || ask.isPending || question.length > max) return
    const asked = conversationId
    setPending({ question, in: asked })
    setFailure(null)
    setDraft('')
    ask.mutate(
      { question, conversation_id: asked },
      {
        // The answer opens where it was asked (a new conversation, once it has one); a reader who
        // went to another conversation meanwhile stays there, and finds it in the list.
        onSuccess: (result) => {
          setPending(null)
          setConversationId(afterAnswer(shown.current, asked, result.conversation.id))
        },
        // The question goes back into the box where it was asked: now, or when the reader returns.
        onError: (problem) => {
          const { failure: kept, restore } = failed(shown.current, asked, question, serverMessage(problem) ?? t('assistantChat.error'))
          setPending(null)
          setFailure(kept)
          if (restore !== null) setDraft((current) => restoreDraft(current, restore))
        },
      },
    )
  }

  const open = (id: number | null) => {
    const { failure: kept, restore } = opened(failure, id)
    setConversationId(id)
    setDeleteFailure(null)
    setFailure(kept)
    if (restore !== null) setDraft((current) => restoreDraft(current, restore))
  }

  const removeConversation = () => {
    const id = conversationId
    if (id === null) return
    setDeleteFailure(null)
    remove.mutate(id, {
      onSuccess: () => {
        setFailure((current) => (current?.in === id ? null : current))
        if (shown.current === id) setConversationId(null)
      },
      onError: (problem) => {
        if (shown.current === id) setDeleteFailure({ in: id, message: serverMessage(problem) ?? t('assistantChat.deleteFailed') })
      },
    })
  }

  const onSubmit = (event: FormEvent) => {
    event.preventDefault()
    send(draft)
  }

  // Enter sends, Shift+Enter is a new line (not while an IME is composing).
  const onKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
    if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
      event.preventDefault()
      send(draft)
    }
  }

  const startNew = () => {
    open(null)
    input.current?.focus()
  }

  // The credits renew on the 1st in Madrid: read elsewhere, that instant can fall on the 31st.
  const renews = status.credits ? new Date(status.credits.resets_at).toLocaleDateString(intlLocale(i18n.language), { day: 'numeric', month: 'long', timeZone: BUSINESS_TIMEZONE }) : null

  return (
    <div className="grid gap-4 lg:grid-cols-[16rem_minmax(0,1fr)] lg:gap-6">
      <aside className="min-w-0">
        <Button type="button" variant="outline" className="w-full justify-start" onClick={startNew}>
          <Plus className="h-4 w-4" aria-hidden />
          {t('assistantChat.newConversation')}
        </Button>
        <p className="etiquette mt-6 text-plume/60">{t('assistantChat.conversations')}</p>
        {conversations.isError && !conversations.data ? (
          <LoadFailed error={conversations.error} onRetry={() => void conversations.refetch()} retrying={conversations.isFetching} className="mt-2" />
        ) : conversations.data && conversations.data.length === 0 ? (
          <p className="mt-2 text-sm text-muted-foreground">{t('assistantChat.noConversations')}</p>
        ) : (
          <ul className="mt-2 flex gap-2 overflow-x-auto pb-1 lg:block lg:space-y-1 lg:overflow-visible lg:pb-0">
            {conversations.data?.map((item) => (
              <li key={item.id} className="shrink-0 lg:shrink">
                <button
                  type="button"
                  onClick={() => open(item.id)}
                  aria-current={item.id === conversationId ? 'true' : undefined}
                  className={cn(
                    'min-h-10 w-full max-w-[16rem] truncate rounded-md px-3 py-2 text-start text-sm transition-colors',
                    item.id === conversationId ? 'bg-primary/[0.08] font-medium text-primary' : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                  )}
                >
                  {item.title}
                </button>
              </li>
            ))}
          </ul>
        )}
      </aside>

      <section className="flex min-w-0 flex-col rounded-xl border bg-card" aria-label={status.name}>
        {conversationId !== null && (
          <div className="flex items-center justify-between gap-3 border-b px-4 py-2">
            <p className="truncate text-sm font-medium">{conversation.data?.title}</p>
            <Button
              type="button"
              variant="ghost"
              size="icon"
              onClick={() => setConfirmDelete(true)}
              disabled={waiting !== null}
              aria-label={t('assistantChat.delete')}
              title={t('assistantChat.delete')}
            >
              <Trash2 className="h-4 w-4" aria-hidden />
            </Button>
          </div>
        )}
        {belongsHere(deleteFailure, conversationId) && (
          <p role="alert" className="border-b px-4 py-2 text-sm text-destructive">
            {deleteFailure.message}
          </p>
        )}

        <div ref={thread} className="h-[min(62svh,40rem)] overflow-y-auto overscroll-contain px-4 py-5 sm:px-6" aria-live="polite">
          {conversationId !== null && !conversation.data && waiting === null ? (
            // A conversation on its way, or that did not come: never shown as a new one.
            conversation.isError ? (
              <LoadFailed error={conversation.error} onRetry={() => void conversation.refetch()} retrying={conversation.isFetching} />
            ) : (
              <p className="text-sm text-muted-foreground">{t('assistantChat.loading')}</p>
            )
          ) : messages.length === 0 && waiting === null ? (
            <div className="mx-auto flex h-full max-w-lg flex-col justify-center text-center">
              <h2 className="text-xl font-semibold">{t('assistantChat.emptyTitle')}</h2>
              <p className="mt-2 text-sm text-muted-foreground">{t('assistantChat.emptyLead')}</p>
              <div className="mt-6 grid gap-2">
                {SUGGESTIONS.map((key) => (
                  <button
                    key={key}
                    type="button"
                    onClick={() => send(t(`assistantChat.suggestions.${key}`))}
                    disabled={ask.isPending}
                    className="min-h-10 rounded-lg border px-4 py-2.5 text-start text-sm transition-colors hover:bg-muted active:bg-muted disabled:pointer-events-none disabled:opacity-50"
                  >
                    {t(`assistantChat.suggestions.${key}`)}
                  </button>
                ))}
              </div>
            </div>
          ) : (
            <ProtectedArea className="space-y-6">
              {conversation.data?.has_earlier && (
                <div className="flex flex-col items-center gap-1">
                  <Button type="button" variant="outline" size="sm" className="min-h-10" onClick={loadEarlier} disabled={earlier === 'loading'}>
                    {earlier === 'loading' ? t('assistantChat.loading') : t('assistantChat.earlier')}
                  </Button>
                  {earlier === 'failed' && (
                    <p role="alert" className="text-sm text-destructive">
                      {t('assistantChat.earlierFailed')}
                    </p>
                  )}
                </div>
              )}
              {messages.map((message) => (
                <Message key={message.id} message={message} />
              ))}
              {waiting !== null && (
                <>
                  <Question text={waiting} />
                  <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <span aria-hidden className="h-2 w-2 animate-pulse rounded-full bg-primary motion-reduce:animate-none" />
                    {t('assistantChat.thinking')}
                  </p>
                </>
              )}
            </ProtectedArea>
          )}
        </div>

        <form onSubmit={onSubmit} className="border-t p-3 pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] sm:p-4">
          {error && (
            <p role="alert" className="mb-2 text-sm text-destructive">
              {error}
            </p>
          )}
          {pending !== null && waiting === null && <p className="mb-2 text-sm text-muted-foreground">{t('assistantChat.answeringElsewhere')}</p>}
          <div className="flex items-end gap-2">
            <textarea
              ref={input}
              value={draft}
              onChange={(event) => setDraft(event.target.value)}
              onKeyDown={onKeyDown}
              rows={2}
              maxLength={max}
              enterKeyHint="send"
              placeholder={t('assistantChat.placeholder')}
              aria-label={t('assistantChat.placeholder')}
              className="min-h-[3rem] w-full resize-none rounded-lg border border-input bg-background px-3 py-2.5 text-base leading-snug placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:text-sm"
            />
            <Button type="submit" size="icon" className="h-11 w-11 shrink-0 rounded-full" disabled={!draft.trim() || ask.isPending} aria-label={t('assistantChat.send')}>
              <ArrowUp className="h-5 w-5" aria-hidden />
            </Button>
          </div>
          <div className="mt-2 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 text-xs text-muted-foreground">
            {status.credits && (
              <p>
                <span className="font-medium tabular-nums text-foreground">{t('assistantChat.credits', { count: status.credits.balance })}</span>
                {renews && <> · {t('assistantChat.renews', { date: renews })}</>}
                {' · '}
                {t('assistantChat.cost', { small: status.credits.small, medium: status.credits.medium ?? status.credits.small, large: status.credits.large ?? status.credits.medium ?? status.credits.small })}
              </p>
            )}
            {draft.length > max * 0.8 && (
              <p className="tabular-nums">
                {draft.length}/{max}
              </p>
            )}
          </div>
          <p className="mt-1 text-xs text-muted-foreground">{t('assistantChat.disclaimer')}</p>
        </form>
      </section>

      <AlertDialog open={confirmDelete} onOpenChange={setConfirmDelete}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{t('assistantChat.deleteConfirm')}</AlertDialogTitle>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>{t('assistantChat.cancel')}</AlertDialogCancel>
            <AlertDialogAction onClick={removeConversation}>
              {t('assistantChat.delete')}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  )
}

function Question({ text }: { text: string }) {
  const { t } = useTranslation()
  return (
    <div className="flex justify-end">
      <p className="allow-select max-w-[85%] whitespace-pre-wrap rounded-2xl rounded-ee-sm bg-primary/[0.07] px-4 py-2.5 text-[0.9375rem] leading-relaxed">
        <span className="sr-only">{t('assistantChat.you')}: </span>
        {text}
      </p>
    </div>
  )
}

function Message({ message }: { message: AssistantMessage }) {
  const { t, i18n } = useTranslation()
  if (message.role === 'user') return <Question text={message.content} />

  return (
    <article className="max-w-[46rem]">
      {message.html ? (
        <MarkdownContent html={message.html} lang={i18n.language} className="text-[0.9375rem]" />
      ) : (
        <p className="whitespace-pre-wrap text-[0.9375rem] leading-relaxed">{message.content}</p>
      )}
      {message.sources.length > 0 && (
        <div className="mt-3">
          <p className="text-xs font-medium text-muted-foreground">{t('assistantChat.sources')}</p>
          <ol className="mt-1 space-y-1 text-sm">
            {message.sources.map((source) => (
              <li key={source.n} className="flex gap-2">
                <span className="tabular-nums text-muted-foreground">[{source.n}]</span>
                {source.path ? (
                  <Link to={source.path} className="text-primary underline-offset-4 hover:underline">
                    {source.title}
                  </Link>
                ) : (
                  <span>{source.title}</span>
                )}
              </li>
            ))}
          </ol>
        </div>
      )}
      {message.route === 'cache' && <p className="mt-2 text-xs text-muted-foreground">{t('assistantChat.fromCache')}</p>}
    </article>
  )
}
