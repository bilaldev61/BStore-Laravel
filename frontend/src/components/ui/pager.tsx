import { formatNumber } from '../../lib/format'

/** Pagination counter; only renders when the server sent metadata. */
export function Pager({
  page,
  lastPage,
  total,
  onChange,
}: {
  page: number
  lastPage: number
  total: number
  onChange: (page: number) => void
}) {
  if (lastPage <= 1) {
    return <p className="text-[11px] text-fg-subtle">{formatNumber(total)} items in total</p>
  }

  return (
    <div className="flex flex-wrap items-center gap-2 text-xs">
      <span className="w-full text-[11px] text-fg-subtle sm:w-auto">
        Page {formatNumber(page)} of {formatNumber(lastPage)} • {formatNumber(total)} items
      </span>
      <button
        type="button"
        disabled={page <= 1}
        onClick={() => onChange(page - 1)}
        className="btn btn-secondary btn-sm"
      >
        Previous
      </button>
      <button
        type="button"
        disabled={page >= lastPage}
        onClick={() => onChange(page + 1)}
        className="btn btn-secondary btn-sm"
      >
        Next
      </button>
    </div>
  )
}
