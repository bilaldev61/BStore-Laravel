import { useEffect, useRef, type RefObject } from 'react'

/**
 * Dismisses a floating panel on an outside click, a tap away or Esc.
 *
 * Attach the returned ref to the element owning both the trigger and the panel;
 * anything outside it counts as leaving the panel.
 */
export function useDismiss<T extends HTMLElement>(open: boolean, onClose: () => void): RefObject<T | null> {
  const ref = useRef<T>(null)
  // Kept in a ref so a fresh callback on each render does not resubscribe.
  const close = useRef(onClose)
  useEffect(() => {
    close.current = onClose
  }, [onClose])

  useEffect(() => {
    if (!open) return

    function onPointerDown(event: MouseEvent | TouchEvent) {
      if (!ref.current?.contains(event.target as Node)) close.current()
    }

    function onKeyDown(event: KeyboardEvent) {
      if (event.key === 'Escape') close.current()
    }

    document.addEventListener('mousedown', onPointerDown)
    document.addEventListener('touchstart', onPointerDown)
    document.addEventListener('keydown', onKeyDown)

    return () => {
      document.removeEventListener('mousedown', onPointerDown)
      document.removeEventListener('touchstart', onPointerDown)
      document.removeEventListener('keydown', onKeyDown)
    }
  }, [open])

  return ref
}
