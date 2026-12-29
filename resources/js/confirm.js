/**
 * The dashboard's one "are you sure?" window.
 *
 * Forms and buttons only need data-confirm="question"; the listener for that is
 * inline in the layout, so it already works before this file has loaded.
 * Scripts call confirmAction() (or window.naConfirm) and await true or false.
 */
import Swal from 'sweetalert2';

export async function confirmAction({ message, details, confirmText, cancelText, danger = true }) {
    const text = window.naText ?? {};
    const result = await Swal.fire({
        titleText: message,
        text: details,
        icon: danger ? 'warning' : 'question',
        showCancelButton: true,
        confirmButtonText: confirmText || text.yes || 'Yes',
        cancelButtonText: cancelText || text.cancel || 'Cancel',
        confirmButtonColor: danger ? '#b91c1c' : '#1d4ed8',
        cancelButtonColor: '#4a5568',
        // Pressing Enter by habit must not delete anything.
        focusCancel: danger,
        reverseButtons: document.documentElement.dir === 'rtl',
        heightAuto: false,
        // An open <dialog> covers the rest of the page, so ask inside it.
        target: document.querySelector('dialog[open]') ?? 'body',
    });
    return result.isConfirmed;
}

window.naConfirm = confirmAction;
