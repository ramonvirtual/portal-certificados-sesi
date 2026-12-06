/*
 * Converte, no navegador, um PDF da arte do certificado em imagens JPG (uma por página) antes do envio.
 * Assim o servidor recebe só imagens e funciona em qualquer hospedagem (sem Ghostscript, Imagick ou LibreOffice).
 * Biblioteca: PDF.js (Mozilla, Apache 2.0), servida localmente em assets/vendor/pdfjs.
 */
import * as pdfjs from '../vendor/pdfjs/pdf.min.js';

pdfjs.GlobalWorkerOptions.workerSrc = new URL('../vendor/pdfjs/pdf.worker.min.js', import.meta.url).href;

const LADO_MAIOR = 3508;   // A4 em 300 dpi
const MAX_PAGINAS = 10;

const ehPdf = (f) => f && (f.type === 'application/pdf' || /\.pdf$/i.test(f.name));

async function paginaParaJpg(doc, n, base) {
  const pagina = await doc.getPage(n);
  const v1 = pagina.getViewport({ scale: 1 });
  const escala = LADO_MAIOR / Math.max(v1.width, v1.height);
  const vp = pagina.getViewport({ scale: escala });
  const canvas = document.createElement('canvas');
  canvas.width = Math.round(vp.width);
  canvas.height = Math.round(vp.height);
  const ctx = canvas.getContext('2d');
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, canvas.width, canvas.height);
  await pagina.render({ canvasContext: ctx, viewport: vp }).promise;
  const blob = await new Promise((ok) => canvas.toBlob(ok, 'image/jpeg', 0.92));
  canvas.width = canvas.height = 0;
  return new File([blob], `${base}-pagina-${n}.jpg`, { type: 'image/jpeg' });
}

document.querySelectorAll('input[type="file"][data-aceita-pdf]').forEach((input) => {
  const form = input.closest('form');
  const status = form ? form.querySelector('[data-pdf-status]') : null;
  const botoes = form ? form.querySelectorAll('button[type="submit"]') : [];
  const textoOriginal = status ? status.textContent : '';
  let ocupado = false;

  const mostrar = (txt, tipo) => {
    if (!status) return;
    status.textContent = txt;
    status.classList.toggle('pdf-ok', tipo === 'ok');
    status.classList.toggle('pdf-erro', tipo === 'erro');
    status.classList.toggle('pdf-andamento', tipo === 'andamento');
  };
  const travar = (sim) => { ocupado = sim; botoes.forEach((b) => { b.disabled = sim; }); };

  input.addEventListener('change', async () => {
    const arquivos = Array.from(input.files || []);
    if (!arquivos.some(ehPdf)) { if (status && !ocupado) mostrar(textoOriginal, ''); return; }
    travar(true);
    try {
      const dt = new DataTransfer();
      let total = 0;
      for (const f of arquivos) {
        if (!ehPdf(f)) { dt.items.add(f); total++; continue; }
        mostrar(`Convertendo “${f.name}” em imagem…`, 'andamento');
        const doc = await pdfjs.getDocument({ data: await f.arrayBuffer(), isEvalSupported: false }).promise;
        const base = f.name.replace(/\.pdf$/i, '').replace(/[^\w\-]+/g, '-').slice(0, 60) || 'arte';
        let paginas;
        if (input.multiple) {
          paginas = Array.from({ length: Math.min(doc.numPages, MAX_PAGINAS) }, (_, i) => i + 1);
        } else {
          // Campo de uma imagem só: usa a página de mesmo número da página escolhida no modelo (ou a 1ª).
          const sel = input.dataset.paginaDe ? document.getElementById(input.dataset.paginaDe) : null;
          const alvo = sel ? parseInt(sel.value, 10) + 1 : 1;
          paginas = [alvo >= 1 && alvo <= doc.numPages ? alvo : 1];
        }
        for (const n of paginas) {
          mostrar(`Convertendo a página ${n} de ${doc.numPages}…`, 'andamento');
          dt.items.add(await paginaParaJpg(doc, n, base));
          total++;
        }
        await doc.destroy();
      }
      input.files = dt.files;
      mostrar(`PDF convertido: ${total} ${total === 1 ? 'imagem pronta' : 'imagens prontas'} para enviar (alta resolução).`, 'ok');
    } catch (e) {
      input.value = '';
      mostrar('Não foi possível ler este PDF. Confira se ele abre normalmente, ou envie a arte em JPG ou PNG.', 'erro');
    } finally {
      travar(false);
    }
  });

  // Se alguém tentar enviar durante a conversão, espera terminar.
  if (form) form.addEventListener('submit', (ev) => { if (ocupado) { ev.preventDefault(); ev.stopImmediatePropagation(); } }, true);
});
