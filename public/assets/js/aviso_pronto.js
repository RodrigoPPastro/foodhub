/* Aviso de "pedido pronto": som + mensagem na tela para o caixa e para o garçom que lançou o pedido.
 * Consulta api/avisos_pedidos.php a cada 8 s. Cada pedido é avisado uma vez por navegador. */
(function () {
    'use strict';
    var INTERVALO = 8000, CHAVE_VISTOS = 'fh_pronto_vistos', CHAVE_SOM = 'fh_pronto_som';
    var ctx = null, area = null;

    function ler(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
    function gravar(k, v) { try { localStorage.setItem(k, v); } catch (e) { /* sem armazenamento: avisa de novo, não é grave */ } }
    function vistos() { try { return JSON.parse(ler(CHAVE_VISTOS) || '{}'); } catch (e) { return {}; } }
    function somLigado() { return ler(CHAVE_SOM) !== 'off'; }

    /* Os navegadores só liberam som depois de um toque/clique do usuário: destravamos no primeiro. */
    function destravar() {
        try {
            var AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) { return; }
            ctx = ctx || new AC();
            if (ctx.state === 'suspended') { ctx.resume(); }
        } catch (e) { /* sem áudio */ }
    }
    ['click', 'touchstart', 'keydown'].forEach(function (ev) { document.addEventListener(ev, destravar, { passive: true }); });

    function tocar() {
        if (!somLigado() || !ctx || ctx.state !== 'running') { return; }
        var notas = [880, 1175, 880, 1175], t = ctx.currentTime;
        notas.forEach(function (f, i) {
            var o = ctx.createOscillator(), g = ctx.createGain();
            o.type = 'sine'; o.frequency.value = f;
            g.gain.setValueAtTime(0.0001, t + i * 0.22);
            g.gain.exponentialRampToValueAtTime(0.35, t + i * 0.22 + 0.02);
            g.gain.exponentialRampToValueAtTime(0.0001, t + i * 0.22 + 0.2);
            o.connect(g); g.connect(ctx.destination);
            o.start(t + i * 0.22); o.stop(t + i * 0.22 + 0.21);
        });
        if (navigator.vibrate) { navigator.vibrate([200, 100, 200]); }
    }

    function montarArea() {
        area = document.createElement('div');
        area.setAttribute('role', 'alert');
        area.setAttribute('aria-live', 'assertive');
        area.style.cssText = 'position:fixed;left:50%;top:.75rem;transform:translateX(-50%);z-index:9998;display:flex;flex-direction:column;gap:.5rem;width:min(460px,calc(100vw - 1.5rem))';
        document.body.appendChild(area);

        var b = document.createElement('button');
        b.type = 'button';
        b.style.cssText = 'position:fixed;left:.75rem;bottom:.75rem;z-index:9997;padding:.4rem .7rem;border-radius:999px;border:1px solid #888;background:#fff;color:#222;font-size:.8rem;cursor:pointer;opacity:.85';
        function rotulo() { b.textContent = somLigado() ? '🔔 Som dos avisos: ligado' : '🔕 Som dos avisos: desligado'; }
        b.addEventListener('click', function () {
            gravar(CHAVE_SOM, somLigado() ? 'off' : 'on'); destravar(); rotulo(); if (somLigado()) { tocar(); }
        });
        rotulo();
        document.body.appendChild(b);
    }

    function mostrar(a) {
        var c = document.createElement('div');
        c.style.cssText = 'background:#16a34a;color:#fff;padding:.85rem 1rem;border-radius:12px;box-shadow:0 8px 24px rgba(0,0,0,.35);display:flex;gap:.75rem;align-items:center;font-weight:700;font-size:1.05rem';
        var t = document.createElement('span');
        t.style.flex = '1';
        t.textContent = '✅ ' + a.mensagem;          // textContent: nunca interpreta HTML
        var x = document.createElement('button');
        x.type = 'button'; x.textContent = 'OK';
        x.style.cssText = 'background:#fff;color:#15803d;border:0;border-radius:8px;padding:.4rem .9rem;font-weight:700;cursor:pointer;min-height:40px';
        x.addEventListener('click', function () { c.remove(); });
        c.appendChild(t); c.appendChild(x);
        area.appendChild(c);
    }

    async function consultar() {
        var dados;
        try { dados = await FH.api('api/avisos_pedidos.php'); } catch (e) { return; }   // aviso nunca atrapalha a tela
        var lista = (dados && dados.avisos) || [], v = vistos(), novos = false, agora = Date.now();
        lista.forEach(function (a) {
            if (v[a.id_pedido + '@' + a.pronto_em]) { return; }
            v[a.id_pedido + '@' + a.pronto_em] = agora;
            mostrar(a); novos = true;
        });
        if (novos) {
            Object.keys(v).forEach(function (k) { if (agora - v[k] > 6 * 3600 * 1000) { delete v[k]; } });
            gravar(CHAVE_VISTOS, JSON.stringify(v));
            tocar();
        }
    }

    function iniciar() { montarArea(); consultar(); setInterval(consultar, INTERVALO); }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', iniciar); } else { iniciar(); }
})();
