import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { useUser } from '@/api/auth'
import { PageLoadFailed } from '@/components/LoadFailed'

export function ProtectedRoute({ requireAdmin = false }: { requireAdmin?: boolean }) {
  const { data: user, isLoading, isError, error, refetch, isFetching } = useUser()
  const location = useLocation()
  const { t } = useTranslation()

  if (isLoading) {
    // Deliberately renders no visible placeholder. This guard resolves the
    // session, not the page — showing a centred line here means every
    // protected page flashes it and then swaps to its own skeleton, which is
    // the jump the skeletons exist to remove. Screen readers still hear it.
    return (
      <span role="status" aria-live="polite" className="sr-only">
        {t('common.loading')}
      </span>
    )
  }

  // The session could not be checked (offline, a fault): not "signed out".
  // Sent to the sign-in page, a signed-in student was asked for a password
  // they did not need (C102).
  if (user === undefined && isError) {
    return <PageLoadFailed error={error} onRetry={() => void refetch()} retrying={isFetching} />
  }

  if (!user) {
    // Back to the same place after signing in, with its query: the step of
    // the 3D town (?paso=), a filter.
    return <Navigate to="/login" state={{ from: location.pathname + location.search }} replace />
  }

  if (requireAdmin && user.role !== 'admin') {
    return <Navigate to="/dashboard" replace />
  }

  return <Outlet />
}
