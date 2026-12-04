/* Recursos comuns das páginas públicas (máscaras, contador, carregamento) — JavaScript puro. */
(function () {
  'use strict';

  function soDigitos(v) { return (v || '').replace(/\D+/g, ''); }
  var mascaras = {
    cpf: function (v) {
      var d = soDigitos(v).slice(0, 11);
      if (d.length > 9) return d.replace(/^(\d{3})(\d{3})(\d{3})(\d{1,2}).*/, '$1.$2.$3-$4');
      if (d.length > 6) return d.replace(/^(\d{3})(\d{3})(\d{1,3}).*/, '$1.$2.$3');
      if (d.length > 3) return d.replace(/^(\d{3})(\d{1,3}).*/, '$1.$2');
      return d;
    },
    telefone: function (v) {
      var d = soDigitos(v).slice(0, 11);
      if (d.length > 10) return d.replace(/^(\d{2})(\d{5})(\d{4}).*/, '($1) $2-$3');
      if (d.length > 6) return d.replace(/^(\d{2})(\d{4})(\d{0,4}).*/, '($1) $2-$3');
      if (d.length > 2) return d.replace(/^(\d{2})(\d{0,5}).*/, '($1) $2');
      return d;
    }
  };

  document.querySelectorAll('[data-mascara]').forEach(function (el) {
    var f = mascaras[el.getAttribute('data-mascara')];
    if (!f) return;
    el.addEventListener('input', function () { el.value = f(el.value); });
    el.value = f(el.value);
  });

  document.querySelectorAll('[data-contador]').forEach(function (el) {
    var alvo = document.querySelector('[data-contador-de="' + el.id + '"]');
    if (!alvo) return;
    var atualizar = function () { alvo.textContent = el.value.length; };
    el.addEventListener('input', atualizar);
    atualizar();
  });

  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (!form.hasAttribute('data-carregando')) return;
    var btn = form.querySelector('button[type="submit"]');
    if (btn) setTimeout(function () { btn.disabled = true; btn.classList.add('carregando'); }, 0);
  });

  // Ao voltar pelo histórico, reabilita botões que ficaram em "carregando".
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('button.carregando').forEach(function (b) { b.disabled = false; b.classList.remove('carregando'); });
  });
})();

