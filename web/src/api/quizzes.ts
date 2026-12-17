import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { isAxiosError } from 'axios'
import { clockOffset } from '@/lib/quiz'
import { api } from './client'

export interface QuizQuestion {
  numero: number
  pregunta: string
  opciones: { letra: string; texto: string }[]
}

export interface QuizAttemptMeta {
  id: number
  started_at: string
  /** Set on timed attempts (the final exam). */
  expires_at: string | null
  submitted_at: string | null
  score: number | null
  total: number
  passed: boolean | null
}

export interface QuizData {
  id: number
  kind: 'module' | 'final'
  module_id: number | null
  title: string
  pass_mark: number
  questions_count: number
  duration_minutes: number | null
  /** The exam's wait between two starts, in hours; null on a module quiz. */
  retry_hours: number | null
  /** The final exam's questions only come with a running attempt. */
  questions: QuizQuestion[] | null
  open_attempt: QuizAttemptMeta | null
  attempts?: QuizAttemptMeta[]
  /** The exam: when a new attempt can start, if not now. */
  next_attempt_at?: string | null
  /** The server's clock when it answered. */
  server_now?: string
  /** Measured here, not sent: the server's clock minus this device's, in ms (lib/quiz `clockOffset`). */
  clock_offset?: number
}

/** A quiz as the server sent it, with how far this device's clock is from the server's. */
async function timed(request: Promise<{ data: { data: QuizData } }>, sentAt: number): Promise<QuizData> {
  const { data } = await request
  return { ...data.data, clock_offset: clockOffset(data.data.server_now, sentAt, Date.now()) }
}

export interface QuizResult extends QuizAttemptMeta {
  /** A module quiz's answers and the right ones. The exam returns a score only. */
  results?: { numero: number; answer: string | null; is_correct: boolean; correct_answer: string }[]
  /** The exam, failed: when it can be taken again. */
  next_attempt_at?: string | null
}

export function useQuiz(quizId: number | undefined) {
  return useQuery<QuizData>({
    queryKey: ['quiz', quizId],
    enabled: quizId !== undefined,
    retry: false,
    // The quiz changes through this page only (start, submit). Reloaded when
    // the connection came back, an exam past its deadline lost its questions
    // from the page while its sheet was still being sent.
    refetchOnReconnect: false,
    queryFn: () => timed(api.get(`/quizzes/${quizId}`), Date.now()),
  })
}

/** Start (or resume) an attempt: the response carries the questions. */
export function useStartQuiz(quizId: number | undefined) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: () => timed(api.post(`/quizzes/${quizId}/attempts`), Date.now()),
    onSuccess: (quiz) => qc.setQueryData(['quiz', quizId], (old: QuizData | undefined) => ({ ...old, ...quiz })),
    // Refused (the exam's wait, or passed already): the page shows why from
    // the quiz. A request that never arrived changed nothing.
    onError: (error) => {
      if (isAxiosError(error) && error.response) qc.invalidateQueries({ queryKey: ['quiz', quizId] })
    },
  })
}

export function useSubmitQuiz(slug: string | undefined, quizId: number | undefined) {
  const qc = useQueryClient()
  const refresh = () => {
    qc.invalidateQueries({ queryKey: ['quiz', quizId] })
    // The sidebar shows the pass badge.
    qc.invalidateQueries({ queryKey: ['learn', slug] })
    // A finished module or the passed exam can open an offer.
    qc.invalidateQueries({ queryKey: ['offers'] })
  }
  return useMutation({
    mutationFn: async ({ attemptId, answers }: { attemptId: number; answers: Record<number, string> }) => {
      const { data } = await api.post(`/quiz-attempts/${attemptId}/submit`, { answers })
      return data.data as QuizResult
    },
    onSuccess: () => {
      // The attempt is closed: off the page at once, so a retake started
      // before the quiz is reloaded opens a new one.
      qc.setQueryData(['quiz', quizId], (old: QuizData | undefined) => (old ? { ...old, open_attempt: null } : old))
      refresh()
    },
    onError: (error) => {
      // The server's state changed: graded already, by another tab or before
      // an answer lost on the way, or closed once the exam's time ran out
      // (409). A sheet that does not match the quiz (422) is read again
      // against the quiz as it is now. A request that failed on the way
      // changed nothing, and reloading the quiz then took a timed-out exam's
      // questions off the page while its sheet was still being sent.
      const status = isAxiosError(error) ? error.response?.status : undefined
      if (status === 409 || status === 422) refresh()
    },
  })
}
