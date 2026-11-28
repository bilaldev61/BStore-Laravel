import { api } from '../../lib/api/client'
import type { Address, AddressInput, ApiItem, ApiList, Order } from '../../types/api'

export const fetchOrders = (signal?: AbortSignal, page = 1) => api<ApiList<Order>>('/orders', { signal, query: { page } })

export const fetchOrder = (id: number, signal?: AbortSignal) =>
  api<ApiItem<Order>>(`/orders/${id}`, { signal })

/** The order is built from the cart on the server; only the address is sent. */
export const placeOrder = (address: { address_id: number } | { address: AddressInput }) =>
  api<ApiItem<Order>>('/orders', { method: 'POST', body: address })

/** Buyer raises a cancellation request; an admin approves or rejects it. */
export const cancelOrder = (id: number, reason?: string) =>
  api<ApiItem<Order>>(`/orders/${id}/cancel`, { method: 'POST', body: { reason } })

export const fetchAddresses = (signal?: AbortSignal) => api<ApiList<Address>>('/addresses', { signal })

export const createAddress = (input: AddressInput) =>
  api<ApiItem<Address>>('/addresses', { method: 'POST', body: input })

export const updateAddress = (id: number, input: AddressInput) =>
  api<ApiItem<Address>>(`/addresses/${id}`, { method: 'PUT', body: input })

export const deleteAddress = (id: number) => api<void>(`/addresses/${id}`, { method: 'DELETE' })
