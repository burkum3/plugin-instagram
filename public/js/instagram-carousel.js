/* Carrusel de Instagram Feed: movimiento automático y arrastre con ratón o dedo.
   Sin este script el carrusel sigue funcionando con la animación CSS. */
(function () {
    // Con "reducir movimiento" el CSS deja el carrusel quieto y desplazable a mano
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    var SPEED = 95; // px por segundo, como la animación CSS con 9 posts
    var DRAG_THRESHOLD = 6; // px a partir de los que es arrastre y no clic

    function init(feed) {
        var viewport = feed.querySelector('.instagram-feed-grid');
        var track = feed.querySelector('.instagram-carousel-track');
        if (!viewport || !track || feed.getAttribute('data-igf-carousel')) {
            return;
        }
        feed.setAttribute('data-igf-carousel', '1');
        feed.classList.add('instagram-carousel-js');

        var offset = 0;
        var last = null;
        var hovering = false;
        var drag = null;
        var suppressClick = false;
        var resumeAt = 0;

        // Distancia de un ciclo: del primer post a su primera copia
        function period() {
            var clone = track.querySelector('.instagram-post-clone');
            return clone ? clone.offsetLeft - track.firstElementChild.offsetLeft : 0;
        }

        // Mantiene offset en (-period, 0] para que el bucle no tenga fin en ningún sentido
        function wrap() {
            var p = period();
            if (p > 0) {
                offset = ((offset % p) - p) % p;
            }
        }

        function render() {
            track.style.transform = 'translate3d(' + offset + 'px, 0, 0)';
        }

        function tick(now) {
            if (last !== null && !hovering && !drag && now >= resumeAt) {
                offset -= SPEED * Math.min(0.1, (now - last) / 1000);
                wrap();
                render();
            }
            last = now;
            requestAnimationFrame(tick);
        }
        requestAnimationFrame(tick);

        viewport.addEventListener('pointerenter', function (e) {
            if (e.pointerType === 'mouse') {
                hovering = true;
            }
        });
        viewport.addEventListener('pointerleave', function (e) {
            if (e.pointerType === 'mouse') {
                hovering = false;
            }
        });

        viewport.addEventListener('pointerdown', function (e) {
            if (e.pointerType === 'mouse' && e.button !== 0) {
                return;
            }
            drag = { id: e.pointerId, x: e.clientX, offset: offset, moved: false };
        });

        viewport.addEventListener('pointermove', function (e) {
            if (!drag || e.pointerId !== drag.id) {
                return;
            }
            var dx = e.clientX - drag.x;
            if (!drag.moved && Math.abs(dx) < DRAG_THRESHOLD) {
                return;
            }
            if (!drag.moved) {
                drag.moved = true;
                feed.classList.add('is-dragging');
                // La captura se pide solo al arrastrar, para que un clic normal siga abriendo el post
                try {
                    viewport.setPointerCapture(e.pointerId);
                } catch (err) {}
            }
            offset = drag.offset + dx;
            wrap();
            render();
        });

        function end(e) {
            if (!drag || e.pointerId !== drag.id) {
                return;
            }
            suppressClick = drag.moved;
            drag = null;
            feed.classList.remove('is-dragging');
            // Con el dedo no hay "hover": se espera un poco antes de seguir moviendo
            if (e.pointerType !== 'mouse') {
                resumeAt = performance.now() + 2000;
            }
        }
        viewport.addEventListener('pointerup', end);
        viewport.addEventListener('pointercancel', end);

        // Soltar después de arrastrar no debe abrir el post
        viewport.addEventListener('click', function (e) {
            if (suppressClick) {
                e.preventDefault();
                e.stopPropagation();
                suppressClick = false;
            }
        }, true);

        // Sin "fantasma" del navegador al arrastrar imágenes o enlaces
        viewport.addEventListener('dragstart', function (e) {
            e.preventDefault();
        });
    }

    function initAll() {
        Array.prototype.forEach.call(document.querySelectorAll('.instagram-feed-carousel'), init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
