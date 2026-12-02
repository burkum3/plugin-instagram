/* Panel de Instagram Feed: pestañas, vista previa en vivo, probar conexión, copiar shortcode */
(function () {
    var form = document.getElementById('igf-form');
    if (!form) {
        return;
    }

    var frame = document.getElementById('igf-preview-frame');
    var previewTimer = null;

    /* ---------- Pestañas ---------- */
    var tabs = Array.prototype.slice.call(document.querySelectorAll('.igf-tabs [role="tab"]'));

    function tabName(tab) {
        return tab.id.replace('igf-tab-', '');
    }

    function showTab(name, focus) {
        if (!document.getElementById('igf-tab-' + name)) {
            name = 'diseno';
        }
        tabs.forEach(function (tab) {
            var on = tabName(tab) === name;
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
            tab.tabIndex = on ? 0 : -1;
            document.getElementById(tab.getAttribute('aria-controls')).hidden = !on;
            if (on && focus) {
                tab.focus();
            }
        });
        // Al guardar se vuelve a la misma pestaña
        form.action = '#' + name;
        if (name === 'diseno') {
            updatePreview(true);
        }
    }

    tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function () {
            showTab(tabName(tab));
            history.replaceState(null, '', '#' + tabName(tab));
        });
        tab.addEventListener('keydown', function (e) {
            var next = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[e.key];
            if (next === undefined) {
                return;
            }
            e.preventDefault();
            var target = tabs[(next + tabs.length) % tabs.length];
            showTab(tabName(target), true);
            history.replaceState(null, '', '#' + tabName(target));
        });
    });

    /* ---------- Valores de los deslizadores ---------- */
    function syncOutputs() {
        form.querySelectorAll('output[for]').forEach(function (out) {
            var input = document.getElementById(out.getAttribute('for'));
            var value = parseFloat(input.value);
            out.textContent = (out.dataset.percent ? Math.round(value * 100) : value) + (out.dataset.suffix || '');
        });
    }

    /* ---------- Ajustes que solo aplican según estilo o efecto ---------- */
    function syncClassicOnly() {
        var checked = form.querySelector('input[name="instagram_feed_style"]:checked');
        var classic = !checked || checked.value === 'classic';
        var hover = document.getElementById('instagram_feed_hover_effect').checked;
        var show = { '.igf-classic-only': classic, '.igf-modern-only': !classic, '.igf-hover-only': hover };
        Object.keys(show).forEach(function (selector) {
            form.querySelectorAll(selector).forEach(function (el) {
                el.hidden = !show[selector];
            });
        });
    }

    /* ---------- Vista previa ---------- */
    function previewUrl() {
        var params = [];
        new FormData(form).forEach(function (value, key) {
            var input = form.elements[key];
            if (key.indexOf('instagram_feed_') === 0 && key !== 'instagram_feed_token' && key !== 'instagram_feed_save' && input.type !== 'checkbox') {
                params.push(encodeURIComponent(key.replace('instagram_feed_', '')) + '=' + encodeURIComponent(value));
            }
        });
        // Un checkbox desmarcado no viaja en FormData: se mandan todos como 1/0
        form.querySelectorAll('input.igf-switch').forEach(function (box) {
            params.push(encodeURIComponent(box.name.replace('instagram_feed_', '')) + '=' + (box.checked ? 1 : 0));
        });
        return frame.dataset.src + '&' + params.join('&');
    }

    function updatePreview(now) {
        if (!frame || frame.closest('[hidden]')) {
            return;
        }
        clearTimeout(previewTimer);
        previewTimer = setTimeout(function () {
            var url = previewUrl();
            if (frame.getAttribute('src') !== url) {
                frame.classList.add('is-loading');
                frame.setAttribute('src', url);
            }
        }, now ? 0 : 400);
    }

    function fitFrame() {
        try {
            var body = frame.contentDocument && frame.contentDocument.body;
            if (body) {
                frame.style.height = Math.max(240, body.scrollHeight) + 'px';
            }
        } catch (e) {
            // Otro origen: se queda con la altura del CSS
        }
    }

    if (frame) {
        frame.addEventListener('load', function () {
            frame.classList.remove('is-loading');
            fitFrame();
            setTimeout(fitFrame, 600);
        });
    }

    form.addEventListener('input', function (e) {
        syncOutputs();
        syncClassicOnly();
        if (e.target.name !== 'instagram_feed_token') {
            updatePreview(false);
        }
    });
    form.addEventListener('change', function (e) {
        syncClassicOnly();
        if (e.target.name !== 'instagram_feed_token') {
            updatePreview(false);
        }
    });

    /* ---------- Cambiar token ---------- */
    var changeToken = document.getElementById('igf-change-token');
    if (changeToken) {
        changeToken.addEventListener('click', function () {
            var field = document.getElementById('igf-token-field');
            field.hidden = !field.hidden;
            changeToken.setAttribute('aria-expanded', field.hidden ? 'false' : 'true');
            if (!field.hidden) {
                document.getElementById('instagram_feed_token').focus();
            }
        });
    }

    /* ---------- Probar conexión ---------- */
    var testBtn = document.getElementById('igf-test-connection');
    if (testBtn) {
        testBtn.addEventListener('click', function () {
            var result = document.getElementById('igf-connection-result');
            var label = testBtn.textContent;
            testBtn.disabled = true;
            testBtn.textContent = 'Probando…';
            result.textContent = '';

            fetch(window.ajaxurl, {
                method: 'POST',
                credentials: 'same-origin',
                body: new URLSearchParams({ action: 'instagram_feed_test_connection', nonce: testBtn.dataset.nonce })
            })
                .then(function (r) { return r.json(); })
                .then(function (res) { notice(result, res.success, res.data && res.data.message); })
                .catch(function () { notice(result, false, 'No se pudo hacer la prueba. Revisa la conexión e inténtalo de nuevo.'); })
                .then(function () {
                    testBtn.disabled = false;
                    testBtn.textContent = label;
                });
        });
    }

    function notice(box, ok, message) {
        var div = document.createElement('div');
        var p = document.createElement('p');
        div.className = 'notice inline ' + (ok ? 'notice-success' : 'notice-error');
        p.textContent = message || (ok ? 'Conexión correcta.' : 'Error de conexión.');
        div.appendChild(p);
        box.textContent = '';
        box.appendChild(div);
    }

    /* ---------- Copiar shortcode ---------- */
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var text = document.getElementById(btn.dataset.copy).textContent;
            var done = function () {
                btn.textContent = 'Copiado';
                setTimeout(function () { btn.textContent = 'Copiar'; }, 2000);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done);
            } else {
                var range = document.createRange();
                range.selectNodeContents(document.getElementById(btn.dataset.copy));
                getSelection().removeAllRanges();
                getSelection().addRange(range);
                document.execCommand('copy');
                done();
            }
        });
    });

    syncOutputs();
    syncClassicOnly();
    showTab(location.hash.slice(1) || 'diseno');
    window.addEventListener('hashchange', function () {
        showTab(location.hash.slice(1) || 'diseno');
    });
})();
