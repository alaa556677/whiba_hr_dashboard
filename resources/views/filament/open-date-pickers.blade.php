{{-- Opens the browser's date / time picker on a click anywhere in the field, not only on its calendar icon. --}}
<script>
    document.addEventListener('click', (event) => {
        const input = event.target.closest('input[type="date"], input[type="datetime-local"], input[type="time"], input[type="month"]');

        if (! input || input.disabled || input.readOnly || typeof input.showPicker !== 'function') {
            return;
        }

        try {
            input.showPicker();
        } catch (error) {
            // Already open, or the browser refused: the icon still works.
        }
    });
</script>
