import { Controller } from '@hotwired/stimulus';

// Kontroler Stimulus obsługujący edycję inline kategorii i obserwacji bezpośrednio na liście (KAT-3, OBS-3).
export default class extends Controller {
    connect() {
        this.boundKeydown = this.handleKeydown.bind(this);
        document.addEventListener('keydown', this.boundKeydown);
    }

    disconnect() {
        document.removeEventListener('keydown', this.boundKeydown);
    }

    open(event) {
        const row = event.currentTarget.closest('[data-inline-row]');
        if (!row) {
            return;
        }

        event.preventDefault();

        // Zamknij inne otwarte wiersze edycji inline.
        for (const other of this.element.querySelectorAll('[data-inline-row]')) {
            if (other !== row) {
                this.closeRow(other, true);
            }
        }

        row.classList.add('is-inline-editing');
        for (const el of row.querySelectorAll('[data-inline-display]')) {
            el.hidden = true;
        }
        for (const el of row.querySelectorAll('[data-inline-form]')) {
            el.hidden = false;
        }

        const focusTarget = row.querySelector('[data-inline-focus]') || row.querySelector('input:not([type="hidden"])');
        if (focusTarget) {
            focusTarget.focus();
            if (typeof focusTarget.select === 'function' && focusTarget.type !== 'date') {
                focusTarget.select();
            }
        }
    }

    cancel(event) {
        const row = event.currentTarget.closest('[data-inline-row]');
        if (!row) {
            return;
        }

        event.preventDefault();
        this.closeRow(row, true);
    }

    handleKeydown(event) {
        if (event.key !== 'Escape') {
            return;
        }

        const activeRow = this.element.querySelector('[data-inline-row].is-inline-editing');
        if (activeRow) {
            event.preventDefault();
            this.closeRow(activeRow, true);
        }
    }

    closeRow(row, restoreOriginals) {
        row.classList.remove('is-inline-editing');

        if (restoreOriginals) {
            for (const input of row.querySelectorAll('input[data-original-value]')) {
                input.value = input.dataset.originalValue;
                input.removeAttribute('aria-invalid');
            }
            for (const err of row.querySelectorAll('.ui-field-error')) {
                err.remove();
            }
        }

        for (const el of row.querySelectorAll('[data-inline-form]')) {
            el.hidden = true;
        }
        for (const el of row.querySelectorAll('[data-inline-display]')) {
            el.hidden = false;
        }
    }
}
