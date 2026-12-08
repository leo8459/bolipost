// Run from the repository root with node tests/Browser/ips-destination-reception.mjs.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import puppeteer from 'puppeteer';

const html = execFileSync('php', ['tests/Browser/fixtures/ips-destination-reception.php'], {encoding: 'utf8'});
const executablePath = [
    process.env.PUPPETEER_EXECUTABLE_PATH,
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
].find(candidate => candidate && existsSync(candidate));
const origin = 'http://bolipost.test';
const route = '/internacional/recepcion-oficina';
const customsCode = 'EX000000001NL';
const blockedCode = 'EX000000002NL';
const normalCode = 'RX000000003NL';
const sameOfficeCode = 'UU007266073DE';
const nextCode = 'LX000000004NL';
const ineligibleCode = 'EX000000005NL';
const receivedCode = 'RX000000006NL';
const unavailableCode = 'RX000000007NL';
const awaitingCustomsReturnCode = 'LP000000008MY';
const retainedCode = 'LX088737892NL';
const actions = {[customsCode]: 'CUSTOMS_INFO', [blockedCode]: 'CUSTOMS_INFO', [normalCode]: 'EMG', [sameOfficeCode]: 'EMG', [nextCode]: 'EMG', [retainedCode]: 'CUSTOMS_HOLD'};
const receptacle = '0c1f439a-c4be-4a45-9d19-d3c540ae116a';
const browser = await puppeteer.launch({headless: true, ...(executablePath ? {executablePath} : {})});

