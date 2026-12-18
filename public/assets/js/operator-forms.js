'use strict';

// Block a second click while the first submission is on its way. The server
// also rejects reused one-time form tokens, so this is only a convenience.
for (const form of document.querySelectorAll('form[method="post"]')) {
    form.addEventListener('submit', () => {
        setTimeout(() => {
            for (const button of form.querySelectorAll('button[type="submit"]')) button.disabled = true;
        }, 0);
    });
}
