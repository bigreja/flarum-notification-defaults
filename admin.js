;(() => {
  const app = flarum.core.compat['admin/app'];
  const Page = flarum.core.compat['admin/components/ExtensionPage'];
  const id = 'superbraga-notification-defaults';
  const labels = {
    alert: 'Web', email: 'Email', push: 'Push',
    postMentioned: 'Someone replies to my post', userMentioned: 'Someone mentions me',
    postLiked: 'Someone likes my post', newPost: 'New post in a followed discussion',
    discussionRenamed: 'My discussion is renamed', discussionLocked: 'My discussion is locked'
  };
  const label = key => Object.hasOwn(labels, key) ? labels[key] : key.replace(/([a-z])([A-Z])/g, '$1 $2');

  class Defaults extends Page {
    oninit(vnode) {
      super.oninit(vnode);
      this.url = app.forum.attribute('apiUrl') + '/sb-notifications';
      this.selected = new Set();
      this.status = 'Loading preferences…';
      app.request({method: 'GET', url: this.url}).then(data => {
        this.rules = {...data.rules};
        this.cells = Object.entries(data.matrix);
        this.status = '';
      }).catch(() => this.status = 'Could not load preferences. Reload to retry.').finally(m.redraw);
    }

    async run(mode) {
      if (this.busy) return;
      const save = mode === 'save';
      const changes = save ? {...this.rules} : Object.fromEntries([...this.selected].map(k => [k, this.rules[k]]));
      const summary = Object.entries(changes).map(([k,v]) => k + ' → ' + (v ? 'On' : 'Off')).join('\n');
      if (!save && !confirm((mode === 'missing' ? 'Fill missing values' : 'Overwrite even saved choices') +
        ' for all existing accounts? This cannot be undone here.\n\n' + summary)) return;
      this.busy = true;
      let cursor = 0, updated = 0, skipped = 0;
      this.status = 'Working…';
      try {
        do {
          const result = await app.request({method: 'POST', url: this.url, body: {mode, changes, cursor, confirm: mode}});
          if (save) {
            this.status = 'Registration defaults saved.';
            break;
          }
          cursor = result.cursor;
          updated += result.updated;
          skipped += result.skipped;
          this.status = (result.done ? 'Complete. ' : 'Working… ') + updated + ' accounts updated, ' + skipped + ' unreadable records skipped.';
          m.redraw();
          if (result.done) {
            this.selected.clear();
            break;
          }
        } while (true);
      } catch {
        this.status = save ? 'Save failed. Reload to check.' : 'Stopped. Earlier batches may have been committed. Retry to finish.';
      } finally {
        this.busy = false;
        m.redraw();
      }
    }

    content() {
      if (!this.cells) return m('.container', this.status);
      const types = [...new Set(this.cells.map(([,c]) => c[0]))];
      const drivers = [...new Set(this.cells.map(([,c]) => c[1]))];
      const button = (text, mode, style) => m('button.Button' + style, {
        disabled: this.busy || (mode !== 'save' && !this.selected.size),
        onclick: () => this.run(mode)
      }, text);
      return m('.container', {style: {paddingTop: '24px', overflowX: 'auto'}}, [
        m('h2', 'Notification defaults'),
        m('p', 'Choose On or Off to set a registration default. Inherit leaves the setting to Flarum.'),
        m('p', 'Tick the boxes beside specific values to apply them to existing accounts. Bulk changes use the displayed values, even before saving.'),
        m('table', {style: {width: '100%', marginBottom: '20px'}}, [
          m('thead', m('tr', [m('th', 'Notification'), ...drivers.map(d => m('th', label(d)))])),
          m('tbody', types.map(t => m('tr', [
            m('th', {scope: 'row', title: t}, label(t)),
            ...drivers.map(d => {
              const cell = this.cells.find(([,c]) => c[0] === t && c[1] === d);
              if (!cell) return m('td', '—');
              const [key, [,,fallback]] = cell;
              const name = label(t) + ' / ' + label(d);
              return m('td', {style: {padding: '7px', whiteSpace: 'nowrap'}}, [
                m('select.FormControl', {
                  style: {display: 'inline-block', width: 'auto'}, disabled: this.busy,
                  'aria-label': name, value: String(this.rules[key] ?? ''),
                  onchange: e => {
                    if (e.target.value === '') {
                      delete this.rules[key];
                      this.selected.delete(key);
                    } else this.rules[key] = e.target.value === 'true';
                    this.status = '';
                  }
                }, [m('option', {value: ''}, 'Inherit (' + (fallback ? 'On' : 'Off') + ')'),
                    m('option', {value: 'true'}, 'On'), m('option', {value: 'false'}, 'Off')]),
                ' ', m('input', {type: 'checkbox', 'aria-label': 'Apply to existing accounts: ' + name,
                  disabled: this.busy || !(key in this.rules), checked: this.selected.has(key),
                  onchange: e => e.target.checked ? this.selected.add(key) : this.selected.delete(key)})
              ]);
            })
          ])))
        ]),
        button('Save registration defaults', 'save', '.Button--primary'), ' ',
        button('Fill missing values', 'missing', ''), ' ',
        button('Overwrite selected values', 'overwrite', '.Button--danger'),
        m('p', {role: 'status'}, this.status)
      ]);
    }
  }
  app.initializers.add(id, () => app.extensionData.for(id).registerPage(Defaults));
})();
