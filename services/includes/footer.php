<?php
/**
 * StayRent Service Provider Portal - Shared Footer
 */
?>
            </div><!-- /.content -->
        </div><!-- /.main -->
    </div><!-- /.shell -->

    <div class="sidebar-scrim" id="sidebarScrim"></div>
    <div class="toasts" id="toasts"></div>

    <script>
        window.SVC_USER = <?= json_encode(svc_user(), JSON_UNESCAPED_UNICODE) ?>;
        window.SVC_PROVIDER = <?= json_encode(svc_provider_summary(), JSON_UNESCAPED_UNICODE) ?>;
        window.SVC_MAP_KEY = <?= json_encode(svc_map_key(), JSON_UNESCAPED_UNICODE) ?>;
        window.SVC_ASSETS = '/services/assets';
    </script>
    <script src="/services/assets/js/app.js"></script>
</body>
</html>
