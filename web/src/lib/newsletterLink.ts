/**
 * What the newsletter's link page says (NewsletterPage): only a token of the
 * wrong length, or the server not knowing it (404, 422), makes a link
 * invalid; a request that failed on the way says so and can be sent again.
 */
export function newsletterLinkState(token: string, failed: boolean, status: number | undefined): 'invalid' | 'failed' | null {
  if (token.length !== 64 || status === 404 || status === 422) return 'invalid'
  return failed ? 'failed' : null
}
