{{--
    Asks before sending any form or button that has data-confirm="question".
    Inline on purpose: a delete button must ask even if the site's scripts are
    still loading. Until resources/js/confirm.js is there, the browser's own
    question is used.

    data-confirm-tone="info" is for actions that remove nothing (approve, send).
--}}
<script>
    window.naText = {{ \Illuminate\Support\Js::from([
        'yes' => __('messages.yes'),
        'cancel' => __('messages.Cancel'),
        'delete' => __('messages.Delete'),
        'lastFilters' => __('messages.quick_search.filters'),
        'showAll' => __('messages.quick_search.show_all'),
        'selectAll' => __('messages.select_all'),
    ]) }};
    (function () {
        var asking = false;
        var agreed = null;

        window.addEventListener('submit', function (event) {
            var form = event.target;
            var button = event.submitter;
            var source = button && button.dataset.confirm ? button : form;
            if (!source.dataset || !source.dataset.confirm || agreed === form) return;

            event.preventDefault();
            event.stopImmediatePropagation();
            if (asking) return;
            asking = true;

            var label = button ? button.textContent.replace(/\s+/g, ' ').trim() : '';
            var method = form.querySelector('input[name="_method"]');
            var deletes = method && method.value === 'DELETE';
            var question = {
                message: source.dataset.confirm,
                confirmText: label && label.length <= 30 ? label : (deletes ? window.naText.delete : ''),
                danger: source.dataset.confirmTone !== 'info',
            };
            var answer = window.naConfirm
                ? window.naConfirm(question)
                : Promise.resolve(window.confirm(question.message));

            answer.then(function (yes) {
                asking = false;
                if (!yes) return;
                agreed = form;
                try {
                    // Sent as if the same button was pressed again, so its value is kept.
                    if (form.requestSubmit) form.requestSubmit(button || undefined);
                    else if (button) button.click();
                    else form.submit();
                } finally {
                    agreed = null;
                }
            }, function () { asking = false; });
        }, true);
    })();
</script>
