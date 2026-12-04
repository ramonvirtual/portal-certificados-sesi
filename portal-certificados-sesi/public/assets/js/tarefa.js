/* Barra de progresso da emissão/envio em lote: processa a tarefa em etapas curtas até terminar. */
(function () {
  'use strict';
  var painel = document.getElementById('painel-tarefa');
  if (!painel || painel.getAttribute('data-ativa') !== '1') return;

  var id = painel.getAttribute('data-tarefa');
  var url = painel.getAttribute('data-url');
  var csrf = painel.getAttribute('data-csrf');
  var $ = function (i) { return document.getElementById(i); };
  var falhasSeguidas = 0;
  var rotulos = { pendente: 'Na fila', processando: 'Em andamento…', concluida: 'Concluída', cancelada: 'Cancelada' };

  function mostrar(d) {
    var pct = d.total ? Math.floor(100 * d.processados / d.total) : 0;
    $('t-barra').value = pct;
    $('t-pct').textContent = pct + '%';
    $('t-proc').textContent = d.processados;
    $('t-ok').textContent = d.sucesso;
    $('t-erro').textContent = d.falhas;
    $('t-situacao').textContent = rotulos[d.status] || d.status;
    document.title = pct + '% · ' + document.title.replace(/^\d+% · /, '');
  }

  function passo() {
    var corpo = new URLSearchParams();
    corpo.set('_csrf', csrf);
    corpo.set('id', id);
    corpo.set('acao', 'processar');
    fetch(url, { method: 'POST', body: corpo, credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf } })
      .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
      .then(function (d) {
        falhasSeguidas = 0;
        mostrar(d);
        if (d.status === 'concluida' || d.status === 'cancelada') {
          $('t-dica').textContent = d.status === 'concluida'
            ? 'Concluída! ' + d.sucesso + ' com sucesso' + (d.falhas ? ' e ' + d.falhas + ' com erro (veja a lista abaixo).' : '.')
            : 'Tarefa cancelada.';
          $('t-fim').hidden = false;
          setTimeout(function () { window.location.reload(); }, 1500);
          return;
        }
        setTimeout(passo, 300);
      })
      .catch(function () {
        falhasSeguidas++;
        if (falhasSeguidas >= 5) {
          $('t-dica').textContent = 'A conexão com o servidor falhou. Recarregue a página para continuar de onde parou.';
          return;
        }
        setTimeout(passo, 2000 * falhasSeguidas);
      });
  }
  passo();
})();
