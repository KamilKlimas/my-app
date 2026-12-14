    <footer class="site-footer">
        <div class="site-footer__inner">
            <p>DuelLab &middot; PHP + PostgreSQL</p>
            <p><?= $e($t('layout.footer.disclaimer')) ?></p>
        </div>
    </footer>

    <!-- A module script is deferred by default, so it runs after the header button exists. -->
    <script type="module" src="/js/theme.js"></script>
    <!-- demo-upload.js imports demo-status.js, which also polls the rows already on the page. -->
    <script type="module" src="/js/demo-upload.js"></script>
    <!-- radar.js does nothing on pages without a [data-radar] element (the demo page and /hotspots have one). -->
    <script type="module" src="/js/radar.js"></script>
</body>
</html>
