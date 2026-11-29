/* assets/js/pedido.js
 * Selector de pedidos con botones + / - de un solo clic (mesero y portal).
 * El carrito vive en el navegador (localStorage); al enviar el formulario se
 * manda como JSON en el campo #carrito-json y el SERVIDOR vuelve a calcular
 * precios, disponibilidad y total (nunca se confia en lo que manda el navegador).
 */
(function () {
    'use strict';

    var app = document.getElementById('pedido-app');
    if (!app) { return; }

    var storageKey = app.getAttribute('data-storage') || 'carrito_taqueria';
    var envio = parseFloat(app.getAttribute('data-envio') || '0') || 0;
    var items = {};
    var cart = {};

    Array.prototype.forEach.call(app.querySelectorAll('[data-item]'), function (el) {
        var id = el.getAttribute('data-id');
        items[id] = {
            id: id,
            nombre: el.getAttribute('data-nombre') || '',
            precio: parseFloat(el.getAttribute('data-precio') || '0') || 0,
            max: parseInt(el.getAttribute('data-max') || '0', 10) || 0
        };
    });

    try {
        var raw = window.localStorage.getItem(storageKey);
        if (raw) {
            var guardado = JSON.parse(raw);
            Object.keys(guardado || {}).forEach(function (id) {
                var n = parseInt(guardado[id], 10) || 0;
                if (items[id] && n > 0) { cart[id] = Math.min(n, items[id].max); }
            });
        }
    } catch (e) { cart = {}; }

    function dinero(n) {
        return '$' + n.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    function guardar() {
        try { window.localStorage.setItem(storageKey, JSON.stringify(cart)); } catch (e) { /* sin almacenamiento */ }
    }

    function cambiar(id, delta) {
        if (!items[id]) { return; }
        var n = (cart[id] || 0) + delta;
        if (n < 0) { n = 0; }
        if (n > items[id].max) { n = items[id].max; }
        if (n === 0) { delete cart[id]; } else { cart[id] = n; }
        guardar();
        render();
    }

    function vaciar() {
        cart = {};
        guardar();
        render();
    }

    function celda(clase, texto) {
        var s = document.createElement('span');
        s.className = clase;
        s.textContent = texto;
        return s;
    }

    function boton(accion, id, texto, clase) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = clase;
        b.setAttribute('data-accion', accion);
        b.setAttribute('data-id', id);
        b.textContent = texto;
        return b;
    }

    function render() {
        var subtotal = 0;
        var cuenta = 0;
        var envioJson = [];
        var lista = app.querySelector('[data-lista]');

        Object.keys(items).forEach(function (id) {
            var n = cart[id] || 0;
            Array.prototype.forEach.call(app.querySelectorAll('[data-qty="' + id + '"]'), function (q) {
                q.textContent = String(n);
            });
            var tarjeta = app.querySelector('[data-item][data-id="' + id + '"]');
            if (tarjeta) {
                tarjeta.classList.toggle('ring-2', n > 0);
                tarjeta.classList.toggle('ring-brand-500', n > 0);
            }
        });

        if (lista) { lista.textContent = ''; }

        Object.keys(cart).forEach(function (id) {
            var it = items[id];
            var n = cart[id];
            if (!it || n <= 0) { return; }
            subtotal += it.precio * n;
            cuenta += n;
            envioJson.push({ id: parseInt(id, 10), cantidad: n });

            if (lista) {
                var fila = document.createElement('li');
                fila.className = 'flex items-center justify-between gap-2 py-2';

                var izq = document.createElement('div');
                izq.className = 'min-w-0';
                izq.appendChild(celda('block truncate text-sm font-semibold text-stone-800', it.nombre));
                izq.appendChild(celda('block text-xs text-stone-500', dinero(it.precio) + ' c/u'));

                var der = document.createElement('div');
                der.className = 'flex shrink-0 items-center gap-1';
                der.appendChild(boton('menos', id, '\u2212', 'grid h-7 w-7 place-items-center rounded-lg border border-stone-300 text-base font-bold hover:bg-stone-100'));
                der.appendChild(celda('w-6 text-center text-sm font-bold', String(n)));
                der.appendChild(boton('mas', id, '+', 'grid h-7 w-7 place-items-center rounded-lg border border-stone-300 text-base font-bold hover:bg-stone-100'));
                der.appendChild(celda('w-20 text-right text-sm font-semibold text-stone-900', dinero(it.precio * n)));

                fila.appendChild(izq);
                fila.appendChild(der);
                lista.appendChild(fila);
            }
        });

        var vacio = app.querySelector('[data-vacio]');
        if (vacio) { vacio.classList.toggle('hidden', cuenta > 0); }

        var costoEnvio = cuenta > 0 ? envio : 0;
        var total = subtotal + costoEnvio;

        function poner(selector, texto) {
            Array.prototype.forEach.call(app.querySelectorAll(selector), function (el) { el.textContent = texto; });
        }
        poner('[data-subtotal]', dinero(subtotal));
        poner('[data-envio]', dinero(costoEnvio));
        poner('[data-total]', dinero(total));
        poner('[data-count]', String(cuenta));

        var campo = document.getElementById('carrito-json');
        if (campo) { campo.value = JSON.stringify(envioJson); }

        Array.prototype.forEach.call(app.querySelectorAll('[data-enviar]'), function (b) { b.disabled = cuenta === 0; });
    }

    app.addEventListener('click', function (ev) {
        var b = ev.target.closest ? ev.target.closest('[data-accion]') : null;
        if (!b || !app.contains(b)) { return; }
        var accion = b.getAttribute('data-accion');
        var id = b.getAttribute('data-id');
        if (accion === 'mas') { cambiar(id, 1); }
        else if (accion === 'menos') { cambiar(id, -1); }
        else if (accion === 'vaciar') { vaciar(); }
    });

    render();
})();
