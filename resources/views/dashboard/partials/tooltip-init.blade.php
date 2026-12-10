<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.jQuery && typeof window.jQuery.fn.tooltip === 'function') {
            window.jQuery('[data-toggle="tooltip"]').tooltip({ container: 'body', boundary: 'window' });
        }
    });
</script>
