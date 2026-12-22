for (const picker of document.querySelectorAll('[data-canned-picker]')) {
    const draft = picker.closest('form').querySelector('[data-message-draft]');
    const select = picker.querySelector('select');

    picker.hidden = false;
    picker.querySelector('[data-insert-canned]').addEventListener('click', () => {
        if (!select.value) return;
        draft.setRangeText(select.value, draft.selectionStart, draft.selectionEnd, 'end');
        draft.focus();
    });
}

const invitationPage = document.querySelector('[data-invitation]');
if (invitationPage) {
    const code = location.hash.slice(1);
    if (/^[a-z0-9]{64}$/i.test(code)) {
        sessionStorage.setItem('supportdesk.invitation', code);
        history.replaceState(null, '', location.pathname + location.search);
    }

    const input = invitationPage.querySelector('input[name="token"]');
    if (input) {
        input.value = sessionStorage.getItem('supportdesk.invitation') ?? '';
        input.form.addEventListener('submit', () => sessionStorage.removeItem('supportdesk.invitation'));
    }
}
