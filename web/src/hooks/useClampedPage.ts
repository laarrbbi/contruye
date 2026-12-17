import { useEffect } from 'react'
import { pageWithin } from '@/lib/pageWithin'

/**
 * A list's page, brought back within its pages when they shrink: the last
 * rows of the last page approved, hidden or filtered away. Otherwise the list
 * reads as empty, and loses its pager, while earlier pages still hold rows.
 */
export function useClampedPage(page: number, setPage: (page: number) => void, lastPage: number | undefined) {
  useEffect(() => {
    const within = pageWithin(page, lastPage)
    if (within !== page) setPage(within)
  }, [page, lastPage, setPage])
}
