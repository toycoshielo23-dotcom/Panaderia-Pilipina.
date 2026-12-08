document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.password-toggle').forEach((toggle) => {
        const passwordField = toggle.closest('.password-field');
        const input = passwordField?.querySelector('input[type="password"], input[type="text"]');
        if (!input) return;

        toggle.addEventListener('click', () => {
            const showPassword = input.type === 'password';
            input.type = showPassword ? 'text' : 'password';
            toggle.setAttribute('aria-pressed', String(showPassword));
            toggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
            toggle.setAttribute('title', showPassword ? 'Hide password' : 'Show password');
        });
    });
});
