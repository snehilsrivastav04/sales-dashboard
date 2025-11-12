<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Activity Tracker</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
        }
        
        body {
            background: #fafbfc;
            color: #1a2332;
            margin: 0;
            padding: 0;
        }
        
        /* Header Styles */
        .app-header {
            background: white;
            border-bottom: 1px solid #e2e8f0;
            position: sticky;
            top: 0;
            z-index: 100;
            backdrop-filter: blur(8px);
            background: rgba(255, 255, 255, 0.95);
        }
        
        .header-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 2rem;
            max-width: 1600px;
            margin: 0 auto;
        }
        
        .header-left {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .menu-toggle {
            display: none;
            width: 40px;
            height: 40px;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            color: #64748b;
            transition: all 0.2s;
            cursor: pointer;
            border: none;
            background: transparent;
        }
        
        .menu-toggle:hover {
            background: #f8fafc;
            color: #1e40af;
        }
        
        .app-title {
            font-size: 1.125rem;
            font-weight: 600;
            color: #0f172a;
            letter-spacing: -0.01em;
        }
        
        .header-right {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .header-btn {
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            color: #64748b;
            transition: all 0.2s;
            cursor: pointer;
            border: none;
            background: transparent;
            position: relative;
        }
        
        .header-btn:hover {
            background: #f8fafc;
            color: #1e40af;
        }
        
        .notification-badge {
            position: absolute;
            top: 8px;
            right: 8px;
            width: 8px;
            height: 8px;
            background: #ef4444;
            border-radius: 50%;
            border: 2px solid white;
        }
        
        .user-menu-btn {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.5rem 0.75rem;
            border-radius: 8px;
            transition: all 0.2s;
            cursor: pointer;
            border: none;
            background: transparent;
            color: #475569;
        }
        
        .user-menu-btn:hover {
            background: #f8fafc;
        }
        
        .user-avatar {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 0.875rem;
            letter-spacing: 0.05em;
        }
        
        .user-name {
            font-weight: 500;
            color: #0f172a;
            font-size: 0.9375rem;
        }
        
        .dropdown-menu {
            position: absolute;
            right: 0;
            top: calc(100% + 0.5rem);
            width: 220px;
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            box-shadow: 0 10px 40px rgba(15, 23, 42, 0.1);
            padding: 0.5rem;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.2s ease;
            z-index: 1000;
        }
        
        .dropdown-menu.active {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }
        
        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            color: #475569;
            border-radius: 6px;
            transition: all 0.15s;
            text-decoration: none;
            font-size: 0.9375rem;
        }
        
        .dropdown-item:hover {
            background: #f8fafc;
            color: #1e40af;
        }
        
        .dropdown-item i {
            width: 18px;
            text-align: center;
            color: #94a3b8;
        }
        
        .dropdown-item:hover i {
            color: #1e40af;
        }
        
        .dropdown-divider {
            height: 1px;
            background: #f1f5f9;
            margin: 0.5rem 0;
        }
        
        /* Sidebar Styles */
        .sidebar {
            position: fixed;
            left: 0;
            top: 73px;
            bottom: 0;
            width: 280px;
            background: white;
            border-right: 1px solid #e2e8f0;
            padding: 2rem 1rem;
            overflow-y: auto;
            transition: transform 0.3s ease;
            z-index: 90;
            transform: translateX(-100%);
        }
        
        .sidebar.active {
            transform: translateX(0);
        }
        
        .sidebar-nav {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        
        .nav-item {
            display: flex;
            align-items: center;
            gap: 0.875rem;
            padding: 0.875rem 1rem;
            color: #64748b;
            border-radius: 8px;
            transition: all 0.2s;
            text-decoration: none;
            font-size: 0.9375rem;
            font-weight: 500;
        }
        
        .nav-item:hover {
            background: #f8fafc;
            color: #1e40af;
        }
        
        .nav-item.active {
            background: #eff6ff;
            color: #1e40af;
        }
        
        .nav-item i {
            width: 20px;
            text-align: center;
            font-size: 1.125rem;
        }
        
        /* Sidebar Overlay */
        .sidebar-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.5);
            backdrop-filter: blur(4px);
            z-index: 85;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }
        
        .sidebar-overlay.active {
            opacity: 1;
            visibility: visible;
        }
        
        .main-content {
            margin-left: 0;
            min-height: calc(100vh - 73px);
            transition: margin-left 0.3s ease;
            position: relative;
            z-index: 1;
        }
        
        /* Desktop Styles */
        @media (min-width: 1025px) {
            .sidebar {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 280px;
            }
            
            .menu-toggle {
                display: none !important;
            }
            
            .sidebar-overlay {
                display: none !important;
            }
        }
        
        /* Mobile Styles */
        @media (max-width: 1024px) {
            .menu-toggle {
                display: flex;
            }
            
            .sidebar-overlay {
                display: block;
            }
        }
        
        /* Small Mobile Styles */
        @media (max-width: 768px) {
            .header-container {
                padding: 1rem;
            }
            
            .user-name {
                display: none;
            }
            
            .user-menu-btn {
                padding: 0.5rem;
            }
        }
        
        /* Custom Scrollbar */
        .sidebar::-webkit-scrollbar {
            width: 6px;
        }
        
        .sidebar::-webkit-scrollbar-track {
            background: transparent;
        }
        
        .sidebar::-webkit-scrollbar-thumb {
            background: #e2e8f0;
            border-radius: 3px;
        }
        
        .sidebar::-webkit-scrollbar-thumb:hover {
            background: #cbd5e1;
        }
        
        /* Animations */
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .fade-in {
            animation: fadeIn 0.5s ease-out;
        }
    </style>
