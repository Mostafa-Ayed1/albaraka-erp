<style>
    .brk-period-bar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        padding-bottom: 1rem;
        border-bottom: 2px solid #e2e8f0;
    }
    .dark .brk-period-bar {
        border-bottom-color: rgba(255, 255, 255, 0.14);
    }
    .brk-period-segmented {
        display: inline-flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.45rem;
        padding: 0.4rem;
        border-radius: 0.95rem;
        background-color: #e2e8f0;
        border: 1.5px solid #cbd5e1;
    }
    .dark .brk-period-segmented {
        background-color: rgba(255, 255, 255, 0.06);
        border-color: rgba(255, 255, 255, 0.15);
    }
    .brk-period-btn {
        min-height: 44px;
        padding: 0.5rem 1.4rem;
        border-radius: 0.7rem;
        font-size: 1rem;
        font-weight: 800;
        cursor: pointer;
        border: 1.5px solid transparent;
        transition: transform 0.12s ease, box-shadow 0.15s ease, background-color 0.15s ease;
    }
    .brk-period-btn.is-active {
        background: linear-gradient(135deg, #0f766e 0%, #0d9488 100%);
        color: #ffffff;
        box-shadow: 0 6px 14px -4px rgba(13, 148, 136, 0.5);
    }
    .brk-period-btn.is-inactive {
        background-color: #ffffff;
        color: #0f172a;
        border-color: #cbd5e1;
    }
    .brk-period-btn.is-inactive:hover {
        background-color: #f8fafc;
        border-color: #0d9488;
        color: #0f766e;
    }
    .dark .brk-period-btn.is-inactive {
        background-color: #111827;
        color: #f8fafc;
        border-color: #374151;
    }
    .brk-period-range-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.55rem 1rem;
        border-radius: 0.75rem;
        background-color: #ecfdf5;
        border: 1.5px solid #6ee7b7;
        color: #065f46;
        font-size: 0.95rem;
        font-weight: 800;
    }
    .dark .brk-period-range-badge {
        background-color: rgba(16, 185, 129, 0.14);
        border-color: rgba(52, 211, 153, 0.45);
        color: #a7f3d0;
    }
    .brk-filter-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 0.95rem;
    }
    .brk-filter-field {
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 0.45rem;
        padding: 0.75rem 0.95rem;
        border-radius: 0.8rem;
        background-color: #f8fafc;
        border: 1.5px solid #cbd5e1;
    }
    .brk-filter-field:focus-within {
        border-color: #0f766e;
        background-color: #ffffff;
        box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.14);
    }
    .dark .brk-filter-field {
        background-color: rgba(255, 255, 255, 0.04);
        border-color: rgba(255, 255, 255, 0.16);
    }
    .brk-filter-label {
        display: block;
        font-size: 0.95rem;
        font-weight: 800;
        color: #0f172a;
    }
    .dark .brk-filter-label {
        color: #f8fafc;
    }
    .brk-filter-control {
        width: 100%;
        height: 44px;
        padding: 0.45rem 0.75rem;
        border-radius: 0.55rem;
        border: 1.5px solid #94a3b8;
        background-color: #ffffff;
        color: #0f172a;
        font-size: 1rem;
        font-weight: 700;
        outline: none;
    }
    .brk-filter-control:focus {
        border-color: #0f766e;
    }
    .dark .brk-filter-control {
        background-color: #111827;
        border-color: #4b5563;
        color: #f8fafc;
    }
    .brk-kpi-card {
        border-radius: 1rem;
        padding: 1.25rem 1.4rem;
        background: #ffffff;
        border: 2px solid #cbd5e1;
        text-align: center;
        box-shadow: 0 4px 12px -4px rgba(15, 23, 42, 0.08);
    }
    .dark .brk-kpi-card {
        background: rgba(255, 255, 255, 0.05);
        border-color: rgba(255, 255, 255, 0.18);
    }
    .brk-kpi-title {
        font-size: 1.02rem;
        font-weight: 800;
        color: #1e293b;
    }
    .dark .brk-kpi-title {
        color: #e2e8f0;
    }
    .brk-accessible-table {
        width: 100%;
        border-collapse: collapse;
        text-align: center;
        font-size: 1.04rem;
    }
    .brk-accessible-table th,
    .brk-accessible-table td {
        padding: 1rem 1.2rem;
        border-inline-end: 1.5px solid #cbd5e1;
        border-bottom: 1.5px solid #cbd5e1;
        white-space: nowrap;
        vertical-align: middle;
    }
    .brk-accessible-table th:last-child,
    .brk-accessible-table td:last-child {
        border-inline-end: none;
    }
    .brk-accessible-table thead th {
        background-color: #1e293b;
        color: #ffffff;
        font-size: 1.02rem;
        font-weight: 800;
        letter-spacing: 0.01em;
        border-inline-end-color: rgba(255, 255, 255, 0.22);
        border-bottom: 2px solid #0f172a;
    }
    .brk-accessible-table tbody td {
        color: #0f172a;
        font-weight: 700;
    }
    .brk-accessible-table tbody tr:nth-child(odd) {
        background-color: #ffffff;
    }
    .brk-accessible-table tbody tr:nth-child(even) {
        background-color: #f1f5f9;
    }
    .brk-accessible-table tbody tr:hover {
        background-color: #dbeafe;
    }
    .dark .brk-accessible-table thead th {
        background-color: #0f172a;
        color: #ffffff;
        border-bottom-color: rgba(255, 255, 255, 0.2);
    }
    .dark .brk-accessible-table tbody td {
        color: #f8fafc;
        border-inline-end-color: rgba(255, 255, 255, 0.14);
        border-bottom-color: rgba(255, 255, 255, 0.14);
    }
    .dark .brk-accessible-table tbody tr:nth-child(odd) {
        background-color: rgba(255, 255, 255, 0.02);
    }
    .dark .brk-accessible-table tbody tr:nth-child(even) {
        background-color: rgba(255, 255, 255, 0.05);
    }
    .dark .brk-accessible-table tbody tr:hover {
        background-color: rgba(59, 130, 246, 0.16);
    }
    .brk-money-blue {
        color: #1e40af;
        font-weight: 900;
        font-size: 1.08rem;
    }
    .dark .brk-money-blue {
        color: #93c5fd;
    }
    .brk-money-red {
        color: #be123c;
        font-weight: 900;
        font-size: 1.08rem;
    }
    .dark .brk-money-red {
        color: #fda4af;
    }
    .brk-money-green {
        color: #047857;
        font-weight: 900;
        font-size: 1.08rem;
    }
    .dark .brk-money-green {
        color: #6ee7b7;
    }
    .brk-money-amber-badge {
        display: inline-block;
        padding: 0.3rem 0.85rem;
        border-radius: 0.6rem;
        background-color: #fef3c7;
        border: 1.5px solid #d97706;
        color: #9a3412;
        font-weight: 900;
        font-size: 1.12rem;
    }
    .dark .brk-money-amber-badge {
        background-color: rgba(217, 119, 6, 0.22);
        border-color: #fbbf24;
        color: #fde68a;
    }
    .brk-pct-badge {
        display: inline-block;
        padding: 0.28rem 0.75rem;
        border-radius: 0.55rem;
        background-color: #e2e8f0;
        border: 1.5px solid #94a3b8;
        color: #0f172a;
        font-weight: 800;
        font-size: 1rem;
    }
    .dark .brk-pct-badge {
        background-color: rgba(255, 255, 255, 0.12);
        border-color: rgba(255, 255, 255, 0.28);
        color: #f8fafc;
    }
    .brk-subtext {
        font-size: 0.9rem;
        font-weight: 700;
        color: #334155;
        margin-top: 3px;
    }
    .dark .brk-subtext {
        color: #cbd5e1;
    }
    .brk-pill {
        display: inline-block;
        padding: 0.3rem 0.85rem;
        border-radius: 9999px;
        font-size: 0.88rem;
        font-weight: 800;
        border: 1.5px solid currentColor;
    }
</style>
