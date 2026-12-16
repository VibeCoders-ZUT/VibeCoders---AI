import { Controller } from '@hotwired/stimulus';

// Automatyczne zastosowanie filtra po zmianie aktywnej opcji w widoku wizualizacji danych.
export default class extends Controller {
    submit() {
        if (typeof this.element.requestSubmit === 'function') {
            this.element.requestSubmit();
        } else {
            this.element.submit();
        }
    }
}
