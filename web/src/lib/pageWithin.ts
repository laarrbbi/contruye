/**
 * The page a list shows: the one asked for, or its last page once its pages
 * have shrunk below it (the last rows approved, hidden or filtered away). An
 * empty list has no pages, and shows its first.
 */
export function pageWithin(page: number, lastPage: number | undefined): number {
  if (lastPage === undefined) return page
  const last = Math.max(1, lastPage)
  return page > last ? last : page
}
