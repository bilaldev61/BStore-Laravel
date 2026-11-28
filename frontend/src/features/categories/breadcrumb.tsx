import { Link } from 'react-router-dom'
import type { Category } from '../../types/api'
import { buildCrumbs, type Crumb } from './breadcrumb-utils'

/** Renders a clickable breadcrumb; the final crumb is the current (non-link) page. */
export function Breadcrumb({ crumbs }: { crumbs: Crumb[] }) {
  return (
    <nav aria-label="Breadcrumb" className="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-fg-subtle">
      {crumbs.map((crumb, index) => {
        const isLast = index === crumbs.length - 1
        return (
          <span key={`${crumb.label}-${index}`} className="flex min-w-0 items-center gap-x-1.5">
            {index > 0 ? <span aria-hidden="true">/</span> : null}
            {isLast || !crumb.to ? (
              <span aria-current={isLast ? 'page' : undefined} className="max-w-[60vw] truncate font-bold text-fg">
                {crumb.label}
              </span>
            ) : (
              <Link to={crumb.to} className="max-w-[60vw] truncate transition hover:text-fg">
                {crumb.label}
              </Link>
            )}
          </span>
        )
      })}
    </nav>
  )
}

/**
 * Convenience breadcrumb that resolves the category hierarchy from the tree and
 * appends the active brand and an optional trailing label (e.g. product name).
 */
export function CategoryBreadcrumb({
  categories,
  categorySlug,
  brandSlug,
  brandName,
  trailing,
}: {
  categories: Category[]
  categorySlug?: string
  brandSlug?: string
  brandName?: string
  trailing?: string
}) {
  const crumbs = buildCrumbs({ categories, categorySlug, brandSlug, brandName, trailing })
  return <Breadcrumb crumbs={crumbs} />
}
