/**
 * Route table, mirrored from frontend/src/App.tsx.
 *
 * Kept as data rather than string literals in specs so a route change shows up as one
 * edit here - and so a spec can never invent a path the SPA does not serve.
 */
export const ROUTES = {
  home: '/',
  products: '/products',
  product: (slug: string) => `/products/${slug}`,
  cart: '/cart',
  wishlist: '/wishlist',
  login: '/login',
  register: '/register',
  about: '/about-us',
  contacts: '/contacts',
  notFound: '/404',
} as const

/** Query helpers for the one listing page, which filters through the URL. */
export const productsUrl = (query: Record<string, string> = {}) => {
  const search = new URLSearchParams(query).toString()
  return search ? `${ROUTES.products}?${search}` : ROUTES.products
}
