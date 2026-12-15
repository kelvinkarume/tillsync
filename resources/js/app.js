import './bootstrap';
import { createApp } from 'vue';
import { createPinia } from 'pinia';
import Dashboard from './components/Dashboard.vue';

const root = document.getElementById('app');

createApp(Dashboard, {
    businessId: root.dataset.businessId,
    businessName: root.dataset.businessName,
    businessCurrency: root.dataset.businessCurrency,
    businessTimezone: root.dataset.businessTimezone,
    userName: root.dataset.userName,
    userRole: root.dataset.userRole,
    csrfToken: root.dataset.csrfToken,
}).use(createPinia()).mount(root);
