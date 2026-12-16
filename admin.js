;(() => {
  const app = flarum.reg.get('core', 'admin/app');
  const Page = flarum.reg.get('core', 'admin/components/ExtensionPage');
  const {Admin} = flarum.reg.get('core', 'common/extenders');
  const prefix = 'superbraga-notification-defaults.admin.';
  const t = (id, args = {}) => app.translator.trans(prefix + id, args, true);
  const label = id => app.translator.translations[prefix + 'labels.' + id]
    ? t('labels.' + id) : id.replace(/([a-z])([A-Z])/g, '$1 $2').replace(/_/g, ' ');
  const state = active => t(active ? 'enabled' : 'disabled');

  class Defaults extends Page {
    oninit(vnode) {
      super.oninit(vnode);
      this.url = app.forum.attribute('apiUrl') + '/sb-notifications';
      this.selected = new Set();
      this.status = t('loading');
      app.request({method: 'GET', url: this.url}).then(data => {
        this.rules = {...data.rules};
        this.matrix = data.matrix;
        const cells = Object.values(data.matrix);
        this.types = [...new Set(cells.map(c => c[0]))];
        this.drivers = [...new Set(cells.map(c => c[1]))];
        this.mode = 'missing';
        this.status = '';
      }).catch(() => this.status = t('load_failed')).finally(() => m.redraw());
    }

    onremove(vnode) {
      this.closed = true;
      super.onremove?.(vnode);
    }

    resetPreview() {
      this.preview = null;
      this.status = '';
    }

    async save() {
      if (this.busy) return;
      this.busy = true;
      this.status = t('saving');
      try {
        await app.request({method: 'POST', url: this.url, body: {mode: 'save', changes: {...this.rules}}});
        this.status = t('saved');
        this.rulesChanged = false;
      } catch {
        this.status = t('save_failed');
      } finally {
        this.busy = false;
        m.redraw();
      }
    }

    async batch(preview) {
      if (this.busy || !this.selected.size || (!preview && !this.preview?.changed)) return;
      const mode = this.mode;
      const changes = Object.fromEntries([...this.selected].map(k => [k, this.rules[k]]));
      if (!preview && !confirm(t('confirm', {count: this.preview.changed}) + '\n' + t(mode) + '\n\n' +
        Object.entries(changes).map(([key, value]) => {
          const [type, driver] = this.matrix[key];
          return label(type) + ' / ' + label(driver) + ' → ' + state(value);
        }).join('\n'))) return;

      let end = preview ? null : this.preview.end;
      let cursor = 0, changed = 0, scanned = 0, skipped = 0;
      this.resetPreview();
      this.busy = true;
      this.status = t(preview ? 'checking' : 'applying');
      try {
        while (!this.closed) {
          const body = {mode, changes, cursor, end, preview};
          if (!preview) body.confirm = mode;
          const result = await app.request({method: 'POST', url: this.url, body});
          if (!result.done && !(result.cursor > cursor)) throw new Error('Invalid batch cursor');
          end = result.end;
          cursor = result.cursor;
          scanned += result.scanned;
          changed += result.changed;
          skipped += result.skipped;
          this.status = t(preview ? 'estimate' : 'result', {scanned, changed, skipped});
          if (result.done) {
            if (preview) this.preview = {end, changed};
            else this.selected.clear();
            break;
          }
          m.redraw();
        }
      } catch {
        this.status = t(preview ? 'preview_failed' : 'stopped');
      } finally {
        this.busy = false;
        m.redraw();
      }
    }

    cell(type, driver) {
      const key = 'notify_' + type + '_' + driver;
      if (!this.matrix[key]) return m('td', '—');
      const name = label(type) + ' / ' + label(driver);
      const selected = this.selected.has(key);
      return m('td', {className: selected ? 'is-selected' : ''}, [
        m('select.FormControl', {
          disabled: this.busy, 'aria-label': name, value: String(this.rules[key] ?? ''),
          onchange: e => {
            this.resetPreview();
            this.rulesChanged = true;
            if (e.target.value === '') {
              delete this.rules[key];
              this.selected.delete(key);
            } else this.rules[key] = e.target.value === 'true';
          }
        }, [
          m('option', {value: ''}, t('inherit', {value: state(this.matrix[key][2])})),
          m('option', {value: 'true'}, state(true)),
          m('option', {value: 'false'}, state(false))
        ]),
        m('input', {type: 'checkbox', 'aria-label': t('select') + ' ' + name, title: t('select'),
          disabled: this.busy || !(key in this.rules), checked: selected,
          onchange: e => {
            this.resetPreview();
            if (e.target.checked) this.selected.add(key);
            else this.selected.delete(key);
          }})
      ]);
    }

    content() {
      if (!this.matrix) return m('.container', this.status);
      const button = (name, action, disabled, style = '') => m('button.Button' + style, {
        type: 'button', disabled: this.busy || disabled, onclick: action
      }, t(name));
      return m('.container.SBDefaults', [
        m('h2', t('title')),
        m('p', t('help')),
        m('.SBDefaults-scroll', m('table', [
          m('thead', m('tr', [m('th', t('notification')), ...this.drivers.map(d => m('th', {scope: 'col'}, label(d)))])),
          m('tbody', this.types.map(type => m('tr', [
            m('th', {scope: 'row', title: type}, label(type)),
            ...this.drivers.map(d => this.cell(type, d))
          ])))
        ])),
        m('.SBDefaults-actions', [
          button('save', () => this.save(), !this.rulesChanged, '.Button--primary'),
          this.rulesChanged && m('span', t('unsaved'))
        ]),
        m('h2', t('existing')),
        m('p', t('instructions')),
        m('.SBDefaults-actions', [
          m('select.FormControl', {'aria-label': t('existing'), value: this.mode, disabled: this.busy,
            onchange: e => { this.mode = e.target.value; this.resetPreview(); }
          }, ['missing', 'overwrite'].map(mode => m('option', {value: mode}, t(mode)))),
          m('strong', t('selected', {count: this.selected.size})),
          button('preview', () => this.batch(true), !this.selected.size),
          button('apply', () => this.batch(false), !this.preview?.changed, '.Button--danger')
        ]),
        this.mode === 'overwrite' && m('.Alert.Alert--error', t('warning')),
        m('p', {role: 'status'}, this.status)
      ]);
    }
  }

  module.exports = {extend: [new Admin().page(Defaults)]};
})();
