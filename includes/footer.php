<?php if(isLoggedIn()): ?>
            </div> <!-- End of max-w-7xl -->
        </main> <!-- End of main content area -->
        
    </div> <!-- End of flex-1 Main Content Wrapper -->
    
    <!-- Mobile Sidebar Overlay (Hidden by default) -->
    <div id="mobile-sidebar-overlay" class="fixed inset-0 bg-black bg-opacity-50 z-30 hidden md:hidden"></div>
    
    <script>
        // Mobile Sidebar Toggle Logic
        const mobileMenuBtn = document.getElementById('mobile-menu-btn');
        const closeMobileMenuBtn = document.getElementById('close-mobile-menu');
        const sidebar = document.getElementById('sidebar');
        const mobileSidebarOverlay = document.getElementById('mobile-sidebar-overlay');

        if(mobileMenuBtn && sidebar) {
            mobileMenuBtn.addEventListener('click', () => {
                sidebar.classList.remove('-translate-x-full');
                mobileSidebarOverlay.classList.remove('hidden');
            });
        }

        if(closeMobileMenuBtn) {
            closeMobileMenuBtn.addEventListener('click', closeMenu);
        }

        if(mobileSidebarOverlay) {
            mobileSidebarOverlay.addEventListener('click', closeMenu);
        }

        function closeMenu() {
            if(sidebar) sidebar.classList.add('-translate-x-full');
            if(mobileSidebarOverlay) mobileSidebarOverlay.classList.add('hidden');
        }

        // Desktop Sidebar Toggle Logic
        const desktopToggleBtn = document.getElementById('desktop-toggle-btn');
        if(desktopToggleBtn && sidebar) {
            // Restore state from localStorage if exists
            if(localStorage.getItem('sidebarCollapsed') === 'true' && window.innerWidth >= 768) {
                sidebar.classList.add('collapsed');
            }

            desktopToggleBtn.addEventListener('click', () => {
                sidebar.classList.toggle('collapsed');
                localStorage.setItem('sidebarCollapsed', sidebar.classList.contains('collapsed'));
            });
        }

        // Submenu Toggle Logic
        function toggleSubmenu(submenuId) {
            const submenu = document.getElementById(submenuId);
            const icon = document.getElementById('icon-' + submenuId);
            
            // If collapsed on desktop, temporarily expand it so submenu can be seen
            if(sidebar && sidebar.classList.contains('collapsed')) {
                sidebar.classList.remove('collapsed');
                localStorage.setItem('sidebarCollapsed', 'false');
            }
            
            if(submenu) {
                submenu.classList.toggle('hidden');
                if(icon) {
                    icon.classList.toggle('rotate-180');
                }
            }
        }

        // Auto-open submenu if current page matches
        (function() {
            const currentUrl = window.location.href;
            if(currentUrl.includes('input_nilai')) {
                const submenu = document.getElementById('submenu-input-nilai');
                const icon = document.getElementById('icon-submenu-input-nilai');
                if(submenu) {
                    submenu.classList.remove('hidden');
                    if(icon) icon.classList.add('rotate-180');
                }
            }
        })();

        // Dark Mode Toggle Logic
        const themeToggleBtn = document.getElementById('theme-toggle');
        const themeToggleIcon = document.getElementById('theme-toggle-icon');
        const themeToggleText = document.getElementById('theme-toggle-text');

        if(themeToggleBtn) {
            const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            if (isDark) {
                if(themeToggleIcon) {
                    themeToggleIcon.classList.remove('ph-moon');
                    themeToggleIcon.classList.add('ph-sun');
                }
                if(themeToggleText) themeToggleText.textContent = 'Light Mode';
            }

            themeToggleBtn.addEventListener('click', () => {
                const currentTheme = document.documentElement.getAttribute('data-theme');
                if(currentTheme === 'dark') {
                    document.documentElement.removeAttribute('data-theme');
                    localStorage.setItem('theme', 'light');
                    if(themeToggleIcon) {
                        themeToggleIcon.classList.remove('ph-sun');
                        themeToggleIcon.classList.add('ph-moon');
                    }
                    if(themeToggleText) themeToggleText.textContent = 'Dark Mode';
                } else {
                    document.documentElement.setAttribute('data-theme', 'dark');
                    localStorage.setItem('theme', 'dark');
                    if(themeToggleIcon) {
                        themeToggleIcon.classList.remove('ph-moon');
                        themeToggleIcon.classList.add('ph-sun');
                    }
                    if(themeToggleText) themeToggleText.textContent = 'Light Mode';
                }
            });
        }
    </script>
    <?php else: ?>
        </main> <!-- End of w-full for non-logged in -->
    <?php endif; ?>
</body>
</html>