try {
    const page = await browser.newPage();
    const errors = [];
    const writes = [];
    const selectedCodes = new Set();
    const selectionPosts = [];
    let customsHoldRecorded = false;
    let releaseLookup, releaseSelection;
    const lookupPending = new Promise(resolve => { releaseLookup = resolve; });
    const selectionPending = new Promise(resolve => { releaseSelection = resolve; });
    page.on('pageerror', error => errors.push(error.message));
    await page.setRequestInterception(true);
    page.on('request', request => {
        const url = new URL(request.url());
        const pathname = url.pathname;
        if (pathname === route) {
            if (request.headers().accept?.includes('application/json')) {
                const query = url.searchParams.get('q') || '';
                if (query === unavailableCode) return request.respond({status: 503, contentType: 'application/json', body: '{}'});
                const fixtureArgs = ['tests/Browser/fixtures/ips-destination-reception.php', 'reception', 'listing', query, ...selectedCodes];
                if (customsHoldRecorded) fixtureArgs.push('--customs-hold-recorded');
                const fragment = execFileSync('php', fixtureArgs, {encoding: 'utf8'});
                if (query === ineligibleCode) {
                    return lookupPending.then(() => request.respond({contentType: 'application/json; charset=utf-8', body: fragment}));
                }
                return request.respond({contentType: 'application/json; charset=utf-8', body: fragment});
            }
            return request.respond({contentType: 'text/html; charset=utf-8', body: html});
        }
        if (/^\/js\/ips-(listing|receipt-confirmation)\.js$/.test(pathname)) {
            return request.respond({contentType: 'text/javascript; charset=utf-8', body: readFileSync('public' + pathname)});
        }
        if (['/css/search-loading.css', '/css/ips-office-workbench.css'].includes(pathname)) {
            return request.respond({contentType: 'text/css; charset=utf-8', body: readFileSync('public' + pathname)});
        }
        if (pathname === route + '/seleccionados') {
            const code = Object.keys(actions).find(code => request.postData()?.includes(code));
            selectionPosts.push(code);
            selectedCodes.add(code);
            const data = {
                code, count: 1, remove_url: origin + route + '/seleccionados/' + code,
                receptacle_pid: receptacle,
                package: {allowed_actions: [actions[code]], workbench_office_name: 'LA PAZ EMS', workbench_office_cd: 2, recipient: 'Prueba', weight_kg: 0.21},
            };
            if (code === sameOfficeCode) {
                Object.assign(data.package, {event_cd: 13, same_office_receipt: true, workbench_office_name: 'LA PAZ LC/AO', workbench_office_cd: 1});
            }
            if (code === customsCode) {
                return selectionPending.then(() => request.respond({contentType: 'application/json', body: JSON.stringify(data)}));
            }
            return request.respond({contentType: 'application/json', body: JSON.stringify(data)});
        }
        if (pathname === route + '/operar') {
            const payload = JSON.parse(request.postData());
            writes.push(payload);
            const result = {status: 'succeeded', selection_removed: true, code: payload.codigo, count: 0, message: 'Simulado'};
            if (payload.codigo === blockedCode) {
                result.reception_next = {message: 'El resultado aduanero no habilita la devolución local.'};
            } else if (payload.action === 'CUSTOMS_HOLD') {
                customsHoldRecorded = true;
                result.message = 'Recepción registrada en IPS (evento 34, motivo de retención 65). El envío permanece en Aduana.';
            } else if (payload.action !== 'EMG') {
                const action = payload.action === 'CUSTOMS_INFO' ? 'CUSTOMS_RETURN' : 'EMG';
                result.selection_removed = false;
                result.reception_next = {package: {allowed_actions: [action]}, receptacle_pid: action === 'CUSTOMS_RETURN' ? receptacle : null};
            }
            if (result.selection_removed) selectedCodes.delete(payload.codigo);
            return request.respond({contentType: 'application/json', body: JSON.stringify(result)});
        }
        return request.respond({status: 204});
    });
    await page.goto(origin + route, {waitUntil: 'load'});

    async function scan(code) {
        await page.$eval('#ips-code', (input, code) => {
            input.value = code;
            input.form.requestSubmit();
        }, code);
    }

    async function checkModal(code, title) {
        await page.waitForFunction((code, title) => document.querySelector('#ips-confirm').open
            && document.querySelector('#ips-confirm-codes').textContent === code
            && document.querySelector('#ips-confirm-title').textContent === title, {timeout: 5000}, code, title).catch(async error => {
            const state = await page.evaluate(() => ({
                open: document.querySelector('#ips-confirm').open,
                code: document.querySelector('#ips-confirm-codes').textContent,
                status: document.querySelector('#ips-listing-status').textContent,
                tray: Array.from(document.querySelectorAll('.ips-tray-item'), row => row.dataset.code),
            }));
            throw new Error(`Expected the modal for ${code}. ${JSON.stringify({state, errors})}`, {cause: error});
        });
    }

    const submit = selector => page.$eval(selector, button => button.click());
    const zoneField = '[data-upu-field="zona"]';
    const bandejaField = '[data-upu-field="bandeja"]';
    const zone = 'Zona Central, calle 1';
    const nextReceiptCode = '#ips-next-receipt-code';

    assert.equal(await page.$('.ips-tray, .ips-office-tray-link'), null);
    await scan(awaitingCustomsReturnCode);
    await page.waitForSelector('#ips-reception-next-title', {visible: true});
    assert.equal(await page.$eval('#ips-reception-next-title', title => title.textContent), `Pasos para recibir ${awaitingCustomsReturnCode}`);
    const customsSteps = await page.$$eval('section[aria-labelledby="ips-reception-next-title"] li', rows => rows.map(row => row.textContent));
    assert.deepEqual(customsSteps.map(step => step.match(/evento (\d+)/)[1]), ['38', '35', '32']);
    assert.deepEqual(selectionPosts, []);
    assert.deepEqual(writes, []);
    await page.waitForSelector('#ips-search-loading[open]', {hidden: true});

    await scan(ineligibleCode);
    await page.waitForSelector('#ips-search-loading[open]', {visible: true});
    assert.equal(await page.$eval('#ips-search-loading-title', title => title.textContent), 'Buscando paquete…');
    assert.equal(await page.$eval('.search-loading-spinner', spinner => getComputedStyle(spinner).animationName), 'searchSpin');
    releaseLookup();
    await page.waitForFunction(() => document.querySelector('.ips-action-cell')?.textContent.includes('No recepcionable'));
    await page.waitForSelector('#ips-search-loading[open]', {hidden: true});
    assert.deepEqual(selectionPosts, []);
    await scan(unavailableCode);
    await page.waitForFunction(() => document.querySelector('#ips-listing-status').textContent.includes('No se pudo consultar IPS'));
    assert.equal(await page.$('#ips-search-loading[open]'), null);
    await scan('EX0000000');
    await page.waitForFunction(() => document.querySelector('.ips-code')?.textContent === 'EX000000001NL');
    assert.equal(await page.$eval('#ips-confirm', dialog => dialog.open), false);
    assert.deepEqual(selectionPosts, []);
    await scan(receivedCode);
    await page.waitForSelector('#ips-already-received[open]');
    assert.deepEqual(selectionPosts, []);
    await submit('.ips-received-alert-done');

    await page.$eval('#ips-code', input => { input.value = ''; input.focus(); });
    await page.type('#ips-code', customsCode);
    await page.waitForSelector('.ips-selection-add');
    assert.equal(await page.$eval('#ips-confirm', dialog => dialog.open), false);
    await scan(customsCode);
    await page.waitForSelector('#ips-search-loading[open]', {visible: true});
    releaseSelection();
    await checkModal(customsCode, 'Registrar resultado de Aduana');
    assert.equal(await page.$('#ips-search-loading[open]'), null);
    assert.deepEqual(selectionPosts, [customsCode]);
    assert.equal(await page.$eval('#ips-next-receipt-form', node => node.hidden), true);
    assert.equal(await page.$eval('#ips-confirm-customs-office', node => node.textContent), 'LA PAZ EMS');
    assert.equal(await page.$eval('#ips-confirm-customs-release', node => node.value), '');
    assert.equal(await page.$eval('#ips-confirm-customs-release', node => node.disabled), false);
    assert.equal(await page.$eval('#ips-confirm-customs-unavailable', node => node.hidden), true);
    assert.equal(await page.$eval('[data-upu-read-only="codigo"]', node => node.value), customsCode);
    await page.waitForSelector(bandejaField, {visible: true});
    assert.equal(await page.$eval(bandejaField, field => field.required), false);
    await page.type(bandejaField, 'LP-01');
    await page.$eval(zoneField, (field, zone) => { field.value = zone; }, zone);
    await submit('#ips-confirm-submit');
    assert.equal(await page.$eval('#ips-confirm', dialog => dialog.open), true);
    await page.select('#ips-confirm-customs-release', 'R');
    await submit('#ips-confirm-submit');
    assert.equal(await page.$eval('#ips-confirm', dialog => dialog.open), true);
    assert.equal(writes.length, 0);

    await page.$eval('#ips-confirm', dialog => {
        dialog.addEventListener('close', () => { dialog.dataset.closed = '1'; });
    });
    await scan(normalCode);
    await page.waitForSelector(`.ips-tray-item[data-code="${normalCode}"]`);
    await scan(blockedCode);
    await page.waitForSelector(`.ips-tray-item[data-code="${blockedCode}"]`);
    await submit('#ips-confirm-customs-physical');
    await submit('#ips-confirm-submit');
    await checkModal(customsCode, 'Confirmar devolución física de Aduana');
    assert.equal(await page.$eval(zoneField, node => node.value), zone);
    await page.waitForSelector(bandejaField, {visible: true});
    assert.equal(await page.$eval(bandejaField, field => field.value), 'LP-01');
    await page.type(bandejaField, 'B');
    assert.equal(await page.$eval('#ips-confirm-customs-release', node => node.disabled), true);
    assert.equal(await page.$eval('#ips-confirm-customs-physical', node => node.checked), false);
    assert.equal(writes.length, 1);
    await submit('#ips-confirm-customs-physical');
    await submit('#ips-confirm-submit');
    await checkModal(customsCode, 'Confirmar recepción de paquetes');
    assert.equal(await page.$eval('#ips-receipt-confirm-fields', node => node.disabled), false);
    assert.equal(await page.$eval('#ips-customs-confirm-fields', node => node.disabled), true);
    assert.equal(await page.$eval(zoneField, node => node.value), zone);
    assert.equal(await page.$eval(bandejaField, field => field.value), 'LP-01B');
    assert.equal(await page.$eval('#ips-confirm-physical-receipt', node => node.checked), false);
    assert.equal(writes.length, 2);
    await submit('#ips-confirm-physical-receipt');
    await submit('#ips-confirm-submit');
    await checkModal(customsCode, 'Recepción completada');
    assert.equal(await page.$eval('#ips-confirm', dialog => dialog.dataset.closed), undefined);
    assert.equal(await page.evaluate(() => document.activeElement.id), 'ips-next-receipt-code');
    await page.keyboard.type(normalCode);
    await page.keyboard.press('Enter');
    await checkModal(normalCode, 'Confirmar recepción de paquetes');
    assert.equal(await page.$eval('#ips-next-receipt-form', node => node.hidden), true);
    assert.equal(writes.length, 3);
    assert.equal(selectionPosts.filter(code => code === normalCode).length, 1);
    await submit('#ips-confirm button[value="cancel"]');
    await checkModal(blockedCode, 'Registrar resultado de Aduana');
    await page.select('#ips-confirm-customs-release', 'R');
    await submit('#ips-confirm-customs-physical');
    await submit('#ips-confirm-submit');
    await page.waitForFunction(() => document.querySelector('#ips-confirm').open && document.querySelector('#ips-confirm-submit').hidden);
    assert.match(await page.$eval('#ips-confirm-feedback', node => node.textContent), /no habilita la devolución/);
    assert.equal(await page.$eval('#ips-next-receipt-form', node => node.hidden), true);
    await submit('#ips-confirm button[value="cancel"]');

    await scan(sameOfficeCode);
    await checkModal(sameOfficeCode, 'Confirmar recepción de paquetes');
    assert.match(await page.$eval('#ips-confirm-description', node => node.textContent), /Traslado interno en LA PAZ LC\/AO/);
    assert.equal(await page.$eval('#ips-confirm-physical-text', node => node.textContent), 'Confirmo que recibí físicamente el paquete en mi piso o área.');
    assert.equal(await page.$('#ips-confirm-receipt-offices select'), null);
    assert.equal(await page.$eval(bandejaField, field => field.required), false);
    await page.type(bandejaField, 'LP-03');
    await submit('#ips-confirm-submit');
    assert.equal(writes.length, 4);
    await submit('#ips-confirm-physical-receipt');
    await submit('#ips-confirm-submit');
    await checkModal(sameOfficeCode, 'Recepción completada');
    assert.equal(writes.at(-1).route_mismatch_confirmed, undefined);
    assert.equal(writes.at(-1).upu_receipt.bandeja, 'LP-03');
    await page.type(nextReceiptCode, nextCode.toLowerCase());
    await submit('#ips-next-receipt-form button');
    await checkModal(nextCode, 'Confirmar recepción de paquetes');
    assert.equal(await page.$eval('[data-upu-read-only="codigo"]', node => node.value), nextCode);
    assert.equal(await page.$eval('#ips-confirm-physical-receipt', node => node.checked), false);
    assert.deepEqual(writes.slice(0, 3).map(payload => payload.upu_receipt.bandeja), ['LP-01', 'LP-01B', 'LP-01B']);
    assert.deepEqual(writes.map(payload => [payload.codigo, payload.action, payload.physical_receipt_confirmed, payload.receptacle_pid, payload.upu_receipt?.zona]), [
        [customsCode, 'CUSTOMS_INFO', true, undefined, zone],
        [customsCode, 'CUSTOMS_RETURN', true, receptacle, zone],
        [customsCode, 'EMG', true, undefined, zone],
        [blockedCode, 'CUSTOMS_INFO', true, undefined, null],
        [sameOfficeCode, 'EMG', true, undefined, null],
    ]);
    await submit('#ips-confirm button[value="cancel"]');
    await scan(retainedCode);
    await checkModal(retainedCode, 'Recibir y mantener en Aduana');
    assert.equal(await page.$eval('#ips-confirm-customs-release', node => node.disabled), true);
    await submit('#ips-confirm-submit');
    assert.equal(writes.length, 5);
    await submit('#ips-confirm-customs-physical');
    await submit('#ips-confirm-submit');
    await checkModal(retainedCode, 'Recepción registrada en Aduana');
    assert.match(await page.$eval('#ips-confirm-feedback', node => node.textContent), /evento 34, motivo de retención 65/);
    assert.deepEqual(writes.filter(payload => payload.codigo === retainedCode), [
        {codigo: retainedCode, action: 'CUSTOMS_HOLD', confirmed: true, signatory: null, physical_receipt_confirmed: true},
    ]);
    await submit('#ips-confirm button[value="cancel"]');
    await scan(retainedCode);
    await page.waitForFunction(() => document.querySelector('#ips-listing').textContent.includes('Evento 34 registrado en IPS'));
    assert.equal(await page.$eval('#ips-confirm', dialog => dialog.open), false);
    assert.equal(selectionPosts.filter(code => code === retainedCode).length, 1);
    assert.deepEqual(errors, []);
    console.log('Verified customs, reception, and scanning the next code from the completed receipt dialog in Chrome.');
} finally {
    await browser.close();
}
