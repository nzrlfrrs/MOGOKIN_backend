<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin Dashboard') — MOGOKIN</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">
    
    <!-- Google Font Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Leaflet CSS jika dibutuhkan peta -->
    @stack('styles')

    <style>
        :root {
            --color-navy: #0B1B33;
            --color-brand-red: #E11D2E;
            --color-neutral-0: #FFFFFF;
            --color-neutral-50: #F8FAFC;
            --color-neutral-100: #F1F5F9;
            --color-neutral-200: #E2E8F0;
            --color-neutral-300: #CBD5E1;
            --color-neutral-500: #64748B;
            --color-neutral-600: #475569;
            --color-neutral-700: #334155;
            --color-green: #16A34A;
            --color-green-bg: #F0FDF4;
            --color-amber: #D97706;
            --color-amber-bg: #FFFBEB;
            --color-blue: #2563EB;
            --color-blue-bg: #EFF6FF;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            background-color: var(--color-neutral-50);
            color: var(--color-navy);
            min-height: 100vh;
            display: flex;
            overflow-x: hidden;
            font-size: 14px;
        }

        /* Sidebar 240px */
        .admin-sidebar {
            width: 240px;
            background-color: var(--color-navy);
            color: #FFFFFF;
            min-height: 100vh;
            flex-shrink: 0;
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0;
            bottom: 0;
            left: 0;
            z-index: 40;
            transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .sidebar-brand {
            height: 64px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 0 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        }

        .sidebar-nav {
            padding: 24px 12px;
            flex-grow: 1;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .nav-link-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            border-radius: 10px;
            color: var(--color-neutral-300);
            text-decoration: none;
            font-weight: 500;
            font-size: 14px;
            position: relative;
            transition: color 0.15s ease, background-color 0.15s ease;
        }

        .nav-link-item:focus-visible {
            outline: 2px solid #FFFFFF;
            outline-offset: -2px;
        }

        .nav-link-item:hover {
            color: #FFFFFF;
            background-color: rgba(255, 255, 255, 0.05);
        }

        .nav-link-item.active {
            color: #FFFFFF;
            background-color: rgba(225, 29, 46, 0.12);
            font-weight: 600;
        }

        .nav-link-item.active::before {
            content: '';
            position: absolute;
            left: 0;
            top: 6px;
            bottom: 6px;
            width: 4px;
            border-radius: 0 4px 4px 0;
            background-color: var(--color-brand-red);
        }

        /* Topbar 64px */
        .admin-main {
            margin-left: 240px;
            flex-grow: 1;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            background-color: var(--color-neutral-50);
            width: calc(100% - 240px);
            transition: margin-left 0.25s cubic-bezier(0.16, 1, 0.3, 1), width 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .admin-topbar {
            height: 64px;
            background-color: var(--color-neutral-0);
            border-bottom: 1px solid var(--color-neutral-200);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 32px;
            position: sticky;
            top: 0;
            z-index: 30;
        }

        .admin-content {
            padding: 32px;
            flex-grow: 1;
            max-width: 1440px;
            width: 100%;
            margin: 0 auto;
            animation: adminContentFadeIn 0.18s ease-out;
        }

        @keyframes adminContentFadeIn {
            from {
                opacity: 0;
                transform: translateY(4px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Badges */
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 9999px;
            font-size: 12px;
            font-weight: 600;
            line-height: 1;
        }
        .badge-success {
            background-color: var(--color-green-bg);
            color: var(--color-green);
            border: 1px solid #BBF7D0;
        }
        .badge-warning {
            background-color: var(--color-amber-bg);
            color: var(--color-amber);
            border: 1px solid #FDE68A;
        }
        .badge-danger {
            background-color: #FEF2F2;
            color: var(--color-brand-red);
            border: 1px solid #FECACA;
        }
        .badge-info {
            background-color: var(--color-blue-bg);
            color: var(--color-blue);
            border: 1px solid #BFDBFE;
        }

        /* Table */
        .admin-table-container {
            background: var(--color-neutral-0);
            border: 1px solid var(--color-neutral-200);
            border-radius: 16px;
            overflow-x: auto;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .admin-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 13px;
        }

        .admin-table th {
            background-color: var(--color-neutral-50);
            color: var(--color-neutral-500);
            font-weight: 600;
            padding: 14px 20px;
            border-bottom: 1px solid var(--color-neutral-200);
            text-transform: uppercase;
            font-size: 11px;
            letter-spacing: 0.05em;
        }

        .admin-table td {
            padding: 16px 20px;
            border-bottom: 1px solid var(--color-neutral-200);
            color: var(--color-neutral-700);
            vertical-align: middle;
            transition: background-color 0.12s ease;
        }

        .admin-table tr:last-child td {
            border-bottom: none;
        }

        .admin-table tr:hover td {
            background-color: #F8FAFC;
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 18px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, transform 0.1s ease, box-shadow 0.15s ease;
            border: none;
        }
        .btn:active:not(:disabled) {
            transform: translateY(1px);
        }
        .btn:focus-visible {
            outline: 2px solid var(--color-navy);
            outline-offset: 2px;
        }
        .btn-navy {
            background-color: var(--color-navy);
            color: #FFFFFF;
        }
        .btn-navy:hover {
            background-color: #071223;
        }
        .btn-outline {
            background-color: transparent;
            border: 1px solid var(--color-neutral-200);
            color: var(--color-neutral-700);
        }
        .btn-outline:hover {
            background-color: var(--color-neutral-100);
        }
        .btn-success {
            background-color: var(--color-green);
            color: #FFFFFF;
        }
        .btn-success:hover {
            background-color: #15803D;
        }
        .btn-danger {
            background-color: var(--color-brand-red);
            color: #FFFFFF;
        }
        .btn-danger:hover {
            background-color: #C81525;
        }

        /* Metric Card */
        .metric-card {
            background: var(--color-neutral-0);
            border: 1px solid var(--color-neutral-200);
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            display: flex;
            flex-direction: column;
            gap: 12px;
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
        }
        .metric-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(11, 27, 51, 0.08);
            border-color: var(--color-neutral-300);
        }
        .metric-label {
            font-size: 13px;
            font-weight: 600;
            color: var(--color-neutral-500);
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .metric-value {
            font-size: 32px;
            font-weight: 800;
            color: var(--color-navy);
            line-height: 1;
        }
        .metric-delta {
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        /* Admin Pagination Styling */
        .admin-pagination {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-family: inherit;
        }

        .pagination-numbers {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .pagination-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            height: 34px;
            padding: 0 12px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            color: var(--color-neutral-700);
            background-color: var(--color-neutral-0);
            border: 1px solid var(--color-neutral-200);
            text-decoration: none;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, transform 0.1s ease, box-shadow 0.15s ease;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03);
            cursor: pointer;
            user-select: none;
        }

        .pagination-btn:hover:not(.disabled) {
            background-color: var(--color-neutral-100);
            border-color: var(--color-neutral-300);
            color: var(--color-navy);
        }

        .pagination-btn:active:not(.disabled) {
            transform: translateY(1px);
        }

        .pagination-btn:focus-visible {
            outline: 2px solid var(--color-navy);
            outline-offset: 2px;
        }

        .pagination-btn.disabled {
            opacity: 0.45;
            cursor: not-allowed;
            background-color: var(--color-neutral-50);
            color: var(--color-neutral-400);
            border-color: var(--color-neutral-200);
            box-shadow: none;
        }

        .pagination-num {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 34px;
            height: 34px;
            padding: 0 6px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            color: var(--color-neutral-700);
            background-color: var(--color-neutral-0);
            border: 1px solid var(--color-neutral-200);
            text-decoration: none;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, transform 0.1s ease, box-shadow 0.15s ease;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03);
            user-select: none;
        }

        .pagination-num:hover:not(.active) {
            background-color: var(--color-neutral-100);
            border-color: var(--color-neutral-300);
            color: var(--color-navy);
        }

        .pagination-num:active:not(.active) {
            transform: translateY(1px);
        }

        .pagination-num:focus-visible {
            outline: 2px solid var(--color-navy);
            outline-offset: 2px;
        }

        .pagination-num.active {
            background-color: var(--color-navy);
            border-color: var(--color-navy);
            color: #FFFFFF;
            font-weight: 700;
            cursor: default;
            box-shadow: 0 1px 3px rgba(11, 27, 51, 0.2);
        }

        .pagination-dots {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 24px;
            height: 34px;
            color: var(--color-neutral-400);
            font-size: 13px;
            font-weight: 600;
        }

        /* Flash Alerts & Modals Micro-Interactions */
        .flash-alert {
            animation: flashAlertSlide 0.2s ease-out;
            transition: opacity 0.2s ease, transform 0.2s ease;
        }

        @keyframes flashAlertSlide {
            from {
                opacity: 0;
                transform: translateY(-6px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .modal-preview-backdrop > div,
        #reject-form-modal > div {
            animation: modalDialogPop 0.18s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @keyframes modalDialogPop {
            from {
                opacity: 0;
                transform: scale(0.96) translateY(6px);
            }
            to {
                opacity: 1;
                transform: scale(1) translateY(0);
            }
        }

        /* Fallback pencegah SVG membesar jika ada pagination default bawaan */
        nav[role="navigation"] svg {
            width: 14px !important;
            height: 14px !important;
            max-width: 14px !important;
            max-height: 14px !important;
            display: inline-block !important;
            vertical-align: middle !important;
        }

        /* Drawer Backdrop */
        .sidebar-backdrop {
            position: fixed;
            inset: 0;
            background-color: rgba(11, 27, 51, 0.45);
            backdrop-filter: blur(2px);
            -webkit-backdrop-filter: blur(2px);
            z-index: 45;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.2s ease;
        }

        .sidebar-backdrop.active {
            opacity: 1;
            pointer-events: auto;
        }

        /* Hamburger Button & Drawer Close Button */
        .sidebar-toggle-btn {
            display: none;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 38px;
            border-radius: 8px;
            border: 1px solid var(--color-neutral-200);
            background-color: var(--color-neutral-0);
            color: var(--color-navy);
            cursor: pointer;
            padding: 0;
            flex-shrink: 0;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, transform 0.1s ease;
        }

        .sidebar-toggle-btn:hover {
            background-color: var(--color-neutral-100);
            border-color: var(--color-neutral-300);
        }

        .sidebar-toggle-btn:active {
            transform: translateY(1px);
        }

        .sidebar-toggle-btn:focus-visible {
            outline: 2px solid var(--color-navy);
            outline-offset: 2px;
        }

        .sidebar-close-btn {
            display: none;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            border-radius: 6px;
            border: none;
            background: rgba(255, 255, 255, 0.08);
            color: var(--color-neutral-300);
            cursor: pointer;
            padding: 0;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .sidebar-close-btn:hover {
            background-color: rgba(255, 255, 255, 0.16);
            color: #FFFFFF;
        }

        .sidebar-close-btn:focus-visible {
            outline: 2px solid #FFFFFF;
            outline-offset: -2px;
        }

        /* Metrics Grid Responsiveness */
        .metrics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
        }

        /* Responsive Drawer Layout (<= 1024px) */
        @media (max-width: 1024px) {
            .admin-sidebar {
                transform: translateX(-100%);
                box-shadow: 0 0 24px rgba(0, 0, 0, 0.3);
                z-index: 50;
            }

            .admin-sidebar.open {
                transform: translateX(0);
            }

            .admin-main {
                margin-left: 0;
                width: 100%;
            }

            .admin-topbar {
                padding: 0 16px;
            }

            .admin-content {
                padding: 16px;
            }

            .sidebar-toggle-btn {
                display: inline-flex;
            }

            .sidebar-close-btn {
                display: inline-flex;
            }
        }

        @media (max-width: 640px) {
            .metrics-grid {
                grid-template-columns: 1fr;
                gap: 16px;
            }

            .topbar-user-info {
                display: none;
            }
        }

        /* Aksesibilitas: Matikan animasi & transisi saat user memilih preferensi reduced motion */
        @media (prefers-reduced-motion: reduce) {
            *,
            *::before,
            *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
                scroll-behavior: auto !important;
            }

            .admin-sidebar,
            .admin-main,
            .sidebar-backdrop {
                transition: none !important;
            }

            .admin-content,
            .flash-alert,
            .modal-preview-backdrop > div,
            #reject-form-modal > div {
                animation: none !important;
            }

            .metric-card:hover,
            .btn:active,
            .pagination-btn:active,
            .pagination-num:active {
                transform: none !important;
            }
        }
    </style>
</head>
<body>
    <!-- Backdrop untuk Drawer di Layar <= 1024px -->
    <div id="sidebar-backdrop" class="sidebar-backdrop" aria-hidden="true"></div>

    <!-- Sidebar (240px) -->
    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Navigasi Utama">
        <!-- Brand -->
        <div class="sidebar-brand">
            <div style="display: flex; align-items: center; gap: 10px;">
                <img src="{{ asset('images/logo.png') }}" alt="MOGOKIN Logo" style="width: 28px; height: 28px; object-fit: contain;">
                <span style="font-size: 18px; font-weight: 800; letter-spacing: -0.02em; color: #FFFFFF;">MOGOKIN</span>
                <span style="background-color: var(--color-brand-red); color: white; font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 9999px;">ADMIN</span>
            </div>
            <button type="button" id="sidebar-close" class="sidebar-close-btn" aria-label="Tutup Menu Navigasi">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            </button>
        </div>

        <!-- Navigation Menu -->
        <nav class="sidebar-nav">
            <div style="font-size: 11px; font-weight: 700; color: var(--color-neutral-400); text-transform: uppercase; letter-spacing: 0.08em; padding: 4px 16px 6px;">Menu Utama</div>

            <!-- Ringkasan (A02) -->
            <a href="{{ route('admin.overview') }}" class="nav-link-item {{ request()->routeIs('admin.overview') ? 'active' : '' }}">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="3" width="7" height="7"></rect>
                    <rect x="14" y="3" width="7" height="7"></rect>
                    <rect x="14" y="14" width="7" height="7"></rect>
                    <rect x="3" y="14" width="7" height="7"></rect>
                </svg>
                <span>Ringkasan</span>
            </a>

            <!-- Data Bengkel (A03) -->
            <a href="{{ route('admin.bengkel.index') }}" class="nav-link-item {{ request()->routeIs('admin.bengkel.*') ? 'active' : '' }}">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                    <polyline points="9 22 9 12 15 12 15 22"></polyline>
                </svg>
                <span>Data Bengkel</span>
            </a>

            <!-- Transaksi (A04) -->
            <a href="{{ route('admin.transaksi.index') }}" class="nav-link-item {{ request()->routeIs('admin.transaksi.*') ? 'active' : '' }}">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="2" y="5" width="20" height="14" rx="2"></rect>
                    <line x1="2" y1="10" x2="22" y2="10"></line>
                </svg>
                <span>Transaksi</span>
            </a>

            <div style="font-size: 11px; font-weight: 700; color: var(--color-neutral-400); text-transform: uppercase; letter-spacing: 0.08em; padding: 12px 16px 6px; border-top: 1px solid rgba(255, 255, 255, 0.08); margin-top: 6px;">Manajemen Akun</div>

            <!-- Data Pengguna (A06) -->
            <a href="{{ route('admin.users.index') }}" class="nav-link-item {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="9" cy="7" r="4"></circle>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                </svg>
                <span>Data Pengguna</span>
            </a>

            <!-- Administrator -->
            <a href="{{ route('admin.administrators.index') }}" class="nav-link-item {{ request()->routeIs('admin.administrators.*') ? 'active' : '' }}">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                </svg>
                <span>Administrator</span>
            </a>
        </nav>

        <!-- Sidebar Footer -->
        <div style="padding: 20px; border-top: 1px solid rgba(255, 255, 255, 0.08);">
            <div style="font-size: 11px; color: var(--color-neutral-500);">MOGOKIN Admin v1.0</div>
            <div style="font-size: 11px; color: var(--color-neutral-300);">PBL-202601-07 Polines</div>
        </div>
    </aside>

    <!-- Main Container -->
    <div class="admin-main">
        <!-- Topbar 64px -->
        <header class="admin-topbar">
            <div style="display: flex; align-items: center; gap: 12px;">
                <button type="button" id="sidebar-toggle" class="sidebar-toggle-btn" aria-label="Buka Menu Navigasi" aria-expanded="false" aria-controls="admin-sidebar">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
                <h2 style="font-size: 18px; font-weight: 700; color: var(--color-navy); margin: 0;">@yield('page_title', 'Dashboard')</h2>
            </div>

            <div style="display: flex; align-items: center; gap: 16px;">
                <!-- Identitas Admin -->
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; border-radius: 50%; background-color: var(--color-neutral-200); display: flex; align-items: center; justify-content: center; font-weight: 700; color: var(--color-navy); font-size: 14px;">
                        A
                    </div>
                    <div class="topbar-user-info">
                        <div style="font-weight: 600; font-size: 13px; color: var(--color-navy);">{{ Auth::user()->name }}</div>
                        <div style="font-size: 11px; color: var(--color-neutral-500);">Administrator</div>
                    </div>
                </div>

                <!-- Tombol Keluar -->
                <form action="{{ route('admin.logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-outline" style="padding: 7px 14px; font-size: 12px; gap: 6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                            <polyline points="16 17 21 12 16 7"></polyline>
                            <line x1="21" y1="12" x2="9" y2="12"></line>
                        </svg>
                        <span>Keluar</span>
                    </button>
                </form>
            </div>
        </header>

        <!-- Area Konten Halaman -->
        <main class="admin-content">
            <!-- Flash Message -->
            @if(session('success'))
                <div class="flash-alert flash-alert-success" style="background-color: var(--color-green-bg); border: 1px solid #BBF7D0; color: #166534; padding: 12px 18px; border-radius: 12px; font-size: 13px; margin-bottom: 24px; display: flex; align-items: center; gap: 10px;">
                    <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                    </svg>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if(session('error'))
                <div class="flash-alert flash-alert-danger" style="background-color: #FEF2F2; border: 1px solid #FECACA; color: #991B1B; padding: 12px 18px; border-radius: 12px; font-size: 13px; margin-bottom: 24px; display: flex; align-items: center; gap: 10px;">
                    <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                    </svg>
                    <span>{{ session('error') }}</span>
                </div>
            @endif

            @yield('content')
        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const sidebar = document.getElementById('admin-sidebar');
            const toggleBtn = document.getElementById('sidebar-toggle');
            const closeBtn = document.getElementById('sidebar-close');
            const backdrop = document.getElementById('sidebar-backdrop');

            function openSidebar() {
                if (sidebar) sidebar.classList.add('open');
                if (backdrop) backdrop.classList.add('active');
                if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'true');
                document.body.style.overflow = 'hidden';
            }

            function closeSidebar() {
                if (sidebar) sidebar.classList.remove('open');
                if (backdrop) backdrop.classList.remove('active');
                if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'false');
                document.body.style.overflow = '';
            }

            if (toggleBtn) {
                toggleBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    if (sidebar && sidebar.classList.contains('open')) {
                        closeSidebar();
                    } else {
                        openSidebar();
                    }
                });
            }

            if (closeBtn) {
                closeBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    closeSidebar();
                });
            }

            if (backdrop) {
                backdrop.addEventListener('click', closeSidebar);
            }

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && sidebar && sidebar.classList.contains('open')) {
                    closeSidebar();
                }
            });

            window.addEventListener('resize', function () {
                if (window.innerWidth > 1024 && sidebar && sidebar.classList.contains('open')) {
                    closeSidebar();
                }
            });
        });
    </script>
    @stack('scripts')
</body>
</html>
