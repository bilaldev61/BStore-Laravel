import { useEffect, useRef, useState, type ReactNode } from 'react'
import { ChevronLeft, ChevronRight } from 'lucide-react'
import { Link } from 'react-router-dom'
import { RemoteImage } from '../../components/ui/remote-image'

type Tile = {
  label: string
  to: string
  imageSources?: string[]
  fallback?: ReactNode
}

/**
 * Horizontal carousel of round tiles (sub-categories or brands) with edge arrows,
 * so shoppers drill down without opening the drawer. Tiles scroll sideways; the
 * chevrons nudge the row by one tile at a time.
 */
export function CategoryTiles({ tiles, fallback }: { tiles: Tile[]; fallback?: ReactNode }) {
  const scroller = useRef<HTMLDivElement>(null)
  const [edges, setEdges] = useState({ left: false, right: false })

  // Only show an arrow when there is actually content to scroll toward. When 1-2
  // tiles fit the row there is no overflow, so both stay hidden; otherwise the
  // left arrow appears once scrolled in and the right once more remains off-screen.
  useEffect(() => {
    const el = scroller.current
    if (!el) return
    const measure = () =>
      setEdges({
        left: el.scrollLeft > 0,
        right: el.scrollLeft + el.clientWidth < el.scrollWidth - 1,
      })
    // ResizeObserver fires once on observe, giving the initial measurement without
    // a direct setState in the effect body.
    const observer = new ResizeObserver(measure)
    observer.observe(el)
    el.addEventListener('scroll', measure, { passive: true })
    return () => {
      observer.disconnect()
      el.removeEventListener('scroll', measure)
    }
  }, [tiles.length])

  if (tiles.length === 0) return null

  const nudge = (direction: -1 | 1) => {
    scroller.current?.scrollBy({ left: direction * 220, behavior: 'smooth' })
  }

  return (
    <div className="relative">
      {edges.left ? (
        <button
          type="button"
          aria-label="Scroll left"
          onClick={() => nudge(-1)}
          className="absolute -left-1 top-[52px] z-10 grid size-8 -translate-y-1/2 place-items-center rounded-full border border-line bg-surface text-fg-muted shadow-[var(--shadow-sm)] transition hover:text-fg"
        >
          <ChevronLeft className="size-4" />
        </button>
      ) : null}
      {edges.right ? (
        <button
          type="button"
          aria-label="Scroll right"
          onClick={() => nudge(1)}
          className="absolute -right-1 top-[52px] z-10 grid size-8 -translate-y-1/2 place-items-center rounded-full border border-line bg-surface text-fg-muted shadow-[var(--shadow-sm)] transition hover:text-fg"
        >
          <ChevronRight className="size-4" />
        </button>
      ) : null}

      <div ref={scroller} className="scrollbar-none flex snap-x gap-4 overflow-x-auto px-1 py-1">
        {tiles.map((tile) => (
          <Link
            key={tile.to}
            to={tile.to}
            className="group flex w-24 shrink-0 snap-start flex-col items-center gap-2"
          >
            <span className="grid size-20 place-items-center overflow-hidden rounded-full bg-surface-2 ring-1 ring-line transition group-hover:ring-line-strong">
              <RemoteImage
                src={tile.imageSources ?? []}
                alt={tile.label}
                className="size-full object-contain p-2"
                fallback={tile.fallback ?? fallback ?? <DefaultGlyph />}
              />
            </span>
            <span className="line-clamp-2 text-center text-xs font-semibold text-fg">{tile.label}</span>
          </Link>
        ))}
      </div>
    </div>
  )
}

function DefaultGlyph() {
  return (
    <span className="grid size-full place-items-center text-fg-subtle">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" className="size-8">
        <rect x="3" y="3" width="18" height="18" rx="2" />
        <circle cx="8.5" cy="8.5" r="1.5" />
        <path d="m21 15-5-5L5 21" />
      </svg>
    </span>
  )
}
