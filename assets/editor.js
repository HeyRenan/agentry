(() => {
  const cfg = window.siteToAgentsEditor || null;
  const pluginsApi = window.wp?.plugins;
  const editorApi = window.wp?.editor?.PluginDocumentSettingPanel
    ? window.wp.editor
    : window.wp?.editPost;
  const el = window.wp?.element?.createElement;
  const components = window.wp?.components;
  const dataApi = window.wp?.data;

  if (
    !cfg ||
    !pluginsApi?.registerPlugin ||
    !editorApi?.PluginDocumentSettingPanel ||
    !el ||
    !components?.ToggleControl ||
    !dataApi?.useSelect ||
    !dataApi?.useDispatch
  ) {
    return;
  }

  const { Fragment, useState } = window.wp.element;
  const { registerPlugin } = pluginsApi;
  const { PluginDocumentSettingPanel } = editorApi;
  const { ToggleControl } = components;
  const { useSelect, useDispatch } = dataApi;

  const brandIcon = el(
    'svg',
    {
      viewBox: '0 0 256 256',
      width: 18,
      height: 18,
      'aria-hidden': 'true',
      focusable: 'false',
    },
    el('rect', { x: 2, y: 2, width: 252, height: 252, rx: 54, fill: '#09090B' }),
    el('path', {
      d: 'M44 180V76h26l30 52 30-52h26v104h-24v-62l-26 44h-12l-26-44v62H44z',
      fill: '#FAFAFA',
    }),
    el('path', {
      d: 'M170 84h24l18 44-18 44h-24l18-44-18-44z',
      fill: '#3B82F6',
    })
  );

  function buildMdUrl(permalink) {
    if (!permalink) {
      return cfg.mdUrl || '';
    }
    if (!cfg.suffixEnabled) {
      const sep = permalink.includes('?') ? '&' : '?';
      return `${permalink}${sep}format=md`;
    }
    try {
      const parsed = new URL(permalink);
      if (parsed.search) {
        parsed.searchParams.set('format', 'md');
        return parsed.toString();
      }
      const trimmed = parsed.pathname.replace(/\/+$/, '');
      parsed.pathname = trimmed === '' ? '/index.md' : `${trimmed}.md`;
      return parsed.toString();
    } catch (_) {
      return cfg.mdUrl || '';
    }
  }

  function estimateTokens(rawContent) {
    if (typeof rawContent !== 'string' || rawContent.trim() === '') {
      return Number(cfg.tokens || 0);
    }
    const stripped = rawContent
      .replace(/<!--[\s\S]*?-->/g, ' ')
      .replace(/<[^>]+>/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();
    if (!stripped) {
      return Number(cfg.tokens || 0);
    }
    return Math.max(1, Math.ceil(stripped.length / 4));
  }

  function SiteToAgentsDocumentPanel() {
    const [copied, setCopied] = useState(false);

    const postState = useSelect((select) => {
      const editor = select('core/editor');
      return {
        status: editor.getEditedPostAttribute('status') || 'draft',
        password: editor.getEditedPostAttribute('password') || '',
        meta: editor.getEditedPostAttribute('meta') || {},
        permalink: editor.getPermalink() || '',
        content: editor.getEditedPostContent() || '',
      };
    }, []);

    const { editPost } = useDispatch('core/editor');
    const labels = cfg.labels || {};
    const excluded = postState.meta._sta_exclude === '1';
    const hasPassword = Boolean(postState.password);
    const isPublished = postState.status === 'publish';

    let statusTone = 'muted';
    let statusText = labels.statusDraft || 'Not published';
    if (!cfg.markdownEnabled) {
      statusText = labels.statusDisabled || 'Markdown disabled';
    } else if (excluded) {
      statusText = labels.statusExcluded || 'Excluded by post';
    } else if (hasPassword) {
      statusTone = 'warn';
      statusText = labels.statusProtected || 'Excluded (password)';
    } else if (cfg.seoNoindex) {
      statusTone = 'warn';
      statusText = labels.statusNoindex || 'Excluded (SEO noindex)';
    } else if (isPublished) {
      statusTone = 'active';
      statusText = labels.statusExposed || 'Exposed as Markdown';
    }

    const tokens = estimateTokens(postState.content);
    const mdUrl = isPublished && !excluded && !hasPassword && !cfg.seoNoindex && cfg.markdownEnabled
      ? buildMdUrl(postState.permalink)
      : '';

    const handleCopy = async () => {
      if (!mdUrl) {
        return;
      }
      try {
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
          await navigator.clipboard.writeText(mdUrl);
        }
        setCopied(true);
        window.setTimeout(() => setCopied(false), 1600);
      } catch (_) {}
    };

    return el(
      PluginDocumentSettingPanel,
      {
        name: 'site-to-agents-panel',
        title: labels.panelTitle || 'Site to Agents',
        icon: brandIcon,
        className: 'sta-editor-panel',
      },
      el(
        Fragment,
        null,
        el(
          'div',
          { className: 'sta-editor-status' },
          el(
            'span',
            { className: 'sta-editor-status__state' },
            el('span', { className: `sta-editor-dot is-${statusTone}`, 'aria-hidden': 'true' }),
            el('span', null, statusText)
          ),
          tokens > 0 &&
            el(
              'span',
              { className: 'sta-editor-tokens' },
              `~${tokens} ${labels.tokensSuffix || 'tokens'}`
            )
        ),
        el(ToggleControl, {
          label: labels.toggleLabel || 'Exclude from Markdown & /llms.txt',
          help: labels.toggleHelp || 'Hide this entry from AI endpoints and the site index.',
          checked: excluded,
          __nextHasNoMarginBottom: true,
          onChange: (next) => {
            editPost({
              meta: {
                ...postState.meta,
                _sta_exclude: next ? '1' : '',
              },
            });
          },
        }),
        mdUrl &&
          el(
            'div',
            { className: 'sta-editor-actions' },
            el(
              'a',
              {
                className: 'sta-editor-btn',
                href: mdUrl,
                target: '_blank',
                rel: 'noopener noreferrer',
              },
              labels.viewMarkdown || 'View Markdown'
            ),
            el(
              'button',
              {
                type: 'button',
                className: `sta-editor-btn${copied ? ' is-copied' : ''}`,
                onClick: handleCopy,
              },
              copied ? labels.copied || 'Copied' : labels.copyUrl || 'Copy .md URL'
            )
          )
      )
    );
  }

  registerPlugin('site-to-agents', {
    render: SiteToAgentsDocumentPanel,
  });
})();
