// Run from the repository root with node tests/Browser/ips-pending-delivery.mjs.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import puppeteer from 'puppeteer';

const origin = 'http://bolipost.test';
const route = '/internacional/almacen/por-entregar';
const [first, second] = ['RR000000001DE', 'RR000000002DE'];
const held = 'LX088737892NL';
const renderDelivery = (...args) => execFileSync('php', ['tests/Browser/fixtures/ips-destination-reception.php', 'delivery', ...args], {encoding: 'utf8'});
const html = renderDelivery();
const executablePath = [
    process.env.PUPPETEER_EXECUTABLE_PATH,
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
].find(candidate => candidate && existsSync(candidate));
const browser = await puppeteer.launch({headless: true, ...(executablePath ? {executablePath} : {})});

try {
    const page = await browser.newPage();
    page.setDefaultTimeout(10000);
    const errors = [];
    const writes = [];
    const selections = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.setRequestInterception(true);
    await page.setViewport({width: 390, height: 844, isMobile: true, hasTouch: true});
    page.on('request', request => {
        const {pathname, searchParams} = new URL(request.url());
        if (pathname === route) {
            if (request.headers().accept === 'application/json') {
                const body = renderDelivery('listing', searchParams.get('recipient_address_q') || '', ...selections);
                return request.respond({contentType: 'application/json', body});
            }
            const head = '<meta name="viewport" content="width=device-width, initial-scale=1">'
                + '<link rel="stylesheet" href="/vendor/adminlte/dist/css/adminlte.min.css">';
            return request.respond({contentType: 'text/html; charset=utf-8', body: head + html});
        }
        if (['/vendor/adminlte/dist/css/adminlte.min.css', '/css/ips-office-workbench.css'].includes(pathname)) {
            return request.respond({contentType: 'text/css; charset=utf-8', body: readFileSync('public' + pathname)});
        }
        if (/^\/js\/ips-(listing|receipt-confirmation)\.js$/.test(pathname)) {
            return request.respond({contentType: 'text/javascript; charset=utf-8', body: readFileSync('public' + pathname)});
        }
        if (pathname === '/internacional/almacen/seleccionados') {
            const code = [first, second, held].find(code => request.postData()?.includes(code));
            if (!code) return request.respond({status: 422});
            selections.push(code);
            const result = {code, count: selections.length, package: {event_cd: code === first ? 36 : 32, allowed_actions: ['EMI']}};
            if (code === held) Object.assign(result.package, {event_cd: 34, state_cd: 1, customs_counter_delivery: true});
            return request.respond({contentType: 'application/json', body: JSON.stringify(result)});
        }
        if (pathname === '/internacional/almacen/operar') {
            const payload = JSON.parse(request.postData());
            writes.push(payload);
            const result = {status: 'succeeded', message: 'Simulado'};
            return request.respond({contentType: 'application/json', body: JSON.stringify(result)});
        }
        return request.respond({status: 204});
    });
    await page.goto(origin + route, {waitUntil: 'load'});
    const mobile = await page.evaluate(() => ({
        rowLayout: getComputedStyle(document.querySelector('.ips-office-table tbody tr')).display,
        pageFits: document.documentElement.scrollWidth <= document.documentElement.clientWidth,
    }));
    assert.deepEqual(mobile, {rowLayout: 'grid', pageFits: true});

    await page.type('#ips-code', first);
    await page.click('.ips-search-submit');
    await page.waitForFunction(first => new URL(location.href).searchParams.get('recipient_address_q') === first, {}, first);
    assert.deepEqual(await page.$$eval('.ips-office-table .ips-code', nodes => nodes.map(node => node.textContent)), [first]);
    await page.click(`.ips-selection-add:has([value="${first}"]) button`);
    await page.waitForSelector(`.ips-tray-item[data-code="${first}"]`);
    await page.waitForFunction(() => !new URL(location.href).searchParams.has('recipient_address_q'));
    assert.equal(await page.$eval('#ips-code', field => field.value), '');
    assert.equal(new URL(page.url()).search, '?office_cd=2');

    await page.type('#ips-code', second);
    await page.keyboard.press('Enter');
    await page.waitForFunction(second => new URL(location.href).searchParams.get('recipient_address_q') === second, {}, second);
    await page.click(`.ips-selection-add:has([value="${second}"]) button`);
    await page.waitForSelector(`.ips-tray-item[data-code="${second}"]`);
    await page.waitForFunction(() => !new URL(location.href).searchParams.has('recipient_address_q'));
    assert.deepEqual(selections, [first, second]);

    await page.type('#ips-code', first);
    await page.keyboard.press('Enter');
    await page.waitForFunction(first => new URL(location.href).searchParams.get('recipient_address_q') === first, {}, first);
    assert.equal(await page.$eval('.ips-action-cell', cell => cell.textContent.trim()), 'En bandeja');

    const checks = await page.$$eval('.ips-tray-item .ips-choice', nodes => nodes.map(node => [node.checked, node.hidden]));
    assert.deepEqual(checks, [[true, false], [true, false]]);
    await page.click('.ips-office-tray-link');
    assert.equal(await page.evaluate(() => document.activeElement.id), 'ips-office-tray');
    await page.click(`.ips-tray-item[data-code="${second}"] .ips-choice`);
    await page.click('#ips-process');
    assert.equal(await page.$eval('#ips-confirm', dialog => dialog.open), false);
    assert.equal(writes.length, 0);

    await page.select(`#ips-delivery-mode-${first}`, 'NO_DOMICILIARIA');
    await page.click('#ips-process');
    await page.waitForSelector('#ips-confirm[open]');
    assert.equal(await page.$eval('#ips-confirm-codes', node => node.textContent), first);
    assert.match(await page.$eval('#ips-confirm-description', node => node.textContent), /retorno al punto de retiro y la entrega/);
    await page.click('#ips-confirm-submit');
    await page.waitForSelector('#ips-receipt-summary[open]');
    assert.equal(await page.$eval('.ips-action-cell', node => node.textContent.trim()), 'Entrega registrada');
    assert.deepEqual(writes.map(({codigo, action, delivery_mode}) => ({codigo, action, delivery_mode})), [
        {codigo: first, action: 'EMI', delivery_mode: 'NO_DOMICILIARIA'},
    ]);

    await page.$eval('#ips-receipt-summary', dialog => dialog.close());
    await page.$eval('#ips-code', (input, code) => {
        input.value = code;
        input.form.requestSubmit();
    }, held);
    const heldButton = `.ips-selection-add:has([value="${held}"]) button`;
    await page.waitForSelector(heldButton);
    assert.match(await page.$eval(heldButton, button => button.textContent.trim()), /Agregar devolución y entrega/);
    await page.click(heldButton);
    await page.waitForSelector(`.ips-tray-item[data-code="${held}"]`);
    assert.equal(await page.$eval(`#ips-delivery-mode-${held}`, field => field.value), 'NO_DOMICILIARIA');
    await page.click('#ips-process');
    await page.waitForSelector('#ips-confirm[open]');
    assert.match(await page.$eval('#ips-confirm-description', node => node.textContent), /Aduana \(38\).*ventanilla \(37\)/);
    await page.click('#ips-confirm-submit');
    assert.equal(writes.length, 1);
    await page.click('#ips-confirm-customs-counter-checked');
    await page.click('#ips-confirm-submit');
    await page.waitForSelector('#ips-receipt-summary[open]');
    assert.deepEqual(writes.filter(payload => payload.codigo === held), [
        {codigo: held, action: 'EMI', confirmed: true, signatory: null,
            delivery_mode: 'NO_DOMICILIARIA', customs_counter_delivery_confirmed: true},
    ]);
    assert.deepEqual(errors, []);
    console.log('Verified mobile counter delivery after a failed attempt and after a physical customs return.');
} finally {
    await browser.close();
}
