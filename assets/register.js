const form = document.querySelector('#register-form');
const password = form.elements.password;
const confirmation = form.elements.password_confirmation;

function validatePasswords() {
    const value = password.value;
    const checks = {
        length: [...value].length >= 8,
        letter: /\p{L}/u.test(value),
        digit: /[0-9]/.test(value)
    };

    for (const [rule, passed] of Object.entries(checks)) {
        const hint = form.querySelector(`[data-rule="${rule}"]`);
        hint.dataset.passed = String(passed);
        const status = passed ? form.dataset.rulePassed : form.dataset.ruleFailed;
        hint.setAttribute('aria-label', `${hint.textContent}: ${status}`);
    }

    let passwordError = '';
    if (value && !Object.values(checks).every(Boolean)) {
        passwordError = form.dataset.invalidPassword;
    } else if (new TextEncoder().encode(value).length > 72) {
        passwordError = form.dataset.passwordSize;
    }
    password.setCustomValidity(passwordError);
    confirmation.setCustomValidity(
        confirmation.value && confirmation.value !== value ? form.dataset.passwordMismatch : ''
    );
}

password.addEventListener('input', validatePasswords);
confirmation.addEventListener('input', validatePasswords);
form.addEventListener('submit', (event) => {
    validatePasswords();
    if (!form.reportValidity()) {
        event.preventDefault();
    }
});
validatePasswords();