</head>
<body>
    <?php if (isset($_SESSION['logged_in'])): ?>
    <!-- Header -->
    <header class="app-header">
        <div class="header-container">
            <div class="header-left">
                <button id="menuToggle" class="menu-toggle">
                    <i class="fas fa-bars"></i>
                </button>
                <h1 class="app-title">
                    <?php echo $_SESSION['user_role'] === 'admin' ? 'Admin Dashboard' : 'Sales Dashboard'; ?>
                </h1>
            </div>
            <div class="header-right">
                <button class="header-btn" title="Notifications">
                    <i class="fas fa-bell"></i>
                    <span class="notification-badge"></span>
                </button>
                <div style="position: relative;">
                    <button id="userMenuButton" class="user-menu-btn">
                        <div class="user-avatar">
                            <?php echo strtoupper(substr($_SESSION['user_name'], 0, 1)); ?>
                        </div>
                        <span class="user-name"><?php echo $_SESSION['user_name']; ?></span>
                        <i class="fas fa-chevron-down" style="font-size: 0.75rem; color: #94a3b8;"></i>
                    </button>
                    <div id="userMenu" class="dropdown-menu">
                        <a href="dashboard.php" class="dropdown-item">
                            <i class="fas fa-tachometer-alt"></i>
                            <span>Dashboard</span>
                        </a>
                        <a href="profile.php" class="dropdown-item">
                            <i class="fas fa-user"></i>
                            <span>Profile</span>
                        </a>
                        <a href="attendance.php" class="dropdown-item">
                            <i class="fas fa-calendar-check"></i>
                            <span>Attendance</span>
                        </a>
                        <?php if ($_SESSION['user_role'] === 'admin'): ?>
                        <div class="dropdown-divider"></div>
                        <a href="admin.php" class="dropdown-item">
                            <i class="fas fa-users-cog"></i>
                            <span>Admin Panel</span>
                        </a>
                        <?php endif; ?>
                        <div class="dropdown-divider"></div>
                        <a href="logout.php" class="dropdown-item" style="color: #dc2626;">
                            <i class="fas fa-sign-out-alt"></i>
                            <span>Logout</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- Sidebar Overlay (Mobile) -->
    <div id="sidebarOverlay" class="sidebar-overlay"></div>

    <!-- Sidebar -->
    <aside id="sidebar" class="sidebar">
        <nav class="sidebar-nav">
            <a href="dashboard.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="attendance.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'attendance.php' ? 'active' : ''; ?>">
                <i class="fas fa-calendar-check"></i>
                <span>Attendance</span>
            </a>
            <a href="interactions.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'interactions.php' ? 'active' : ''; ?>">
                <i class="fas fa-users"></i>
                <span>Client Interactions</span>
            </a>
            <a href="interactions-history.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'interactions-history.php' ? 'active' : ''; ?>">
                <i class="fas fa-history"></i>
                <span>Interaction History</span>
            </a>
            <a href="commission-tracking.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'commission-tracking.php' ? 'active' : ''; ?>">
                <i class="fas fa-coins"></i>
                <span>Commission Tracking</span>
            </a>
            <a href="reports.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'reports.php' ? 'active' : ''; ?>">
                <i class="fas fa-chart-bar"></i>
                <span>Reports</span>
            </a>
            <?php if ($_SESSION['user_role'] === 'admin'): ?>
            <div style="height: 1px; background: #e2e8f0; margin: 1rem 0;"></div>
            <a href="admin.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'admin.php' ? 'active' : ''; ?>">
                <i class="fas fa-users-cog"></i>
                <span>Admin Panel</span>
            </a>
            <a href="user-management.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'user-management.php' ? 'active' : ''; ?>">
                <i class="fas fa-users"></i>
                <span>User Management</span>
            </a>
            <a href="settings.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'settings.php' ? 'active' : ''; ?>">
                <i class="fas fa-cog"></i>
                <span>Settings</span>
            </a>
            <?php endif; ?>
        </nav>
    </aside>

    <!-- Main Content -->
    <div class="main-content">

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Elements
            const menuToggle = document.getElementById('menuToggle');
            const sidebar = document.getElementById('sidebar');
            const sidebarOverlay = document.getElementById('sidebarOverlay');
            const userMenuButton = document.getElementById('userMenuButton');
            const userMenu = document.getElementById('userMenu');
            const navItems = document.querySelectorAll('.nav-item');

            // Mobile Menu Toggle
            if (menuToggle && sidebar && sidebarOverlay) {
                menuToggle.addEventListener('click', function(e) {
                    e.stopPropagation();
                    sidebar.classList.toggle('active');
                    sidebarOverlay.classList.toggle('active');
                    
                    // Prevent body scroll when sidebar is open
                    if (sidebar.classList.contains('active')) {
                        document.body.style.overflow = 'hidden';
                    } else {
                        document.body.style.overflow = '';
                    }
                });

                // Close sidebar when overlay is clicked
                sidebarOverlay.addEventListener('click', function() {
                    sidebar.classList.remove('active');
                    sidebarOverlay.classList.remove('active');
                    document.body.style.overflow = '';
                });
            }

            // User Menu Toggle
            if (userMenuButton && userMenu) {
                userMenuButton.addEventListener('click', function(e) {
                    e.stopPropagation();
                    userMenu.classList.toggle('active');
                });

                // Close user menu when clicking outside
                document.addEventListener('click', function(event) {
                    if (!userMenuButton.contains(event.target) && !userMenu.contains(event.target)) {
                        userMenu.classList.remove('active');
                    }
                });
            }

            // Close sidebar when nav item is clicked (mobile)
            navItems.forEach(item => {
                item.addEventListener('click', function() {
                    if (window.innerWidth <= 1024) {
                        sidebar.classList.remove('active');
                        sidebarOverlay.classList.remove('active');
                        document.body.style.overflow = '';
                    }
                });
            });

            // Close sidebar on window resize (when switching to desktop)
            window.addEventListener('resize', function() {
                if (window.innerWidth > 1024) {
                    sidebar.classList.remove('active');
                    sidebarOverlay.classList.remove('active');
                    document.body.style.overflow = '';
                }
            });

            // Close sidebar when pressing escape key
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    sidebar.classList.remove('active');
                    sidebarOverlay.classList.remove('active');
                    userMenu.classList.remove('active');
                    document.body.style.overflow = '';
                }
            });
        });
    </script>
    <?php endif; ?>