import { PackageSearch, RefreshCw, ShoppingBag, SlidersHorizontal } from 'lucide-react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { cn } from '../../lib/cn'
import { formatNumber } from '../../lib/format'
import { useAsync } from '../../hooks/use-async'
import { CATEGORIES } from '../home/data'
import { CategoryBreadcrumb } from '../categories/breadcrumb'
import { findCategory } from '../categories/breadcrumb-utils'
import { CategoryTiles } from '../categories/category-tiles'
import { fetchBrands, fetchCategories, fetchProducts } from './api'
import { ProductCard, type ProductCardData } from './product-card'
import { Pager } from '../../components/ui/pager'
import { productImageSources } from './images'
import type { ApiList, Brand, Category } from '../../types/api'

const SORTS = [
  { value: 'newest', label: 'Newest' },
  { value: 'price_asc', label: 'Lowest price' },
  { value: 'price_desc', label: 'Highest price' },
  { value: 'name', label: 'Alphabetical' },
]

const PER_PAGE = 12

function GridSkeleton() {
  return (
    <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
      {Array.from({ length: PER_PAGE }, (_, index) => (
        <div
          key={index}
          className="skeleton h-72 rounded-2xl"
        />
      ))}
    </div>
  )
}

export function Catalog() {
  const [params, setParams] = useSearchParams()
  const navigate = useNavigate()
  const categories = useAsync((signal) => fetchCategories(signal), 'catalog-categories')
  const categoryOptions = (categories.data?.data ?? []).map((item) => ({
    ...item,
    icon: CATEGORIES.find((known) => known.slug === item.slug)?.icon ?? ShoppingBag,
    tint: CATEGORIES.find((known) => known.slug === item.slug)?.tint ?? 'text-fg-muted',
  }))
  const category = params.get('category') ?? ''
  const search = params.get('search') ?? ''
  const brand = params.get('brand') ?? ''
  const vendor = params.get('vendor') ?? ''
  const sort = SORTS.some((option) => option.value === params.get('sort')) ? params.get('sort')! : 'newest'
  const requestedPage = Number(params.get('page') ?? 1)
  const page = Number.isSafeInteger(requestedPage) && requestedPage > 0 ? requestedPage : 1
  const setPage = (value: number) => {
    const next = new URLSearchParams(params)
    next.set('page', String(value))
    setParams(next)
  }
  const setSort = (value: string) => {
    const next = new URLSearchParams(params)
    next.set('sort', value)
    next.delete('page')
    setParams(next)
  }

  const query = {
    category: category || undefined,
    search: search || undefined,
    brand: brand || undefined,
    vendor: vendor || undefined,
    sort,
    per_page: PER_PAGE,
    page,
  }

  const products = useAsync((signal) => fetchProducts(query, signal), JSON.stringify(query))

  const items: ProductCardData[] = (products.data?.data ?? []).map((product) => ({
    id: product.id,
    slug: product.slug,
    name: product.name,
    categorySlug: product.category?.slug ?? '',
    categoryName: product.category?.name ?? '',
    brandName: product.brand?.name,
    price: product.price_from ?? null,
    imageSources: [
      ...(product.images?.length ? [(product.images.find((image) => image.is_primary) ?? product.images[0]).path] : []),
      ...productImageSources(product.name, product.category?.slug ?? '', product.id),
    ],
  }))

  const total = products.data?.meta?.total ?? items.length
  const activeCategory = categoryOptions.find((item) => item.slug === category)
  // The /categories response is the full nested tree, so it resolves the breadcrumb chain.
  const categoryTree = categories.data?.data ?? []

  // Round-tile drill-down: a category with children shows its sub-categories, a leaf
  // shows its brands — so shoppers don't need the drawer to go one level deeper.
  const activeNode = category ? findCategory(categoryTree, category) : null
  const childCategories = activeNode?.children ?? []
  const isLeaf = activeNode !== null && childCategories.length === 0
  const brandsAsync = useAsync<ApiList<Brand>>(
    (signal) => (isLeaf && activeNode ? fetchBrands(activeNode.slug, signal) : Promise.resolve({ data: [] })),
    isLeaf && activeNode ? activeNode.slug : 'no-brands',
  )
  // Resolve the active brand's display name. Prefer the brand list that already
  // fed the tiles you clicked (cached, available immediately) so the breadcrumb
  // never flashes the raw hash slug; fall back to the loaded product rows.
  const brandName = brand
    ? brandsAsync.data?.data?.find((item) => item.slug === brand)?.name ??
      items.find((item) => item.brandName)?.brandName ??
      ''
    : ''
  // Representative product image per category, taken from the loaded results.
  const imageByCategory = new Map<string, string>()
  for (const product of products.data?.data ?? []) {
    const cover = product.images?.find((item) => item.is_primary) ?? product.images?.[0]
    if (!cover) continue
    const slug = product.category?.slug
    if (slug && !imageByCategory.has(slug)) imageByCategory.set(slug, cover.path)
  }
  // A tile prefers its own admin-uploaded category image, then a product photo from
  // that category, then a sibling's photo (and the parent pool) — so a top-level
  // category like "Cameras" (no direct products) still shows the image you set.
  const tileImages = (node: Category) =>
    [
      node.image ?? '',
      imageByCategory.get(node.slug) ?? '',
      ...productImageSources(node.name, node.slug, node.id),
      ...(activeNode ? productImageSources(node.name, activeNode.slug, node.id) : []),
    ].filter((src, index, all): src is string => Boolean(src) && all.indexOf(src) === index)
  // No category selected → browse the top-level categories; a category with children
  // → its sub-categories; a leaf → its brands.
  const tileNodes = category ? childCategories : categoryTree
  const tiles = isLeaf
    ? (brandsAsync.data?.data ?? []).map((item) => ({
        label: item.name,
        to: `/products?category=${category}&brand=${item.slug}`,
        // Unlike a category tile, a brand has no product photo to fall back on, so the
        // admin-uploaded logo is its only source. An empty list is what makes
        // CategoryTiles render its placeholder glyph rather than a failed request.
        imageSources: item.logo ? [item.logo] : [],
      }))
    : tileNodes.map((node) => ({
        label: node.name,
        to: `/products?category=${node.slug}`,
        imageSources: tileImages(node),
      }))
  const tilesHeading = isLeaf ? 'Shop by brand' : 'Shop by category'
  const tilesLoading = isLeaf ? brandsAsync.loading : categories.loading

  const onAddToCart = (product: ProductCardData) => {
    // The product list does not send inventory, so we go to the product page to pick a variant.
    if (product.slug) navigate(`/products/${product.slug}`)
  }

  return (
    <section id="products" className="container-page py-12 sm:py-16">
      {category || brand ? (
        <div className="mb-5">
          <CategoryBreadcrumb
            categories={categoryTree}
            categorySlug={category}
            brandSlug={brand}
            brandName={brandName}
          />
        </div>
      ) : null}

      {/* Drill-down tiles: always rendered (with a reserved min-height) when a category
          is selected, so the grid below NEVER shifts position when switching between
          categories. Skeleton placeholders show while async brands/subcategories load. */}
      {category && (tiles.length > 0 || tilesLoading) ? (
        <div className="mb-6">
          <p className="mb-3 text-sm font-bold text-fg">{tilesHeading}</p>
          <div className="min-h-[128px]">
            {tiles.length > 0 ? (
              <CategoryTiles tiles={tiles} />
            ) : (
              <div className="flex gap-4 px-1 py-1">
                {Array.from({ length: 5 }, (_, i) => (
                  <div key={i} className="flex w-24 shrink-0 flex-col items-center gap-2">
                    <div className="skeleton size-20 rounded-full" />
                    <div className="skeleton h-4 w-16 rounded" />
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>
      ) : null}

      <div className="flex flex-col gap-4 py-5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
        <p className="flex min-w-0 flex-wrap items-center gap-2 text-xs text-fg-subtle">
          <SlidersHorizontal className="size-3.5 shrink-0" />
          <span className="truncate">
            {activeCategory ? activeCategory.name : 'All categories'}
            {search ? <span className="text-fg-muted"> • “{search}”</span> : null}
            {total > 0 ? <span className="text-fg-subtle"> • {formatNumber(total)} products</span> : null}
          </span>
        </p>

        {/* On narrow phones the four sort pills would overflow, so the group scrolls sideways. */}
        <div className="scrollbar-none -mx-4 flex max-w-[calc(100%+2rem)] items-center gap-0.5 overflow-x-auto rounded-none border-line px-4 py-0.5 sm:mx-0 sm:max-w-full sm:gap-1 sm:rounded-full sm:border sm:bg-surface sm:p-1">
          {SORTS.map((option) => (
            <button
              key={option.value}
              type="button"
              aria-pressed={sort === option.value}
              onClick={() => setSort(option.value)}
              className={cn(
                'shrink-0 rounded-full px-3 py-1 text-xs whitespace-nowrap transition',
                sort === option.value
                  ? 'bg-brand font-bold text-brand-fg shadow-[var(--shadow-sm)]'
                  : 'text-fg-muted hover:text-fg',
              )}
            >
              {option.label}
            </button>
          ))}
        </div>
      </div>

      {!products.data ? (
        products.error ? (
          <div className="card flex flex-col items-center gap-4 py-16 text-center">
            <p className="text-sm text-fg-muted">{products.error}</p>
            <button type="button" onClick={products.retry} className="btn btn-secondary btn-sm">
              <RefreshCw className="size-3.5" />
              Try again
            </button>
          </div>
        ) : (
          <GridSkeleton />
        )
      ) : items.length === 0 ? (
        <div className="card flex flex-col items-center gap-3 py-20 text-center">
          <span className="grid size-14 place-items-center rounded-2xl bg-surface-2 text-fg-subtle">
            <PackageSearch className="size-7" />
          </span>
          <p className="text-sm text-fg-muted">
            No products match these filters.
            {search ? ' Try a different search term.' : ''}
          </p>
        </div>
      ) : (
        <>
          <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            {items.map((product, index) => (
              <ProductCard key={product.id} product={product} index={index} onAdd={onAddToCart} />
            ))}
          </div>

          <div className="mt-8 flex justify-center">
            <Pager page={page} lastPage={products.data?.meta?.last_page ?? 1} total={total} onChange={setPage} />
          </div>
        </>
      )}
    </section>
  )
}
