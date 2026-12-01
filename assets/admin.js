(() => {
  function initSiteToAgentsAdmin() {
    const form = document.getElementById('site-to-agents-form');
    const previewRoot = document.getElementById('sta_preview_root');
    if (!form || !previewRoot) {
      return;
    }

    const statusPill = document.getElementById('sta_status_pill');
    const topbarCheckBtn = document.getElementById('sta_topbar_check');
    const mdCode = document.getElementById('sta_preview_md_code');
    const mdTokens = document.getElementById('sta_md_tokens');
    const outlineToggle = document.getElementById('sta_preview_outline_toggle');
    const llmsCode = document.getElementById('sta_preview_llms_code');
    const llmsStatus = document.getElementById('sta_llms_status');
    const runSelfTestBtn = document.getElementById('sta_run_selftest');
    const selfTestResults = document.getElementById('sta_selftest_results');
    const summaryBox = document.getElementById('sta_policy_summary');

    const presetsWrap = form.querySelector('[data-presets]');
    let presets = {};
    if (presetsWrap) {
      try {
        presets = JSON.parse(presetsWrap.getAttribute('data-presets') || '{}');
      } catch (_) {
        presets = {};
      }
    }

    const isChecked = (id) => Boolean(document.getElementById(id)?.checked);
    const setChecked = (key, value) => {
      const cb = form.querySelector(`input[type="checkbox"][name$="[${key}]"]`);
      if (cb) {
        cb.checked = Boolean(value);
      }
    };
    const signalValue = (key, fallback = 'no') => {
      const el = document.getElementById(`sta_${key}`);
      if (!el) {
        return fallback;
      }
      return el.checked ? 'yes' : 'no';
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

    function updateSummary() {
      if (!summaryBox) {
        return;
      }
      const enabled = isChecked('sta_enabled');
      const onLabel = previewRoot.dataset.labelOn || 'Allowed';
      const offLabel = previewRoot.dataset.labelOff || 'Blocked';
      const enabledLabel = previewRoot.dataset.labelEnabled || 'Enabled';
      const disabledLabel = previewRoot.dataset.labelDisabled || 'Off';

      const states = {
        reading: {
          on: enabled && isChecked('sta_markdown_enabled'),
          text: enabled && isChecked('sta_markdown_enabled') ? enabledLabel : disabledLabel,
        },
        guide: {
          on: enabled && isChecked('sta_llms_txt_enabled'),
          text: enabled && isChecked('sta_llms_txt_enabled') ? enabledLabel : disabledLabel,
        },
        search: {
          on: enabled && (signalValue('signal_search', 'yes') === 'yes' || signalValue('signal_ai_input', 'yes') === 'yes'),
          text: enabled && (signalValue('signal_search', 'yes') === 'yes' || signalValue('signal_ai_input', 'yes') === 'yes') ? onLabel : offLabel,
        },
        training: {
          on: enabled && signalValue('signal_ai_train', 'no') === 'yes',
          text: enabled && signalValue('signal_ai_train', 'no') === 'yes' ? onLabel : offLabel,
        },
      };

      Object.entries(states).forEach(([key, state]) => {
        const item = summaryBox.querySelector(`[data-summary-item="${key}"]`);
        if (!item) {
          return;
        }
        item.classList.toggle('is-on', state.on);
        item.classList.toggle('is-off', !state.on);
        const valueEl = item.querySelector('[data-summary-value]');
        if (valueEl) {
          valueEl.textContent = state.text;
        }
      });
    }

    function syncActivePreset() {
      if (!presetsWrap) {
        return;
      }
      presetsWrap.querySelectorAll('[data-preset]').forEach((button) => {
        const key = button.getAttribute('data-preset');
        const preset = key ? presets[key] : null;
        if (!preset) {
          return;
        }

        let matches = isChecked('sta_enabled') === Boolean(preset.enabled)
          && isChecked('sta_markdown_enabled') === Boolean(preset.markdown_enabled)
          && isChecked('sta_llms_txt_enabled') === Boolean(preset.llms_txt_enabled)
          && isChecked('sta_llms_full_enabled') === Boolean(preset.llms_full_enabled)
          && isChecked('sta_content_signal_enabled') === Boolean(preset.content_signal_enabled);

        if (matches && preset.signal_ai_train) {
          matches = signalValue('signal_ai_train', 'no') === preset.signal_ai_train
            && signalValue('signal_search', 'yes') === preset.signal_search
            && signalValue('signal_ai_input', 'yes') === preset.signal_ai_input;
        }

        button.classList.toggle('is-active', matches);
        button.setAttribute('aria-pressed', matches ? 'true' : 'false');
      });
    }

    function updatePreview() {
      const enabled = isChecked('sta_enabled');
      const mdEnabled = enabled && isChecked('sta_markdown_enabled');
      const withFm = isChecked('sta_include_frontmatter');
      const isOutline = Boolean(outlineToggle?.checked);

      if (statusPill) {
        statusPill.classList.toggle('is-active', enabled);
        statusPill.classList.toggle('is-paused', !enabled);
        statusPill.textContent = enabled
          ? (statusPill.dataset.labelActive || 'Active')
          : (statusPill.dataset.labelPaused || 'Paused');
      }

      if (mdCode && mdTokens) {
        if (!mdEnabled) {
          mdCode.textContent = '# Markdown endpoints are currently disabled.';
          mdTokens.textContent = '0 tokens';
        } else {
          const text = isOutline
            ? (withFm ? previewRoot.dataset.mdOutline : previewRoot.dataset.mdOutlineNofm) || ''
            : (withFm ? previewRoot.dataset.mdFull : previewRoot.dataset.mdNofm) || '';
          mdCode.textContent = text;
          const approx = Math.max(1, Math.ceil(text.length / 4));
          mdTokens.textContent = `~${approx} tokens`;
        }
      }

      if (llmsCode && llmsStatus) {
        const llmsOn = enabled && isChecked('sta_llms_txt_enabled');
        llmsStatus.textContent = llmsOn ? '/llms.txt (200 OK)' : 'Off';
        llmsCode.textContent = buildLlmsPreview();
      }

      updateSummary();
      syncActivePreset();
    }

    // Tab switching
    const tabs = document.querySelectorAll('.sta-tab');
    const panels = document.querySelectorAll('.sta-tab-panel');
    function activateTab(target) {
      tabs.forEach((t) => t.setAttribute('aria-selected', t.getAttribute('data-tab') === target ? 'true' : 'false'));
      panels.forEach((p) => {
        p.hidden = p.getAttribute('data-panel') !== target;
      });
    }

    tabs.forEach((tab) => {
      tab.addEventListener('click', () => {
        activateTab(tab.getAttribute('data-tab'));
      });
    });

    // Presets
    presetsWrap?.querySelectorAll('[data-preset]').forEach((button) => {
      button.addEventListener('click', () => {
        const key = button.getAttribute('data-preset');
        const preset = key ? presets[key] : null;
        if (!preset) {
          return;
        }

        [
          'enabled',
          'markdown_enabled',
          'negotiation_enabled',
          'suffix_enabled',
          'llms_txt_enabled',
          'llms_full_enabled',
          'content_signal_enabled',
          'discovery_headers',
        ].forEach((k) => {
          if (typeof preset[k] === 'boolean') {
            setChecked(k, preset[k]);
          }
        });

        if (preset.signal_ai_train) setSignalValue('signal_ai_train', preset.signal_ai_train);
        if (preset.signal_search) setSignalValue('signal_search', preset.signal_search);
        if (preset.signal_ai_input) setSignalValue('signal_ai_input', preset.signal_ai_input);

        updatePreview();
      });
    });

    // Self-Test AJAX runner
    function renderSelfTest(data) {
      if (!selfTestResults) {
        return;
      }
      selfTestResults.textContent = '';

      const score = Number(data.score || 0);
      const verdict = score >= 80
        ? (previewRoot.dataset.msgReady || 'Ready for AI agents')
        : (previewRoot.dataset.msgNeedsAttention || 'Needs attention');

      const scoreBar = document.createElement('div');
      scoreBar.className = 'sta-selftest-score';
      scoreBar.textContent = `${score}% — ${verdict} (${data.passed}/${data.total})`;
      selfTestResults.appendChild(scoreBar);

      const barTrack = document.createElement('div');
      barTrack.className = 'sta-selftest-bar';
      const barFill = document.createElement('div');
      barFill.className = 'sta-selftest-bar__fill';
      barFill.style.width = `${Math.max(0, Math.min(100, score))}%`;
      barTrack.appendChild(barFill);
      selfTestResults.appendChild(barTrack);

      (data.checks || []).forEach((check) => {
        const item = document.createElement('div');
        item.className = `sta-check-item sta-check-item--${check.status || 'warn'}`;

        const titleRow = document.createElement('div');
        titleRow.className = 'sta-check-title';
        const label = document.createElement('span');
        label.textContent = check.label || check.id;
        const badge = document.createElement('span');
        badge.textContent = String(check.status || 'warn').toUpperCase();
        titleRow.append(label, badge);
        item.appendChild(titleRow);

        if (check.detail) {
          const detail = document.createElement('p');
          detail.className = 'sta-check-detail';
          detail.textContent = check.detail;
          item.appendChild(detail);
        }

        if (check.fix) {
          const fix = document.createElement('p');
          fix.className = 'sta-check-fix';
          fix.textContent = check.fix;
          item.appendChild(fix);
        }

        selfTestResults.appendChild(item);
      });
    }

    async function runSelfTest() {
      if (!selfTestResults || !runSelfTestBtn) {
        return;
      }
      runSelfTestBtn.disabled = true;
      selfTestResults.innerHTML = '';
      const loading = document.createElement('p');
      loading.className = 'sta-selftest-empty';
      loading.textContent = previewRoot.dataset.msgRunning || 'Checking your live site...';
      selfTestResults.appendChild(loading);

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
        selfTestResults.innerHTML = '';
        const errBox = document.createElement('div');
        errBox.className = 'sta-check-item sta-check-item--fail';
        errBox.textContent = err instanceof Error ? err.message : 'Self-test failed.';
        selfTestResults.appendChild(errBox);
      } finally {
        runSelfTestBtn.disabled = false;
      }
    }

    runSelfTestBtn?.addEventListener('click', runSelfTest);
    topbarCheckBtn?.addEventListener('click', () => {
      activateTab('selftest');
      previewRoot.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      runSelfTest();
    });

    // Export / Import JSON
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

    document.querySelectorAll('[data-copy-target]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const targetId = btn.getAttribute('data-copy-target');
        const source = targetId ? document.getElementById(targetId) : null;
        if (!source) {
          return;
        }
        const text = source.textContent || '';
        const defaultLabel = previewRoot.dataset.labelCopy || 'Copy';
        const copiedLabel = previewRoot.dataset.labelCopied || 'Copied!';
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
