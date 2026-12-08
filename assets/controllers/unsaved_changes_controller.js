import { Controller } from '@hotwired/stimulus';

// Kontroler Stimulus chroniący formularz treningu przed utratą niezapisanych zmian (TRE-9, BUŻ-4).
export default class extends Controller {
    static targets = ['badge', 'overlay', 'modal', 'description'];

    static values = {
        descriptionNamed: String,
        descriptionUnnamed: String,
    };

    connect() {
        this.dirty = false;
        this.submitting = false;
        this.pendingUrl = null;
        this.lastFocus = null;
        this.initialSnapshot = this.serializeForm();

        this.boundBeforeUnload = this.handleBeforeUnload.bind(this);
        this.boundDocumentClick = this.handleDocumentClick.bind(this);
        this.boundTurboBeforeVisit = this.handleTurboBeforeVisit.bind(this);

        window.addEventListener('beforeunload', this.boundBeforeUnload);
        document.addEventListener('click', this.boundDocumentClick, true);
        document.addEventListener('turbo:before-visit', this.boundTurboBeforeVisit);
    }

    disconnect() {
        window.removeEventListener('beforeunload', this.boundBeforeUnload);
        document.removeEventListener('click', this.boundDocumentClick, true);
        document.removeEventListener('turbo:before-visit', this.boundTurboBeforeVisit);
    }

    markDirty() {
        if (this.submitting) {
            return;
        }
        this.dirty = this.serializeForm() !== this.initialSnapshot;
        this.updateBadge();
    }

    handleSubmit(event) {
        if (!event.defaultPrevented) {
            this.submitting = true;
            this.dirty = false;
            this.updateBadge();
        }
    }

    handleBeforeUnload(event) {
        if (!this.dirty || this.submitting) {
            return;
        }
        event.preventDefault();
        event.returnValue = '';
    }

    handleDocumentClick(event) {
        if (!this.dirty || this.submitting) {
            return;
        }

        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        const link = target.closest('a[href]');
        if (!link) {
            return;
        }

        if (link.closest('[data-unsaved-changes-target="modal"]')) {
            return;
        }

        const href = link.getAttribute('href') || '';
        if (
            href === ''
            || href.startsWith('#')
            || link.target === '_blank'
            || link.hasAttribute('download')
            || event.metaKey
            || event.ctrlKey
            || event.shiftKey
            || event.altKey
        ) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        this.openModal(link.href, link);
    }

    handleTurboBeforeVisit(event) {
        if (!this.dirty || this.submitting) {
            return;
        }
        event.preventDefault();
        this.openModal(event.detail.url, document.activeElement);
    }

    openModal(url, trigger) {
        this.pendingUrl = url;
        this.lastFocus = trigger;

        const nameInput = this.element.querySelector('input[name="name"]');
        const workoutName = nameInput ? nameInput.value.trim() : '';

        this.descriptionTarget.textContent = workoutName !== ''
            ? this.descriptionNamedValue.replace('%name%', workoutName)
            : this.descriptionUnnamedValue;

        this.overlayTarget.hidden = false;
        this.modalTarget.setAttribute('open', '');

        const stayButton = this.modalTarget.querySelector('button[data-action*="stay"]');
        if (stayButton) {
            stayButton.focus();
        }
    }

    stay() {
        this.pendingUrl = null;
        this.overlayTarget.hidden = true;
        this.modalTarget.removeAttribute('open');
        if (this.lastFocus && typeof this.lastFocus.focus === 'function') {
            this.lastFocus.focus();
            this.lastFocus = null;
        }
    }

    leave() {
        const destination = this.pendingUrl;
        this.dirty = false;
        this.submitting = true;
        this.overlayTarget.hidden = true;
        this.modalTarget.removeAttribute('open');

        if (destination) {
            window.location.assign(destination);
        }
    }

    saveAndLeave() {
        this.overlayTarget.hidden = true;
        this.modalTarget.removeAttribute('open');
        this.element.requestSubmit();
    }

    handleBackdropClick(event) {
        if (event.target === this.overlayTarget) {
            this.stay();
        }
    }

    handleEscape(event) {
        if (!this.overlayTarget.hidden) {
            event.preventDefault();
            this.stay();
        }
    }

    updateBadge() {
        if (this.hasBadgeTarget) {
            this.badgeTarget.hidden = !this.dirty;
        }
    }

    serializeForm() {
        const pairs = [];
        const formData = new FormData(this.element);

        for (const [key, value] of formData.entries()) {
            if (key === '_csrf_token' || key === 'confirm_unusual') {
                continue;
            }
            pairs.push(`${key}=${String(value)}`);
        }

        return pairs.join('&');
    }
}
