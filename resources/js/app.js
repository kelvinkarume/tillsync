import './bootstrap';
import { createApp } from 'vue';
import { createPinia } from 'pinia';
import Dashboard from './components/Dashboard.vue';

const root = document.getElementById('app');

createApp(Dashboard, {
    businessName: root.dataset.businessName,
    userName: root.dataset.userName,
    userRole: root.dataset.userRole,
    csrfToken: root.dataset.csrfToken,
}).use(createPinia()).mount(root);
