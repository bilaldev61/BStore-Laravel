import { ChevronLeft, ChevronRight } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useAsync } from '../../hooks/use-async'
import type { ApiList, Brand, Category } from '../../types/api'
import { fetchBrands } from '../products/api'

type Props = {
  categories: Category[]
  loading: boolean
  /** Closes the drawer after a product link is chosen. */
  onNavigate: () => void
}

/**
 * Two-level category browser used in the mobile drawer: top categories drill
 * into their sub-categories, and a leaf category drills into the brands that
 * sell in it. Every level also offers an "All <name>" link to the filtered
 * product listing, so nothing is a dead end.
 */
export function CategoryDrilldown({ categories, loading, onNavigate }: Props) {
  const [stack, setStack] = useState<Category[]>([])
  const current = stack[stack.length - 1] ?? null
  const children = current ? (current.children ?? []) : categories

  // A drilled-into category with no sub-categories shows its brands instead.
  const showBrands = current !== null && children.length === 0
  const brandsQuery = showBrands && current ? current.slug : 'none'
  const brandsAsync = useAsync<ApiList<Brand>>(
    (signal) =>
      showBrands && current
        ? fetchBrands(current.slug, signal)
        : Promise.resolve({ data: [] }),
    brandsQuery,
  )
  const brands = brandsAsync.data?.data ?? []

  if (loading) {
    return <p className="px-4 py-6 text-sm text-fg-muted">Loading categories…</p>
  }

  return (
    <div>
      {current && (
        <button
          type="button"
          onClick={() => setStack((value) => value.slice(0, -1))}
          className="flex w-full items-center gap-2 border-b border-line bg-surface-2 px-4 py-3 text-xs font-bold uppercase text-fg-muted transition hover:bg-surface-3"
        >
          <ChevronLeft className="size-4 shrink-0" />
          Back to {stack.length === 1 ? 'Categories' : stack[stack.length - 2].name}
        </button>
      )}

      <ul className="list-none p-0">
        <li className="border-b border-line">
          <Link
            to={current ? `/products?category=${current.slug}` : '/products'}
            onClick={onNavigate}
            className="flex items-center justify-between gap-2 px-4 py-3.5 text-sm font-bold text-brand transition hover:bg-surface-2"
          >
            {current ? `All ${current.name}` : 'All products'}
            <ChevronRight className="size-4 shrink-0 text-fg-subtle" />
          </Link>
        </li>

        {children.map((category) => (
          <li key={category.id} className="border-b border-line">
            <button
              type="button"
              onClick={() => setStack((value) => [...value, category])}
              className="flex w-full items-center justify-between gap-2 px-4 py-3.5 text-sm font-semibold text-fg transition hover:bg-surface-2"
            >
              {category.name}
              <ChevronRight className="size-4 shrink-0 text-fg-subtle" />
            </button>
          </li>
        ))}

        {showBrands &&
          (brandsAsync.loading ? (
            <li className="px-4 py-3 text-xs text-fg-muted">Loading brands…</li>
          ) : brands.length === 0 ? (
            <li className="px-4 py-3 text-xs text-fg-subtle">No brands listed yet.</li>
          ) : (
            brands.map((brand) => (
              <li key={brand.id} className="border-b border-line">
                <Link
                  to={`/products?category=${current?.slug}&brand=${brand.slug}`}
                  onClick={onNavigate}
                  className="flex items-center justify-between gap-2 px-4 py-3.5 text-sm font-semibold text-fg transition hover:bg-surface-2"
                >
                  {brand.name}
                  <ChevronRight className="size-4 shrink-0 text-fg-subtle" />
                </Link>
              </li>
            ))
          ))}
      </ul>
    </div>
  )
}
