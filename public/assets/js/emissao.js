/* Emissão: escolha de alunos (um ou mais) para gerar ou enviar certificados. JavaScript puro. */
(function () {
  'use strict';

  document.querySelectorAll('[data-seletor]').forEach(function (box) {
    var para = box.getAttribute('data-seletor');            // 'gerar' ou 'enviar'
    var form = box.closest('form');
    var painel = box.querySelector('.seletor-alunos');
    var lista = box.querySelector('.seletor-lista');
    var busca = box.querySelector('.seletor-busca');
    var contador = box.querySelector('.seletor-contador');
    var curso = form.querySelector('[name="curso"]');
    var turma = form.querySelector('[name="turma"]');
    var soFiltro = form.querySelector('[data-so-filtro]');
    var url = box.getAttribute('data-url');
    var escolhidos = new Set();
    var visiveis = [];
    var pre = (box.getAttribute('data-pre') || '').split(',').filter(Boolean);
    pre.forEach(function (id) { escolhidos.add(id); });

    function modo() {
      var r = box.querySelector('input[name="modo"]:checked');
      return r ? r.value : 'filtro';
    }
    function disponivel(a) {
      if (para !== 'enviar') return '';
      if (!a.email) return 'Sem e-mail cadastrado';
      if (!a.pdf) return 'Sem PDF — gere antes';
      return '';
    }
    function atualizarContador() {
      var n = escolhidos.size;
      contador.textContent = n + (n === 1 ? ' aluno selecionado' : ' alunos selecionados');
      contador.classList.toggle('tem', n > 0);
    }
    function el(tag, cls, txt) {
      var e = document.createElement(tag);
      if (cls) e.className = cls;
      if (txt !== undefined) e.textContent = txt;
      return e;
    }
    function desenhar(dados) {
      lista.textContent = '';
      visiveis = dados.alunos;
      if (!visiveis.length) {
        lista.appendChild(el('li', 'seletor-vazio', 'Nenhum aluno ativo encontrado.'));
        return;
      }
      visiveis.forEach(function (a) {
        var motivo = disponivel(a);
        var li = el('li', 'seletor-item' + (motivo ? ' indisponivel' : ''));
        var lab = el('label');
        var cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.value = a.id;
        cb.disabled = !!motivo;
        cb.checked = !motivo && escolhidos.has(String(a.id));
        cb.addEventListener('change', function () {
          if (cb.checked) escolhidos.add(String(a.id)); else escolhidos.delete(String(a.id));
          atualizarContador();
        });
        var info = el('span', 'seletor-info');
        info.appendChild(el('strong', '', a.nome));
        info.appendChild(el('small', '', (a.email || 'sem e-mail') + (a.turma ? ' · Turma ' + a.turma : '') + ' · ' + a.curso));
        var selos = el('span', 'seletor-selos');
        if (motivo) selos.appendChild(el('span', 'selo selo-pendente', motivo));
        else if (para === 'enviar' && a.enviado) selos.appendChild(el('span', 'selo selo-info', 'Enviado ' + a.enviado.slice(0, 10)));
        else if (para === 'gerar') selos.appendChild(el('span', 'selo ' + (a.pdf ? 'selo-ok' : 'selo-inativo'), a.pdf ? 'Tem PDF' : 'Sem PDF'));
        lab.appendChild(cb);
        lab.appendChild(info);
        lab.appendChild(selos);
        li.appendChild(lab);
        lista.appendChild(li);
      });
      if (dados.mais) lista.appendChild(el('li', 'seletor-vazio', 'Mostrando os 500 primeiros. Use a busca ou escolha a turma para refinar.'));
    }
    var pedido = 0;
    function carregar(porIds) {
      var p = new URLSearchParams();
      p.set('alunos', '1');
      if (porIds) {
        p.set('ids', Array.from(escolhidos).join(','));
      } else {
        p.set('curso', curso ? curso.value : '');
        p.set('turma', turma ? turma.value : '');
        p.set('q', busca.value.trim());
      }
      var meu = ++pedido;
      lista.setAttribute('aria-busy', 'true');
      fetch(url + '?' + p.toString(), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
        .then(function (d) { if (meu === pedido) desenhar(d); })
        .catch(function () { lista.textContent = ''; lista.appendChild(el('li', 'seletor-vazio', 'Não foi possível carregar a lista. Recarregue a página.')); })
        .then(function () { lista.removeAttribute('aria-busy'); });
    }
    function aplicarModo() {
      var sel = modo() === 'selecionados';
      painel.hidden = !sel;
      if (soFiltro) soFiltro.hidden = sel;
      box.classList.toggle('ativo', sel);
      if (sel && !lista.querySelector('.seletor-item')) carregar(false);
    }

    box.querySelectorAll('input[name="modo"]').forEach(function (r) { r.addEventListener('change', aplicarModo); });
    [curso, turma].forEach(function (s) { if (s) s.addEventListener('change', function () { if (modo() === 'selecionados') carregar(false); }); });
    var t;
    busca.addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { carregar(false); }, 250); });
    busca.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') ev.preventDefault(); });
    box.querySelector('[data-marcar="todos"]').addEventListener('click', function () {
      lista.querySelectorAll('input[type="checkbox"]:not(:disabled)').forEach(function (cb) { cb.checked = true; escolhidos.add(cb.value); });
      atualizarContador();
    });
    box.querySelector('[data-marcar="nenhum"]').addEventListener('click', function () {
      escolhidos.clear();
      lista.querySelectorAll('input[type="checkbox"]').forEach(function (cb) { cb.checked = false; });
      atualizarContador();
    });

    // Ao enviar: os escolhidos viram campos ids[] (inclusive os que não estão visíveis na busca atual)
    form.addEventListener('submit', function (ev) {
      form.querySelectorAll('input[data-id-escolhido]').forEach(function (i) { i.remove(); });
      if (modo() !== 'selecionados') return;
      if (!escolhidos.size) {
        ev.preventDefault();
        ev.stopImmediatePropagation();
        (window.SESI ? window.SESI.avisar('Nenhum aluno marcado', 'Marque pelo menos um aluno na lista para continuar.', 'warning') : window.alert('Marque pelo menos um aluno na lista.'));
        return;
      }
      escolhidos.forEach(function (id) {
        var h = document.createElement('input');
        h.type = 'hidden';
        h.name = 'ids[]';
        h.value = id;
        h.setAttribute('data-id-escolhido', '');
        form.appendChild(h);
      });
    }, true);

    atualizarContador();
    if (pre.length) {
      aplicarModo();
      carregar(true);
      box.scrollIntoView({ block: 'center' });
    } else {
      aplicarModo();
    }
  });
})();

