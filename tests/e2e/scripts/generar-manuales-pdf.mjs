import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from '@playwright/test'
import { marked } from 'marked'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const REPO_ROOT = path.resolve(__dirname, '../../..')
const MANUALES_DIR = path.join(REPO_ROOT, '.agents/docs/manuales')
const PDF_DIR = path.join(MANUALES_DIR, 'pdf')
const LOGO_PATH = path.join(REPO_ROOT, 'frontend/public/logo-birria.webp')
const VERSION = 'v1.25.0'

const MANUALS = [
  {
    md: 'manual-cajero.md',
    pdf: `Manual-Cajero-${VERSION}.pdf`,
    role: 'Rol: Cajero (cajero)',
    subtitle: 'Operación diaria de caja, retiros como gasto, catálogo por menú, pedidos WhatsApp, comprobantes, modo offline e impresión térmica.',
  },
  {
    md: 'manual-repartidor.md',
    pdf: `Manual-Repartidor-${VERSION}.pdf`,
    role: 'Rol: Repartidor (repartidor)',
    subtitle: 'Asignación equitativa, estado En ruta, ETA dinámico, navegación en Maps y seguimiento GPS (PWA + Traccar Client).',
  },
  {
    md: 'manual-gerente.md',
    pdf: `Manual-Gerente-${VERSION}.pdf`,
    role: 'Rol: Gerente (gerente)',
    subtitle: 'Autorizaciones con PIN, gestión de catálogo y galería, inventario con conversión SI, recetas, mermas, gastos y reportes P&L.',
  },
  {
    md: 'manual-administrador.md',
    pdf: `Manual-Administrador-${VERSION}.pdf`,
    role: 'Rol: Administrador (administrador)',
    subtitle: 'Usuarios y PIN, configuración dinámica del negocio, correo corporativo Stalwart/SnappyMail, seguridad y operación en producción.',
  },
]

function toDataUri(filePath) {
  const ext = path.extname(filePath).toLowerCase()
  const mime =
    ext === '.webp'
      ? 'image/webp'
      : ext === '.jpg' || ext === '.jpeg'
        ? 'image/jpeg'
        : ext === '.svg'
          ? 'image/svg+xml'
          : 'image/png'
  return `data:${mime};base64,${fs.readFileSync(filePath).toString('base64')}`
}

