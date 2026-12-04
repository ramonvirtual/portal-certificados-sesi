/* Painel administrativo — confirmações, máscaras e feedback de carregamento (JavaScript puro). */
(function () {
  'use strict';

  /* ---------- Diálogos no padrão SESI (SweetAlert2, com alternativa nativa) ---------- */
  var SESI = window.SESI = window.SESI || {};
  var temSwal = function () { return typeof window.Swal !== 'undefined'; };
  var botoes = function (perigo) {
    return { popup: 'swal-sesi', confirmButton: 'btn ' + (perigo ? 'btn-perigo-cheio' : 'btn-primario'), cancelButton: 'btn btn-claro', actions: 'swal2-actions' };
  };
  /** Pergunta de confirmação. o = {titulo, texto, ok, perigo}. Devolve Promise<boolean>. */
  SESI.confirmar = function (o) {
    if (!temSwal()) return Promise.resolve(window.confirm([o.titulo, o.texto].filter(Boolean).join('\n\n')));
    return window.Swal.fire({
      title: o.titulo, text: o.texto || '', icon: o.perigo ? 'warning' : 'question',
      showCancelButton: true, confirmButtonText: o.ok || 'Confirmar', cancelButtonText: o.cancelar || 'Cancelar',
      reverseButtons: true, focusCancel: !!o.perigo, buttonsStyling: false, customClass: botoes(o.perigo)
    }).then(function (r) { return r.isConfirmed; });
  };
  /** Aviso com um botão. icone: success | error | warning | info */
  SESI.avisar = function (titulo, texto, icone) {
    if (!temSwal()) { window.alert([titulo, texto].filter(Boolean).join('\n\n')); return Promise.resolve(); }
    return window.Swal.fire({ title: titulo, text: texto || '', icon: icone || 'info', confirmButtonText: 'Entendi', buttonsStyling: false, customClass: botoes(false) });
  };
  /** Mensagem rápida no canto da tela. */
  SESI.toast = function (texto, tipo) {
    if (!temSwal()) return Promise.resolve();
    var icone = { sucesso: 'success', erro: 'error', aviso: 'warning', info: 'info' }[tipo] || 'info';
    return window.Swal.fire({
      toast: true, position: 'top-end', icon: icone, title: texto, showConfirmButton: false, showCloseButton: true,
      timer: tipo === 'aviso' ? 7000 : 4500, timerProgressBar: true,
      customClass: { popup: 'swal-sesi-toast toast-' + (tipo || 'info') },
      didOpen: function (t) { t.addEventListener('mouseenter', window.Swal.stopTimer); t.addEventListener('mouseleave', window.Swal.resumeTimer); }
    });
  };

  // Mensagens da última ação: erro vira janela; sucesso/aviso/info viram avisos no canto.
  window.addEventListener('load', function () {
    if (!temSwal()) return;
    var fila = Array.prototype.slice.call(document.querySelectorAll('.alerta[data-flash]'));
    var proximo = function () {
      var el = fila.shift();
      if (!el) return;
      var tipo = el.getAttribute('data-flash');
      var texto = el.querySelector('p').textContent;
      el.classList.add('convertido');
      (tipo === 'erro' ? SESI.avisar('Não foi possível concluir', texto, 'error') : SESI.toast(texto, tipo)).then(proximo);
    };
    proximo();
  });

  // Confirmação antes de enviar formulários marcados com data-confirmar (ou botão com data-confirmar-botao).
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    var msg = form.getAttribute('data-confirmar') || (ev.submitter && ev.submitter.getAttribute('data-confirmar-botao'));
    if (msg && form.dataset.confirmado !== '1') {
      ev.preventDefault();
      var botao = ev.submitter || form.querySelector('[type="submit"]');
      var perigo = form.getAttribute('data-confirmar-tipo') === 'perigo' || !!(botao && botao.classList.contains('btn-perigo')) || /exclu|remov|apagar|desativ/i.test(msg);
      // Pergunta longa: a primeira frase vira o título e o resto, a explicação.
      var titulo = msg, texto = form.getAttribute('data-confirmar-texto') || '';
      var corte = msg.indexOf('? ');
      if (corte > 0 && !texto) { titulo = msg.slice(0, corte + 1); texto = msg.slice(corte + 2); }
      var okPadrao = /exclu/i.test(msg) ? 'Sim, excluir' : /desativ/i.test(msg) ? 'Sim, desativar' : /remov/i.test(msg) ? 'Sim, remover'
        : /^enviar/i.test(msg) ? 'Sim, enviar' : /^gerar/i.test(msg) ? 'Sim, gerar' : /^cancelar/i.test(msg) ? 'Sim, cancelar' : 'Sim, continuar';
      SESI.confirmar({
        titulo: titulo,
        texto: texto,
        ok: form.getAttribute('data-confirmar-ok') || (botao && botao.getAttribute('data-confirmar-ok')) || okPadrao,
        perigo: perigo
      }).then(function (sim) {
        if (!sim) return;
        form.dataset.confirmado = '1';
        if (form.requestSubmit) form.requestSubmit(ev.submitter || undefined); else form.submit();
      });
      return;
    }
    delete form.dataset.confirmado;
    if (form.hasAttribute('data-carregando')) {
      var btn = ev.submitter || form.querySelector('button[type="submit"]');
      if (btn) {
        setTimeout(function () { btn.disabled = true; btn.classList.add('carregando'); }, 0);
      }
    }
  });

  // Configurações: botões de sugestão preenchem o campo de caminho
  document.querySelectorAll('[data-preencher]').forEach(function (b) {
    b.addEventListener('click', function () {
      var alvo = document.getElementById(b.getAttribute('data-preencher'));
      if (alvo) { alvo.value = b.getAttribute('data-valor'); alvo.focus(); }
    });
  });

  // Menu lateral no celular
  var painel = document.getElementById('painel');
  if (painel) {
    var fundo = document.querySelector('[data-fechar-menu]');
    var abrir = document.querySelector('[data-abrir-menu]');
    var alternar = function (aberto) {
      painel.classList.toggle('menu-aberto', aberto);
      if (fundo) fundo.hidden = !aberto;
      if (abrir) abrir.setAttribute('aria-expanded', aberto ? 'true' : 'false');
    };
    if (abrir) abrir.addEventListener('click', function () { alternar(!painel.classList.contains('menu-aberto')); });
    if (fundo) fundo.addEventListener('click', function () { alternar(false); });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') alternar(false); });
  }

  // Filtros que se aplicam ao mudar (ex.: curso recarrega a lista de turmas).
  document.querySelectorAll('[data-enviar-ao-mudar]').forEach(function (el) {
    el.addEventListener('change', function () {
      if (el.name === 'curso') {
        var turma = el.form.querySelector('[name="turma"]');
        if (turma) turma.value = '';
      }
      el.form.submit();
    });
  });

  function soDigitos(v) { return (v || '').replace(/\D+/g, ''); }
  document.querySelectorAll('[data-mascara="cpf"]').forEach(function (el) {
    var f = function () {
      var d = soDigitos(el.value).slice(0, 11);
      if (d.length > 9) el.value = d.replace(/^(\d{3})(\d{3})(\d{3})(\d{1,2}).*/, '$1.$2.$3-$4');
      else if (d.length > 6) el.value = d.replace(/^(\d{3})(\d{3})(\d{1,3}).*/, '$1.$2.$3');
      else if (d.length > 3) el.value = d.replace(/^(\d{3})(\d{1,3}).*/, '$1.$2');
      else el.value = d;
    };
    el.addEventListener('input', f);
  });

  // Mostra o nome dos arquivos escolhidos para anexar.
  document.querySelectorAll('input[type="file"][data-lista-anexos]').forEach(function (el) {
    var alvo = document.getElementById(el.getAttribute('data-lista-anexos'));
    el.addEventListener('change', function () {
      if (!alvo) return;
      alvo.textContent = '';
      Array.prototype.forEach.call(el.files, function (f) {
        var li = document.createElement('li');
        li.textContent = f.name + ' (' + (f.size / 1048576).toFixed(1) + ' MB)';
        if (f.size > 10 * 1048576 || !/\.pdf$/i.test(f.name)) li.className = 'anexo-invalido';
        alvo.appendChild(li);
      });
    });
  });

  // Modelos: mostra o campo de valor conforme a origem escolhida (dado do aluno, texto fixo, coluna da planilha).
  document.querySelectorAll('[data-tipo-mapa]').forEach(function (sel) {
    var linha = sel.closest('[data-mapa]');
    var f = function () {
      linha.querySelectorAll('[data-valor]').forEach(function (d) { d.hidden = d.getAttribute('data-valor') !== sel.value; });
    };
    sel.addEventListener('change', f);
  });

  // Emissão: a lista de turmas mostra só as turmas do curso escolhido.
  document.querySelectorAll('[data-filtra-turmas]').forEach(function (sel) {
    var turma = document.getElementById(sel.getAttribute('data-filtra-turmas'));
    if (!turma) return;
    var f = function (limpar) {
      Array.prototype.forEach.call(turma.options, function (o) {
        var c = o.getAttribute('data-curso');
        o.hidden = !!(c && sel.value && c !== sel.value);
      });
      if (limpar && turma.selectedOptions[0] && turma.selectedOptions[0].hidden) turma.value = '';
    };
    sel.addEventListener('change', function () { f(true); });
    f(false);
  });

  // Abas simples (ex.: tipo do novo modelo)
  document.querySelectorAll('[data-aba]').forEach(function (b) {
    b.addEventListener('click', function () {
      b.parentNode.querySelectorAll('[data-aba]').forEach(function (o) {
        var ativo = o === b;
        o.setAttribute('aria-selected', ativo ? 'true' : 'false');
        var alvo = document.getElementById(o.getAttribute('data-aba'));
        if (alvo) alvo.hidden = !ativo;
      });
    });
  });

  // Lista de certificados: seleção de alunos para gerar / enviar
  var barraSel = document.getElementById('form-selecao');
  if (barraSel) {
    var caixas = Array.prototype.slice.call(document.querySelectorAll('[data-selecao]'));
    var todos = document.querySelector('[data-marcar-todos]');
    var total = barraSel.querySelector('.barra-selecao-total');
    var marcados = function () { return caixas.filter(function (c) { return c.checked; }); };
    var atualizar = function () {
      var n = marcados().length;
      barraSel.hidden = n === 0;
      total.textContent = n + (n === 1 ? ' aluno selecionado' : ' alunos selecionados');
      if (todos) {
        todos.checked = n > 0 && n === caixas.length;
        todos.indeterminate = n > 0 && n < caixas.length;
      }
    };
    caixas.forEach(function (c) { c.addEventListener('change', atualizar); });
    if (todos) todos.addEventListener('change', function () { caixas.forEach(function (c) { c.checked = todos.checked; }); atualizar(); });
    barraSel.querySelector('[data-limpar-selecao]').addEventListener('click', function () { caixas.forEach(function (c) { c.checked = false; }); atualizar(); });
    barraSel.querySelector('[data-ir-envio]').addEventListener('click', function (ev) {
      var ids = marcados().map(function (c) { return c.value; });
      window.location.href = ev.currentTarget.getAttribute('data-ir-envio') + '?sel=' + ids.join(',') + '#enviar';
    });
    atualizar();
  }

  window.addEventListener('pageshow', function () {
    document.querySelectorAll('button.carregando').forEach(function (b) { b.disabled = false; b.classList.remove('carregando'); });
  });
})();
