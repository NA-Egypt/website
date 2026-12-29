/**
 * Dashboard side menu: marks the page people are on, opens the section it is
 * in, and lets the icons of the collapsed menu open their section.
 */
const pathOf = (href) => new URL(href, 'http://menu.local').pathname.replace(/\/+$/, '') || '/';

/**
 * The one menu link to highlight. An exact match wins; otherwise the closest
 * parent, so /group/5 highlights Groups. Returns -1 when none fits.
 *
 * @param {string[]} hrefs
 * @param {string} current
 */
export function currentLinkIndex(hrefs, current) {
    const page = pathOf(current);
    let best = -1;
    let bestLength = 0;
    hrefs.forEach((href, index) => {
        const path = pathOf(href);
        if ((page === path || page.startsWith(`${path}/`)) && path.length > bestLength) {
            best = index;
            bestLength = path.length;
        }
    });
    return best;
}

function highlightCurrentPage(sidebar) {
    // Section headers ("#menuX") and links that leave the dashboard are not pages of this menu.
    const links = [...sidebar.querySelectorAll('#menu a[href]:not([data-bs-toggle]):not([target="_blank"])')];
    const link = links[currentLinkIndex(links.map((a) => a.href), window.location.href)];
    if (!link) return;

    link.setAttribute('aria-current', 'page');
    link.closest('li').classList.add('mm-active');

    const section = link.closest('.collapse');
    if (!section) return;
    section.classList.add('show');
    section.closest('li').classList.add('mm-active-parent');
    sidebar.querySelector(`[aria-controls="${section.id}"]`)?.setAttribute('aria-expanded', 'true');
}

function closeOtherSections(sidebar) {
    sidebar.addEventListener('show.bs.collapse', (event) => {
        sidebar.querySelectorAll('.collapse.show').forEach((other) => {
            if (other !== event.target) window.bootstrap.Collapse.getOrCreateInstance(other, { toggle: false }).hide();
        });
    });
}

function openSectionsFromCollapsedMenu(sidebar) {
    // Bootstrap toggles sections from a capturing listener on document; only window runs earlier.
    window.addEventListener('click', (event) => {
        const header = event.target.closest?.('[data-bs-toggle="collapse"]');
        if (!header || !sidebar.contains(header) || !document.body.classList.contains('sidebar-collapsed')) return;

        // Widen it for this page only: the next page is collapsed again, as they chose.
        window.toggleSidebarMenu(false, { remember: false });

        // The section of the current page is already open, just hidden. Do not let the click close it.
        if (document.getElementById(header.getAttribute('aria-controls')).classList.contains('show')) {
            event.preventDefault();
            event.stopPropagation();
        }
    }, true);
}

function closeDrawerOnNavigation(sidebar) {
    sidebar.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (link && !link.hasAttribute('data-bs-toggle') && window.innerWidth <= 1025) window.toggleSidebarMenu(false);
    });
}

if (typeof document !== 'undefined') {
    const start = () => {
        const sidebar = document.querySelector('.sidebar-wrapper');
        if (!sidebar) return;
        highlightCurrentPage(sidebar);
        closeOtherSections(sidebar);
        openSectionsFromCollapsedMenu(sidebar);
        closeDrawerOnNavigation(sidebar);
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
}
