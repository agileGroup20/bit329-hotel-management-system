(() => {
    const dateTarget = document.getElementById('today-date');
    if (dateTarget) {
        dateTarget.textContent = new Intl.DateTimeFormat(undefined, {
            weekday: 'short', month: 'short', day: 'numeric', year: 'numeric'
        }).format(new Date());
    }

    const menuButton = document.querySelector('.menu-toggle');
    const sidebar = document.getElementById('sidebar');
    if (!menuButton || !sidebar) return;

    const setMenuOpen = (open) => {
        sidebar.classList.toggle('is-open', open);
        menuButton.setAttribute('aria-expanded', String(open));
        menuButton.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
    };

    menuButton.addEventListener('click', () => {
        setMenuOpen(menuButton.getAttribute('aria-expanded') !== 'true');
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') setMenuOpen(false);
    });

    document.addEventListener('click', (event) => {
        if (window.innerWidth <= 680 && sidebar.classList.contains('is-open')
            && !sidebar.contains(event.target) && !menuButton.contains(event.target)) {
            setMenuOpen(false);
        }
    });
})();
