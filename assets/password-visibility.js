
// Przełącza widoczność hasła i aktualizuje etykietę przycisku dla czytnika ekranu.
for (const toggle of document.querySelectorAll('[data-password-toggle]')) {
    const password = document.getElementById(toggle.getAttribute('aria-controls'));
    toggle.hidden = false;
    toggle.addEventListener('click', () => {
        const showing = password.type === 'password';
        password.type = showing ? 'text' : 'password';
        toggle.setAttribute('aria-label', showing ? toggle.dataset.hideLabel : toggle.dataset.showLabel);
    });
}
