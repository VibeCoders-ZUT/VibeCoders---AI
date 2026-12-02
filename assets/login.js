// Odlicza czas blokady logowania i odblokowuje przycisk po zakończeniu odliczania.
const button = document.querySelector('#login-submit');

if (button.disabled) {
    const deadline = Date.now() + Number(button.dataset.retryAfter) * 1000;
    const countdown = document.querySelector('#login-countdown');

    const updateCountdown = () => {
        const seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
        const minutes = Math.floor(seconds / 60);
        countdown.textContent = `${minutes}:${String(seconds % 60).padStart(2, '0')}`;

        if (seconds === 0) {
            button.disabled = false;
            countdown.closest('.ui-notice').hidden = true;
        } else {
            window.setTimeout(updateCountdown, 1000);
        }
    };

    updateCountdown();
}
