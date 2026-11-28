<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') - Admin Panel</title>

    <!-- Favicon -->
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

    <style>
        :root {
            /* Storefront palette, mirrored from frontend/src/index.css so the panel
               and the shop read as one product. */
            --admin-primary: #4f46e5;
            /* brand */
            --admin-primary-hover: #4338ca;
            /* brand-hover */
            --admin-primary-soft: #eceafe;
            /* brand-soft */
            --admin-primary-ink: #3730a3;
            /* brand-ink */
            --admin-bg: #f6f6f3;
            /* bg */
            --admin-dark: #15151c;
            /* fg / sidebar chrome */
            --admin-dark-accent: #262633;
            /* raised panel inside the dark chrome */
            --admin-text-gray: #80808c;
            /* fg-subtle */
            --admin-white: #ffffff;
            /* surface */
            --admin-surface-2: #f0f0ec;
            --admin-border-dark: rgba(255, 255, 255, 0.1);
            --admin-line: #e4e4dd;
            --admin-fg-muted: #51515e;
            --admin-accent: #ff5a36;
            --admin-accent-soft: #ffe9e3;
            --admin-success: #12a05c;
            --admin-success-soft: #e0f6ea;
            --admin-success-ink: #0b6f40;
            --admin-warning: #d98a0b;
            --admin-warning-soft: #fdf0d3;
            --admin-warning-ink: #8a5600;
            --admin-danger: #e0364e;
            --admin-danger-soft: #fde5e9;
            --admin-danger-ink: #a3182c;
            --admin-info: #0e8fd1;
            --admin-info-soft: #dff2fc;
            --admin-info-ink: #0a6296;
            --admin-ring: rgba(79, 70, 229, 0.28);
            --sidebar-width-expanded: 280px;
            --sidebar-width-collapsed: 85px;
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }

        ::-webkit-scrollbar-track {
            background: transparent;
        }

        ::-webkit-scrollbar-thumb {
            background: rgba(79, 70, 229, 0.45);
            border-radius: 20px;
            border: 2px solid transparent;
            background-clip: content-box;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: var(--admin-primary);
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: var(--admin-bg);
            color: var(--admin-dark);
            overflow-x: hidden;
        }

        /* Sidebar Styling */
        .sidebar {
            width: var(--sidebar-width-expanded);
            background: var(--admin-dark);
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            display: flex;
            flex-direction: column;
            transition: var(--transition);
            z-index: 1000;
            color: var(--admin-white);
        }

        .sidebar.collapsed {
            width: var(--sidebar-width-collapsed);
        }

        /* Header Section */
        .sidebar-header {
            padding: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            height: 85px;
            border-bottom: 1px solid var(--admin-border-dark);
        }

        .logo-area {
            display: flex;
            align-items: center;
            gap: 12px;
            overflow: hidden;
            white-space: nowrap;
            transition: var(--transition);
            text-decoration: none;
            font-size: 24px;
            font-weight: 800;
            color: var(--admin-white);
        }

        .logo-area span {
            color: var(--admin-primary);
        }

        .sidebar.collapsed .logo-area {
            opacity: 0;
            width: 0;
            pointer-events: none;
        }

        .toggle-btn {
            background: var(--admin-dark-accent);
            border: none;
            cursor: pointer;
            color: var(--admin-white);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 8px;
            border-radius: 8px;
            transition: var(--transition);
        }

        .sidebar.collapsed .toggle-btn {
            margin: 0 auto;
        }

        .toggle-btn:hover {
            background: var(--admin-primary);
        }

        /* User Profile Section */
        .user-profile {
            padding: 25px 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            transition: var(--transition);
            border-bottom: 1px solid var(--admin-border-dark);
            margin-bottom: 10px;
        }

        .avatar {
            width: 45px;
            height: 45px;
            background: linear-gradient(135deg, var(--admin-primary), #8b8cff);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 18px;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.3);
        }

        .user-info {
            overflow: hidden;
            transition: var(--transition);
            flex: 1;
        }

        .user-info p {
            font-size: 11px;
            color: var(--admin-text-gray);
            margin: 0;
            white-space: nowrap;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .user-info h4 {
            font-size: 14px;
            font-weight: 600;
            color: var(--admin-white);
            margin: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .topbar-user {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .topbar-avatar {
            width: 44px;
            height: 44px;
            background: linear-gradient(135deg, var(--admin-primary), #8b8cff);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 18px;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.3);
        }

        .topbar-user-meta {
            overflow: hidden;
        }

        .topbar-user-meta p {
            font-size: 11px;
            color: var(--admin-fg-muted);
            margin: 0;
            white-space: nowrap;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .topbar-user-meta h4 {
            font-size: 14px;
            font-weight: 600;
            color: var(--admin-dark);
            margin: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            max-width: 160px;
        }

        .profile-dropdown {
            position: relative;
        }

        .profile-trigger {
            display: flex;
            align-items: center;
            gap: 12px;
            background: transparent;
            border: none;
            padding: 4px;
            border-radius: 12px;
            cursor: pointer;
            color: inherit;
            transition: var(--transition);
        }

        .profile-trigger:hover {
            background: rgba(15, 23, 42, 0.05);
        }

        .profile-caret {
            color: var(--admin-fg-muted);
            transition: transform .2s ease;
        }

        .profile-trigger[aria-expanded="true"] .profile-caret {
            transform: rotate(180deg);
        }

        .profile-menu {
            position: absolute;
            top: calc(100% + 12px);
            right: 0;
            min-width: 256px;
            background: white;
            border: 1px solid var(--admin-line);
            border-radius: 16px;
            box-shadow: 0 18px 45px rgba(15, 23, 42, .18);
            padding: 8px;
            opacity: 0;
            visibility: hidden;
            transform: translateY(8px);
            transition: opacity .18s ease, transform .18s ease, visibility .18s;
            z-index: 1000;
        }

        .profile-menu.active {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .profile-menu-header {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 12px;
        }

        .profile-menu-id {
            overflow: hidden;
        }

        .profile-menu-id h4 {
            margin: 0;
            font-size: 14px;
            font-weight: 700;
            color: var(--admin-dark);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .profile-menu-id p {
            margin: 2px 0 6px;
            font-size: 12px;
            color: var(--admin-fg-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .profile-role {
            display: inline-block;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .5px;
            color: var(--admin-primary);
            background: var(--admin-primary-soft);
            padding: 3px 8px;
            border-radius: 999px;
        }

        .profile-menu-divider {
            height: 1px;
            background: var(--admin-line);
            margin: 6px 4px;
        }

        .profile-menu-item {
            display: flex;
            align-items: center;
            gap: 10px;
            width: 100%;
            padding: 10px 12px;
            border: none;
            background: transparent;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            color: var(--admin-dark);
            text-decoration: none;
            cursor: pointer;
            text-align: left;
        }

        .profile-menu-item svg {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
        }

        .profile-menu-item:hover {
            background: var(--admin-bg);
        }

        .profile-menu-danger {
            color: var(--admin-danger);
        }

        .profile-menu-danger:hover {
            background: rgba(224, 54, 78, 0.08);
        }

        #admin-logout-form {
            margin: 0;
        }

        .sidebar.collapsed .user-profile {
            justify-content: center;
            padding: 25px 10px;
        }

        .sidebar.collapsed .user-info {
            width: 0;
            opacity: 0;
            display: none;
        }

        /* Navigation Menu */
        .nav-menu {
            list-style: none;
            padding: 10px 15px;
            flex: 1;
            min-height: 0;
            overflow-y: auto;
            overflow-x: hidden;
            -webkit-overflow-scrolling: touch;
        }

        .nav-menu::-webkit-scrollbar {
            width: 6px;
        }

        .nav-menu::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.18);
            border-radius: 999px;
        }

        .sidebar.collapsed .nav-menu {
            padding: 10px 10px;
        }

        .nav-item {
            margin-bottom: 8px;
        }

        .nav-link {
            display: flex;
            align-items: center;
            padding: 12px 18px;
            color: var(--admin-text-gray);
            text-decoration: none;
            border-radius: 12px;
            transition: var(--transition);
            font-weight: 500;
            white-space: nowrap;
            gap: 15px;
        }

        .nav-link svg {
            width: 22px;
            height: 22px;
            flex-shrink: 0;
            transition: var(--transition);
        }

        .nav-link span {
            transition: var(--transition);
            opacity: 1;
        }

        .sidebar.collapsed .nav-link span {
            display: none;
        }

        .sidebar.collapsed .nav-link {
            justify-content: center;
            padding: 14px 0;
        }

        .nav-link:hover {
            color: var(--admin-white);
            background: rgba(255, 255, 255, 0.06);
        }

        .nav-link.active {
            background: rgba(79, 70, 229, 0.15);
            color: var(--admin-primary);
            font-weight: 600;
        }

        /* Bottom Section */
        .sidebar-footer {
            padding: 20px 15px;
            border-top: 1px solid var(--admin-border-dark);
        }

        .sidebar.collapsed .sidebar-footer {
            padding: 20px 10px;
        }

        .logout-link {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 12px 18px;
            color: var(--admin-danger);
            text-decoration: none;
            border-radius: 12px;
            transition: var(--transition);
            font-weight: 600;
            background: none;
            border: none;
            width: 100%;
            cursor: pointer;
            font-family: inherit;
            font-size: 15px;
        }

        .logout-link svg {
            width: 20px;
            height: 20px;
            flex-shrink: 0;
        }

        .logout-link:hover {
            background: rgba(224, 54, 78, 0.1);
        }

        .sidebar.collapsed .logout-link {
            justify-content: center;
            padding: 14px 0;
        }

        .sidebar.collapsed .logout-link span {
            display: none;
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: var(--sidebar-width-expanded);
            padding: 125px 40px 40px 40px;
            transition: var(--transition);
        }

        .sidebar.collapsed+.main-content {
            margin-left: var(--sidebar-width-collapsed);
        }

        /* Dropdown Menu Styling */
        .dropdown-menu {
            list-style: none;
            padding-left: 0;
            max-height: 0;
            overflow: hidden;
            transition: var(--transition);
            opacity: 0;
            background: rgba(0, 0, 0, 0.2);
            margin: 0 10px;
            border-radius: 12px;
        }

        .dropdown-menu.active {
            max-height: 260px;
            opacity: 1;
            padding: 8px 0;
            margin-top: 5px;
            margin-bottom: 10px;
            overflow-y: auto;
            overscroll-behavior: contain;
        }

        .dropdown-menu::-webkit-scrollbar {
            width: 4px;
        }

        .dropdown-menu::-webkit-scrollbar-track {
            background: transparent;
        }

        .dropdown-menu::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
        }

        .dropdown-item {
            margin: 0 5px;
        }

        .dropdown-link {
            display: flex;
            align-items: center;
            padding: 10px 15px 10px 45px;
            color: var(--admin-text-gray);
            text-decoration: none;
            border-radius: 10px;
            transition: var(--transition);
            font-size: 13px;
            font-weight: 500;
        }

        .dropdown-link:hover {
            color: var(--admin-white);
            background: rgba(255, 255, 255, 0.05);
        }

        .dropdown-link.active {
            color: var(--admin-primary);
            background: rgba(79, 70, 229, 0.05);
        }

        /* Dropdown Arrow */
        .dropdown-arrow {
            margin-left: auto;
            width: 16px;
            height: 16px;
            transition: var(--transition);
            opacity: 0.7;
        }

        .nav-link.dropdown-open .dropdown-arrow {
            transform: rotate(180deg);
        }

        .sidebar.collapsed .dropdown-menu {
            display: none;
        }

        .sidebar.collapsed .dropdown-arrow {
            display: none;
        }

        /* Settings Flyout Popup (collapsed sidebar) */
        .settings-flyout {
            position: fixed;
            left: var(--sidebar-width-collapsed);
            background: var(--admin-dark);
            border-radius: 16px;
            padding: 8px;
            min-width: 220px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
            opacity: 0;
            visibility: hidden;
            transform: translateX(-10px);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            z-index: 1001;
            border: 1px solid var(--admin-border-dark);
        }

        .settings-flyout.active {
            opacity: 1;
            visibility: visible;
            transform: translateX(8px);
        }

        .flyout-header {
            padding: 10px 14px 8px;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: var(--admin-text-gray);
            border-bottom: 1px solid var(--admin-border-dark);
            margin-bottom: 4px;
        }

        .flyout-link {
            display: block;
            padding: 10px 14px;
            color: var(--admin-text-gray);
            text-decoration: none;
            border-radius: 10px;
            transition: all 0.2s;
            font-size: 13px;
            font-weight: 500;
        }

        .flyout-link:hover {
            color: var(--admin-white);
            background: rgba(255, 255, 255, 0.08);
        }

        .flyout-link.active {
            color: var(--admin-primary);
            background: rgba(79, 70, 229, 0.12);
            font-weight: 600;
        }

        /* Admin Topbar */
        .admin-topbar {
            position: fixed;
            top: 0;
            right: 0;
            left: var(--sidebar-width-expanded);
            height: 85px;
            background: rgba(255, 255, 255, 0.71);
            backdrop-filter: blur(10px);
            box-shadow: 0 4px 25px rgba(0, 0, 0, 0.06);
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 40px;
            z-index: 900;
            transition: var(--transition);
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }

        .sidebar.collapsed+.main-content .admin-topbar {
            left: var(--sidebar-width-collapsed);
        }

        .notification-dropdown {
            position: relative;
        }

        .bell-btn {
            background: white;
            border: none;
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            cursor: pointer;
            position: relative;
            color: var(--admin-text-gray);
            transition: var(--transition);
        }

        .bell-btn:hover {
            color: var(--admin-primary);
        }

        .bell-badge {
            position: absolute;
            top: -2px;
            right: -2px;
            background: var(--admin-danger);
            color: white;
            font-size: 10px;
            font-weight: bold;
            /* Elastic rather than a fixed 18px square: a single digit stays a
               perfect circle, "12" or "99+" grows into a pill instead of
               spilling outside the red dot. */
            min-width: 18px;
            height: 18px;
            padding: 0 5px;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid var(--admin-bg);
            line-height: 1;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .bell-badge.is-hidden {
            display: none !important;
        }

        .bell-menu {
            position: absolute;
            top: 120%;
            right: 0;
            width: 320px;
            background: white;
            border-radius: 16px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
            opacity: 0;
            visibility: hidden;
            transform: translateY(10px);
            transition: var(--transition);
            z-index: 1000;
            overflow: hidden;
        }

        .bell-menu.active {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .bell-menu-header {
            padding: 15px 20px;
            border-bottom: 1px solid var(--admin-line);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .bell-menu-header h4 {
            font-size: 14px;
            color: var(--admin-dark);
            margin: 0;
        }

        .bell-menu-header span {
            background: rgba(79, 70, 229, 0.1);
            color: var(--admin-primary);
            font-size: 11px;
            font-weight: 600;
            padding: 4px 8px;
            border-radius: 20px;
        }

        .bell-menu-body {
            max-height: 300px;
            overflow-y: auto;
        }

        .notification-item {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 15px 20px;
            text-decoration: none;
            border-bottom: 1px solid var(--admin-line);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            overflow: hidden;
            max-height: 200px;
        }

        .notification-item:hover {
            background: var(--admin-surface-2);
        }

        .notif-icon-wrapper {
            position: relative;
            width: 36px;
            height: 36px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            user-select: none;
            -webkit-user-drag: none;
        }

        .notif-icon {
            width: 36px;
            height: 36px;
            flex-shrink: 0;
            background: var(--admin-success-soft);
            color: var(--admin-success);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: transform 0.2s;
        }

        .notif-icon-wrapper:active .notif-icon {
            transform: scale(0.9);
        }

        .progress-ring {
            position: absolute;
            top: -2px;
            left: -2px;
            width: 40px;
            height: 40px;
            transform: rotate(-90deg);
            pointer-events: none;
        }

        .progress-ring__circle {
            stroke: var(--admin-primary);
            stroke-width: 2.5;
            fill: transparent;
            stroke-dasharray: 113.1;
            /* 2 * PI * 18 */
            stroke-dashoffset: 113.1;
            transition: none;
        }

        .notif-icon-wrapper.pressing .progress-ring__circle {
            transition: stroke-dashoffset 3s linear;
            /* Hold for 3 seconds */
            stroke-dashoffset: 0;
        }

        .notif-icon .icon-close {
            display: none !important;
        }

        .notif-icon-wrapper.pressing .notif-icon .icon-arrow {
            display: none !important;
        }

        .notif-icon-wrapper.pressing .notif-icon .icon-close {
            display: block !important;
        }

        .notif-content p {
            margin: 0 0 5px 0;
            font-size: 13px;
            color: var(--admin-dark);
            line-height: 1.4;
        }

        .notif-content span {
            font-size: 11px;
            color: var(--admin-text-gray);
        }

        .no-notif {
            padding: 30px;
            text-align: center;
            color: var(--admin-text-gray);
            font-size: 13px;
        }

        /* Mobile off-canvas controls */
        .mobile-menu-btn {
            display: none;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            border: 1px solid var(--admin-line);
            background: var(--admin-white);
            border-radius: 10px;
            color: var(--admin-dark);
            cursor: pointer;
            flex-shrink: 0;
        }

        .mobile-menu-btn:hover {
            background: var(--admin-bg);
        }

        .sidebar-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(2, 6, 23, 0.55);
            opacity: 0;
            visibility: hidden;
            transition: opacity .25s ease, visibility .25s;
            z-index: 999;
        }

        .sidebar-backdrop.active {
            opacity: 1;
            visibility: visible;
        }

        @media (max-width: 768px) {
            .sidebar {
                left: -100%;
                width: min(var(--sidebar-width-expanded), 84vw);
            }

            .sidebar.mobile-active {
                left: 0;
                width: min(var(--sidebar-width-expanded), 84vw);
                box-shadow: 6px 0 30px rgba(2, 6, 23, 0.4);
            }

            .mobile-menu-btn {
                display: inline-flex;
            }

            .main-content {
                margin-left: 0 !important;
                padding: 105px 16px 24px 16px;
            }

            .admin-topbar {
                left: 0;
                padding: 0 16px;
                gap: 10px;
            }

            .topbar-right {
                gap: 8px !important;
            }

            .welcome-text {
                display: none;
            }

            .admin-topbar {
                padding: 0 10px;
            }

            .notif-row {
                gap: 4px;
            }

            .notif-section {
                flex-shrink: 0;
            }

            .bell-btn {
                width: 36px;
                height: 36px;
            }

            .bell-btn svg {
                width: 18px;
                height: 18px;
            }

            /* Keep the notifications panel inside the viewport so it
               cannot slide left and overlap the sidebar / menu button. */
            .bell-menu {
                position: fixed;
                top: 78px;
                left: 12px;
                right: 12px;
                width: auto;
                max-width: calc(100vw - 24px);
            }

            .topbar-avatar {
                width: 40px;
                height: 40px;
                font-size: 16px;
            }

            .profile-dropdown {
                flex-shrink: 0;
            }

            .topbar-subtitle {
                display: none;
            }

            .topbar-user-meta {
                display: none;
            }

            .profile-caret {
                display: none;
            }
        }
    </style>
    @yield('styles')
</head>

<body>

    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <a href="{{ route('admin.dashboard') }}" class="logo-area">{{ site_name() }}</a>
            <button class="toggle-btn" id="sidebar-toggle">
                <svg id="toggle-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M15 18l-6-6 6-6" />
                </svg>
            </button>
        </div>

        <ul class="nav-menu">
            @if (Auth::user()->isAdmin())
            <li class="nav-item">
                <a href="{{ route('admin.dashboard') }}" title="Dashboard"
                    class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round">
                        <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                        <polyline points="9 22 9 12 15 12 15 22"></polyline>
                    </svg>
                    <span>Dashboard</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('admin.categories') }}" title="Categories"
                    class="nav-link {{ request()->routeIs('admin.categories') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round">
                        <rect x="3" y="3" width="7" height="7"></rect>
                        <rect x="14" y="3" width="7" height="7"></rect>
                        <rect x="14" y="14" width="7" height="7"></rect>
                        <rect x="3" y="14" width="7" height="7"></rect>
                    </svg>
                    <span>Categories</span>
                </a>
            </li>
            @endif
            <li class="nav-item">
                <a href="{{ route('admin.products') }}" title="Products"
                    class="nav-link {{ request()->routeIs('admin.products*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round">
                        <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <path d="M16 10a4 4 0 0 1-8 0"></path>
                    </svg>
                    <span>Products</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('admin.inventory') }}" title="Inventory"
                    class="nav-link {{ request()->routeIs('admin.inventory') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                        <line x1="12" y1="22.08" x2="12" y2="12"></line>
                    </svg>
                    <span>Inventory</span>
                </a>
            </li>
            @if (Auth::user()->isAdmin())
            <li class="nav-item">
                <a href="{{ route('admin.brands') }}" title="Brands"
                    class="nav-link {{ request()->routeIs('admin.brands') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round">
                        <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.83z"></path>
                        <line x1="7" y1="7" x2="7.01" y2="7"></line>
                    </svg>
                    <span>Brands</span>
                </a>
            </li>
            @endif
            <li class="nav-item">
                <a href="{{ route('admin.orders') }}" title="Orders"
                    class="nav-link {{ request()->routeIs('admin.orders', 'admin.orders.show') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round">
                        <path
                            d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01">
                        </path>
                    </svg>
                    <span>Orders</span>
                </a>
            </li>
            @if (Auth::user()->isAdmin())
            <li class="nav-item">
                <a href="{{ route('admin.contact-messages') }}" title="Contact Messages"
                    class="nav-link {{ request()->routeIs('admin.contact-messages') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round">
                        <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                        <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"></path>
                    </svg>
                    <span>Contact Messages</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('admin.returns') }}" title="Returns"
                    class="nav-link {{ request()->routeIs('admin.returns') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round">
                        <path d="M9 14L4 9l5-5"></path>
                        <path d="M4 9h11a4 4 0 0 1 0 8h-1"></path>
                    </svg>
                    <span>Returns</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('admin.reviews') }}" title="Reviews"
                    class="nav-link {{ request()->routeIs('admin.reviews') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round">
                        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                    </svg>
                    <span>Reviews</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('admin.customers') }}" title="Customers"
                    class="nav-link {{ request()->routeIs('admin.customers') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                        <circle cx="9" cy="7" r="4"></circle>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                    </svg>
                    <span>Customers</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('admin.delivery') }}" title="Delivery Partners"
                    class="nav-link {{ request()->routeIs('admin.delivery') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round">
                        <path d="M5 12h14"></path>
                        <path d="m12 5 7 7-7 7"></path>
                    </svg>
                    <span>Delivery Partners</span>
                </a>
            </li>
            <li class="nav-item" id="settings-nav-item" style="position: relative;">
                <a href="javascript:void(0)" title="Settings"
                    class="nav-link {{ request()->routeIs('admin.currency') || request()->routeIs('admin.accounts') || request()->routeIs('admin.settings.auto-delete') ? 'active' : '' }}"
                    id="settings-toggle">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round">
                        <circle cx="12" cy="12" r="3"></circle>
                        <path
                            d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1V11a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-1.82-.33l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z">
                        </path>
                    </svg>
                    <span>Settings</span>
                    <svg class="dropdown-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                </a>
                <ul class="dropdown-menu" id="settings-dropdown">
                    <li class="dropdown-item">
                        <a href="{{ route('admin.currency') }}"
                            class="dropdown-link {{ request()->routeIs('admin.currency') ? 'active' : '' }}">Currency &amp;
                            Rates</a>
                    </li>
                    <li class="dropdown-item">
                        <a href="{{ route('admin.accounts') }}"
                            class="dropdown-link {{ request()->routeIs('admin.accounts') ? 'active' : '' }}">Team &amp;
                            Access</a>
                    </li>
                    <li class="dropdown-item">
                        <a href="{{ route('admin.settings.auto-delete') }}"
                            class="dropdown-link {{ request()->routeIs('admin.settings.auto-delete') ? 'active' : '' }}">Auto
                            Delete Data</a>
                    </li>
                </ul>
            </li>
            @endif
        </ul>
    </aside>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <main class="main-content">
        <!-- Top Navbar -->
        <div class="admin-topbar">
            <div class="topbar-left" style="display: flex; align-items: center; gap: 12px;">
                <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Open menu">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
                <div class="welcome-text">
                    <h1
                        style="font-size: clamp(14px, 2vw, 18px); font-weight: 700; color: var(--admin-dark); margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                        Welcome back, {{ Auth::user()->name }}!</h1>
                    <p class="topbar-subtitle" style="font-size: 11px; color: var(--admin-fg-muted); margin: 0;">Here's what's happening
                        today.</p>
                </div>
            </div>
            <div class="topbar-right" style="display: flex; align-items: center; gap: 20px;">
                <div class="topbar-user profile-dropdown" style="order: 10;">
                    <button type="button" class="profile-trigger" id="profileToggle" aria-haspopup="true" aria-expanded="false">
                        <div class="topbar-avatar">{{ substr(Auth::user()->name, 0, 1) }}</div>
                        <div class="topbar-user-meta">
                            <p>{{ Auth::user()->isAdmin() ? 'Admin' : 'Operations staff' }}</p>
                            <h4>{{ Auth::user()->name }}</h4>
                        </div>
                        <svg class="profile-caret" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </button>
                    <div class="profile-menu" id="profileMenu">
                        <div class="profile-menu-header">
                            <div class="topbar-avatar">{{ substr(Auth::user()->name, 0, 1) }}</div>
                            <div class="profile-menu-id">
                                <h4>{{ Auth::user()->name }}</h4>
                                <p>{{ Auth::user()->email }}</p>
                                <span class="profile-role">{{ Auth::user()->isAdmin() ? 'Administrator' : 'Operations staff' }}</span>
                            </div>
                        </div>
                        @if (Auth::user()->isAdmin())
                        <a href="{{ route('admin.dashboard') }}" class="profile-menu-item">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                                <polyline points="9 22 9 12 15 12 15 22"></polyline>
                            </svg>
                            <span>Dashboard</span>
                        </a>
                        <a href="{{ route('admin.accounts') }}" class="profile-menu-item">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                                <circle cx="9" cy="7" r="4"></circle>
                                <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                                <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                            </svg>
                            <span>Team &amp; Access</span>
                        </a>
                        @endif
                        <div class="profile-menu-divider"></div>
                        <form action="{{ route('logout') }}" method="POST" id="admin-logout-form">
                            @csrf
                            <button type="button" class="profile-menu-item profile-menu-danger" onclick="openLogoutModal()">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                    <polyline points="16 17 21 12 16 7"></polyline>
                                    <line x1="21" y1="12" x2="9" y2="12"></line>
                                </svg>
                                <span>Sign Out</span>
                            </button>
                        </form>
                    </div>
                </div>
                <div class="notif-section">
                    @php
                    // Marketplace orders belong to the platform rather than to one
                    // administrator, so these counters are deliberately global.
                    // Open buyer cancellation requests; shown in the same bell as paid orders.
                    $cancelledOrders = \App\Models\Order::with('user:id,name')
                    ->whereNotNull('cancellation_requested_at')
                    ->where('status', '!=', \App\Enums\OrderStatus::Cancelled)
                    ->latest('cancellation_requested_at')->take(5)->get();
                    $cancelledCount = \App\Models\Order::whereNotNull('cancellation_requested_at')
                    ->where('status', '!=', \App\Enums\OrderStatus::Cancelled)->count();

                    // There is no "completed" status here; a paid order is the success case.
                    $newOrders = \App\Models\Order::with('user')
                    ->where('payment_status', \App\Enums\PaymentStatus::Paid)
                    ->latest('id')->take(5)->get();
                    $newOrdersCount = \App\Models\Order::where('payment_status', \App\Enums\PaymentStatus::Paid)->count();

                    // New (unanswered) contact-form enquiries, surfaced in the same bell.
                    $contactMessages = \App\Models\ContactMessage::where('status', \App\Enums\ContactMessageStatus::New)
                    ->latest('id')->take(5)->get();
                    $contactCount = \App\Models\ContactMessage::where('status', \App\Enums\ContactMessageStatus::New)->count();

                    $bellCount = $newOrdersCount + $cancelledCount + $contactCount;
                    @endphp
                    <div class="notif-row" style="display: flex; gap: 15px;">
                        {{-- Order Notification (Bell) --}}
                        <div class="notification-dropdown">
                            <button class="bell-btn" id="bellToggle" title="Notifications">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                                    <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                                </svg>
                                {{-- Anything past 99 renders as "99+" so the badge stays a
                                     readable pill; the exact total is in the dropdown header. --}}
                                @if($bellCount > 0)
                                <span class="bell-badge" id="orderBadge">{{ $bellCount > 99 ? '99+' : $bellCount }}</span>
                                @else
                                <span class="bell-badge" id="orderBadge" style="display: none;">0</span>
                                @endif
                            </button>
                            <div class="bell-menu" id="bellMenu">
                                <div class="bell-menu-header">
                                    <h4>Notifications</h4>
                                    <span id="orderHeaderCount">{{ $bellCount }} New</span>
                                </div>
                                <div class="bell-menu-body" id="orderNotifList">
                                    @foreach($contactMessages as $message)
                                    <a href="{{ route('admin.contact-messages') }}" class="notification-item">
                                        <div class="notif-icon"
                                            style="background: var(--admin-info-soft, #e8f1ff); color: var(--admin-info-ink, #1d4ed8);">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                                stroke-linejoin="round">
                                                <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                                                <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"></path>
                                            </svg>
                                        </div>
                                        <div class="notif-content">
                                            <p>New message from <strong>{{ $message->name }}</strong>:
                                                {{ $message->subject ?: Str::limit($message->message, 40) }}
                                            </p>
                                            <span>{{ $message->created_at->diffForHumans() }}</span>
                                        </div>
                                    </a>
                                    @endforeach
                                    @foreach($cancelledOrders as $order)
                                    <a href="{{ route('admin.orders', ['cancel' => 'requested']) }}" class="notification-item">
                                        <div class="notif-icon" style="background: var(--admin-danger-soft); color: var(--admin-danger);">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                                stroke-linejoin="round">
                                                <line x1="18" y1="6" x2="6" y2="18"></line>
                                                <line x1="6" y1="6" x2="18" y2="18"></line>
                                            </svg>
                                        </div>
                                        <div class="notif-content">
                                            <p>Order <strong>#{{ $order->id }}</strong> cancellation requested by
                                                {{ $order->user->name ?? 'Guest' }}.
                                            </p>
                                            <span>{{ $order->cancellation_requested_at?->diffForHumans() }}</span>
                                        </div>
                                    </a>
                                    @endforeach
                                    @forelse($newOrders as $order)
                                    <a href="{{ route('admin.orders') }}" class="notification-item">
                                        <div class="notif-icon">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                                stroke-linejoin="round">
                                                <polyline points="20 6 9 17 4 12"></polyline>
                                            </svg>
                                        </div>
                                        <div class="notif-content">
                                            <p>Order <strong>#{{ $order->id }}</strong> paid by
                                                {{ $order->user->name ?? 'Guest' }}.
                                            </p>
                                            <span>{{ $order->created_at->diffForHumans() }}</span>
                                        </div>
                                    </a>
                                    @empty
                                    @if($cancelledOrders->isEmpty() && $contactMessages->isEmpty())
                                    <div class="no-notif">No new notifications.</div>
                                    @endif
                                    @endforelse
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @yield('content')
    </main>

    <!-- Logout Confirmation Modal -->
    <div class="logout-modal-overlay" id="logoutModal">
        <div class="logout-modal">
            <div class="modal-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                    <polyline points="16 17 21 12 16 7"></polyline>
                    <line x1="21" y1="12" x2="9" y2="12"></line>
                </svg>
            </div>
            <h3>Sign Out</h3>
            <p>Are you sure you want to sign out? You will need to sign-in again to access the admin panel.</p>
            <div class="modal-actions">
                <button class="modal-btn btn-cancel" onclick="closeLogoutModal()">Cancel</button>
                <button class="modal-btn btn-confirm" onclick="confirmLogout()">Yes, Sign Out</button>
            </div>
        </div>
    </div>

    <style>
        .logout-modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 2000;
            padding: 20px;
        }

        .logout-modal-overlay.active {
            display: flex;
        }

        .logout-modal {
            background: white;
            padding: 30px;
            border-radius: 24px;
            width: 100%;
            max-width: 400px;
            text-align: center;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.15);
            animation: modalSlideUp 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        @keyframes modalSlideUp {
            from {
                transform: translateY(30px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .modal-icon {
            width: 60px;
            height: 60px;
            background: var(--admin-danger-soft);
            color: var(--admin-danger);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
        }

        .modal-icon svg {
            width: 30px;
            height: 30px;
        }

        .logout-modal h3 {
            font-size: 20px;
            font-weight: 700;
            color: var(--admin-dark);
            margin-bottom: 10px;
        }

        .logout-modal p {
            font-size: 14px;
            color: var(--admin-fg-muted);
            margin-bottom: 25px;
            line-height: 1.5;
        }

        .modal-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .modal-btn {
            padding: 12px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            border: none;
            transition: 0.2s;
        }

        .btn-cancel {
            background: var(--admin-surface-2);
            color: var(--admin-fg-muted);
        }

        .btn-cancel:hover {
            background: var(--admin-line);
        }

        .btn-confirm {
            background: var(--admin-danger);
            color: white;
        }

        .btn-confirm:hover {
            background: var(--admin-danger-ink);
            box-shadow: 0 4px 12px rgba(224, 54, 78, 0.2);
        }
    </style>

    <script>
        const sidebar = document.getElementById('sidebar');
        const toggleBtn = document.getElementById('sidebar-toggle');
        const toggleIcon = document.getElementById('toggle-icon');
        const logoutModal = document.getElementById('logoutModal');
        const logoutForm = document.getElementById('admin-logout-form');

        const updateToggleIcon = (isCollapsed) => {
            if (isCollapsed) {
                toggleIcon.innerHTML = '<path d="M9 18l6-6-6-6"/>'; // Right arrow
            } else {
                toggleIcon.innerHTML = '<path d="M15 18l-6-6 6-6"/>'; // Left arrow
            }
        };

        toggleBtn.addEventListener('click', () => {
            if (window.innerWidth <= 768) {
                closeMobileSidebar();
                return;
            }
            sidebar.classList.toggle('collapsed');
            const isCollapsed = sidebar.classList.contains('collapsed');
            updateToggleIcon(isCollapsed);
            localStorage.setItem('admin_sidebar_collapsed', isCollapsed);

            // Explicitly resize all charts during the transition
            let startTime = Date.now();
            const resizeTimer = setInterval(() => {
                if (window.myCharts && Array.isArray(window.myCharts)) {
                    window.myCharts.forEach(chart => {
                        if (typeof chart.resize === 'function') {
                            chart.resize();
                            chart.update('none');
                        }
                    });
                }
                window.dispatchEvent(new Event('resize'));

                // Stop after transition (300ms + buffer)
                if (Date.now() - startTime > 400) {
                    clearInterval(resizeTimer);
                }
            }, 16); // ~60fps
        });

        // Restore state on load
        const savedState = localStorage.getItem('admin_sidebar_collapsed');
        if (savedState !== null) {
            const isCollapsed = savedState === 'true';
            if (isCollapsed) sidebar.classList.add('collapsed');
            else sidebar.classList.remove('collapsed');
            updateToggleIcon(isCollapsed);
        } else {
            sidebar.classList.remove('collapsed');
            updateToggleIcon(false);
        }

        // --- Mobile off-canvas sidebar ---
        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        const sidebarBackdrop = document.getElementById('sidebarBackdrop');

        const openMobileSidebar = () => {
            sidebar.classList.remove('collapsed'); // never icon-only on phones
            sidebar.classList.add('mobile-active');
            if (sidebarBackdrop) sidebarBackdrop.classList.add('active');
            updateToggleIcon(false);
        };

        const closeMobileSidebar = () => {
            sidebar.classList.remove('mobile-active');
            if (sidebarBackdrop) sidebarBackdrop.classList.remove('active');
        };

        if (mobileMenuBtn) {
            mobileMenuBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                if (sidebar.classList.contains('mobile-active')) {
                    closeMobileSidebar();
                } else {
                    openMobileSidebar();
                }
            });
        }

        if (sidebarBackdrop) {
            sidebarBackdrop.addEventListener('click', closeMobileSidebar);
        }

        // Close the drawer once a destination is chosen on phones
        sidebar.querySelectorAll('.nav-link, .dropdown-link').forEach((el) => {
            const href = el.getAttribute('href');
            // Skip toggles (e.g. Settings submenu) so its dropdown can expand first
            if (!href || href.indexOf('javascript') === 0) return;
            el.addEventListener('click', () => {
                if (window.innerWidth <= 768) closeMobileSidebar();
            });
        });

        // Leave mobile mode cleanly when the viewport grows past the breakpoint
        window.addEventListener('resize', () => {
            if (window.innerWidth > 768) closeMobileSidebar();
        });

        // Logout Flow
        const openLogoutModal = () => {
            logoutModal.classList.add('active');
            document.body.style.overflow = 'hidden';
        };

        const closeLogoutModal = () => {
            logoutModal.classList.remove('active');
            document.body.style.overflow = 'auto';
        };

        const confirmLogout = () => {
            document.getElementById('admin-logout-form').submit();
        };

        // Close modal when clicking outside
        logoutModal.addEventListener('click', (e) => {
            if (e.target === logoutModal) closeLogoutModal();
        });

        // Dropdown Toggle Logic
        const settingsToggle = document.getElementById('settings-toggle');
        const settingsDropdown = document.getElementById('settings-dropdown');
        const settingsNavItem = document.getElementById('settings-nav-item');
        let settingsFlyout = null;

        function createSettingsFlyout() {
            if (settingsFlyout) return settingsFlyout;

            settingsFlyout = document.createElement('div');
            settingsFlyout.className = 'settings-flyout';
            settingsFlyout.id = 'settings-flyout';
            settingsFlyout.innerHTML = `
                <div class="flyout-header">Settings</div>
                <a href="{{ route('admin.currency') }}" class="flyout-link {{ request()->routeIs('admin.currency') ? 'active' : '' }}">Currency & Rates</a>
                <a href="{{ route('admin.accounts') }}" class="flyout-link {{ request()->routeIs('admin.accounts') ? 'active' : '' }}">Team & Staff</a>
                <a href="{{ route('admin.settings.auto-delete') }}" class="flyout-link {{ request()->routeIs('admin.settings.auto-delete') ? 'active' : '' }}">Auto Delete Data</a>
            `;
            document.body.appendChild(settingsFlyout);
            return settingsFlyout;
        }

        function positionFlyout() {
            if (!settingsFlyout) return;
            const rect = settingsToggle.getBoundingClientRect();
            // Position the flyout vertically centered relative to the settings icon
            let top = rect.top;
            settingsFlyout.style.top = top + 'px';

            // Make sure flyout doesn't go below viewport
            requestAnimationFrame(() => {
                const flyoutRect = settingsFlyout.getBoundingClientRect();
                if (flyoutRect.bottom > window.innerHeight - 10) {
                    settingsFlyout.style.top = (window.innerHeight - flyoutRect.height - 10) + 'px';
                }
            });
        }

        function closeSettingsFlyout() {
            if (settingsFlyout) {
                settingsFlyout.classList.remove('active');
            }
        }

        settingsToggle.addEventListener('click', (e) => {
            e.preventDefault();

            // If sidebar is collapsed, show flyout popup
            if (sidebar.classList.contains('collapsed')) {
                createSettingsFlyout();
                positionFlyout();
                settingsFlyout.classList.toggle('active');
                return;
            }

            // Normal expanded sidebar: toggle dropdown
            settingsDropdown.classList.toggle('active');
            settingsToggle.classList.toggle('dropdown-open');
        });

        // Close flyout when clicking outside
        document.addEventListener('click', (e) => {
            if (settingsFlyout && settingsFlyout.classList.contains('active')) {
                if (!settingsFlyout.contains(e.target) && !settingsToggle.contains(e.target)) {
                    closeSettingsFlyout();
                }
            }
        });

        // Close flyout when sidebar expands
        toggleBtn.addEventListener('click', () => {
            closeSettingsFlyout();
        });

        // Bell Notification Logic
        const bellToggle = document.getElementById('bellToggle');
        const bellMenu = document.getElementById('bellMenu');

        const closeAllMenus = () => {
            if (bellMenu) bellMenu.classList.remove('active');
        };

        const setupToggle = (toggle, menu) => {
            if (toggle && menu) {
                toggle.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const isActive = menu.classList.contains('active');
                    closeAllMenus();
                    if (!isActive) menu.classList.add('active');
                });
            }
        };

        setupToggle(bellToggle, bellMenu);

        document.addEventListener('click', (e) => {
            if (bellToggle && !bellToggle.contains(e.target) && bellMenu && !bellMenu.contains(e.target)) {
                closeAllMenus();
            }
        });

        // --- Profile dropdown ---
        const profileToggle = document.getElementById('profileToggle');
        const profileMenu = document.getElementById('profileMenu');

        if (profileToggle && profileMenu) {
            profileToggle.addEventListener('click', (e) => {
                e.stopPropagation();
                const willOpen = !profileMenu.classList.contains('active');
                closeAllMenus();
                profileMenu.classList.toggle('active', willOpen);
                profileToggle.setAttribute('aria-expanded', String(willOpen));
            });

            document.addEventListener('click', (e) => {
                if (profileMenu.classList.contains('active') && !profileToggle.contains(e.target) && !profileMenu.contains(e.target)) {
                    profileMenu.classList.remove('active');
                    profileToggle.setAttribute('aria-expanded', 'false');
                }
            });
        }

        // --- Real-time Push Notifications (SSE) ---
        let dismissTimer = null;
        let currentDismissId = null;

        function startNotifDismiss(e, id) {
            e.preventDefault();
            currentDismissId = id;
            const wrapper = e.currentTarget;
            wrapper.classList.add('pressing');

            dismissTimer = setTimeout(() => {
                executeDismiss(id, wrapper);
            }, 2800); // Trigger slightly before 3s to ensure it fires before release
        }

        function stopNotifDismiss() {
            clearTimeout(dismissTimer);
            const wrappers = document.querySelectorAll('.notif-icon-wrapper.pressing');
            wrappers.forEach(w => w.classList.remove('pressing'));
        }

        async function executeDismiss(id, wrapper) {
            if (wrapper) wrapper.classList.remove('pressing');
            clearTimeout(dismissTimer);

            try {
                // Dismissing needs a notifications store this marketplace does not have
                // yet. No dropdown renders a dismissible item today, so the request
                // stays parked here until that module lands.
                const url = '#';
                const response = await fetch(url, {
                    method: 'PATCH',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    }
                });
                const result = await response.json();
                if (result.success) {
                    const item = document.getElementById(`notif-${id}`);
                    if (item) {
                        item.style.opacity = '0';
                        item.style.transform = 'translateX(100px)';
                        item.style.maxHeight = '0';
                        item.style.paddingTop = '0';
                        item.style.paddingBottom = '0';
                        item.style.borderBottom = '0';
                        item.style.margin = '0';

                        setTimeout(() => {
                            item.remove();
                            // Update counts
                            const delBadge = document.getElementById('deliveryBadge');
                            const stockBadge = document.getElementById('stockBadge');

                            // Check which list the item belongs to
                            const isDelivery = wrapper.closest('#deliveryNotifList');
                            const isStock = wrapper.closest('#stockNotifList');

                            if (isDelivery) {
                                const count = parseInt(delBadge.innerText) - 1;
                                if (count > 0) {
                                    delBadge.innerText = count;
                                    document.getElementById('deliveryHeaderCount').innerText = count + ' New';
                                } else {
                                    delBadge.style.display = 'none';
                                    document.getElementById('deliveryHeaderCount').innerText = '0 New';
                                    document.getElementById('deliveryNotifList').innerHTML = '<div class="no-notif">No new applications.</div>';
                                }
                            } else if (isStock) {
                                const count = parseInt(stockBadge.innerText) - 1;
                                if (count > 0) {
                                    stockBadge.innerText = count;
                                    document.getElementById('stockHeaderCount').innerText = count + ' New';
                                } else {
                                    stockBadge.style.display = 'none';
                                    document.getElementById('stockHeaderCount').innerText = '0 New';
                                    document.getElementById('stockNotifList').innerHTML = '<div class="no-notif">No out of stock alerts.</div>';
                                }
                            } else if (wrapper.closest('#returnNotifList')) {
                                const returnBadge = document.getElementById('returnBadge');
                                const count = parseInt(returnBadge.innerText) - 1;
                                if (count > 0) {
                                    returnBadge.innerText = count;
                                    document.getElementById('returnHeaderCount').innerText = count + ' New';
                                } else {
                                    returnBadge.style.display = 'none';
                                    document.getElementById('returnHeaderCount').innerText = '0 New';
                                    document.getElementById('returnNotifList').innerHTML = '<div class="no-notif">No new return requests.</div>';
                                }
                            }
                        }, 300);
                    }
                }
            } catch (error) {
                console.error("Failed to dismiss notification:", error);
            }
        }

        function startNotificationStreaming() {
            // Real-time push is switched off: it needs a notifications module the
            // marketplace does not ship yet. Bell dropdowns still render their
            // server-side counts.
            return;

            const eventSource = new EventSource("#");

            eventSource.addEventListener('update', (event) => {
                const data = JSON.parse(event.data);

                // 1. Update Order Notifications
                const orderBadge = document.getElementById('orderBadge');
                const orderHeaderCount = document.getElementById('orderHeaderCount');
                const orderNotifList = document.getElementById('orderNotifList');

                if (data.orders && data.orders.count !== undefined) {
                    if (data.orders.count > 0) {
                        // Same "99+" rule as the server-rendered badge, so a live
                        // push cannot jump the count out of the pill.
                        orderBadge.innerText = data.orders.count > 99 ? '99+' : data.orders.count;
                        orderBadge.style.display = 'flex';
                        orderHeaderCount.innerText = data.orders.count + ' Successful';
                    } else {
                        orderBadge.style.display = 'none';
                        orderHeaderCount.innerText = '0 Successful';
                    }

                    if (data.orders.items && data.orders.items.length > 0) {
                        let html = '';
                        data.orders.items.forEach(order => {
                            html += `
                                <a href="{{ route('admin.orders') }}" class="notification-item">
                                    <div class="notif-icon">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                    </div>
                                    <div class="notif-content">
                                        <p>Order <strong>#${order.id}</strong> paid by ${order.customer}.</p>
                                        <span>${order.time}</span>
                                    </div>
                                </a>
                            `;
                        });
                        html += `<a href="{{ route('admin.orders', ['status' => 'completed']) }}" class="view-all-link" style="display: block; text-align: center; padding: 10px; font-size: 12px; color: var(--admin-success); text-decoration: none; font-weight: 600; border-top: 1px solid var(--admin-line);">View All Orders</a>`;
                        orderNotifList.innerHTML = html;
                    } else {
                        orderNotifList.innerHTML = '<div class="no-notif">No new notifications.</div>';
                    }
                }

                // 2. Update Delivery Partner Notifications
                const deliveryBadge = document.getElementById('deliveryBadge');
                const deliveryHeaderCount = document.getElementById('deliveryHeaderCount');
                const deliveryNotifList = document.getElementById('deliveryNotifList');

                if (deliveryBadge && data.delivery && data.delivery.count !== undefined) {
                    if (data.delivery.count > 0) {
                        deliveryBadge.innerText = data.delivery.count;
                        deliveryBadge.style.display = 'flex';
                        deliveryHeaderCount.innerText = data.delivery.count + ' New';
                    } else {
                        deliveryBadge.style.display = 'none';
                        deliveryHeaderCount.innerText = '0 New';
                    }

                    if (data.delivery.items && data.delivery.items.length > 0) {
                        let html = '';
                        data.delivery.items.forEach(notif => {
                            html += `
                                <div class="notification-item" id="notif-${notif.id}">
                                    <div class="notif-icon-wrapper" 
                                         onmousedown="startNotifDismiss(event, '${notif.id}')" 
                                         onmouseup="stopNotifDismiss()" 
                                         onmouseleave="stopNotifDismiss()"
                                         ontouchstart="startNotifDismiss(event, '${notif.id}')"
                                         ontouchend="stopNotifDismiss()">
                                        <svg class="progress-ring">
                                            <circle class="progress-ring__circle" r="18" cx="20" cy="20"/>
                                        </svg>
                                        <div class="notif-icon" style="background: var(--admin-primary-soft); color: var(--admin-primary);">
                                            <svg class="icon-arrow" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"></path><path d="m12 5 7 7-7 7"></path></svg>
                                            <svg class="icon-close" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                        </div>
                                    </div>
                                    <a href="{{ route('admin.delivery') }}" class="notif-content" style="text-decoration: none; flex: 1;">
                                        <p><strong>${notif.name}</strong> applied as a partner.</p>
                                        <span>${notif.time}</span>
                                    </a>
                                </div>
                            `;
                        });
                        html += `<a href="{{ route('admin.delivery') }}" class="view-all-link" style="display: block; text-align: center; padding: 10px; font-size: 12px; color: var(--admin-primary); text-decoration: none; font-weight: 600; border-top: 1px solid var(--admin-line);">View All Applications</a>`;
                        deliveryNotifList.innerHTML = html;
                    } else {
                        deliveryNotifList.innerHTML = '<div class="no-notif">No new applications.</div>';
                    }
                }

                // 3. Update Stock Notifications
                const stockBadge = document.getElementById('stockBadge');
                const stockHeaderCount = document.getElementById('stockHeaderCount');
                const stockNotifList = document.getElementById('stockNotifList');

                if (stockBadge && data.stock && data.stock.count !== undefined) {
                    if (data.stock.count > 0) {
                        stockBadge.innerText = data.stock.count;
                        stockBadge.style.display = 'flex';
                        stockHeaderCount.innerText = data.stock.count + ' New';
                    } else {
                        stockBadge.style.display = 'none';
                        stockHeaderCount.innerText = '0 New';
                    }

                    if (data.stock.items && data.stock.items.length > 0) {
                        let html = '';
                        data.stock.items.forEach(notif => {
                            html += `
                                <div class="notification-item" id="notif-${notif.id}">
                                    <div class="notif-icon-wrapper" 
                                         onmousedown="startNotifDismiss(event, '${notif.id}')" 
                                         onmouseup="stopNotifDismiss()" 
                                         onmouseleave="stopNotifDismiss()"
                                         ontouchstart="startNotifDismiss(event, '${notif.id}')"
                                         ontouchend="stopNotifDismiss()">
                                        <svg class="progress-ring">
                                            <circle class="progress-ring__circle" r="18" cx="20" cy="20"/>
                                        </svg>
                                        <div class="notif-icon" style="background: var(--admin-warning-soft); color: var(--admin-warning);">
                                            <svg class="icon-arrow" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"></path><path d="m12 5 7 7-7 7"></path></svg>
                                            <svg class="icon-close" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                        </div>
                                    </div>
                                    <a href="{{ route('admin.products') }}?search=${notif.product_name}" class="notif-content" style="text-decoration: none; flex: 1;">
                                        <p><strong>${notif.product_name}</strong> is out of stock.</p>
                                        <span>${notif.time}</span>
                                    </a>
                                </div>
                            `;
                        });
                        html += `<a href="{{ route('admin.products') }}" class="view-all-link" style="display: block; text-align: center; padding: 10px; font-size: 12px; color: var(--admin-warning); text-decoration: none; font-weight: 600; border-top: 1px solid var(--admin-line);">View All Products</a>`;
                        stockNotifList.innerHTML = html;
                    } else {
                        stockNotifList.innerHTML = '<div class="no-notif">No out of stock alerts.</div>';
                    }
                }

                // 4. Update Return Notifications
                const returnBadge = document.getElementById('returnBadge');
                const returnHeaderCount = document.getElementById('returnHeaderCount');
                const returnNotifList = document.getElementById('returnNotifList');

                if (returnBadge && data.returns && data.returns.count !== undefined) {
                    if (data.returns.count > 0) {
                        returnBadge.innerText = data.returns.count;
                        returnBadge.style.display = 'flex';
                        returnHeaderCount.innerText = data.returns.count + ' New';
                    } else {
                        returnBadge.style.display = 'none';
                        returnHeaderCount.innerText = '0 New';
                    }

                    if (data.returns.items && data.returns.items.length > 0) {
                        let html = '';
                        data.returns.items.forEach(notif => {
                            html += `
                                <div class="notification-item" id="notif-${notif.id}">
                                    <div class="notif-icon-wrapper" 
                                         onmousedown="startNotifDismiss(event, '${notif.id}')" 
                                         onmouseup="stopNotifDismiss()" 
                                         onmouseleave="stopNotifDismiss()"
                                         ontouchstart="startNotifDismiss(event, '${notif.id}')"
                                         ontouchend="stopNotifDismiss()">
                                        <svg class="progress-ring">
                                            <circle class="progress-ring__circle" r="18" cx="20" cy="20"/>
                                        </svg>
                                        <div class="notif-icon" style="background: var(--admin-info-soft); color: var(--admin-info);">
                                            <svg class="icon-arrow" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"></path><path d="m12 5 7 7-7 7"></path></svg>
                                            <svg class="icon-close" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                        </div>
                                    </div>
                                    <a href="{{ route('admin.returns') }}" class="notif-content" style="text-decoration: none; flex: 1;">
                                        <p><strong>#${notif.order_id}</strong>: Return request from <strong>${notif.customer}</strong>.</p>
                                        <span>${notif.time}</span>
                                    </a>
                                </div>
                            `;
                        });
                        html += `<a href="{{ route('admin.returns') }}" class="view-all-link" style="display: block; text-align: center; padding: 10px; font-size: 12px; color: var(--admin-info); text-decoration: none; font-weight: 600; border-top: 1px solid var(--admin-line);">View All Returns</a>`;
                        returnNotifList.innerHTML = html;
                    } else {
                        returnNotifList.innerHTML = '<div class="no-notif">No new return requests.</div>';
                    }
                }
            });

            eventSource.onerror = (err) => {
                console.error("EventSource failed:", err);
                eventSource.close();
                // Retry after 10 seconds if connection drops
                setTimeout(startNotificationStreaming, 10000);
            };
        }

        startNotificationStreaming();
    </script>

    @yield('scripts')
</body>

</html>