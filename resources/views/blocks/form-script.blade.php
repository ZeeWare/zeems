{{--
    Printed once per page with forms. The styles show the thank-you text at
    #<form>-sent without JavaScript; the script sends forms in the background,
    shows what to fix next to each field and reports "generate_lead" to GA4.
--}}
<style>
.zeems-form-hp { position: absolute !important; left: -10000px; width: 1px; height: 1px; overflow: hidden; }
.zeems-form-sent:target { display: block; }
.zeems-form-sent:target + form { display: none; }
</style>
<script>
(function () {
    if (window.zeemsForms) return;
    window.zeemsForms = true;
    var started = String(Date.now());
    document.querySelectorAll('form[data-zeems-form] input[name="_zeems_started"]').forEach(function (input) { input.value = started; });
    if (!window.fetch || !window.FormData) return;

    function clear(form) {
        form.querySelectorAll('[data-zeems-error]').forEach(function (p) {
            p.hidden = true;
            p.textContent = '';
            var field = form.querySelector('[name="' + p.dataset.zeemsError + '"], [name="' + p.dataset.zeemsError + '[]"]');
            if (field) field.removeAttribute('aria-invalid');
        });
        form.querySelector('.zeems-form-error').hidden = true;
    }

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.matches || !form.matches('form[data-zeems-form]')) return;
        e.preventDefault();
        var button = form.querySelector('[type="submit"]'), general = form.querySelector('.zeems-form-error');
        button.disabled = true;
        clear(form);

        fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'omit' })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                button.disabled = false;
                if (data.ok) {
                    if (window.gtag) gtag('event', 'generate_lead', { form_id: form.dataset.zeemsForm });
                    if (data.redirect) { window.location.href = data.redirect; return; }
                    var sent = form.previousElementSibling;
                    sent.textContent = data.message;
                    sent.hidden = false;
                    form.hidden = true;
                    form.reset();
                    sent.focus();
                    return;
                }
                var first = null;
                Object.keys(data.errors || {}).forEach(function (key) {
                    var p = form.querySelector('[data-zeems-error="' + key + '"]');
                    var field = form.querySelector('[name="' + key + '"], [name="' + key + '[]"]');
                    if (p) { p.textContent = data.errors[key]; p.hidden = false; }
                    if (field) {
                        field.setAttribute('aria-invalid', 'true');
                        if (p) field.setAttribute('aria-describedby', ((field.getAttribute('aria-describedby') || '').replace(p.id, '') + ' ' + p.id).trim());
                        first = first || field;
                    }
                });
                general.textContent = data.message || '';
                general.hidden = !data.message;
                (first || general).focus && (first || general).focus();
            })
            .catch(function () {
                button.disabled = false;
                general.textContent = @js(__('front.forms.errors.network'));
                general.hidden = false;
            });
    });
})();
</script>
