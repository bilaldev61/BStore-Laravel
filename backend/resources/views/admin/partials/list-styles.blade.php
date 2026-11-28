{{--
    Shared look for the list screens of the admin panel.

    Every list screen repeats the same table, filter bar, badge and button CSS, so
    it lives here once and each view only carries markup that is
    specific to it. Included from every view's `styles` section.
--}}
<style>
    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 24px;
        gap: 16px;
        flex-wrap: wrap;
    }

    .page-title h1 {
        font-size: 24px;
        font-weight: 700;
        color: var(--admin-dark);
        margin: 0;
    }

    .page-title p {
        color: var(--admin-fg-muted);
        font-size: 14px;
        margin: 4px 0 0;
    }

    .data-card {
        background: #fff;
        padding: 25px;
        border-radius: 20px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, .03);
    }

    .table-wrap {
        overflow-x: auto;
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    th {
        text-align: left;
        padding: 15px;
        color: var(--admin-fg-muted);
        font-weight: 600;
        border-bottom: 1px solid var(--admin-surface-2);
        white-space: nowrap;
        font-size: 13px;
    }

    td {
        padding: 15px;
        border-bottom: 1px solid var(--admin-surface-2);
        font-size: 14px;
        vertical-align: middle;
    }

    .filter-bar {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
        align-items: end;
        margin-bottom: 20px;
    }

    .filter-field {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .filter-field label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .5px;
        color: var(--admin-text-gray);
    }

    .filter-field input,
    .filter-field select,
    .field input,
    .field select,
    .field textarea {
        min-width: 190px;
        padding: 10px 12px;
        border: 1px solid var(--admin-line);
        border-radius: 10px;
        font-family: inherit;
        font-size: 13px;
        color: var(--admin-dark);
        background: var(--admin-bg);
    }

    .filter-field input:focus,
    .filter-field select:focus,
    .field input:focus,
    .field select:focus {
        outline: 2px solid var(--admin-primary);
        background: #fff;
    }

    .btn-primary-admin,
    .btn-ghost-admin,
    .btn-history,
    .btn-danger-admin {
        padding: 9px 15px;
        border-radius: 9px;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        border: 1px solid transparent;
        transition: .2s;
        font-family: inherit;
        text-decoration: none;
        display: inline-block;
    }

    .btn-primary-admin {
        background: var(--admin-primary);
        color: #fff;
    }

    .btn-primary-admin:hover {
        filter: brightness(.92);
    }

    .btn-ghost-admin {
        background: #fff;
        color: var(--admin-fg-muted);
        border-color: var(--admin-line);
    }

    .btn-ghost-admin:hover {
        background: var(--admin-surface-2);
    }

    .btn-history {
        background: #fff;
        color: var(--admin-primary);
        border-color: var(--admin-line);
        padding: 6px 14px;
    }

    .btn-history:hover {
        background: var(--admin-primary);
        color: #fff;
    }

    .btn-danger-admin {
        background: #fff;
        color: var(--admin-danger);
        border-color: var(--admin-danger-soft);
        padding: 6px 14px;
    }

    .btn-danger-admin:hover {
        background: var(--admin-danger);
        color: #fff;
    }

    .btn-ok-admin {
        background: var(--admin-success);
        color: #fff;
        border-color: var(--admin-success);
        padding: 6px 14px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        font-family: inherit;
    }

    .btn-warn-admin {
        background: var(--admin-warning);
        color: #fff;
        border-color: var(--admin-warning);
        padding: 6px 14px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        font-family: inherit;
    }

    .inline-select {
        padding: 7px 10px;
        border: 1px solid var(--admin-line);
        border-radius: 8px;
        font-size: 12px;
        font-weight: 600;
        color: var(--admin-dark);
        background: var(--admin-bg);
        font-family: inherit;
    }

    .row-form {
        display: flex;
        gap: 8px;
        align-items: center;
        flex-wrap: wrap;
    }

    .muted {
        color: var(--admin-text-gray);
        font-size: 12px;
    }

    .strong {
        font-weight: 700;
        color: var(--admin-dark);
    }

    .money {
        font-weight: 700;
        color: var(--admin-success);
    }

    .status-badge {
        padding: 3px 10px;
        border-radius: 50px;
        font-size: 11px;
        font-weight: 600;
        text-transform: capitalize;
        display: inline-block;
        white-space: nowrap;
    }

    .status-pending {
        background: var(--admin-warning-soft);
        color: var(--admin-warning-ink);
    }

    .status-draft {
        background: var(--admin-warning-soft);
        color: var(--admin-warning-ink);
    }

    .status-confirmed {
        background: var(--admin-primary-soft);
        color: var(--admin-info-ink);
    }

    .status-processing {
        background: var(--admin-warning-soft);
        color: var(--admin-warning-ink);
    }

    .status-shipped {
        background: var(--admin-primary-soft);
        color: var(--admin-info-ink);
    }

    .status-delivered {
        background: #E0E7FF;
        color: var(--admin-primary-ink);
    }

    .status-completed {
        background: var(--admin-success-soft);
        color: var(--admin-success);
    }

    .status-approved,
    .status-paid,
    .status-active {
        background: var(--admin-success-soft);
        color: var(--admin-success);
    }

    .status-cancelled,
    .status-rejected,
    .status-failed,
    .status-suspended,
    .status-deleted {
        background: var(--admin-danger-soft);
        color: var(--admin-danger);
    }

    .status-blocked {
        background: var(--admin-danger-soft);
        color: var(--admin-danger);
    }

    .status-refunded,
    .status-partially_refunded {
        background: var(--admin-info-soft);
        color: var(--admin-info);
    }

    .status-inactive {
        background: var(--admin-surface-2);
        color: var(--admin-fg-muted);
    }

    .flash {
        padding: 14px 18px;
        border-radius: 12px;
        font-size: 14px;
        font-weight: 600;
        margin-bottom: 18px;
    }

    .flash-ok {
        background: var(--admin-success-soft);
        color: var(--admin-success-ink);
        border: 1px solid var(--admin-success-soft);
    }

    .flash-error {
        background: var(--admin-danger-soft);
        color: var(--admin-danger-ink);
        border: 1px solid var(--admin-danger-soft);
    }

    .pager {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-top: 20px;
        font-size: 13px;
        color: var(--admin-fg-muted);
        flex-wrap: wrap;
    }

    .pager nav {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
    }

    .pager a,
    .pager span {
        padding: 6px 12px;
        border-radius: 8px;
        border: 1px solid var(--admin-line);
        color: var(--admin-fg-muted);
        text-decoration: none;
    }

    .pager a:hover {
        background: var(--admin-surface-2);
    }

    .pager span.current {
        background: var(--admin-primary);
        border-color: var(--admin-primary);
        color: #fff;
    }

    /* Slide-in detail drawer */
    .drawer-overlay {
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, .5);
        z-index: 9998;
        opacity: 0;
        visibility: hidden;
        transition: all .3s ease;
    }

    .drawer-overlay.active {
        opacity: 1;
        visibility: visible;
    }

    .drawer {
        position: fixed;
        top: 0;
        right: -560px;
        width: 540px;
        max-width: 92vw;
        height: 100vh;
        background: #fff;
        z-index: 9999;
        box-shadow: -10px 0 40px rgba(0, 0, 0, .15);
        transition: right .35s cubic-bezier(.4, 0, .2, 1);
        display: flex;
        flex-direction: column;
    }

    .drawer.active {
        right: 0;
    }

    .drawer-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 25px 30px;
        border-bottom: 1px solid var(--admin-surface-2);
    }

    .drawer-header h2 {
        font-size: 18px;
        font-weight: 700;
        color: var(--admin-dark);
        margin: 0;
    }

    .drawer-close {
        width: 36px;
        height: 36px;
        border: none;
        background: var(--admin-surface-2);
        border-radius: 10px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        color: var(--admin-fg-muted);
        transition: .2s;
    }

    .drawer-close:hover {
        background: var(--admin-danger-soft);
        color: var(--admin-danger);
    }

    .drawer-body {
        flex: 1;
        overflow-y: auto;
        padding: 25px 30px;
    }

    .drawer-stats {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
        margin-bottom: 25px;
    }

    .drawer-stat {
        background: var(--admin-bg);
        border: 1px solid var(--admin-line);
        border-radius: 14px;
        padding: 16px;
        text-align: center;
        box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
    }

    .drawer-stat-value {
        font-size: 22px;
        font-weight: 800;
        color: var(--admin-dark);
    }

    .drawer-stat-value.is-money {
        color: var(--admin-success);
    }

    .drawer-stat-value.is-count {
        color: var(--admin-primary);
    }

    .drawer-stat-label {
        font-size: 11px;
        color: var(--admin-text-gray);
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .5px;
        margin-top: 4px;
    }

    .drawer-section-title {
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .5px;
        color: var(--admin-text-gray);
        margin-bottom: 12px;
    }

    .drawer-card {
        background: var(--admin-bg);
        border: 1px solid var(--admin-line);
        border-radius: 14px;
        padding: 16px;
        margin-bottom: 12px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
        transition: box-shadow .15s ease, border-color .15s ease;
    }

    .drawer-card:hover {
        border-color: #CBD5E1;
        box-shadow: 0 4px 14px rgba(15, 23, 42, .06);
    }

    .drawer-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        padding: 5px 0;
        font-size: 12px;
    }

    .drawer-total {
        display: flex;
        justify-content: space-between;
        border-top: 1px solid var(--admin-line);
        padding-top: 8px;
        margin-top: 8px;
        font-weight: 700;
        font-size: 13px;
    }

    .drawer-empty {
        text-align: center;
        padding: 30px 0;
        color: var(--admin-text-gray);
        font-size: 14px;
    }

    /* Summary strip above the table */
    .stat-strip {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: 12px;
        margin-bottom: 20px;
    }

    .stat-chip {
        background: #fff;
        border: 1px solid var(--admin-line);
        border-radius: 14px;
        padding: 14px 16px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        transition: var(--transition);
    }

    .stat-chip:hover {
        border-color: var(--admin-primary);
        box-shadow: 0 6px 18px rgba(79, 70, 229, 0.10);
    }

    .stat-chip b {
        display: block;
        font-size: 20px;
        font-weight: 800;
        color: var(--admin-primary-ink);
    }

    .stat-chip span {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .5px;
        color: var(--admin-text-gray);
    }

    /* Create / edit forms */
    .form-card {
        background: #fff;
        border: 1px solid var(--admin-line);
        border-radius: 20px;
        padding: 25px;
        margin-bottom: 22px;
    }

    .form-card h3 {
        font-size: 15px;
        font-weight: 700;
        color: var(--admin-dark);
        margin-bottom: 16px;
    }

    .form-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 14px;
        align-items: end;
    }

    .field {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .field label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .5px;
        color: var(--admin-text-gray);
    }

    .field textarea {
        min-height: 82px;
        resize: vertical;
    }

    .field-actions {
        display: flex;
        gap: 10px;
        align-items: end;
    }

    .thumb {
        width: 44px;
        height: 44px;
        border-radius: 10px;
        object-fit: cover;
        background: var(--admin-surface-2);
        display: block;
    }

    .empty-cell {
        text-align: center;
        color: var(--admin-text-gray);
        padding: 40px 0;
    }

    /* Layout polish shared across every list screen */
    tbody tr {
        transition: background .15s ease;
    }

    tbody tr:hover {
        background: var(--admin-bg);
    }

    tbody tr:last-child td {
        border-bottom: none;
    }

    .money,
    td .strong {
        font-variant-numeric: tabular-nums;
    }

    /* Sub-order / order reference chip */
    .ref-tag {
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        font-size: 11px;
        font-weight: 600;
        color: var(--admin-primary-ink);
        background: var(--admin-primary-soft);
        padding: 2px 8px;
        border-radius: 6px;
        white-space: nowrap;
    }

    /* Left-accent bar removed in favour of the bordered-card treatment above */

    /* Guidance line under an upload or input field. */
    .form-hint {
        font-size: 12px;
        color: var(--admin-fg-muted);
        margin: 4px 0 0;
    }
</style>