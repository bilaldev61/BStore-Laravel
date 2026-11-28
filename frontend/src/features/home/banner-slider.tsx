import { ArrowRight, ChevronLeft, ChevronRight } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { RemoteImage } from '../../components/ui/remote-image'
import { imagePath } from '../products/images'
import { BANNERS } from './banners'

const INTERVAL_MS = 5500

export function BannerSlider() {
  const [index, setIndex] = useState(0)
  const [paused, setPaused] = useState(false)
  const [touchStart, setTouchStart] = useState<number | null>(null)
  const count = BANNERS.length

  const go = useCallback((next: number) => setIndex((next + count) % count), [count])

  useEffect(() => {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    if (paused || reduced || count < 2) return
    const timer = window.setInterval(() => setIndex((current) => (current + 1) % count), INTERVAL_MS)
    return () => window.clearInterval(timer)
  }, [paused, count])

  return (
    <section
      className="container-page pt-4 sm:pt-6"
      aria-roledescription="carousel"
      aria-label="Store banners"
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      onFocus={() => setPaused(true)}
      onBlur={() => setPaused(false)}
      onTouchStart={(event) => setTouchStart(event.touches[0].clientX)}
      onTouchEnd={(event) => {
        if (touchStart === null) return
        const delta = event.changedTouches[0].clientX - touchStart
        setTouchStart(null)
        if (Math.abs(delta) < 40) return
        go(delta > 0 ? index - 1 : index + 1)
      }}
    >
      <div className="relative overflow-hidden rounded-2xl shadow-[var(--shadow-lg)] sm:rounded-3xl">
        <div className="grid min-h-[18rem] sm:min-h-[22rem] lg:min-h-[26rem]">
          {BANNERS.map((banner, position) => {
            const active = position === index
            return (
              <div
                key={banner.id}
                role="group"
                aria-roledescription="slide"
                aria-label={`Slide ${position + 1} of ${count}`}
                aria-hidden={!active}
                className={`col-start-1 row-start-1 transition-opacity duration-700 motion-reduce:transition-none ${
                  active ? 'opacity-100' : 'pointer-events-none opacity-0'
                }`}
                style={{ background: banner.gradient }}
              >
                <div className="grid h-full grid-cols-1 content-center items-center gap-3 px-5 pb-12 pt-5 text-white sm:grid-cols-2 sm:gap-6 sm:px-10 sm:py-10 lg:px-16">
                  <div className="relative z-10 max-w-xl sm:col-start-1 sm:row-start-1">
                    {/* The copy reserves the trailing half on phones because that is
                        where the product sits, and the widest artwork (the ball) paints
                        almost edge to edge of its own box. The button stays outside the
                        reserve: it always lands below the product, so it can use the
                        whole card and never has to wrap. */}
                    <div className="pe-[44%] sm:pe-0">
                      <p className="mb-2 text-xs font-bold text-white/80 sm:mb-3 sm:text-sm">{banner.eyebrow}</p>
                      <h2 className="text-base font-black leading-[1.4] min-[400px]:text-lg sm:text-3xl sm:leading-[1.5] lg:text-5xl lg:leading-[1.4]">
                        {banner.title}
                      </h2>
                      <p className="mt-2 text-[13px] leading-6 text-white/85 sm:mt-3 sm:text-base sm:leading-7">{banner.text}</p>
                    </div>
                    <Link
                      to={banner.to}
                      tabIndex={active ? 0 : -1}
                      className="mt-4 inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-white px-5 text-sm font-bold text-slate-900 transition hover:bg-white/90 min-[400px]:px-6 sm:mt-6"
                    >
                      {banner.cta}
                      <ArrowRight className="size-4" />
                    </Link>
                  </div>
                  {/* Two separate compositions rather than one set of responsive
                      utilities, so changing the phone layout can never disturb the
                      wider screens. Phones show a single enlarged shot in the trailing
                      half, anchored to the top so the button row stays clear of it. */}
                  <div
                    className="pointer-events-none absolute end-[2%] top-2 flex h-[56%] w-[44%] items-center justify-center sm:hidden"
                    aria-hidden
                  >
                    <span
                      className="absolute start-1/2 top-1/2 size-32 -translate-x-1/2 -translate-y-1/2 rounded-full bg-white/15 blur-2xl min-[400px]:size-40"
                      aria-hidden
                    />
                    <RemoteImage
                      src={[imagePath(banner.phone ?? banner.images[0])]}
                      alt=""
                      className="relative size-full object-contain p-1 drop-shadow-[0_22px_26px_rgba(0,0,0,0.35)]"
                    />
                  </div>
                  {/* From sm up this is the composition the store has always shipped:
                      the group centred in the second column, largest shot first, the
                      companions stepping down to its right. */}
                  <div
                    className="pointer-events-none relative hidden items-center justify-center gap-3 sm:col-start-2 sm:row-start-1 sm:flex"
                    aria-hidden
                  >
                    <span
                      className="absolute start-1/2 top-1/2 size-56 -translate-x-1/2 -translate-y-1/2 rounded-full bg-white/15 blur-2xl lg:size-72"
                      aria-hidden
                    />
                    {banner.images.map((key, imageIndex) => (
                      <RemoteImage
                        key={key}
                        src={[imagePath(key)]}
                        alt=""
                        className={`relative object-contain drop-shadow-[0_22px_26px_rgba(0,0,0,0.35)] ${
                          imageIndex === 0
                            ? 'size-40 lg:size-64'
                            : imageIndex === 1
                              ? 'size-28 lg:size-40'
                              : 'hidden lg:block lg:size-40'
                        }`}
                      />
                    ))}
                  </div>
                </div>
              </div>
            )
          })}
        </div>

        {count > 1 ? (
          <>
            <button
              type="button"
              aria-label="Previous banner"
              onClick={() => go(index - 1)}
              className="absolute start-3 top-1/2 hidden size-11 -translate-y-1/2 place-items-center rounded-full bg-white/85 text-slate-900 shadow transition hover:bg-white sm:grid"
            >
              <ChevronLeft className="size-5" />
            </button>
            <button
              type="button"
              aria-label="Next banner"
              onClick={() => go(index + 1)}
              className="absolute end-3 top-1/2 hidden size-11 -translate-y-1/2 place-items-center rounded-full bg-white/85 text-slate-900 shadow transition hover:bg-white sm:grid"
            >
              <ChevronRight className="size-5" />
            </button>
            <div className="absolute inset-x-0 bottom-3 flex justify-center gap-1">
              {BANNERS.map((banner, position) => (
                <button
                  key={banner.id}
                  type="button"
                  aria-label={`Banner ${position + 1}`}
                  aria-current={position === index}
                  onClick={() => go(position)}
                  className="grid h-6 place-items-center px-1"
                >
                  <span
                    className={`block h-2 rounded-full bg-white transition-all ${
                      position === index ? 'w-6 opacity-100' : 'w-2 opacity-55'
                    }`}
                  />
                </button>
              ))}
            </div>
          </>
        ) : null}
      </div>
    </section>
  )
}
