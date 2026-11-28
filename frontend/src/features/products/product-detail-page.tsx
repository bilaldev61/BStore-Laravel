import { CheckCircle2, PackageSearch, ShoppingBag, Store } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { ApiError } from '../../lib/api/client'
import { useCart } from '../cart/cart-context'
import { useAsync } from '../../hooks/use-async'
import { formatNumber, formatPrice } from '../../lib/format'
import { RemoteImage } from '../../components/ui/remote-image'
import type { ProductImage, ProductVariant } from '../../types/api'
import { useCategories } from '../categories/use-categories'
import { CategoryBreadcrumb } from '../categories/breadcrumb'
import { fetchProduct, fetchRecommendations } from './api'
import { productImageSources } from './images'
import { ProductCard } from './product-card'

function isColorAttribute(attribute: { slug: string; name: string }) {
  return attribute.slug === 'color' || /^colou?r$/i.test(attribute.name)
}

function variantColor(variant: ProductVariant) {
  return variant.attributes?.find(isColorAttribute)?.values[0] ?? null
}

function colorChoices(variants: ProductVariant[]) {
  const seen = new Set<number>()
  const choices: { id: number; value: string; color_code: string | null; variantId: number }[] = []

  for (const variant of variants) {
    const color = variantColor(variant)
    if (!color || seen.has(color.id)) continue
    seen.add(color.id)
    choices.push({ id: color.id, value: color.value, color_code: color.color_code, variantId: variant.id })
  }

  return choices
}

function imageForVariant(images: ProductImage[] | undefined, variantId: number | null) {
  return (
    (variantId === null ? undefined : images?.find((item) => item.variant_id === variantId)) ??
    images?.find((item) => item.is_primary) ??
    images?.[0] ??
    null
  )
}

export function ProductDetailPage() {
  const { slug = '' } = useParams()
  return <ProductDetail key={slug} slug={slug} />
}

