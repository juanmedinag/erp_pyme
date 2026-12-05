const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const { chromium } = require('playwright');

const mode = process.argv[2];
assert.ok(['base', 'candidata'].includes(mode));
const web = process.env.ERP_PRUEBA_WEB;
const api = process.env.ERP_PRUEBA_API;
const out = process.env.ERP_PRUEBA_EVIDENCIA;
assert.ok([web, api].every(value => new URL(value).hostname === '127.0.0.1'));
const creds = { email: process.env.ERP_ADMIN_EMAIL, password: process.env.ERP_ADMIN_PASSWORD };

async function call(route, { body, token, status = 200 } = {}) {
  const headers = { 'Content-Type': 'application/json' };
  if (token) headers.Authorization = `Bearer ${token}`;
  const response = await fetch(api + route, {
    method: body ? 'POST' : 'GET', headers, body: body ? JSON.stringify(body) : undefined,
  });
  const data = await response.json();
  assert.equal(response.status, status, `${route} (${data.codigo ?? 'respuesta de ensayo'})`);
  return data;
}

async function fillByKey(page, field, value) {
  await field.click();
  await page.keyboard.type(value, { delay: 22 });
}

async function run() {
  await fs.mkdir(out, { recursive: true });
  const { accessToken: token } = await call('/auth/login', { body: creds });
  const browser = await chromium.launch({
    executablePath: process.env.ERP_PRUEBA_CHROME || undefined,
    headless: true,
  });
  try {
    const page = await browser.newPage({ viewport: { width: 1460, height: 850 } });
    page.setDefaultTimeout(10000);
    await page.goto(web + '/login');
    await page.getByLabel('Correo', { exact: true }).fill(creds.email);
    await page.getByLabel('Contraseña', { exact: true }).fill(creds.password);
    await page.getByRole('button', { name: 'Ingresar', exact: true }).click();
    await page.waitForURL(url => url.pathname === '/');
    await page.getByRole('link', { name: 'Movimientos', exact: true }).click();
    await page.getByRole('button', { name: 'Nuevo movimiento' }).click();
    const dialog = page.getByRole('dialog');
    const field = dialog.getByLabel('Motivo', { exact: true });
    await fillByKey(page, field, 'Inventario');
    const written = await field.inputValue();
    const focus = await page.evaluate(() => document.activeElement?.getAttribute('aria-label') ?? document.activeElement?.id);
    if (mode === 'base') {
      assert.equal(written, 'I');
      assert.equal(focus, 'Cerrar');
      await fs.writeFile(path.join(out, 'foco_base.json'), JSON.stringify({ muestra: 'Inventario', campo: written, foco: focus }, null, 2));
      return;
    }
    assert.equal(written, 'Inventario');
    assert.equal(focus, 'mov-motivo');
    await page.keyboard.press('Escape');
    await dialog.waitFor({ state: 'hidden' });

    const category = await call('/categorias', { token, body: { nombre: 'Materiales de prueba' }, status: 201 });
    const product = await call('/productos', {
      token, status: 201,
      body: {
        idCategoria: category.id, sku: 'E2E-CER-01', nombre: 'A Cerámica gris',
        unidadMedida: 'm²', stockInicial: 5, puntoReorden: 2, precioCompra: 10000, precioVenta: 13000, activo: true,
      },
    });
    const catalog = await call('/productos', {
      token, status: 201,
      body: {
        idCategoria: category.id, sku: 'E2E-SPC-01', nombre: 'A Piso SPC claro', unidadMedida: 'caja',
        stockInicial: 1, puntoReorden: 2, precioCompra: 22000, precioVenta: 26000, activo: true,
      },
    });

    async function openDialog() {
      await page.getByRole('button', { name: 'Nuevo movimiento' }).click();
      const choice = dialog.getByLabel('Producto', { exact: true });
      await choice.selectOption(String(product.id));
    }
    async function save() {
      await dialog.getByRole('button', { name: 'Guardar', exact: true }).click();
      await dialog.waitFor({ state: 'hidden' });
    }

    const reference = 'Recepcion Bodega A';
    const reason = 'Ingreso de cajas de ensayo';
    await openDialog();
    await dialog.getByLabel('Cantidad').fill('1.5');
    await fillByKey(page, dialog.getByLabel('Referencia', { exact: true }), reference);
    await fillByKey(page, dialog.getByLabel('Motivo', { exact: true }), reason);
    assert.equal(await dialog.getByLabel('Referencia', { exact: true }).inputValue(), reference);
    assert.equal(await dialog.getByLabel('Motivo', { exact: true }).inputValue(), reason);
    await save();
    let history = await call(`/movimientos?producto=${product.id}`, { token });
    assert.equal(history.contenido[0].motivo, reason);
    assert.equal(history.contenido[0].referencia, reference);
    assert.equal(history.contenido[0].stockPosterior, 6.5);

    await openDialog();
    await dialog.getByLabel('Tipo', { exact: true }).selectOption('AJUSTE');
    await dialog.getByLabel('Stock contado').fill('4.125');
    await dialog.getByLabel('Referencia del conteo').fill('CONTEO-E2E-01');
    await dialog.getByLabel('Motivo', { exact: true }).fill('Diferencia de conteo sintetico');
    await save();
    await page.getByRole('row').filter({ hasText: 'CONTEO-E2E-01' }).waitFor();
    await page.screenshot({ path: path.join(out, 'movimientos_con_ajuste.png') });

    history = await call(`/movimientos?producto=${product.id}`, { token });
    assert.equal(history.contenido[0].tipo, 'AJUSTE');
    assert.equal(history.contenido[0].efecto, -2.375);
    assert.equal(history.contenido[0].stockPosterior, 4.125);
    assert.equal(history.contenido[0].unidadMedida, 'M²');
    assert.equal(history.contenido[0].usuario, process.env.ERP_ADMIN_NOMBRE);
    assert.equal(history.contenido.reduce((total, movement) => total + movement.efecto, 0), 4.125);

    const adjustment = { idProducto: product.id, tipo: ' ajuste ', stockEsperado: 4.125, stockContado: 5.75, motivo: 'Reconocimiento de unidades', referencia: 'CONTEO-E2E-02' };
    let operator = await call('/auth/login', {
      body: { email: process.env.ERP_OPERADOR_EMAIL, password: creds.password },
    });
    await call('/movimientos', { token: operator.accessToken, body: adjustment, status: 403 });
    await call('/movimientos', { token, body: { ...adjustment, stockEsperado: 6.5 }, status: 422 });
    await call('/movimientos', { token, body: { ...adjustment, motivo: null }, status: 422 });
    await call('/movimientos', { token, body: { ...adjustment, referencia: null }, status: 422 });
    await call('/movimientos', { token, body: { ...adjustment, stockContado: 4.125 }, status: 422 });
    assert.equal((await call(`/movimientos?producto=${product.id}`, { token })).contenido.length, 3);
    const increased = await call('/movimientos', { token, body: adjustment, status: 201 });
    assert.equal(increased.movimiento.efecto, 1.625);
    const current = await call(`/productos/${product.id}`, { token });
    assert.equal(current.stockActual, 5.75);
    history = await call(`/movimientos?producto=${product.id}`, { token });
    assert.equal(history.contenido.reduce((total, movement) => total + movement.efecto, 0), current.stockActual);
    const summary = await call('/inventario/tablero', { token });
    assert.equal(summary.movimientos.AJUSTE, 2);
    assert.equal(summary.ultimosMovimientos[0].referencia, 'CONTEO-E2E-02');

    await page.getByRole('link', { name: 'Productos', exact: true }).click();
    await page.getByText(catalog.sku, { exact: true }).waitFor();
    await page.screenshot({ path: path.join(out, 'catalogo_con_unidades.png') });
    const result = {
      navegador: browser.version(),
      escritura: { foco: focus, motivo: reason, referencia: reference, persistencia: true, escape: true },
      ajuste: { desde: 6.5, a: 4.125, unidad: 'm²', efecto_negativo: -2.375, efecto_positivo: 1.625,
        saldo_final: current.stockActual, conciliacion: true, orden_tablero: true, intentos_rechazados: 5 },
    };
    await fs.writeFile(path.join(out, 'regresion_inventario.json'), JSON.stringify(result, null, 2));
  } finally {
    await browser.close();
  }
}

run().then(() => console.log(`Regresión de inventario (${mode}) comprobada.`)).catch(error => {
  console.error(error);
  process.exitCode = 1;
});
