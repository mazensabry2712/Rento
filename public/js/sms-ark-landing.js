(() => {
    const menuButton = document.querySelector('[data-menu-toggle]');
    const navigation = document.querySelector('[data-navigation]');

    const closeMenu = () => {
        navigation?.classList.remove('is-open');
        menuButton?.setAttribute('aria-expanded', 'false');
        menuButton?.setAttribute('aria-label', 'فتح القائمة');
    };

    menuButton?.addEventListener('click', () => {
        const isOpen = navigation?.classList.toggle('is-open') ?? false;
        menuButton.setAttribute('aria-expanded', String(isOpen));
        menuButton.setAttribute('aria-label', isOpen ? 'إغلاق القائمة' : 'فتح القائمة');
    });

    navigation?.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', closeMenu);
    });

    const tabs = document.querySelectorAll('[data-tab]');
    const panels = document.querySelectorAll('[data-panel]');

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const selected = tab.getAttribute('data-tab');
            tabs.forEach((item) => {
                const active = item === tab;
                item.classList.toggle('is-active', active);
                item.setAttribute('aria-pressed', String(active));
            });
            panels.forEach((panel) => {
                const active = panel.getAttribute('data-panel') === selected;
                panel.classList.toggle('is-active', active);
                panel.hidden = !active;
            });
        });
    });

    const sections = document.querySelectorAll('main section[id]');
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                const activeLink = document.querySelector('.nav-link[href="#' + entry.target.id + '"]');
                document.querySelectorAll('.nav-link').forEach((link) => link.classList.toggle('active', link === activeLink));
            });
        }, { rootMargin: '-35% 0px -55% 0px' });
        sections.forEach((section) => observer.observe(section));
    }
})();