function ProductDetail({ slug }: { slug: string }) {
  const navigate = useNavigate()
  const { add } = useCart()
  const [quantity, setQuantity] = useState(1)
  const [added, setAdded] = useState(false)
  const [busy, setBusy] = useState(false)
  const [inventoryId, setInventoryId] = useState<number | null>(null)
  const [error, setError] = useState<string | null>(null)

  const product = useAsync((signal) => fetchProduct(slug, signal), slug)
  const related = useAsync((signal) => fetchRecommendations(slug, signal), slug)
  const { categories } = useCategories()
  const relatedItems = related.data?.data ?? []
  const detail = product.data?.data ?? null
  // Inventory offers sit under each variant; the cheapest buyable offer is selected.
  const offers = (detail?.variants ?? []).flatMap((variant) => variant.inventories ?? [])
    .filter((offer) => offer.is_available && offer.available_quantity > 0)
  const selected =
    offers.find((offer) => offer.id === inventoryId) ??
    [...offers].sort((a, b) => a.effective_price - b.effective_price)[0] ??
    null
  const selectedVariant =
    detail?.variants?.find((variant) => variant.inventories?.some((offer) => offer.id === selected?.id)) ?? null
  const image = imageForVariant(detail?.images, selectedVariant?.id ?? null)
  const colors = colorChoices(detail?.variants ?? [])
  const selectedColor = selectedVariant ? variantColor(selectedVariant) : null

  const imageSources = detail
    ? [
        ...(image ? [image.path] : []),
        ...productImageSources(detail.name, detail.category?.slug ?? '', detail.id),
      ]
    : []
  const price = selected?.effective_price ?? detail?.price_from ?? null

  if (product.loading) {
    return (
      <section className="container-page py-8" aria-busy="true">
        <div className="skeleton mb-6 h-4 w-40" />
        <div className="grid gap-8 md:grid-cols-2">
          <div className="skeleton aspect-square w-full rounded-3xl" />
          <div className="space-y-4">
            <div className="skeleton h-8 w-3/4" />
            <div className="skeleton h-4 w-1/3" />
            <div className="skeleton h-10 w-1/2" />
            <div className="skeleton h-40 w-full" />
          </div>
        </div>
      </section>
    )
  }

  if (product.error || !detail) {
    return (
      <div className="container-page py-24 text-center">
        <PackageSearch className="mx-auto size-10 text-fg-subtle" />
        <p className="mt-3 text-sm text-fg-muted">{product.error ?? 'Product not found.'}</p>
        <Link to="/products" className="btn btn-secondary btn-sm mt-5">
          Back to the product list
        </Link>
      </div>
    )
  }

  return (
    <section className="container-page py-5 sm:py-8">
      <nav className="mb-4 min-w-0 sm:mb-6">
        <CategoryBreadcrumb
          categories={categories}
          categorySlug={detail.category?.slug}
          brandSlug={detail.brand?.slug}
          brandName={detail.brand?.name}
          trailing={detail.name}
        />
      </nav>

      <div className="grid gap-5 sm:gap-8 md:grid-cols-2 md:items-start">
        <div className="card mx-auto grid aspect-square w-full max-w-sm place-items-center overflow-hidden bg-gradient-to-br from-surface-2 to-surface-3 md:sticky md:top-24 md:max-w-none">
          <RemoteImage
            src={imageSources}
            alt={image?.alt ?? detail.name}
            className="size-full object-contain p-5 drop-shadow-[0_24px_28px_rgba(15,23,42,0.25)] sm:p-8"
            fallback={<PackageSearch className="size-16 text-fg-subtle" />}
          />
        </div>

        <div>
          <h1 className="page-title">{detail.name}</h1>
          <div className="mt-2 flex flex-wrap gap-2">
            {detail.brand ? <span className="badge badge-neutral">Brand: {detail.brand.name}</span> : null}
            {detail.category ? <span className="badge badge-neutral">Category: {detail.category.name}</span> : null}
          </div>

          <div className="panel mt-5">
            <p className="text-xs text-fg-subtle">Price</p>
            <p className="mt-1 text-2xl font-black tabular-nums text-fg sm:text-3xl">
              {price === null ? 'Select a variant to see the price' : formatPrice(price)}
            </p>

            {colors.length > 0 ? (
              <div className="mt-5">
                <p className="text-xs text-fg-subtle">
                  Color
                  {selectedColor ? (
                    <span className="ms-1 font-bold text-fg">{selectedColor.value}</span>
                  ) : null}
                </p>
                <div className="mt-2 flex flex-wrap gap-2" role="radiogroup" aria-label="Color">
                  {colors.map((color) => {
                    const active = selectedColor?.id === color.id
                    return (
                      <button
                        key={color.id}
                        type="button"
                        role="radio"
                        aria-checked={active}
                        aria-label={color.value}
                        title={color.value}
                        onClick={() => {
                          const variant = detail.variants?.find((item) => item.id === color.variantId)
                          const offer = (variant?.inventories ?? []).find(
                            (item) => item.is_available && item.available_quantity > 0,
                          )
                          if (offer) setInventoryId(offer.id)
                        }}
                        className={`size-8 rounded-full border-2 transition ${
                          active ? 'border-brand ring-2 ring-brand/30' : 'border-line hover:border-line-strong'
                        }`}
                        style={{ backgroundColor: color.color_code ?? '#d4d4d4' }}
                      />
                    )
                  })}
                </div>
              </div>
            ) : null}

            <div className="mt-5 flex items-center gap-3">
              <label htmlFor="quantity" className="label !mb-0">
                Quantity
              </label>
              <input
                id="quantity"
                type="number"
                min={1}
                max={selected?.available_quantity ?? 1}
                value={quantity}
                onChange={(event) => setQuantity(Math.min(selected?.available_quantity ?? 1, Math.max(1, Math.floor(Number(event.target.value)) || 1)))}
                className="input !w-24"
              />
            </div>

            <button
              type="button"
              disabled={busy || selected === null || quantity > selected.available_quantity}
              onClick={() => {
                if (selected === null || busy) return
                setError(null)
                setAdded(false)
                setBusy(true)
                add(selected.id, quantity)
                  .then(() => setAdded(true))
                  .catch((cause: unknown) =>
                    setError(cause instanceof ApiError ? cause.message : 'Could not add this to the cart.'),
                  )
                  .finally(() => setBusy(false))
              }}
              className="btn btn-primary btn-lg mt-5 w-full disabled:cursor-not-allowed"
            >
              <ShoppingBag className="size-4" />
              {busy ? 'Adding…' : selected === null ? 'Out of stock' : 'Add to cart'}
            </button>

            {added ? (
              <p className="alert alert-success mt-3 flex items-center gap-2">
                <CheckCircle2 className="size-4 shrink-0" />
                <span>
                  Added to your cart.{' '}
                  <Link to="/cart" className="font-bold underline">
                    View cart
                  </Link>
                </span>
              </p>
            ) : null}

            {error ? <p className="alert alert-danger mt-3">{error}</p> : null}
          </div>

          {detail.description ? (
            <div className="mt-6">
              <h2 className="section-title mb-2">Description</h2>
              <p className="text-sm leading-8 text-fg-muted">{detail.description}</p>
            </div>
          ) : null}

          {detail.variants?.length ? (
            <div className="mt-6">
              <h2 className="section-title mb-2">
                Variants ({formatNumber(detail.variants.length)})
              </h2>
              <ul className="list-none space-y-2 p-0 text-xs text-fg-muted">
                {detail.variants.map((variant) => (
                  <li key={variant.id} className="panel-muted !p-3">
                    {variant.sku ? <span className="tabular-nums">SKU: {variant.sku}</span> : 'Variant'}
                    {variant.attributes?.length ? (
                      <span className="text-fg-subtle">
                        {' '}
                        — {variant.attributes.map((attr) => `${attr.name}: ${attr.values.map((v) => v.value).join(', ')}`).join(' | ')}
                      </span>
                    ) : null}
                    {variant.inventories?.length ? (
                      <ul className="mt-2 list-none space-y-1 p-0">
                        {variant.inventories.map((offer) => (
                          <li key={offer.id}>
                            <label
                              className={`flex cursor-pointer flex-col items-start gap-1.5 rounded-xl border px-3 py-2.5 transition sm:flex-row sm:items-center sm:justify-between sm:gap-2 sm:py-2 ${
                                selected?.id === offer.id
                                  ? 'border-brand bg-brand-soft'
                                  : 'border-line bg-surface hover:border-line-strong'
                              }`}
                            >
                              <span className="flex min-w-0 items-center gap-2">
                                <input
                                  type="radio"
                                  name="offer"
                                  checked={selected?.id === offer.id}
                                  onChange={() => setInventoryId(offer.id)}
                                  className="accent-[var(--brand)]"
                                />
                                <Store className="size-3.5 text-fg-subtle" />
                                <span className="truncate text-fg">
                                  {offer.vendor?.store_name ?? 'Seller'}
                                </span>
                              </span>
                              <span className="ps-6 font-bold tabular-nums text-fg sm:ps-0">
                                {formatPrice(offer.effective_price)}
                                <span className="text-fg-subtle">
                                  {' '}
                                  ({formatNumber(offer.available_quantity)} in stock)
                                </span>
                              </span>
                            </label>
                          </li>
                        ))}
                      </ul>
                    ) : null}
                  </li>
                ))}
              </ul>
            </div>
          ) : null}
        </div>
      </div>

      {relatedItems.length > 0 && (
        <div className="mt-10 sm:mt-12">
          <h2 className="mb-4 text-lg font-black text-fg">Similar recommendations</h2>
          <div className="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-4">
            {relatedItems.slice(0, 4).map((item, index) => (
              <ProductCard
                key={item.id}
                index={index}
                product={{
                  id: item.id,
                  slug: item.slug,
                  name: item.name,
                  categorySlug: item.category?.slug ?? '',
                  categoryName: item.category?.name ?? '',
                  brandName: item.brand?.name,
                  price: item.price_from ?? null,
                  imageSources: [
                    ...(item.images?.length
                      ? [(item.images.find((img) => img.is_primary) ?? item.images[0]).path]
                      : []),
                    ...productImageSources(item.name, item.category?.slug ?? '', item.id),
                  ],
                }}
                onAdd={() => navigate(`/products/${item.slug}`)}
              />
            ))}
          </div>
        </div>
      )}
    </section>
  )
}
