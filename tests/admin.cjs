// Run against the compiled Dev admin assets. No browser network access is required.
const {JSDOM} = require('jsdom');
const fs = require('node:fs');
const assert = require('node:assert/strict');

async function test(lang) {
  const dom = new JSDOM('<script src="/assets/admin.js"></script><div id="app"></div>', {
    runScripts: 'outside-only', pretendToBeVisual: true, url: 'https://forum.invalid/admin'
  });
  const w = dom.window;
  try {
    w.flarum = {extensions: {}, core: {}};
    w.matchMedia = () => ({matches: false, addEventListener() {}});
    w.ResizeObserver = class { observe() {} };
    w.TextEncoder = TextEncoder;
    w.TextDecoder = TextDecoder;
    w.scrollTo = () => {};
    const run = name => w.eval(fs.readFileSync(process.argv[2] + '/' + name, 'utf8'));
    run('admin.js');
    const {app, m, document} = w;
    const id = 'superbraga-notification-defaults';
    app.translator.setLocale(lang);
    run('admin-' + lang + '.js');
    const Page = w.flarum.extensions[id].extend[0].customPage;
    const key = 'notify_userMentioned_email';
    const calls = [];
    app.data = {extensions: {[id]: {id}}};
    app.forum = {attribute: () => '/api'};
    app.drawer = {hide() {}};
    app.modal = {close() {}};
    app.request = async ({method, body}) => {
      if (method === 'GET') return {
        matrix: {[key]: ['userMentioned','email',true], notify_newPost_push: ['newPost','push',false]},
        rules: {}
      };
      calls.push(body);
      return {done: true, cursor: 9, end: 9, scanned: 9, changed: 4, skipped: 0};
    };
    class TestPage extends Page { view() { return this.content(); } }
    const root = document.querySelector('#app');
    const redraw = async () => { await new Promise(resolve => setImmediate(resolve)); m.redraw.sync(); };
    m.mount(root, {view: () => m(TestPage, {id})});
    await redraw();
    assert.equal(root.querySelector('h2').textContent, lang === 'pt' ? 'Novas contas' : 'New accounts');
    assert(!root.textContent.includes(id + '.admin.'));
    const [save, preview, apply] = root.querySelectorAll('button');
    const box = root.querySelector('input');
    const select = root.querySelector('select');
    assert(box.disabled && apply.disabled && save.disabled);
    const change = value => {
      select.value = value;
      select.dispatchEvent(new w.Event('change', {bubbles:true}));
      m.redraw.sync();
    };
    change('false');
    box.click();
    await redraw();
    preview.click();
    await redraw();
    assert.equal(calls[0].preview, true);
    assert.equal(calls[0].mode, 'missing');
    assert.equal(calls[0].changes[key], false);
    assert.equal(calls[0].confirm, undefined);
    assert.equal(apply.disabled, false);
    w.confirm = () => false;
    apply.click();
    assert.equal(calls.length, 1);
    change('true');
    assert(apply.disabled);
    preview.click();
    await redraw();
    w.confirm = question => question.includes('4') && question.includes('Email');
    apply.click();
    await redraw();
    assert.equal(calls[2].confirm, 'missing');
    assert.equal(calls[2].end, 9);
    assert.equal(calls[2].changes[key], true);
    assert.equal(box.checked, false);
    save.click();
    await redraw();
    assert.equal(calls[3].mode, 'save');
    change('');
    assert(box.disabled);
    console.log('PASS', lang, 'admin matrix, preview, cancellation, confirmation, save and inherit');
  } finally { dom.window.close(); }
}

test('pt').then(() => test('en')).catch(e => { console.error(e.stack.slice(0,1000)); process.exitCode = 1; });
