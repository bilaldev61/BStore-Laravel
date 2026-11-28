import { api } from '../../lib/api/client'
import type { ApiItem, Payment, PaymentStartResponse } from '../../types/api'

/** Creates a fresh payment attempt for the order and returns the gateway URL. */
export const startPayment = (orderId: number) =>
  api<PaymentStartResponse>(`/orders/${orderId}/pay`, { method: 'POST' })

/** Asks the gateway for the payment result and confirms the order when it succeeded. */
export const verifyPayment = (paymentId: number) =>
  api<ApiItem<Payment>>(`/payments/${paymentId}/verify`, { method: 'POST' })

export const PAYMENT_STATUS_LABELS: Record<string, string> = {
  pending: 'Awaiting payment',
  paid: 'Paid',
  failed: 'Failed',
  refunded: 'Refunded',
  partially_refunded: 'Partially refunded',
}

export const paymentStatusLabel = (status: string) => PAYMENT_STATUS_LABELS[status] ?? status
