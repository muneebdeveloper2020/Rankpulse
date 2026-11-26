/* RankPulse's standalone, Polaris-inspired web components.
 * These use light DOM so native links and form controls keep their browser behavior.
 */
class RpField extends HTMLElement {
    connectedCallback() {
        const control = this.querySelector('input:not([type="hidden"]), select, textarea');
        if (!control) return;

        const sync = () => {
            this.toggleAttribute('data-filled', String(control.value ?? '').trim().length > 0);
            const invalid = this.hasAttribute('data-touched') && !control.checkValidity();
            this.toggleAttribute('data-invalid', invalid);
            if (invalid) control.setAttribute('aria-invalid', 'true');
            else if (control.getAttribute('aria-invalid') === 'true') control.removeAttribute('aria-invalid');
        };

        control.addEventListener('input', sync);
        control.addEventListener('change', sync);
        control.addEventListener('blur', () => {
            this.setAttribute('data-touched', '');
            sync();
        });
        sync();
    }
}

class RpNavigation extends HTMLElement {
    connectedCallback() {
        this.querySelectorAll('a.active').forEach(link => link.setAttribute('aria-current', 'page'));
    }
}

class RpSegmented extends HTMLElement {
    connectedCallback() {
        this.querySelectorAll('button').forEach(button => {
            button.setAttribute('aria-pressed', button.classList.contains('active') ? 'true' : 'false');
        });
    }
}

class RpAppShell extends HTMLElement {
    connectedCallback() {
        const sidebar = this.querySelector('#sidebar');
        const toggle = this.querySelector('.mobile-menu');
        const collapseButton = this.querySelector('.sidebar-collapse');
        const backdrop = this.querySelector('.sidebar-backdrop');
        if (!sidebar || !toggle || !backdrop) return;

        const mobile = window.matchMedia('(max-width: 800px)');
        const storageKey = 'rankpulse.sidebar.collapsed';
        let preferredCollapsed = false;
        try { preferredCollapsed = localStorage.getItem(storageKey) === 'true'; } catch (_) {}
        const setCollapsed = collapsed => {
            const active = collapsed && !mobile.matches;
            sidebar.classList.toggle('collapsed', active);
            collapseButton?.setAttribute('aria-expanded', String(!active));
            collapseButton?.setAttribute('aria-label', active ? 'Expand sidebar' : 'Collapse sidebar');
            if (collapseButton) collapseButton.title = active ? 'Expand sidebar' : 'Collapse sidebar';
        };
        const setOpen = open => {
            sidebar.classList.toggle('open', open && mobile.matches);
            toggle.setAttribute('aria-expanded', String(open && mobile.matches));
            sidebar.inert = mobile.matches && !open;
        };

        toggle.setAttribute('aria-controls', 'sidebar');
        setCollapsed(preferredCollapsed);
        setOpen(false);
        collapseButton?.addEventListener('click', () => {
            preferredCollapsed = !sidebar.classList.contains('collapsed');
            this.querySelector('.workspace-switcher').open = false;
            setCollapsed(preferredCollapsed);
            try { localStorage.setItem(storageKey, String(preferredCollapsed)); } catch (_) {}
        });
        toggle.addEventListener('click', () => {
            const open = !sidebar.classList.contains('open');
            setOpen(open);
            if (open) sidebar.querySelector('a, summary, button')?.focus();
        });
        backdrop.addEventListener('click', () => {
            setOpen(false);
            toggle.focus();
        });
        this.addEventListener('keydown', event => {
            if (event.key === 'Escape' && sidebar.classList.contains('open')) {
                setOpen(false);
                toggle.focus();
            }
        });
        sidebar.querySelectorAll('a').forEach(link => link.addEventListener('click', () => setOpen(false)));
        mobile.addEventListener('change', () => {
            setOpen(false);
            setCollapsed(preferredCollapsed);
        });

        const projectTrigger = this.querySelector('.switcher-add');
        const projectDialog = document.getElementById('project-create-dialog');
        const switcher = this.querySelector('.workspace-switcher');
        if (projectTrigger && projectDialog && switcher) {
            const openProjectDialog = () => {
                switcher.open = false;
                setOpen(false);
                projectDialog.showModal();
                projectDialog.querySelector('#project-modal-name')?.focus();
            };
            projectTrigger.addEventListener('click', openProjectDialog);
            projectDialog.querySelectorAll('[data-dialog-close]').forEach(button => {
                button.addEventListener('click', () => projectDialog.close());
            });
            projectDialog.addEventListener('close', () => {
                (mobile.matches ? toggle : switcher.querySelector('summary'))?.focus();
            });
            if (projectDialog.dataset.openOnErrors === 'true') openProjectDialog();
        }
    }
}

class RpSiteImage extends HTMLElement {
    connectedCallback() {
        const image = this.querySelector('img');
        const domain = this.dataset.domain;
        if (!image || !/^[a-z0-9-]+(?:\.[a-z0-9-]+)+$/.test(domain || '')) return;

        const sources = [];
        if (this.dataset.logoUrl) sources.push({url: this.dataset.logoUrl, type: 'upload'});
        sources.push({url: `https://www.google.com/s2/favicons?domain=${encodeURIComponent(domain)}&sz=128`, type: 'favicon'});
        sources.push({url: `https://${domain}/favicon.ico`, type: 'favicon'});
        sources.push({url: `https://${domain}/apple-touch-icon.png`, type: 'favicon'});

        let nextIndex = 0;
        const nextSource = () => {
            this.removeAttribute('data-loaded');
            if (nextIndex >= sources.length) {
                image.removeAttribute('src');
                return;
            }
            const source = sources[nextIndex++];
            this.dataset.source = source.type;
            image.src = source.url;
        };

        image.addEventListener('load', () => this.setAttribute('data-loaded', ''));
        image.addEventListener('error', nextSource);
        nextSource();
    }
}

customElements.define('rp-field', RpField);
customElements.define('rp-navigation', RpNavigation);
customElements.define('rp-segmented', RpSegmented);
customElements.define('rp-app-shell', RpAppShell);
customElements.define('rp-site-image', RpSiteImage);