/* Emissão: abas Gerar / Enviar (lembra a aba no endereço) e botões que inserem variáveis na mensagem. */
(function () {
  'use strict';
  var abas = document.querySelectorAll('.emissao-abas [role="tab"]');
  abas.forEach(function (b, i) {
    b.addEventListener('click', function () {
      try {
        var u = new URL(window.location.href);
        if (b.id === 'aba-enviar') u.searchParams.set('aba', 'enviar'); else u.searchParams.delete('aba');
        u.hash = '';
        window.history.replaceState(null, '', u.toString());
      } catch (e) { /* navegador antigo: segue sem lembrar */ }
    });
    b.addEventListener('keydown', function (ev) {
      if (ev.key !== 'ArrowRight' && ev.key !== 'ArrowLeft') return;
      var outro = abas[(i + (ev.key === 'ArrowRight' ? 1 : abas.length - 1)) % abas.length];
      outro.click();
      outro.focus();
    });
  });
  if (window.location.hash === '#enviar') {
    var e = document.getElementById('aba-enviar');
    if (e) e.click();
  }

  document.querySelectorAll('[data-inserir-em]').forEach(function (box) {
    var alvo = document.getElementById(box.getAttribute('data-inserir-em'));
    if (!alvo) return;
    box.querySelectorAll('[data-var]').forEach(function (b) {
      b.addEventListener('click', function () {
        var v = b.getAttribute('data-var');
        var ini = alvo.selectionStart, fim = alvo.selectionEnd;
        if (typeof ini !== 'number') { alvo.value += v; } else {
          alvo.value = alvo.value.slice(0, ini) + v + alvo.value.slice(fim);
          alvo.selectionStart = alvo.selectionEnd = ini + v.length;
        }
        alvo.focus();
      });
    });
  });
})();
