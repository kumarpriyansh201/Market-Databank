<style nonce="@cspNonce">
    .card-modern {
        background: var(--surface-card, #ffffff);
        border: 1px solid var(--gray-200, #e7dfd1);
        border-radius: 16px;
        box-shadow: 0 6px 20px rgba(17, 24, 39, 0.04);
        overflow: hidden;
    }
    .card-modern .card-header-custom,
    .card-modern .card-header-modern {
        padding: 1rem 1.35rem;
        border-bottom: 1px solid var(--gray-200, #e7dfd1);
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.65rem;
    }
    .card-modern .card-header-custom h6,
    .card-modern .card-header-custom h5,
    .card-modern .card-header-modern h5 {
        font-family: 'Space Grotesk Variable', sans-serif;
        font-weight: 700;
        margin: 0;
        color: var(--gray-900, #1c1917);
    }
    .card-modern .card-body-custom,
    .card-modern .card-body-modern {
        padding: 1.25rem 1.35rem;
    }
    .table-modern {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        margin-bottom: 0;
    }
    .table-modern thead th {
        background: var(--surface-subtle, #f8f6f1);
        padding: 0.72rem 1rem;
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.45px;
        color: var(--gray-500, #6b6356);
        font-weight: 700;
        border-bottom: 1px solid var(--gray-200, #e7dfd1);
        white-space: nowrap;
    }
    .table-modern tbody td {
        padding: 0.85rem 1rem;
        font-size: 0.875rem;
        border-bottom: 1px solid var(--gray-100, #f4f1ea);
        vertical-align: middle;
    }
    .badge-modern {
        padding: 0.28rem 0.62rem;
        border-radius: 6px;
        font-size: 0.72rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
    }
    .badge-approved, .badge-success { background: #d1fae5; color: #065f46; }
    .badge-pending, .badge-warning { background: #fef3c7; color: #92400e; }
    .badge-rejected, .badge-danger { background: #fee2e2; color: #991b1b; }
    .badge-info { background: #dbeafe; color: #1e40af; }
    .badge-primary { background: #ccfbf1; color: #115e59; }
    .btn-primary-modern {
        background: linear-gradient(135deg, #0d9488, #0f766e);
        color: #ffffff;
        border: 1px solid transparent;
        padding: 0.48rem 1.1rem;
        min-height: 38px;
        border-radius: 8px;
        font-size: 0.875rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.4rem;
        text-decoration: none;
    }
    .btn-primary-modern:hover { color: #ffffff; opacity: 0.94; }
    .btn-outline-modern {
        border: 1px solid var(--gray-300, #d2c6b1);
        background: #ffffff;
        color: var(--gray-700, #2f2c26);
        padding: 0.45rem 1rem;
        min-height: 38px;
        border-radius: 8px;
        font-size: 0.85rem;
        font-weight: 500;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.4rem;
        text-decoration: none;
    }
    .btn-outline-modern:hover { border-color: #0d9488; color: #0f766e; background: rgba(13, 148, 136, 0.05); }
    .btn-primary-modern.btn-sm,
    .btn-outline-modern.btn-sm {
        min-height: 34px;
        padding: 0.35rem 0.78rem;
        font-size: 0.82rem;
    }
    .market-ticker-strip {
        background: linear-gradient(90deg, #0f172a 0%, #134e4a 100%);
        color: #f8fafc;
        border-radius: 14px;
        padding: 0.85rem 1.15rem;
    }
    .market-disclaimer {
        font-size: 0.82rem;
        border-left: 3px solid #0d9488;
    }
    [data-theme="dark"] .badge-approved,
    [data-theme="dark"] .badge-success { background: rgba(16, 185, 129, 0.22); color: #6ee7b7; }
    [data-theme="dark"] .badge-pending,
    [data-theme="dark"] .badge-warning { background: rgba(245, 158, 11, 0.24); color: #fde68a; }
    [data-theme="dark"] .badge-rejected,
    [data-theme="dark"] .badge-danger { background: rgba(239, 68, 68, 0.24); color: #fca5a5; }
    [data-theme="dark"] .badge-primary { background: rgba(45, 212, 191, 0.22); color: #5eead4; }
    [data-theme="dark"] .badge-info { background: rgba(56, 189, 248, 0.22); color: #bae6fd; }
    [data-theme="dark"] .alert-info { background: rgba(14, 116, 144, 0.22); color: #cffafe; border-color: rgba(34, 211, 238, 0.28); }
    [data-theme="dark"] .alert-success { background: rgba(5, 150, 105, 0.22); color: #d1fae5; border-color: rgba(52, 211, 153, 0.28); }
    [data-theme="dark"] .alert-warning { background: rgba(217, 119, 6, 0.22); color: #fef3c7; border-color: rgba(251, 191, 36, 0.28); }
    [data-theme="dark"] .alert-light { background: rgba(30, 41, 59, 0.85); color: #cbd5e1; border-color: #334155 !important; }
    @media (max-width: 575.98px) {
        .card-modern .card-header-custom,
        .card-modern .card-body-custom { padding: 0.95rem 1rem; }
        .table-modern thead th,
        .table-modern tbody td { padding: 0.65rem 0.7rem; font-size: 0.82rem; }
    }
</style>