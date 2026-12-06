/* Validação de certificados: copiar endereço, conferir um PDF no navegador (SHA-256), foco no resultado. */
(function () {
  'use strict';

  // Leva o foco (e o leitor de tela) ao resultado da consulta
  var resultado = document.getElementById('resultado');
  if (resultado) {
    try { resultado.focus({ preventScroll: true }); } catch (e) { resultado.focus(); }
    if (resultado.getBoundingClientRect().top > window.innerHeight * 0.6) {
      resultado.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }

  // Normaliza o código digitado (maiúsculas, sem espaços)
  var campo = document.getElementById('val-codigo');
  if (campo) {
    campo.addEventListener('input', function () {
      var pos = campo.selectionStart;
      var novo = campo.value.toUpperCase().replace(/\s+/g, '');
      if (novo !== campo.value) {
        campo.value = novo;
        try { campo.setSelectionRange(pos, pos); } catch (e) { /* ignorado */ }
      }
    });
  }

  // Copiar endereço público
  document.querySelectorAll('[data-copiar]').forEach(function (b) {
    b.addEventListener('click', function () {
      var alvo = document.getElementById(b.getAttribute('data-copiar'));
      if (!alvo) return;
      var texto = alvo.value || alvo.textContent || '';
      var feito = function () {
        var span = b.querySelector('span');
        var antes = span ? span.textContent : '';
        b.classList.add('copiado');
        if (span) span.textContent = 'Copiado!';
        b.setAttribute('title', 'Copiado!');
        setTimeout(function () {
          b.classList.remove('copiado');
          if (span) span.textContent = antes;
          b.setAttribute('title', 'Copiar endereço público');
        }, 1800);
      };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(texto).then(feito, function () { copiarAntigo(texto); feito(); });
      } else {
        copiarAntigo(texto);
        feito();
      }
    });
  });

  function copiarAntigo(texto) {
    var t = document.createElement('textarea');
    t.value = texto;
    t.setAttribute('readonly', '');
    t.className = 'sr-only';
    document.body.appendChild(t);
    t.select();
    try { document.execCommand('copy'); } catch (e) { /* ignorado */ }
    document.body.removeChild(t);
  }

  // Conferir uma cópia em PDF: calcula o SHA-256 no navegador e compara (o arquivo não sai do computador)
  document.querySelectorAll('[data-conferir-pdf]').forEach(function (input) {
    var caixa = input.closest('[data-hash]');
    var saida = caixa.querySelector('.val-conferir-resultado');
    var esperado = (caixa.getAttribute('data-hash') || '').toLowerCase();
    input.addEventListener('change', function () {
      var arq = input.files && input.files[0];
      saida.className = 'val-conferir-resultado';
      if (!arq) { saida.textContent = ''; return; }
      if (!window.crypto || !window.crypto.subtle) {
        saida.textContent = 'Seu navegador não permite esta conferência (é preciso acessar por https).';
        return;
      }
      if (arq.size > 30 * 1024 * 1024) {
        saida.textContent = 'Arquivo grande demais para conferir.';
        return;
      }
      saida.textContent = 'Conferindo…';
      arq.arrayBuffer().then(function (buf) {
        return window.crypto.subtle.digest('SHA-256', buf);
      }).then(function (h) {
        var hex = Array.prototype.map.call(new Uint8Array(h), function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
        if (hex === esperado) {
          saida.classList.add('ok');
          saida.textContent = '✔ Idêntico ao original: o arquivo “' + arq.name + '” é exatamente o PDF emitido pelo SESI.';
        } else {
          saida.classList.add('erro');
          saida.textContent = '✖ Diferente do original: o arquivo “' + arq.name + '” não é o PDF emitido (foi alterado, salvo de novo ou é outro documento). Confie apenas nos dados exibidos nesta página.';
        }
      }).catch(function () {
        saida.textContent = 'Não foi possível ler o arquivo.';
      });
    });
  });
})();
