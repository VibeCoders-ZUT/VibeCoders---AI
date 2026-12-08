// Obsługa banera cookies oraz okna ustawień zgody na opcjonalne pliki cookies.
if (!window.__wxCookieConsentInitialized) {
    window.__wxCookieConsentInitialized = true;

    let lastFocusedElement = null;

    const getOverlay = () => document.querySelector('[data-cookie-modal-overlay]');
    const getModal = () => document.querySelector('[data-cookie-modal]');
    const getBanner = () => document.querySelector('[data-cookie-banner]');

    const updateToggleStateLabel = (input) => {
        if (!input || !input.id) {
            return;
        }
        const label = document.querySelector(`[data-cookie-state-for="${input.id}"]`);
        if (!label) {
            return;
        }
        label.textContent = input.checked ? label.dataset.labelEnabled : label.dataset.labelDisabled;
    };

    const syncAllToggles = (consent) => {
        for (const category of ['analytics', 'functional']) {
            const inputs = document.querySelectorAll(`[data-cookie-toggle="${category}"]`);
            for (const input of inputs) {
                input.checked = Boolean(consent[category]);
                updateToggleStateLabel(input);
            }
        }
    };

    const openModal = (trigger) => {
        const overlay = getOverlay();
        const modal = getModal();
        if (!overlay || !modal) {
            return;
        }

        lastFocusedElement = trigger || document.activeElement;
        overlay.hidden = false;
        modal.setAttribute('open', '');

        const errorBox = modal.querySelector('[data-cookie-modal-error]');
        if (errorBox) {
            errorBox.hidden = true;
            errorBox.textContent = '';
        }

        const closeButton = modal.querySelector('[data-cookie-close-modal]');
        if (closeButton) {
            closeButton.focus();
        }
    };

    const closeModal = () => {
        const overlay = getOverlay();
        const modal = getModal();
        if (!overlay || !modal) {
            return;
        }

        overlay.hidden = true;
        modal.removeAttribute('open');

        if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
            lastFocusedElement.focus();
            lastFocusedElement = null;
        }
    };

    document.addEventListener('change', (event) => {
        const target = event.target;
        if (target instanceof HTMLInputElement && target.matches('[data-cookie-toggle]')) {
            updateToggleStateLabel(target);
        }
    });

    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        const openTrigger = target.closest('[data-cookie-open-modal]');
        if (openTrigger) {
            event.preventDefault();
            openModal(openTrigger);
            return;
        }

        if (target.closest('[data-cookie-close-modal]')) {
            event.preventDefault();
            closeModal();
            return;
        }

        const overlay = getOverlay();
        if (overlay && !overlay.hidden && target === overlay) {
            closeModal();
        }
    });

    document.addEventListener('keydown', (event) => {
        const overlay = getOverlay();
        if (event.key === 'Escape' && overlay && !overlay.hidden) {
            event.preventDefault();
            closeModal();
        }
    });

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-cookie-form]')) {
            return;
        }

        // Formularz bezpośrednio na stronie polityki prywatności wysyła się tradycyjnie,
        // aby pokazać standardowy komunikat flash po przeładowaniu.
        if (form.closest('#cookie-settings')) {
            return;
        }

        event.preventDefault();
        const submitter = event.submitter;
        const formData = new FormData(form);
        const actionUrl = form.getAttribute('action') || '/cookies/consent';

        if (submitter instanceof HTMLButtonElement && submitter.name) {
            formData.set(submitter.name, submitter.value);
        }

        try {
            const response = await fetch(actionUrl, {
                method: 'POST',
                body: formData,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });

            const payload = await response.json();

            if (!response.ok) {
                const modal = getModal();
                const errorBox = modal ? modal.querySelector('[data-cookie-modal-error]') : null;
                if (errorBox) {
                    errorBox.textContent = payload.error || '';
                    errorBox.hidden = false;
                }
                return;
            }

            if (payload.consent) {
                syncAllToggles(payload.consent);
            }

            const banner = getBanner();
            if (banner) {
                banner.hidden = true;
            }

            closeModal();
        } catch {
            // Jeśli żądanie fetch się nie powiedzie, pozwól na zwykłe wysłanie formularza.
            if (submitter instanceof HTMLButtonElement && submitter.name) {
                const hiddenAction = document.createElement('input');
                hiddenAction.type = 'hidden';
                hiddenAction.name = submitter.name;
                hiddenAction.value = submitter.value;
                form.appendChild(hiddenAction);
            }
            HTMLFormElement.prototype.submit.call(form);
        }
    });
}