/* Portal de Consulta de Certificados — JavaScript puro, sem dependências. */
(function () {
  'use strict';

  var app = document.getElementById('app');
  if (!app) return;

  var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
  var endpoint = app.dataset.endpoint;
  var formBusca = document.getElementById('form-busca');
  var formCodigo = document.getElementById('form-codigo');
  var resultado = document.getElementById('resultado');
  var lista = document.getElementById('lista-certificados');
  var alertas = document.getElementById('alertas');
  var inputValor = document.getElementById('valor');
  var inputCodigo = document.getElementById('codigo');
  var rotuloValor = document.getElementById('rotulo-valor');
  var ajudaValor = document.getElementById('ajuda-valor');
  var btnReenviar = document.getElementById('btn-reenviar');
  var template = document.getElementById('tpl-certificado');
  var esperaReenvio = parseInt(app.dataset.reenvio, 10) || 60;
  var timerReenvio = null;

  /* ---------------- Utilidades ---------------- */

  function tipoAtual() {
    var marcado = formBusca.querySelector('input[name="tipo"]:checked');
    return marcado ? marcado.value : 'cpf';
  }

  function soDigitos(v) { return (v || '').replace(/\D+/g, ''); }

  function cpfValido(cpf) {
    cpf = soDigitos(cpf);
    if (cpf.length !== 11 || /^(\d)\1{10}$/.test(cpf)) return false;
    for (var t = 9; t < 11; t++) {
      var soma = 0;
      for (var i = 0; i < t; i++) soma += parseInt(cpf.charAt(i), 10) * ((t + 1) - i);
      if (parseInt(cpf.charAt(t), 10) !== ((10 * soma) % 11) % 10) return false;
    }
    return true;
  }

  function emailValido(email) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email) && email.length <= 254;
  }

  function mascaraCpf(v) {
    var d = soDigitos(v).slice(0, 11);
    if (d.length > 9) return d.replace(/^(\d{3})(\d{3})(\d{3})(\d{1,2}).*/, '$1.$2.$3-$4');
    if (d.length > 6) return d.replace(/^(\d{3})(\d{3})(\d{1,3}).*/, '$1.$2.$3');
    if (d.length > 3) return d.replace(/^(\d{3})(\d{1,3}).*/, '$1.$2');
    return d;
  }

  function alerta(tipo, texto) {
    alertas.textContent = '';
    if (!texto) return;
    var div = document.createElement('div');
    div.className = 'alerta alerta-' + tipo;
    div.setAttribute('role', tipo === 'erro' ? 'alert' : 'status');
    var icone = document.createElement('span');
    icone.className = 'alerta-icone';
    icone.setAttribute('aria-hidden', 'true');
    icone.textContent = tipo === 'sucesso' ? '✓' : (tipo === 'erro' ? '!' : 'i');
    var p = document.createElement('p');
    p.textContent = texto;
    if (tipo === 'erro' && /Não encontramos|não está disponível|não há e-mail/.test(texto) && app.dataset.suporte) {
      var link = document.createElement('a');
      link.href = app.dataset.suporte;
      link.className = 'alerta-link';
      link.textContent = 'Solicitar suporte';
      p.appendChild(document.createTextNode(' '));
      p.appendChild(link);
    }
    div.appendChild(icone);
    div.appendChild(p);
    alertas.appendChild(div);
  }

  function erroCampo(id, texto) {
    var el = document.getElementById('erro-' + id);
    var input = document.getElementById(id);
    if (!el || !input) return;
    if (texto) {
      el.textContent = texto;
      el.hidden = false;
      input.setAttribute('aria-invalid', 'true');
      input.focus();
    } else {
      el.textContent = '';
      el.hidden = true;
      input.removeAttribute('aria-invalid');
    }
  }

  function carregando(form, ativo) {
    var btn = form ? form.querySelector('button[type="submit"]') : null;
    app.setAttribute('aria-busy', ativo ? 'true' : 'false');
    if (!btn) return;
    btn.disabled = ativo;
    btn.classList.toggle('carregando', ativo);
  }

  function mostrarEtapa(etapa) {
    app.dataset.estado = etapa;
    formBusca.hidden = etapa !== 'busca';
    formCodigo.hidden = etapa !== 'codigo';
    resultado.hidden = etapa !== 'resultado';
    if (etapa === 'codigo') {
      inputCodigo.value = '';
      erroCampo('codigo', '');
      setTimeout(function () { inputCodigo.focus(); }, 50);
    }
    if (etapa === 'busca') {
      setTimeout(function () { inputValor.focus(); }, 50);
    }
  }

  function enviar(dados) {
    var corpo = new FormData();
    Object.keys(dados).forEach(function (k) { corpo.append(k, dados[k]); });
    return fetch(endpoint, {
      method: 'POST',
      body: corpo,
      credentials: 'same-origin',
      headers: { 'X-CSRF-Token': csrf, 'Accept': 'application/json' }
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, mensagem: 'Resposta inesperada do servidor.' }; })
        .then(function (json) { json._status = r.status; return json; });
    }).catch(function () {
      return { ok: false, _status: 0, mensagem: 'Não foi possível conectar. Verifique sua internet e tente novamente.' };
    });
  }

  function tratarSessaoExpirada(r) {
    if (r._status === 419 && r.recarregar) {
      alerta('erro', r.mensagem);
      setTimeout(function () { window.location.reload(); }, 1800);
      return true;
    }
    return false;
  }

  /* ---------------- Tipo de consulta ---------------- */

  function aplicarTipo() {
    var tipo = tipoAtual();
    erroCampo('valor', '');
    inputValor.value = '';
    if (tipo === 'cpf') {
      rotuloValor.textContent = 'CPF do participante';
      inputValor.type = 'text';
      inputValor.inputMode = 'numeric';
      inputValor.placeholder = '000.000.000-00';
      inputValor.maxLength = 14;
      inputValor.autocomplete = 'off';
      ajudaValor.textContent = 'Digite com ou sem pontuação.';
    } else {
      rotuloValor.textContent = 'E-mail cadastrado';
      inputValor.type = 'email';
      inputValor.inputMode = 'email';
      inputValor.placeholder = 'seunome@exemplo.com.br';
      inputValor.maxLength = 254;
      inputValor.autocomplete = 'email';
      ajudaValor.textContent = 'Use o mesmo e-mail informado na inscrição.';
    }
    inputValor.focus();
  }

  formBusca.addEventListener('change', function (ev) {
    if (ev.target.name === 'tipo') aplicarTipo();
  });

  inputValor.addEventListener('input', function () {
    if (tipoAtual() === 'cpf') {
      var pos = inputValor.value.length;
      inputValor.value = mascaraCpf(inputValor.value);
      if (document.activeElement === inputValor && pos === inputValor.value.length) {
        inputValor.setSelectionRange(pos, pos);
      }
    }
    erroCampo('valor', '');
  });

  inputCodigo.addEventListener('input', function () {
    inputCodigo.value = soDigitos(inputCodigo.value).slice(0, 6);
    erroCampo('codigo', '');
    if (inputCodigo.value.length === 6 && !formCodigo.querySelector('button[type="submit"]').disabled) {
      formCodigo.requestSubmit ? formCodigo.requestSubmit() : formCodigo.dispatchEvent(new Event('submit', { cancelable: true }));
    }
  });

  /* ---------------- Etapa 1: busca ---------------- */

  formBusca.addEventListener('submit', function (ev) {
    ev.preventDefault();
    alerta('', '');
    var tipo = tipoAtual();
    var valor = inputValor.value.trim();

    if (tipo === 'cpf') {
      if (soDigitos(valor).length !== 11) return erroCampo('valor', 'O CPF deve conter 11 dígitos.');
      if (!cpfValido(valor)) return erroCampo('valor', 'CPF inválido. Confira os números digitados.');
    } else {
      valor = valor.replace(/\s+/g, '').toLowerCase();
      if (!emailValido(valor)) return erroCampo('valor', 'Informe um endereço de e-mail válido.');
    }

    carregando(formBusca, true);
    enviar({ acao: 'buscar', tipo: tipo, valor: valor }).then(function (r) {
      carregando(formBusca, false);
      if (tratarSessaoExpirada(r)) return;
      if (r.campo === 'valor') return erroCampo('valor', r.mensagem);
      if (r.ok && r.etapa === 'codigo') {
        document.getElementById('mensagem-codigo').textContent = r.mensagem;
        mostrarEtapa('codigo');
        iniciarContagemReenvio();
        return;
      }
      alerta(r._status === 429 ? 'aviso' : 'erro', r.mensagem);
    });
  });

  /* ---------------- Etapa 2: código ---------------- */

  formCodigo.addEventListener('submit', function (ev) {
    ev.preventDefault();
    alerta('', '');
    var codigo = soDigitos(inputCodigo.value);
    if (codigo.length !== 6) return erroCampo('codigo', 'O código possui 6 dígitos.');

    carregando(formCodigo, true);
    enviar({ acao: 'verificar', codigo: codigo }).then(function (r) {
      carregando(formCodigo, false);
      if (tratarSessaoExpirada(r)) return;
      if (r.ok && r.etapa === 'resultado') return exibirResultado(r);
      if (r.etapa === 'busca') {
        mostrarEtapa('busca');
        return alerta('erro', r.mensagem);
      }
      if (r.campo === 'codigo') {
        inputCodigo.value = '';
        return erroCampo('codigo', r.mensagem);
      }
      alerta('erro', r.mensagem);
    });
  });

  function iniciarContagemReenvio() {
    var restante = esperaReenvio;
    clearInterval(timerReenvio);
    btnReenviar.disabled = true;
    btnReenviar.textContent = 'Reenviar código (' + restante + 's)';
    timerReenvio = setInterval(function () {
      restante -= 1;
      if (restante <= 0) {
        clearInterval(timerReenvio);
        btnReenviar.disabled = false;
        btnReenviar.textContent = 'Reenviar código';
      } else {
        btnReenviar.textContent = 'Reenviar código (' + restante + 's)';
      }
    }, 1000);
  }

  btnReenviar.addEventListener('click', function () {
    btnReenviar.disabled = true;
    enviar({ acao: 'reenviar' }).then(function (r) {
      if (tratarSessaoExpirada(r)) return;
      if (r.ok) {
        alerta('info', 'Enviamos um novo código. O código anterior deixou de valer.');
        iniciarContagemReenvio();
        return;
      }
      btnReenviar.disabled = false;
      if (r.etapa === 'busca') mostrarEtapa('busca');
      alerta('aviso', r.mensagem);
    });
  });

  /* ---------------- Etapa 3: resultado ---------------- */

  function exibirResultado(r) {
    lista.textContent = '';
    if (!r.ok || !r.certificados || !r.certificados.length) {
      mostrarEtapa('busca');
      return alerta('erro', r.mensagem);
    }
    alerta(r.certificados.some(function (c) { return c.disponivel; }) ? 'sucesso' : 'aviso', r.mensagem);

    r.certificados.forEach(function (c) {
      var no = template.content.cloneNode(true);
      no.querySelectorAll('[data-campo]').forEach(function (el) {
        el.textContent = c[el.dataset.campo] || '';
      });
      no.querySelectorAll('[data-opcional]').forEach(function (el) {
        if (!c[el.dataset.opcional]) el.remove();
      });
      var selo = no.querySelector('.selo');
      selo.classList.add(c.disponivel ? 'selo-ok' : 'selo-pendente');

      var ver = no.querySelector('[data-link="visualizar"]');
      var baixar = no.querySelector('[data-link="download"]');
      if (c.disponivel) {
        ver.href = app.dataset.visualizar + '?c=' + encodeURIComponent(c.token);
        baixar.href = app.dataset.download + '?c=' + encodeURIComponent(c.token);
      } else {
        no.querySelector('.certificado-acoes').remove();
      }
      lista.appendChild(no);
    });
    mostrarEtapa('resultado');
  }

  /* ---------------- Nova consulta ---------------- */

  app.addEventListener('click', function (ev) {
    var alvo = ev.target.closest('[data-acao="nova-consulta"]');
    if (!alvo) return;
    enviar({ acao: 'encerrar' }).then(function (r) {
      if (r.csrf) csrf = r.csrf;
      lista.textContent = '';
      alerta('', '');
      inputValor.value = '';
      mostrarEtapa('busca');
    });
  });

  /* ---------------- Estado inicial ---------------- */

  if (app.dataset.estado === 'resultado') {
    app.setAttribute('aria-busy', 'true');
    enviar({ acao: 'resultado' }).then(function (r) {
      app.setAttribute('aria-busy', 'false');
      exibirResultado(r);
    });
  } else if (app.dataset.estado === 'codigo') {
    mostrarEtapa('codigo');
  }
})();