function buildHtml(mdContent, meta, logoDataUri) {
  const headings = []
  const renderer = new marked.Renderer()

  renderer.heading = ({ tokens, depth }) => {
    const text = marked.Parser.parseInline(tokens)
    const plain = text.replace(/<[^>]+>/g, '')
    const slug = plain
      .toLowerCase()
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-|-$/g, '')
    if (depth === 2) {
      headings.push({ text: plain, slug })
    }
    return `<h${depth} id="${slug}">${text}</h${depth}>\n`
  }

  // Embed local images as base64 figures
  renderer.image = ({ href, text }) => {
    let src = href || ''
    if (src && !/^https?:|^data:/.test(src)) {
      const resolved = path.resolve(MANUALES_DIR, src)
      if (fs.existsSync(resolved)) {
        src = toDataUri(resolved)
      }
    }
    const caption = text ? `<figcaption>${text}</figcaption>` : ''
    return `<figure class="screenshot"><img src="${src}" alt="${text || ''}" />${caption}</figure>`
  }

  // Convert relative .md links to clean styled text (no broken file:// links in PDF)
  renderer.link = ({ href, tokens }) => {
    const label = marked.Parser.parseInline(tokens)
    if (!href || !/^https?:\/\//i.test(href)) {
      return `<span class="doc-ref">${label}</span>`
    }
    return `<a href="${href}">${label}</a>`
  }

  const bodyHtml = marked.parse(mdContent, { renderer, gfm: true, breaks: false })
  const tocHtml = headings.length
    ? `<section class="toc">
        <h2>Contenido</h2>
        <ol>${headings.map((h) => `<li><a href="#${h.slug}">${h.text}</a></li>`).join('')}</ol>
      </section>`
    : ''

  return `<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8" />
<style>
  @page {
    size: A4;
    margin: 18mm 16mm 18mm 16mm;
  }
  * { box-sizing: border-box; }
  body {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
    color: #1c1917;
    background: #ffffff;
    font-size: 10.5pt;
    line-height: 1.55;
    margin: 0;
  }
  .cover {
    page-break-after: always;
    min-height: 252mm;
    border-radius: 14px;
    background: linear-gradient(160deg, #650e0e 0%, #490808 65%, #1c0505 100%);
    color: #fff8f0;
    padding: 36mm 22mm;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
  }
  .cover-top { text-align: center; }
  .cover-logo { height: 112px; width: auto; object-fit: contain; margin-bottom: 18px; }
  .cover-badge {
    display: inline-block;
    border: 1px solid #f59e0b;
    color: #fbbf24;
    font-size: 9.5pt;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    padding: 5px 14px;
    border-radius: 999px;
    margin-bottom: 16px;
  }
  .cover h1 { font-size: 26pt; margin: 8px 0 12px; color: #fff8f0; border: none; padding: 0; }
  .cover-role { font-size: 13pt; font-weight: 700; color: #fbbf24; margin-bottom: 12px; }
  .cover-sub { font-size: 11pt; color: #fde68a; max-width: 420px; margin: 0 auto; line-height: 1.6; }
  .cover-footer {
    border-top: 1px solid rgba(251, 191, 36, 0.35);
    padding-top: 14px;
    display: flex;
    justify-content: space-between;
    font-size: 9.5pt;
    color: #fed7aa;
  }
  .toc {
    background: #fff8f0;
    border: 1px solid #f59e0b66;
    border-left: 4px solid #650e0e;
    border-radius: 8px;
    padding: 14px 18px;
    margin-bottom: 20px;
    break-inside: avoid;
  }
  .toc h2 { margin-top: 0; font-size: 12.5pt; color: #650e0e; border: none; padding: 0; }
  .toc ol { margin: 8px 0 0; padding-left: 20px; }
  .toc li { margin: 4px 0; }
  .toc a { color: #490808; text-decoration: none; font-weight: 600; }
  h1 { color: #650e0e; font-size: 19pt; border-bottom: 2px solid #f59e0b; padding-bottom: 6px; margin-top: 0; }
  h2 { color: #650e0e; font-size: 13.5pt; margin-top: 22px; margin-bottom: 8px; border-bottom: 1px solid #e7e5e4; padding-bottom: 4px; break-after: avoid; }
  h3 { color: #003040; font-size: 11.2pt; margin-top: 14px; margin-bottom: 6px; break-after: avoid; }
  p { margin: 6px 0 10px; }
  ul, ol { margin: 6px 0 12px; padding-left: 22px; }
  li { margin: 4px 0; }
  blockquote {
    margin: 12px 0;
    padding: 10px 14px;
    background: #fff8f0;
    border-left: 4px solid #f59e0b;
    border-radius: 0 6px 6px 0;
    color: #44403c;
    break-inside: avoid;
  }
  code {
    background: #f5f5f4;
    border: 1px solid #e7e5e4;
    border-radius: 4px;
    padding: 1px 5px;
    font-size: 9.2pt;
    color: #650e0e;
  }
  a { color: #003040; text-decoration: underline; }
  .doc-ref { font-weight: 600; color: #650e0e; }
  hr { border: none; border-top: 1px solid #e7e5e4; margin: 16px 0; }
  figure.screenshot {
    margin: 14px 0 18px;
    padding: 8px;
    background: #fafaf9;
    border: 1px solid #d6d3d1;
    border-radius: 8px;
    text-align: center;
    break-inside: avoid;
  }
  figure.screenshot img {
    max-width: 100%;
    max-height: 105mm;
    width: auto;
    height: auto;
    border-radius: 5px;
    border: 1px solid #e7e5e4;
  }
  figure.screenshot figcaption {
    margin-top: 6px;
    font-size: 8.8pt;
    color: #57534e;
    font-style: italic;
  }
  table { width: 100%; border-collapse: collapse; margin: 12px 0; break-inside: avoid; font-size: 9.5pt; }
  th, td { border: 1px solid #d6d3d1; padding: 6px 8px; text-align: left; }
  th { background: #650e0e; color: #fff8f0; }
</style>
</head>
<body>
  <section class="cover">
    <div class="cover-top">
      <img class="cover-logo" src="${logoDataUri}" alt="Birriería El Muñeco" />
      <div class="cover-badge">Birriería El Muñeco · POS PWA</div>
      <h1>Manual de Usuario</h1>
      <div class="cover-role">${meta.role}</div>
      <p class="cover-sub">${meta.subtitle}</p>
    </div>
    <div class="cover-footer">
      <span>Versión ${VERSION} · Producción</span>
      <span>pos.birriaelmuneco.com</span>
    </div>
  </section>
  ${tocHtml}
  <main class="content">
    ${bodyHtml}
  </main>
</body>
</html>`
}

async function main() {
  fs.mkdirSync(PDF_DIR, { recursive: true })
  const logoDataUri = toDataUri(LOGO_PATH)
  const browser = await chromium.launch({ headless: true })

  try {
    const page = await browser.newPage()
    for (const m of MANUALS) {
      const mdPath = path.join(MANUALES_DIR, m.md)
      const mdContent = fs.readFileSync(mdPath, 'utf8')
      const html = buildHtml(mdContent, m, logoDataUri)
      await page.setContent(html, { waitUntil: 'load' })
      const pdfPath = path.join(PDF_DIR, m.pdf)
      await page.pdf({
        path: pdfPath,
        format: 'A4',
        printBackground: true,
        displayHeaderFooter: true,
        headerTemplate: `<div style="width:100%;font-size:8px;color:#78716c;padding:0 16mm;display:flex;justify-content:space-between;"><span>Birriería El Muñeco — ${m.role}</span><span>${VERSION}</span></div>`,
        footerTemplate: `<div style="width:100%;font-size:8px;color:#78716c;padding:0 16mm;display:flex;justify-content:space-between;"><span>https://pos.birriaelmuneco.com</span><span>Página <span class="pageNumber"></span> de <span class="totalPages"></span></span></div>`,
        margin: { top: '18mm', bottom: '18mm', left: '16mm', right: '16mm' },
      })
      const kb = Math.round(fs.statSync(pdfPath).size / 1024)
      console.log(`PDF GENERATED: ${m.pdf} (${kb} KB)`)
    }
  } finally {
    await browser.close()
  }
}

main().catch((err) => {
  console.error(err)
  process.exit(1)
})
