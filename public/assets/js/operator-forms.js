'use strict';

// Block a second click while the first submission is on its way. The server
// also rejects reused one-time form tokens, so this is only a convenience.
// A submit button with data-confirm asks first; Cancel sends nothing.
for (const form of document.querySelectorAll('form[method="post"]')) {
    form.addEventListener('submit', (event) => {
        const question = event.submitter && event.submitter.dataset.confirm;
        if (question && !window.confirm(question)) {
            event.preventDefault();
            return;
        }
        setTimeout(() => {
            for (const button of form.querySelectorAll('button[type="submit"]')) button.disabled = true;
        }, 0);
    });
}
