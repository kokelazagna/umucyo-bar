// Frontend entry point (F0). Vanilla JavaScript only (P-011, P-072); no framework.
import { initTheme, setTheme } from './ui/theme';
import { initDialogs, initOnceForms } from './ui/dialog';
import { initNav } from './ui/nav';
import { initDropdowns } from './ui/dropdown';
import { initTabs } from './ui/tabs';
import { initToasts, toast } from './ui/toast';
import { initControls } from './ui/controls';
import { initApiForms } from './ui/api-form';
import { initAccount } from './ui/account';
import { initOffline } from './offline';
import { api, ApiError } from './api';

function init() {
    initTheme();
    initNav();
    initDialogs();
    initOnceForms();
    initDropdowns();
    initTabs();
    initToasts();
    initControls();
    initApiForms();
    initAccount();
    initOffline();
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
else init();

// Small public surface for page scripts (F1+).
window.ub = Object.freeze({ toast, setTheme, api, ApiError });
