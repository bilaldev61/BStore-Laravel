import type { Category } from '../../types/api'

export type Crumb = { label: string; to?: string }

/** Depth-first search for the root→leaf chain that ends at `slug`. */
function findPath(nodes: Category[], slug: string, trail: Category[] = []): Category[] | null {
  for (const node of nodes) {
    const next = [...trail, node]
    if (node.slug === slug) return next
    if (node.children?.length) {
      const found = findPath(node.children, slug, next)
      if (found) return found
    }
  }
  return null
}

/** Locate a single category node anywhere in the nested tree. */
export function findCategory(nodes: Category[], slug: string): Category | null {
  const path = findPath(nodes, slug)
  return path ? path[path.length - 1] : null
}

/** Humanise a slug when the tree has not loaded yet (e.g. "mirrorless-cameras"). */
export function prettySlug(slug: string): string {
  return slug.replace(/[-_]+/g, ' ').replace(/\b\w/g, (char) => char.toUpperCase())
}

/** The category chain (root first, leaf last) for a selected category slug. */
export function categoryCrumbs(categories: Category[], categorySlug: string): Crumb[] {
  const path = findPath(categories, categorySlug)
  if (!path) {
    return [{ label: prettySlug(categorySlug), to: `/products?category=${categorySlug}` }]
  }
  return path.map((node) => ({ label: node.name, to: `/products?category=${node.slug}` }))
}

export type CrumbSource = {
  categories: Category[]
  categorySlug?: string
  brandSlug?: string
  brandName?: string
  trailing?: string
}

/** Builds Home → category chain → brand → trailing (e.g. product name). */
export function buildCrumbs({ categories, categorySlug, brandSlug, brandName, trailing }: CrumbSource): Crumb[] {
  const crumbs: Crumb[] = [{ label: 'Home', to: '/' }]
  if (categorySlug) crumbs.push(...categoryCrumbs(categories, categorySlug))
  if (brandSlug && brandName) {
    crumbs.push({
      label: brandName,
      to: `/products?category=${categorySlug ?? ''}&brand=${brandSlug}`,
    })
  }
  if (trailing) crumbs.push({ label: trailing })
  return crumbs
}
