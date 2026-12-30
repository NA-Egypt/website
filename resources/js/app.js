import $ from 'jquery';
import * as bootstrap from 'bootstrap';
window.bootstrap = bootstrap;
import Swal from 'sweetalert2';
window.Swal = Swal;

// Global jQuery
if (typeof window !== 'undefined') {
    window.jQuery = window.$ = $;
}
import select2 from 'select2';
select2(window, $);
import './form-select2.js';
import './frontend.js';
import './notify.js';
import './confirm.js';
import './form-help.js';
import './remember-filters.js';
import './quick-search.js';
import './sidebar.js';
import './notifications.js';
import "select2/dist/css/select2.css";

import { initWebVitals } from './web-vitals.js';
initWebVitals();

// Axios setup
window.axios = {
    defaults: {
        headers: {
            common: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        }
    }
};

// Load legacy plugins (Admin pages only)
const loadPlugins = async () => {
    if (!document.querySelector('.wrapper, .has-sidebar, .sidebar, #sidebar-wrapper, .minimal-theme')) {
        return;
    }
    try {
        // DataTables is only used by the admin tables that custom.js sets up.
        await import('datatables.net-bs5');
        if ($.fn.dataTable) {
            $.fn.dataTable.ext.errMode = 'none';
            if (window.dataTablesLanguage) {
                $.extend(true, $.fn.dataTable.defaults, { language: window.dataTablesLanguage });
            }
        }
        await import('./plugin/jquery-jvectormap-2.0.2.min');
        await import('./plugin/jquery-jvectormap-world-mill-en');
        await import('./plugin/jquery.peity.min');
        await import('./plugin/pace.min');
        await import('./plugin/simplebar.min');
        await import('./plugin/index');
        await import('./plugin/custom');
    } catch (err) {
        console.error("Failed to load plugins", err);
    }
};

loadPlugins();

import.meta.glob([
    '../images/**'
]);

// Vue islands: only download Vue on pages that use it.
const mountVueApps = () => {
    if (!document.querySelector('[data-vue-app]')) {
        return;
    }
    import('./vue-islands.js')
        .then(({ mountVueApps }) => mountVueApps())
        .catch((err) => console.error('Failed to load Vue components', err));
};

// A public form puts back unsent answers first, so its lists open with them.
const start = async () => {
    if (document.getElementById('public-submission-form')) {
        await import('./public-form.js').catch((err) => console.error('Failed to load the form script', err));
    }
    if (document.getElementById('form-builder')) {
        import('./form-builder.js').catch((err) => console.error('Failed to load the form builder', err));
    }
    mountVueApps();
};

if (document.readyState === 'loading') {
    document.addEventListener("DOMContentLoaded", start);
} else {
    start();
}
document.addEventListener("livewire:navigated", mountVueApps);
