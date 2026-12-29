/** Opening a notification from the header bell marks it as read. */
document.addEventListener('click', (event) => {
    const item = event.target.closest?.('.bell-item[data-read-url]');
    if (!item) return;
    // keepalive lets this finish while the browser is already opening the page.
    fetch(item.dataset.readUrl, {
        method: 'POST',
        keepalive: true,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
    }).catch(() => {}); // It simply stays unread.
});
