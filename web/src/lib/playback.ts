/**
 * What the video's place says when its address could not be had
 * (VideoPlayer): a session that ended is asked to sign in again, not told the
 * lesson is for enrolled students; a refusal covers the video; any other
 * failure offers to try again, unless a video is already playing (a refresh
 * that failed keeps it).
 */
export function playbackProblem(status: number | undefined, failed: boolean, playing: boolean): 'signed-out' | 'locked' | 'error' | null {
  if (!failed) return null
  if (status === 401) return 'signed-out'
  if (status === 403) return 'locked'
  return playing ? null : 'error'
}
