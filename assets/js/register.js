document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('registration-form');
    const button = form.querySelector('button[type="submit"]');
    const message = document.getElementById('registration-message');
    let submitting = false;
    let registered = false;

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (submitting || registered) {
            return;
        }

        submitting = true;
        button.disabled = true;
        const originalLabel = button.textContent;
        button.textContent = 'Creating account…';
        message.textContent = '';

        try {
            const csrfToken = form.elements.csrf_token.value;
            const response = await fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                    'X-CSRF-Token': csrfToken
                },
                body: new URLSearchParams(new FormData(form))
            });

            let result;
            try {
                result = await response.json();
            } catch {
                throw new Error(`The server returned an unreadable response (HTTP ${response.status}).`);
            }

            if (!result || typeof result !== 'object' || Array.isArray(result)) {
                throw new Error(`The server returned an unexpected response (HTTP ${response.status}).`);
            }
            if (!response.ok || !result.success) {
                const errorMessage = result.error && typeof result.error.message === 'string'
                    ? result.error.message
                    : `Registration failed (HTTP ${response.status}).`;
                throw new Error(errorMessage);
            }

            registered = true;
            message.textContent = result.data && typeof result.data.message === 'string'
                ? `${result.data.message} Redirecting to sign in…`
                : 'Registration successful. Redirecting to sign in…';
            message.setAttribute('role', 'status');
            window.setTimeout(() => {
                window.location.assign('login.php');
            }, 1200);
        } catch (error) {
            message.textContent = error instanceof Error
                ? error.message
                : 'Registration could not be completed. Please try again.';
            message.setAttribute('role', 'alert');
        } finally {
            submitting = false;
            if (!registered) {
                button.disabled = false;
                button.textContent = originalLabel;
            }
        }
    });
});
