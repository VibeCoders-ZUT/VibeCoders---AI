const dialog = document.querySelector('[data-delete-dialog]');
// Escape działa tak samo jak kliknięcie „Anuluj”, gdy okno usuwania jest otwarte.
if (dialog) {
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && dialog.open) {
            event.preventDefault();
            dialog.querySelector('[data-delete-cancel]').click();
        }
    });
}
