{{--
    Small form helpers for the whole dashboard:
    - a click anywhere in a date / time field opens the browser's picker, not only its calendar icon;
    - scrolling the mouse wheel over a focused number field scrolls the page instead of changing the number.
--}}
<script data-navigate-once>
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

    document.addEventListener('wheel', (event) => {
        if (event.target instanceof HTMLInputElement && event.target.type === 'number' && document.activeElement === event.target) {
            event.target.blur();
        }
    }, { passive: true });
</script>
