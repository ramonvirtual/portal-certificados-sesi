/* Editor do modelo visual de certificado (JavaScript puro).
 * Arraste as caixas de texto sobre a arte; o PDF final é gerado no servidor com as mesmas medidas (mm). */
(function () {
  'use strict';

  var fonte = document.getElementById('dados-editor');
  if (!fonte) return;
  var D = JSON.parse(fonte.textContent);
  var L = D.layout;
  var pag = D.pagina || 0;
  var sel = -1;
  var sujo = false;

  var palco = document.getElementById('ed-palco');
  var abas = document.getElementById('ed-paginas');
  var props = document.getElementById('ed-props');
  var vazio = document.getElementById('ed-vazio');
  var btnDel = document.getElementById('ed-del');
  var $ = function (id) { return document.getElementById(id); };
  var propsImg = document.getElementById('ed-props-img');
  var camposImg = { x: $('ed-ix'), y: $('ed-iy'), l: $('ed-il'), a: $('ed-ia') };
  var manterProp = $('ed-iprop');
  var campos = { texto: $('ed-texto'), fonte: $('ed-fonte'), tamanho: $('ed-tamanho'), entrelinha: $('ed-entrelinha'), cor: $('ed-cor'),
    alinhamento: $('ed-alinhamento'), x: $('ed-x'), y: $('ed-y'), l: $('ed-l'), a: $('ed-a') };

  Object.keys(D.fontes).forEach(function (f) { campos.fonte.add(new Option(D.fontes[f].rotulo, f)); });
  Object.keys(D.alinhamentos).forEach(function (a) { campos.alinhamento.add(new Option(D.alinhamentos[a], a)); });

  /* ---------- texto com campos e marcação ---------- */
  function chave(n) {
    return n.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim().replace(/ /g, '_');
  }
  function esc(s) { return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
  function marcarHtml(txt) {
    var b = false, i = false, h = '';
    txt.split(/(\*\*|\*|\n|\{[^{}]{1,80}\})/).forEach(function (t) {
      if (!t) return;
      if (t === '**') { b = !b; return; }
      if (t === '*') { i = !i; return; }
      if (t === '\n') { h += '<br>'; return; }
      var cls = (b ? ' ed-b' : '') + (i ? ' ed-i' : '');
      if (t.charAt(0) === '{' && t.slice(-1) === '}') {
        var partes = t.slice(1, -1).split('|');
        var v = D.exemplos[chave(partes[0])];
        var op = chave(partes[1] || '');
        if ((op === 'lista' || op === 'linhas' || op === 'topicos') && v) {
          h += v.split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean)
            .map(function (l) { return '<span class="ed-val' + cls + '">' + (op === 'linhas' ? '' : '•&nbsp;&nbsp;') + esc(l.replace(/^[•\-*–]\s*/, '')) + '</span>'; }).join('<br>');
          return;
        }
        if (v === undefined || v === '') {
          h += '<span class="ed-ph' + cls + '">«' + esc(partes[0].trim()) + '»</span>';
          return;
        }
        if (op === 'maiusculas' || op === 'maiusculo' || op === 'upper') v = v.toLocaleUpperCase('pt-BR');
        else if (op === 'minusculas' || op === 'minusculo' || op === 'lower') v = v.toLocaleLowerCase('pt-BR');
        else if (op === 'titulo' || op === 'caps') v = v.toLocaleLowerCase('pt-BR').replace(/(^|\s)\S/g, function (m) { return m.toLocaleUpperCase('pt-BR'); });
        h += '<span class="ed-val' + cls + '">' + esc(v) + '</span>';
        return;
      }
      h += cls ? '<span class="' + cls.trim() + '">' + esc(t) + '</span>' : esc(t);
    });
    return h;
  }

  /* ---------- desenho ---------- */
  function pagina() { return L.paginas[pag]; }
  function pxmm() { return palco.clientWidth / L.pagina.largura; }

  function desenharAbas() {
    abas.textContent = '';
    L.paginas.forEach(function (p, n) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'aba-pagina';
      b.setAttribute('role', 'tab');
      b.setAttribute('aria-selected', n === pag ? 'true' : 'false');
      b.textContent = 'Página ' + (n + 1);
      b.addEventListener('click', function () { pag = n; sel = -1; tudo(); });
      abas.appendChild(b);
      if (L.paginas.length > 1 && n === pag) {
        var x = document.createElement('button');
        x.type = 'button';
        x.className = 'aba-remover';
        x.title = 'Remover a página ' + (n + 1);
        x.setAttribute('aria-label', 'Remover a página ' + (n + 1));
        x.textContent = '×';
        x.addEventListener('click', function () {
          window.SESI.confirmar({ titulo: 'Remover a página ' + (n + 1) + '?', texto: 'A página sai do modelo quando você clicar em Salvar modelo.', ok: 'Remover página', perigo: true }).then(function (sim) {
            if (!sim) return;
            L.paginas.splice(n, 1);
            pag = Math.max(0, n - 1);
            sel = -1;
            sujo = true;
            tudo();
          });
        });
        abas.appendChild(x);
      }
    });
  }

  function desenharPalco() {
    palco.textContent = '';
    palco.style.aspectRatio = L.pagina.largura + ' / ' + L.pagina.altura;
    var p = pagina();
    if (p.fundo && D.fundos[p.fundo]) {
      var img = document.createElement('img');
      img.src = D.fundos[p.fundo];
      img.alt = '';
      img.className = 'ed-fundo';
      img.draggable = false;
      palco.appendChild(img);
    } else {
      var aviso = document.createElement('div');
      aviso.className = 'ed-sem-fundo';
      aviso.textContent = 'Página sem imagem de fundo — envie a arte em “Imagem de fundo”, abaixo.';
      palco.appendChild(aviso);
    }
    p.elementos.forEach(function (e, n) { palco.appendChild(caixa(e, n)); });
  }

  function ehImagem(e) { return e && e.tipo === 'imagem'; }

  function caixa(e, n) {
    var k = pxmm();
    var d = document.createElement('div');
    d.className = 'ed-caixa' + (n === sel ? ' selecionada' : '');
    d.dataset.n = n;
    d.style.left = (e.x / L.pagina.largura * 100) + '%';
    d.style.top = (e.y / L.pagina.altura * 100) + '%';
    d.style.width = (e.l / L.pagina.largura * 100) + '%';
    if (ehImagem(e)) {
      d.classList.add('ed-caixa-img');
      d.style.height = (e.a / L.pagina.altura * 100) + '%';
      var im = document.createElement('img');
      im.src = D.fundos[e.arquivo] || '';
      im.alt = e.rotulo || 'Imagem';
      im.draggable = false;
      d.appendChild(im);
      var c = document.createElement('span');
      c.className = 'ed-alca ed-alca-canto';
      c.dataset.alca = 'canto';
      d.appendChild(c);
      return d;
    }
    if (e.a > 0) d.style.height = (e.a / L.pagina.altura * 100) + '%';
    else d.style.minHeight = '14px';

    var t = document.createElement('div');
    t.className = 'ed-txt';
    var met = D.fontes[e.fonte] || D.fontes.Carlito;
    var tam = e.tamanho;
    t.style.fontFamily = '"' + e.fonte + '", Calibri, sans-serif';
    t.style.color = e.cor;
    t.style.textAlign = { esquerda: 'left', centro: 'center', direita: 'right', justificado: 'justify' }[e.alinhamento] || 'left';
    t.style.lineHeight = String(e.entrelinha);
    t.innerHTML = marcarHtml(e.texto) || '<span class="ed-ph">(caixa vazia)</span>';
    d.appendChild(t);
    var aplicar = function (pt) {
      var fs = pt * 25.4 / 72 * k;
      t.style.fontSize = fs + 'px';
      t.style.marginTop = (-(e.entrelinha - (met.asc + met.desc)) * fs / 2) + 'px';
    };
    aplicar(tam);
    if (e.a > 0) {
      // mesmo comportamento do PDF: diminui a fonte até caber na altura máxima
      requestAnimationFrame(function () {
        var limite = e.a * k, min = tam * 0.55;
        while (t.scrollHeight > limite + 1 && tam > min) { tam -= 0.25; aplicar(tam); }
        d.classList.toggle('reduzido', tam < e.tamanho);
        d.title = tam < e.tamanho ? 'Texto reduzido para ' + tam.toFixed(2) + ' pt para caber na caixa' : '';
      });
    }
    ['dir', 'baixo'].forEach(function (lado) {
      var a = document.createElement('span');
      a.className = 'ed-alca ed-alca-' + lado;
      a.dataset.alca = lado;
      d.appendChild(a);
    });
    return d;
  }

  function painel() {
    var e = pagina().elementos[sel];
    props.hidden = !e || ehImagem(e);
    propsImg.hidden = !ehImagem(e);
    vazio.hidden = !!e;
    btnDel.disabled = !e || e.arquivo === '{SELO_VALIDACAO}';
    btnDel.title = e && e.arquivo === '{SELO_VALIDACAO}' ? 'O selo de validação é obrigatório: mova ou redimensione' : '';
    if (!e) return;
    if (ehImagem(e)) {
      $('ed-img-rotulo').textContent = (e.rotulo || 'Imagem') + (e.arquivo === '{ASSINATURA_INSTRUTOR}' ? ' — muda conforme o curso'
        : e.arquivo === '{SELO_VALIDACAO}' ? ' — código e QR Code únicos de cada certificado (obrigatório; pode mover e redimensionar)' : '');
      $('ed-img-previa').src = D.fundos[e.arquivo] || '';
      Object.keys(camposImg).forEach(function (c) {
        if (document.activeElement !== camposImg[c]) camposImg[c].value = e[c];
      });
      return;
    }
    Object.keys(campos).forEach(function (c) {
      if (document.activeElement !== campos[c]) campos[c].value = e[c];
    });
  }

  var exigir = $('ed-exigir');
  function tudo() {
    desenharAbas(); desenharPalco(); painel();
    if (exigir) exigir.checked = !!pagina().exigir;
  }
  if (exigir) exigir.addEventListener('change', function () {
    if (exigir.checked) pagina().exigir = 'CONTEUDO_PROGRAMATICO'; else delete pagina().exigir;
    sujo = true;
  });

  /* ---------- seleção, arrastar e redimensionar ---------- */
  var arr = null;
  palco.addEventListener('pointerdown', function (ev) {
    var cx = ev.target.closest('.ed-caixa');
    if (!cx) { sel = -1; tudo(); return; }
    ev.preventDefault();
    var n = +cx.dataset.n;
    if (sel !== n) { sel = n; desenharPalco(); painel(); cx = palco.querySelector('.ed-caixa[data-n="' + n + '"]'); }
    var e = pagina().elementos[n];
    arr = { tipo: ev.target.dataset.alca || 'mover', x0: ev.clientX, y0: ev.clientY, e: e, orig: { x: e.x, y: e.y, l: e.l, a: e.a }, cx: cx };
    palco.setPointerCapture(ev.pointerId);
    palco.focus({ preventScroll: true });
  });
  palco.addEventListener('pointermove', function (ev) {
    if (!arr) return;
    var k = pxmm();
    var dx = (ev.clientX - arr.x0) / k, dy = (ev.clientY - arr.y0) / k;
    var r = function (v) { return Math.round(v * 2) / 2; };
    if (arr.tipo === 'mover') {
      arr.e.x = r(arr.orig.x + dx);
      arr.e.y = r(arr.orig.y + dy);
      arr.cx.style.left = (arr.e.x / L.pagina.largura * 100) + '%';
      arr.cx.style.top = (arr.e.y / L.pagina.altura * 100) + '%';
    } else if (arr.tipo === 'canto') {
      arr.e.l = Math.max(2, r(arr.orig.l + dx));
      arr.e.a = manterProp.checked ? Math.max(2, Math.round(arr.e.l * arr.orig.a / arr.orig.l * 100) / 100) : Math.max(2, r(arr.orig.a + dy));
      arr.cx.style.width = (arr.e.l / L.pagina.largura * 100) + '%';
      arr.cx.style.height = (arr.e.a / L.pagina.altura * 100) + '%';
    } else if (arr.tipo === 'dir') {
      arr.e.l = Math.max(5, r(arr.orig.l + dx));
      arr.cx.style.width = (arr.e.l / L.pagina.largura * 100) + '%';
    } else {
      arr.e.a = Math.max(0, r((arr.orig.a || arr.cx.offsetHeight / k) + dy));
      arr.cx.style.height = (arr.e.a / L.pagina.altura * 100) + '%';
    }
    sujo = true;
    painel();
  });
  var soltar = function () { if (arr) { arr = null; desenharPalco(); painel(); } };
  palco.addEventListener('pointerup', soltar);
  palco.addEventListener('pointercancel', soltar);

  palco.addEventListener('keydown', function (ev) {
    var e = pagina().elementos[sel];
    if (!e) return;
    var passo = ev.shiftKey ? 5 : 0.5;
    var mov = { ArrowLeft: [-passo, 0], ArrowRight: [passo, 0], ArrowUp: [0, -passo], ArrowDown: [0, passo] }[ev.key];
    if (mov) {
      ev.preventDefault();
      e.x = Math.round((e.x + mov[0]) * 2) / 2;
      e.y = Math.round((e.y + mov[1]) * 2) / 2;
      sujo = true;
      desenharPalco(); painel();
    } else if (ev.key === 'Delete') {
      ev.preventDefault();
      btnDel.click();
    }
  });

  /* ---------- painel de propriedades ---------- */
  Object.keys(campos).forEach(function (c) {
    campos[c].addEventListener('input', function () {
      var e = pagina().elementos[sel];
      if (!e) return;
      var v = campos[c].value;
      e[c] = ['texto', 'fonte', 'cor', 'alinhamento'].indexOf(c) >= 0 ? v : (parseFloat(String(v).replace(',', '.')) || 0);
      sujo = true;
      desenharPalco();
    });
  });

  Object.keys(camposImg).forEach(function (c) {
    camposImg[c].addEventListener('input', function () {
      var e = pagina().elementos[sel];
      if (!ehImagem(e)) return;
      var v = parseFloat(String(camposImg[c].value).replace(',', '.'));
      if (!(v >= (c === 'x' || c === 'y' ? -50 : 2))) return;
      var razao = e.a / e.l;
      e[c] = v;
      if (manterProp.checked && c === 'l') { e.a = Math.round(v * razao * 100) / 100; camposImg.a.value = e.a; }
      if (manterProp.checked && c === 'a') { e.l = Math.round(v / razao * 100) / 100; camposImg.l.value = e.l; }
      sujo = true;
      desenharPalco();
    });
  });
  function mudarOrdem(frente) {
    var els = pagina().elementos;
    var e = els.splice(sel, 1)[0];
    if (frente) els.push(e); else els.unshift(e);
    sel = frente ? els.length - 1 : 0;
    sujo = true;
    tudo();
  }
  $('ed-ifrente').addEventListener('click', function () { mudarOrdem(true); });
  $('ed-itras').addEventListener('click', function () { mudarOrdem(false); });

  function inserir(antes, depois) {
    var t = campos.texto, a = t.selectionStart, b = t.selectionEnd;
    t.value = t.value.slice(0, a) + antes + t.value.slice(a, b) + depois + t.value.slice(b);
    t.focus();
    t.setSelectionRange(a + antes.length, b + antes.length);
    t.dispatchEvent(new Event('input'));
  }
  document.querySelectorAll('.btn-formato').forEach(function (b) {
    b.addEventListener('click', function () { var m = b.dataset.marca; inserir(m, m); });
  });
  campos.texto.addEventListener('keydown', function (ev) {
    if ((ev.ctrlKey || ev.metaKey) && (ev.key === 'b' || ev.key === 'i')) {
      ev.preventDefault();
      var m = ev.key === 'b' ? '**' : '*';
      inserir(m, m);
    }
  });
  var chips = $('ed-chips');
  D.campos.forEach(function (c) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'chip-campo';
    b.textContent = '{' + c + '}';
    b.title = 'Inserir o campo ' + c;
    b.addEventListener('click', function () { inserir('{' + c + '}', ''); });
    chips.appendChild(b);
  });

  $('ed-add').addEventListener('click', function () {
    var p = pagina();
    p.elementos.push({ texto: 'Novo texto com {NOME}', x: Math.round(L.pagina.largura * 0.3), y: Math.round(L.pagina.altura * 0.45),
      l: Math.round(L.pagina.largura * 0.4), a: 0, fonte: 'Carlito', tamanho: 14, entrelinha: 1.2, cor: '#000000', alinhamento: 'centro' });
    sel = p.elementos.length - 1;
    sujo = true;
    tudo();
    campos.texto.focus();
    campos.texto.select();
  });
  btnDel.addEventListener('click', function () {
    if (sel < 0) return;
    window.SESI.confirmar({ titulo: ehImagem(pagina().elementos[sel]) ? 'Remover esta imagem do certificado?' : 'Remover esta caixa de texto?', ok: 'Remover', perigo: true }).then(function (sim) {
      if (!sim) return;
      pagina().elementos.splice(sel, 1);
      sel = -1;
      sujo = true;
      tudo();
    });
  });

  /* ---------- salvar ---------- */
  var form = document.getElementById('form-modelo');
  form.addEventListener('submit', function () {
    $('campo-layout').value = JSON.stringify(L);
    $('campo-pagina').value = pag;
    sujo = false;
  });
  document.querySelectorAll('form').forEach(function (f) {
    if (f !== form) f.addEventListener('submit', function (ev) {
      if (!sujo || f.dataset.descartar === '1') { sujo = false; return; }
      ev.preventDefault();
      ev.stopImmediatePropagation();
      window.SESI.confirmar({ titulo: 'Descartar as alterações do editor?', texto: 'Há mudanças nas caixas de texto ou imagens que ainda não foram salvas.', ok: 'Descartar e continuar', perigo: true }).then(function (sim) {
        if (!sim) return;
        f.dataset.descartar = '1';
        sujo = false;
        if (f.requestSubmit) f.requestSubmit(ev.submitter || undefined); else f.submit();
      });
    }, true);
  });
  window.addEventListener('beforeunload', function (ev) { if (sujo) { ev.preventDefault(); ev.returnValue = ''; } });

  var t0;
  window.addEventListener('resize', function () { clearTimeout(t0); t0 = setTimeout(desenharPalco, 120); });
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(desenharPalco);
  tudo();
})();
