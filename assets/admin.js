(() => {
  function initSiteToAgentsAdmin() {
    const form = document.getElementById('site-to-agents-form');
    const previewRoot = document.getElementById('sta_preview_root');
    if (!form || !previewRoot) {
      return;
    }

    const inspectorBadge = document.getElementById('sta_inspector_badge');
    const mdCode = document.getElementById('sta_preview_md_code');
    const outlineToggle = document.getElementById('sta_preview_outline_toggle');
    const postSelect = document.getElementById('sta_preview_post_select');
    const mdOpenLink = document.getElementById('sta_preview_md_open');
    const llmsCode = document.getElementById('sta_preview_llms_code');
    const runSelfTestBtn = document.getElementById('sta_run_selftest');
    const selfTestResults = document.getElementById('sta_selftest_results');

    let activeTab = 'markdown';
    let lastHealthBadge = null;

    const isChecked = (id) => Boolean(document.getElementById(id)?.checked);
    const setChecked = (key, value) => {
      const cb = form.querySelector(`input[type="checkbox"][name$="[${key}]"]`);
      if (cb) {
        cb.checked = Boolean(value);
      }
    };
    const signalValue = (key, fallback = 'no') => {
      const el = document.getElementById(`sta_${key}`);
      return el ? (el.checked ? 'yes' : 'no') : fallback;
    };
    const setSignalValue = (key, value) => {
      const el = document.getElementById(`sta_${key}`);
      if (el) {
        el.checked = value === 'yes';
      }
    };

    function buildLlmsPreview() {
      if (!isChecked('sta_enabled') || !isChecked('sta_llms_txt_enabled')) {
        return '# /llms.txt is currently disabled.';
      }
      const siteName = previewRoot.dataset.siteName || 'WordPress Site';
      const siteDesc = previewRoot.dataset.siteDesc || '';
      const customIntro = (document.getElementById('sta_llms_intro')?.value || '').trim();
      const intro = customIntro || siteDesc;
      const homeUrl = (previewRoot.dataset.homeUrl || 'https://example.com/').replace(/\/+$/, '');
      const entries = previewRoot.dataset.llmsEntries || '';

      const lines = [`# ${siteName}`, ''];
      if (intro) {
        lines.push(`> ${intro.replace(/\s+/g, ' ')}`, '');
      }
      lines.push('## Discovery', '');
      lines.push(`- [Site Homepage](${homeUrl}/)`);
      lines.push(`- [XML Sitemap](${homeUrl}/wp-sitemap.xml)`);
      if (isChecked('sta_llms_full_enabled')) {
        lines.push(`- [Full Content Archive](${homeUrl}/llms-full.txt)`);
      }
      lines.push('', '## Content', '', entries);
      return lines.join('\n');
    }

    function updateBadge(mdTokenLabel) {
      if (!inspectorBadge) {
        return;
      }
      const enabled = isChecked('sta_enabled');
      const offLabel = previewRoot.dataset.labelOff || 'Off';
      const okLabel = previewRoot.dataset.labelOk || '200 OK';
      const checksLabel = previewRoot.dataset.labelChecks || '4 checks';

      if (activeTab === 'markdown') {
        inspectorBadge.textContent = mdTokenLabel;
      } else if (activeTab === 'llms') {
        inspectorBadge.textContent = enabled && isChecked('sta_llms_txt_enabled') ? okLabel : offLabel;
      } else {
        inspectorBadge.textContent = lastHealthBadge || checksLabel;
      }
    }

    function updatePreview() {
      const enabled = isChecked('sta_enabled');
      const mdEnabled = enabled && isChecked('sta_markdown_enabled');
      const withFm = isChecked('sta_include_frontmatter');
      const isOutline = Boolean(outlineToggle?.checked);
      const offLabel = previewRoot.dataset.labelOff || 'Off';

      let mdTokenLabel = offLabel;
      if (mdCode) {
        if (!mdEnabled) {
          mdCode.textContent = '# Markdown endpoints are currently disabled.';
        } else {
          const text = isOutline
            ? (withFm ? previewRoot.dataset.mdOutline : previewRoot.dataset.mdOutlineNofm) || ''
            : (withFm ? previewRoot.dataset.mdFull : previewRoot.dataset.mdNofm) || '';
          mdCode.textContent = text;
          const approx = Math.max(1, Math.ceil(text.length / 4));
          const savings = Number(previewRoot.dataset.mdSavings || 0);
          mdTokenLabel = savings >= 5 ? `~${approx} tokens · -${savings}%` : `~${approx} tokens`;
        }
      }

      if (llmsCode) {
        llmsCode.textContent = buildLlmsPreview();
      }

      updateBadge(mdTokenLabel);
    }

    const tabs = document.querySelectorAll('.sta-seg__btn');
    const panels = document.querySelectorAll('.sta-tab-panel');
    function activateTab(target) {
      if (!target) {
        return;
      }
      activeTab = target;
      tabs.forEach((t) => t.setAttribute('aria-selected', t.getAttribute('data-tab') === target ? 'true' : 'false'));
      panels.forEach((p) => {
        p.hidden = p.getAttribute('data-panel') !== target;
      });
      updatePreview();
    }

    tabs.forEach((tab) => {
      tab.addEventListener('click', () => {
        activateTab(tab.getAttribute('data-tab'));
      });
    });

    function statusTagLabel(status) {
      if (status === 'pass') return previewRoot.dataset.statusPass || 'OK';
      if (status === 'fail') return previewRoot.dataset.statusFail || 'Fail';
      return previewRoot.dataset.statusWarn || 'Warn';
    }

    function renderSelfTest(data) {
      if (!selfTestResults) {
        return;
      }
      selfTestResults.textContent = '';

      const score = Number(data.score || 0);
      const passed = Number(data.passed || 0);
      const total = Number(data.total || 0);
      const verdict = score >= 80
        ? (previewRoot.dataset.msgReady || 'Ready for AI agents')
        : (previewRoot.dataset.msgNeedsAttention || 'Needs attention');

      lastHealthBadge = `${passed}/${total}`;
      updatePreview();

      const summary = document.createElement('div');
      summary.className = 'sta-health-summary';
      const verdictEl = document.createElement('span');
      verdictEl.textContent = verdict;
      const scoreEl = document.createElement('span');
      scoreEl.textContent = `${score}% (${passed}/${total})`;
      summary.append(verdictEl, scoreEl);
      selfTestResults.appendChild(summary);

      const list = document.createElement('ul');
      list.className = 'sta-health-list';

      (data.checks || []).forEach((check) => {
        const status = check.status || 'warn';
        const row = document.createElement('li');
        row.className = 'sta-health-row';

        const top = document.createElement('div');
        top.className = 'sta-health-row__top';
        const title = document.createElement('span');
        title.className = 'sta-health-row__title';
        title.textContent = check.label || check.id;
        const tag = document.createElement('span');
        tag.className = `sta-status-tag sta-status-tag--${status}`;
        tag.textContent = statusTagLabel(status);
        top.append(title, tag);
        row.appendChild(top);

        if (check.detail) {
          const detail = document.createElement('p');
          detail.className = 'sta-health-row__detail';
          detail.textContent = check.detail;
          row.appendChild(detail);
        }

        if (check.fix) {
          const fix = document.createElement('p');
          fix.className = 'sta-health-row__fix';
          fix.textContent = check.fix;
          row.appendChild(fix);
        }

        list.appendChild(row);
      });

      selfTestResults.appendChild(list);
    }

    async function runSelfTest() {
      if (!selfTestResults) {
        return;
      }
      const triggerBtns = document.querySelectorAll('#sta_run_selftest, [data-run-selftest]');
      triggerBtns.forEach((btn) => {
        btn.disabled = true;
      });

      selfTestResults.textContent = '';
      const loadingBox = document.createElement('div');
      loadingBox.className = 'sta-health-empty';
      const loadingText = document.createElement('p');
      loadingText.textContent = previewRoot.dataset.msgRunning || 'Running loopback checks...';
      loadingBox.appendChild(loadingText);
      selfTestResults.appendChild(loadingBox);

      try {
        const body = new URLSearchParams({
          action: previewRoot.dataset.ajaxAction || 'site_to_agents_selftest',
          nonce: previewRoot.dataset.ajaxNonce || '',
        });
        const res = await fetch(previewRoot.dataset.ajaxUrl || '', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: body.toString(),
          credentials: 'same-origin',
        });
        const json = await res.json();
        if (!res.ok || !json?.success) {
          throw new Error(json?.data?.message || `HTTP ${res.status}`);
        }
        renderSelfTest(json.data);
      } catch (err) {
        selfTestResults.textContent = '';
        const errWrap = document.createElement('div');
        errWrap.className = 'sta-health-empty';
        const errMsg = document.createElement('p');
        errMsg.textContent = err instanceof Error ? err.message : 'Self-test failed.';
        errWrap.appendChild(errMsg);
        selfTestResults.appendChild(errWrap);
      } finally {
        triggerBtns.forEach((btn) => {
          btn.disabled = false;
        });
      }
    }

    runSelfTestBtn?.addEventListener('click', runSelfTest);
    selfTestResults?.addEventListener('click', (event) => {
      const target = event.target;
      if (target instanceof Element && target.closest('[data-run-selftest]')) {
        runSelfTest();
      }
    });

    const transferWrap = form.querySelector('[data-transfer]');
    if (transferWrap) {
      const exportBtn = transferWrap.querySelector('[data-export-json]');
      const importBtn = transferWrap.querySelector('[data-import-json]');
      const fileInput = transferWrap.querySelector('[data-import-file]');
      const statusEl = transferWrap.querySelector('[data-transfer-status]');

      const showStatus = (msg, isError = false) => {
        if (!statusEl) return;
        statusEl.textContent = msg;
        statusEl.classList.toggle('is-error', isError);
        statusEl.hidden = false;
      };

      const boolKeys = [
        'enabled',
        'markdown_enabled',
        'negotiation_enabled',
        'suffix_enabled',
        'include_frontmatter',
        'strip_hidden',
        'include_comments',
        'respect_noindex',
        'llms_txt_enabled',
        'llms_full_enabled',
        'content_signal_enabled',
        'discovery_headers',
      ];

      exportBtn?.addEventListener('click', () => {
        const settings = {};
        boolKeys.forEach((k) => {
          const cb = form.querySelector(`input[type="checkbox"][name$="[${k}]"]`);
          if (cb) settings[k] = cb.checked;
        });
        settings.llms_intro = document.getElementById('sta_llms_intro')?.value || '';
        settings.llms_max_items = Number(document.getElementById('sta_llms_max_items')?.value || 50);
        settings.cache_ttl = Number(document.getElementById('sta_cache_ttl')?.value || 3600);
        settings.signal_ai_train = signalValue('signal_ai_train', 'no');
        settings.signal_search = signalValue('signal_search', 'yes');
        settings.signal_ai_input = signalValue('signal_ai_input', 'yes');

        const payload = {
          plugin: 'site-to-agents',
          version: transferWrap.getAttribute('data-version') || '1.0.0',
          settings,
        };
        const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'site-to-agents-settings.json';
        document.body.appendChild(a);
        a.click();
        a.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
        showStatus(transferWrap.getAttribute('data-msg-exported') || 'Settings exported to JSON.');
      });

      importBtn?.addEventListener('click', () => fileInput?.click());

      fileInput?.addEventListener('change', async () => {
        const file = fileInput.files?.[0];
        if (!file) return;
        const invalidMsg = transferWrap.getAttribute('data-msg-invalid') || 'Invalid Site to Agents JSON file.';

        try {
          const parsed = JSON.parse(await file.text());
          if (parsed && typeof parsed === 'object' && typeof parsed.plugin === 'string' && parsed.plugin !== 'site-to-agents') {
            showStatus(invalidMsg, true);
            return;
          }
          const candidate = parsed?.settings && typeof parsed.settings === 'object' ? parsed.settings : parsed;
          if (!candidate || typeof candidate !== 'object' || Array.isArray(candidate)) {
            showStatus(invalidMsg, true);
            return;
          }
          boolKeys.forEach((k) => {
            if (typeof candidate[k] === 'boolean') {
              setChecked(k, candidate[k]);
            }
          });
          if (typeof candidate.llms_intro === 'string' && document.getElementById('sta_llms_intro')) {
            document.getElementById('sta_llms_intro').value = candidate.llms_intro.slice(0, 500);
          }
          if (typeof candidate.llms_max_items === 'number' && document.getElementById('sta_llms_max_items')) {
            document.getElementById('sta_llms_max_items').value = String(Math.max(5, Math.min(200, Math.round(candidate.llms_max_items))));
          }
          if (typeof candidate.cache_ttl === 'number' && document.getElementById('sta_cache_ttl')) {
            document.getElementById('sta_cache_ttl').value = String(Math.max(0, Math.min(86400, Math.round(candidate.cache_ttl))));
          }
          ['signal_ai_train', 'signal_search', 'signal_ai_input'].forEach((k) => {
            if (candidate[k] === 'yes' || candidate[k] === 'no') {
              setSignalValue(k, candidate[k]);
            }
          });
          updatePreview();
          showStatus(transferWrap.getAttribute('data-msg-imported') || 'Settings loaded into preview. Click "Save changes" to apply.');
        } catch (_) {
          showStatus(invalidMsg, true);
        } finally {
          fileInput.value = '';
        }
      });
    }

    const resetBtn = document.querySelector('[data-confirm-reset]');
    resetBtn?.addEventListener('click', (event) => {
      const message = resetBtn.getAttribute('data-confirm-reset') || 'Restore defaults?';
      if (!window.confirm(message)) {
        event.preventDefault();
      }
    });

    form.addEventListener('input', updatePreview);
    form.addEventListener('change', updatePreview);
    outlineToggle?.addEventListener('change', updatePreview);

    postSelect?.addEventListener('change', async () => {
      const postId = postSelect.value;
      const action = previewRoot.dataset.previewAction;
      const nonce = previewRoot.dataset.previewNonce;
      const ajaxUrl = previewRoot.dataset.ajaxUrl;
      if (!postId || !action || !nonce || !ajaxUrl) {
        return;
      }

      postSelect.disabled = true;
      if (mdCode) {
        mdCode.textContent = '...';
      }

      try {
        const body = new URLSearchParams({
          action,
          nonce,
          post_id: postId,
        });
        const res = await fetch(ajaxUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: body.toString(),
          credentials: 'same-origin',
        });
        const json = await res.json();
        if (!res.ok || !json?.success || !json.data) {
          throw new Error(json?.data?.message || `HTTP ${res.status}`);
        }
        const d = json.data;
        previewRoot.dataset.mdFull = d.full || '';
        previewRoot.dataset.mdNofm = d.no_frontmatter || '';
        previewRoot.dataset.mdOutline = d.outline || '';
        previewRoot.dataset.mdOutlineNofm = d.outline_no_fm || '';
        previewRoot.dataset.mdSavings = String(d.savings || 0);
        if (mdOpenLink && d.url) {
          mdOpenLink.href = d.url;
        }
        updatePreview();
      } catch (err) {
        if (mdCode) {
          mdCode.textContent = err instanceof Error ? `# ${err.message}` : '# Failed to load preview.';
        }
      } finally {
        postSelect.disabled = false;
      }
    });

    document.querySelectorAll('[data-copy-target]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const targetId = btn.getAttribute('data-copy-target');
        const source = targetId ? document.getElementById(targetId) : null;
        if (!source) {
          return;
        }
        const text = source.textContent || '';
        const defaultLabel = previewRoot.dataset.labelCopy || 'Copy';
        const copiedLabel = previewRoot.dataset.labelCopied || 'Copied';
        try {
          if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            await navigator.clipboard.writeText(text);
          } else {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            ta.remove();
          }
          btn.textContent = copiedLabel;
          btn.classList.add('is-copied');
          window.setTimeout(() => {
            btn.textContent = defaultLabel;
            btn.classList.remove('is-copied');
          }, 1600);
        } catch (_) {
          // Ignore clipboard denial on restricted origins.
        }
      });
    });

    updatePreview();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSiteToAgentsAdmin, { once: true });
  } else {
    initSiteToAgentsAdmin();
  }
})();
