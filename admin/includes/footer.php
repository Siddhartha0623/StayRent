            </div>
        </div>
    </div>

    <div class="sidebar-overlay d-lg-none" id="sidebarOverlay" onclick="toggleSidebar()"></div>

    <script>
        // CSRF token for all AJAX requests
        window.CSRF_TOKEN = '<?= getCsrfToken() ?>';

        // Helper: append CSRF token to FormData
        function csrfAppend(fd) {
            fd.append('csrf_token', window.CSRF_TOKEN);
            return fd;
        }

        // Theme toggle
        function toggleTheme() {
            var html = document.documentElement;
            var current = html.getAttribute('data-theme');
            var next = current === 'dark' ? 'light' : 'dark';
            if (next === 'light') {
                html.removeAttribute('data-theme');
            } else {
                html.setAttribute('data-theme', next);
            }
            localStorage.setItem('theme', next);
        }

        // Mark body as theme-loaded after applying
        document.addEventListener('DOMContentLoaded', function() {
            document.body.classList.add('theme-loaded');
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.3.0/dist/chart.umd.min.js"></script>
    <script src="/admin/assets/js/app.js"></script>
    <script>
    window.addEventListener('load', function() {
      document.body.classList.add('loaded');
    });
    </script>
</body>
</html>
