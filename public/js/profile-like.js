const likeForm = document.getElementById('profile-like-form');

if (likeForm && window.bootstrap?.Modal) {
    const submitButton = likeForm.querySelector('button[type="submit"]');
    const errorMessage = document.getElementById('profile-like-error');
    const modalElement = document.getElementById('profile-match-modal');
    const modalMessage = document.getElementById('profile-match-message');

    likeForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (submitButton.disabled) {
            return;
        }

        submitButton.disabled = true;
        errorMessage.hidden = true;

        try {
            const response = await fetch(likeForm.action, {
                method: likeForm.method,
                body: new FormData(likeForm),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (response.redirected) {
                window.location.assign(response.url);
                return;
            }
            if (!response.ok) {
                throw new Error('Échec de la requête de like.');
            }

            const { matchMessage, nextUrl } = await response.json();
            if (matchMessage) {
                modalMessage.textContent = matchMessage;
                modalElement.addEventListener('hidden.bs.modal', () => {
                    window.location.assign(nextUrl);
                }, { once: true });
                window.bootstrap.Modal.getOrCreateInstance(modalElement).show();
            } else {
                window.location.assign(nextUrl);
            }
        } catch {
            errorMessage.textContent = 'Impossible de confirmer le like. Vous pouvez réessayer.';
            errorMessage.hidden = false;
            submitButton.disabled = false;
        }
    });
}
