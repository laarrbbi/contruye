/** A transfer's receipt as the server takes it: JPEG, PNG or PDF, up to 5 MB. */
export const MAX_RECEIPT_BYTES = 5 * 1024 * 1024
export const ACCEPTED_RECEIPT_TYPES = ['image/jpeg', 'image/png', 'application/pdf']

/** Why a picked file is not sent (ManualPaymentPage), checked before the upload; null when it can go. */
export function receiptProblem(file: { type: string; size: number }): 'type' | 'size' | null {
  if (!ACCEPTED_RECEIPT_TYPES.includes(file.type)) return 'type'
  if (file.size > MAX_RECEIPT_BYTES) return 'size'
  return null
}
