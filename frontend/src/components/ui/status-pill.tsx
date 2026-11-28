import { cn } from '../../lib/cn'

type Tone = 'cyan' | 'violet' | 'amber' | 'rose' | 'emerald'

const TONE_CLASSES: Record<Tone, string> = {
  cyan: 'border-info/30 bg-info-soft text-info-ink',
  violet: 'border-brand/30 bg-brand-soft text-brand-ink',
  amber: 'border-warning/30 bg-warning-soft text-warning-ink',
  rose: 'border-danger/30 bg-danger-soft text-danger-ink',
  emerald: 'border-success/30 bg-success-soft text-success-ink',
}

/** The badge color comes from what a status means, not from its name. */
function statusTone(status: string): Tone {
  if (['approved', 'delivered', 'paid', 'active'].includes(status)) return 'emerald'
  if (['pending', 'processing', 'draft'].includes(status)) return 'amber'
  if (['rejected', 'cancelled', 'failed', 'suspended'].includes(status)) return 'rose'
  if (['shipped', 'confirmed'].includes(status)) return 'cyan'
  if (['refunded', 'partially_refunded'].includes(status)) return 'violet'
  return 'violet'
}

export function StatusPill({ status, label }: { status: string; label: string }) {
  return (
    <span
      className={cn(
        'shrink-0 rounded-full border px-2.5 py-0.5 text-[11px] font-bold whitespace-nowrap',
        TONE_CLASSES[statusTone(status)],
      )}
    >
      {label}
    </span>
  )
}
