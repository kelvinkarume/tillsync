<script setup>
import axios from 'axios';
import { computed, defineAsyncComponent, defineComponent, h, onMounted, onUnmounted, provide, ref, watch } from 'vue';

const PageChunkLoading = defineComponent({
    setup: () => () => h('section', { class: 'module-page-load-state', role: 'status' }, 'Loading section…'),
});
const PageChunkError = defineComponent({
    setup: () => () => h('section', { class: 'module-page-load-state module-page-load-error', role: 'alert' }, 'This section could not load. Refresh the page to try again.'),
});
const asyncPage = loader => defineAsyncComponent({
    loader,
    loadingComponent: PageChunkLoading,
    errorComponent: PageChunkError,
    delay: 0,
    timeout: 15000,
    onError(error, retry, fail, attempts) {
        if (attempts < 3) retry();
        else fail();
    },
});
const SalesPage = asyncPage(() => import('./SalesPage.vue'));
const TransactionsPage = asyncPage(() => import('./TransactionsPage.vue'));
const ReconciliationPage = asyncPage(() => import('./ReconciliationPage.vue'));
const ExpensesPage = asyncPage(() => import('./ExpensesPage.vue'));
const DailyClosingPage = asyncPage(() => import('./DailyClosingPage.vue'));
const ReportsPage = asyncPage(() => import('./ReportsPage.vue'));
const TeamMembersPage = asyncPage(() => import('./TeamMembersPage.vue'));
const NotificationsPage = asyncPage(() => import('./NotificationsPage.vue'));
const BillingPage = asyncPage(() => import('./BillingPage.vue'));
const ModuleDataCharts = defineAsyncComponent(() => import('./ModuleDataCharts.vue'));

const props = defineProps({
    businessId: { type: [Number, String], required: true },
    businessName: { type: String, required: true },
    businessCurrency: { type: String, required: true },
    businessTimezone: { type: String, required: true },
    userName: { type: String, required: true },
    userRole: { type: String, required: true },
    csrfToken: { type: String, required: true },
});

const active = ref('Overview');
const mobileMenuOpen = ref(false);
const dateFilter = ref('day');
provide('dateFilter', dateFilter);
const dashboard = ref(null);
const loading = ref(false);
const errorMessage = ref('');
const paymentChannels = ref([]);
const channelsLoading = ref(false);
const channelSaving = ref(false);
const channelError = ref('');
const channelSuccess = ref('');
const settings = ref({ phone: '', email: '', currency: props.businessCurrency, timezone: props.businessTimezone });
const availableCurrencies = ref([]);
const settingsLoading = ref(false);
const settingsSaving = ref(false);
const settingsError = ref('');
const settingsSuccess = ref('');
const channelForm = ref({ name: '', type: 'mpesa_till', account_reference: '' });
const callbackUrls = ref({});
const selectedCallbackChannel = ref(null);
const registeringCallbacks = ref({});
const notificationCount = ref(0);
const businesses = ref([]);
const businessSwitcherOpen = ref(false);
const businessTimezone = computed(() => settings.value.timezone || dashboard.value?.timezone || props.businessTimezone);
provide('businessTimezone', businessTimezone);
const timezoneOptions = [...new Set(['UTC', props.businessTimezone, ...(Intl.supportedValuesOf?.('timeZone') || [])])];
const todayLabel = computed(() => new Intl.DateTimeFormat('en-KE', {
    weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: businessTimezone.value,
}).format(new Date()).toUpperCase());
const year = computed(() => Number(new Intl.DateTimeFormat('en', { year: 'numeric', timeZone: businessTimezone.value }).format(new Date())));
const rangeLabel = computed(() => ({ day: 'today', month: 'this month', year: 'this year' }[dateFilter.value]));
const summary = computed(() => dashboard.value?.summary ?? {
    received_total: 0, transaction_count: 0, matched_count: 0,
    attention_count: 0, reconciliation_rate: 0, cash_total: 0, cash_count: 0,
});
const transactions = computed(() => dashboard.value?.recent_transactions ?? []);
const channels = computed(() => dashboard.value?.channels ?? []);
const activity = computed(() => dashboard.value?.activity ?? []);
const currency = computed(() => dashboard.value?.currency ?? settings.value.currency ?? props.businessCurrency);
const nav = [
    { label: 'Overview', icon: 'O' }, { label: 'Transactions', icon: '↔' },
    { label: 'Sales', icon: 'S' }, { label: 'Reconciliation', icon: '↳' },
    { label: 'Cash & expenses', icon: 'C' }, { label: 'Daily closing', icon: 'D' }, { label: 'Reports', icon: 'R' },
];
const channelTypeLabels = {
    mpesa_till: 'M-Pesa Till', mpesa_paybill: 'M-Pesa Paybill', bank: 'Bank transfer', cash: 'Cash',
};
const channelTypeChart = computed(() => ['mpesa_till', 'mpesa_paybill', 'bank', 'cash'].map(type => ({ label: channelTypeLabels[type], value: paymentChannels.value.filter(channel => channel.type === type).reduce((total, channel) => total + Number(channel.financial_transactions_count || 0), 0) })).filter(item => item.value));
const channelStateChart = computed(() => [{ label: 'Active', value: paymentChannels.value.filter(channel => channel.is_active).length }, { label: 'Disabled', value: paymentChannels.value.filter(channel => !channel.is_active).length }].filter(item => item.value));
const callbackStatusLabel = status => ({ registered: 'Safaricom connected', awaiting_credentials: 'Admin setup required', failed: 'Setup needs attention', unconfigured: 'Not configured' }[status] || 'Setup pending');

const money = value => new Intl.NumberFormat('en-KE', {
    style: 'currency', currency: currency.value, maximumFractionDigits: 0,
}).format(Number(value || 0));

const percent = value => `${Number(value || 0).toFixed(1)}%`;

async function loadNotificationCount() {
    try {
        const response = await axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/notifications`);
        notificationCount.value = response.data.meta.unread_count;
    } catch {
        notificationCount.value = 0;
    }
}

async function loadBusinesses() {
    try {
        const response = await axios.get('/api/businesses');
        businesses.value = response.data.data;
    } catch {
        businesses.value = [];
    }
}

const initials = name => String(name || 'Customer')
    .split(/\s+/).filter(Boolean).slice(0, 2).map(part => part[0]).join('').toUpperCase();

const shortCode = code => {
    if (!code) return 'Manual entry';
    return code.length > 7 ? `${code.slice(0, 4)}••••${code.slice(-2)}` : code;
};

const time = value => new Intl.DateTimeFormat('en-KE', {
    hour: 'numeric', minute: '2-digit', timeZone: businessTimezone.value,
}).format(new Date(value));

const statusTone = status => ({ matched: 'green', unmatched: 'amber', review: 'blue', duplicate: 'red', voided: 'red' }[status] || 'blue');
const statusLabel = status => ({ matched: 'Matched', unmatched: 'Unmatched', review: 'Review', duplicate: 'Duplicate', voided: 'Voided' }[status] || status);
const channelColor = type => ({
    mpesa_till: '#168b70', mpesa_paybill: '#168b70', cash: '#e8b66e', bank: '#8d83d8', other: '#9aa6a1',
}[type] || '#9aa6a1');

const donutBackground = computed(() => {
    const total = channels.value.reduce((sum, channel) => sum + Number(channel.amount), 0);
    if (!total) return 'conic-gradient(#edf1ef 0 100%)';

    let cursor = 0;
    const stops = channels.value.map(channel => {
        const start = cursor;
        cursor += Number(channel.amount) / total * 100;
        return `${channelColor(channel.type)} ${start}% ${cursor}%`;
    });

    return `conic-gradient(${stops.join(', ')})`;
});

const chartPath = computed(() => {
    if (!activity.value.length) return '';
    const max = Math.max(...activity.value.map(point => Number(point.amount)), 1);
    const lastIndex = Math.max(activity.value.length - 1, 1);
    const points = activity.value.map((point, index) => {
        const x = activity.value.length === 1 ? 350 : index * 700 / lastIndex;
        const y = 155 - (Number(point.amount) / max * 132);
        return [x, y];
    });

    return points.map(([x, y], index) => `${index === 0 ? 'M' : 'L'} ${x} ${y}`).join(' ');
});

const chartArea = computed(() => chartPath.value ? `${chartPath.value} L 700 165 L 0 165 Z` : '');
const chartLabels = computed(() => {
    if (activity.value.length <= 7) return activity.value;
    return Array.from({ length: 7 }, (_, index) => activity.value[Math.round(index * (activity.value.length - 1) / 6)]);
});

async function loadDashboard() {
    loading.value = true;
    errorMessage.value = '';

    try {
        const response = await axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/dashboard`, {
            params: { range: dateFilter.value },
        });
        dashboard.value = response.data.data;
    } catch (error) {
        errorMessage.value = error.response?.status === 401
            ? 'Your session has expired. Sign in again to view this dashboard.'
            : 'We could not load your business activity. Please try again.';
    } finally {
        loading.value = false;
    }
}

async function navigate(label) {
    active.value = label;
    mobileMenuOpen.value = false;
    loadNotificationCount();

    if (label === 'Payment channels') {
        await loadPaymentChannels();
    }

    if (label === 'Settings') {
        await loadSettings();
    }

    if (label === 'Overview') {
        await loadDashboard();
    }
}

async function loadSettings() {
    settingsLoading.value = true;
    settingsError.value = '';
    try {
        const [settingsResponse, currenciesResponse] = await Promise.all([
            axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/settings`),
            axios.get('/api/currencies'),
        ]);
        const data = settingsResponse.data.data;
        settings.value = { phone: data.phone || '', email: data.email || '', currency: data.currency, timezone: data.timezone };
        availableCurrencies.value = currenciesResponse.data.data;
    } catch (error) {
        settingsError.value = error.response?.data?.message || 'We could not load business settings.';
    } finally {
        settingsLoading.value = false;
    }
}

async function saveSettings() {
    settingsSaving.value = true;
    settingsError.value = '';
    settingsSuccess.value = '';
    try {
        const response = await axios.patch(`/api/businesses/${encodeURIComponent(props.businessId)}/settings`, settings.value);
        settings.value = { ...response.data.data, phone: response.data.data.phone || '', email: response.data.data.email || '' };
        if (dashboard.value) dashboard.value.currency = response.data.data.currency;
        settingsSuccess.value = 'Business settings saved and added to the audit log.';
    } catch (error) {
        settingsError.value = error.response?.data?.errors
            ? Object.values(error.response.data.errors).flat().join(' ')
            : error.response?.data?.message || 'We could not save business settings.';
    } finally {
        settingsSaving.value = false;
    }
}

async function loadPaymentChannels() {
    channelsLoading.value = true;
    channelError.value = '';

    try {
        const response = await axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/payment-channels`, { params: { range: dateFilter.value } });
        paymentChannels.value = response.data.data;
    } catch {
        channelError.value = 'We could not load payment channels. Please try again.';
    } finally {
        channelsLoading.value = false;
    }
}

async function createPaymentChannel() {
    channelSaving.value = true;
    channelError.value = '';
    channelSuccess.value = '';

    try {
        const payload = { ...channelForm.value };
        payload.name = payload.name.trim();
        payload.account_reference = payload.account_reference.trim() || null;
        const response = await axios.post(`/api/businesses/${encodeURIComponent(props.businessId)}/payment-channels`, payload);
        paymentChannels.value.push(response.data.data);
        channelForm.value = { name: '', type: 'mpesa_till', account_reference: '' };
        const registrationStatus = response.data.data.daraja_callback_status;
        channelSuccess.value = registrationStatus === 'registered'
            ? 'Payment channel added and Safaricom callbacks registered.'
            : registrationStatus === 'awaiting_credentials'
                ? 'Payment channel added. A TillSync administrator must configure Daraja credentials to connect callbacks.'
                : registrationStatus === 'failed'
                    ? 'Payment channel added, but Safaricom callback registration needs attention. Review the channel status below.'
                    : 'Payment channel added.';
    } catch (error) {
        channelError.value = error.response?.data?.errors
            ? Object.values(error.response.data.errors).flat().join(' ')
            : error.response?.data?.message || 'We could not save this payment channel.';
    } finally {
        channelSaving.value = false;
    }
}

async function togglePaymentChannel(channel) {
    channelError.value = '';
    channelSuccess.value = '';

    try {
        const response = await axios.patch(
            `/api/businesses/${encodeURIComponent(props.businessId)}/payment-channels/${channel.id}`,
            { is_active: !channel.is_active },
        );
        Object.assign(channel, response.data.data);
        channelSuccess.value = channel.is_active ? 'Payment channel enabled.' : 'Payment channel disabled.';
    } catch (error) {
        channelError.value = error.response?.data?.message || 'We could not update this payment channel.';
    }
}

async function showDarajaUrls(channel) {
    if (selectedCallbackChannel.value === channel.id) {
        selectedCallbackChannel.value = null;
        return;
    }

    selectedCallbackChannel.value = channel.id;
    if (callbackUrls.value[channel.id]) return;

    channelError.value = '';
    try {
        const response = await axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/payment-channels/${channel.id}/daraja-callback-urls`);
        callbackUrls.value[channel.id] = response.data.data;
    } catch (error) {
        selectedCallbackChannel.value = null;
        channelError.value = error.response?.data?.message || 'Could not create callback URLs for this channel.';
    }
}

async function registerDarajaCallbacks(channel) {
    channelError.value = '';
    channelSuccess.value = '';
    registeringCallbacks.value[channel.id] = true;
    try {
        const response = await axios.post(`/api/businesses/${encodeURIComponent(props.businessId)}/payment-channels/${channel.id}/register-daraja-callbacks`);
        Object.assign(channel, response.data.data);
        channelSuccess.value = response.data.message;
    } catch (error) {
        channelError.value = error.response?.data?.message || 'We could not register callbacks with Safaricom.';
    } finally {
        registeringCallbacks.value[channel.id] = false;
    }
}

async function copyCallbackUrl(value) {
    try {
        await navigator.clipboard.writeText(value);
        channelSuccess.value = 'Callback URL copied.';
    } catch {
        channelSuccess.value = 'Select and copy the callback URL from the field.';
    }
}

let dashboardRefreshTimer;
onMounted(() => {
    loadDashboard();
    dashboardRefreshTimer = window.setInterval(() => {
        if (active.value === 'Overview' && document.visibilityState === 'visible') loadDashboard();
    }, 30000);
});
onMounted(loadNotificationCount);
onMounted(loadBusinesses);
onUnmounted(() => window.clearInterval(dashboardRefreshTimer));
watch(dateFilter, () => {
    if (active.value === 'Overview') loadDashboard();
    if (active.value === 'Payment channels') loadPaymentChannels();
});
</script>

<template>
    <div class="shell">
        <button v-if="mobileMenuOpen" class="mobile-nav-backdrop" type="button" aria-label="Close navigation menu" @click="mobileMenuOpen = false"></button>
        <aside :class="['sidebar', { 'mobile-sidebar-open': mobileMenuOpen }]">
            <a class="brand" href="/"><span class="brand-mark">t</span><span>TillSync<span class="brand-dot">.</span><small>FINANCIAL CLARITY</small></span></a>
            <div class="workspace-label">WORKSPACE</div>
            <div class="business-switch-wrap">
                <button class="business-switch" type="button" aria-haspopup="listbox" :aria-expanded="businessSwitcherOpen" @click="businessSwitcherOpen = !businessSwitcherOpen"><span class="business-icon">{{ businessName.slice(0, 1).toUpperCase() }}</span><span class="business-name">{{ businessName }}<small>Business account</small></span><span class="chevron">v</span></button>
                <div v-if="businessSwitcherOpen" class="business-menu" role="listbox" aria-label="Switch business">
                    <div class="business-menu-label">YOUR BUSINESSES</div>
                    <form v-for="business in businesses" :key="business.id" method="post" action="/business/active">
                        <input type="hidden" name="_token" :value="csrfToken"><input type="hidden" name="business_id" :value="business.id">
                        <button type="submit" role="option" :aria-selected="String(business.id) === String(businessId)" :class="['business-menu-item', { current: String(business.id) === String(businessId) }]" :aria-current="String(business.id) === String(businessId) ? 'true' : undefined"><span class="business-menu-icon">{{ business.name.slice(0, 1).toUpperCase() }}</span><span>{{ business.name }}<small>{{ business.role }}</small></span><strong v-if="String(business.id) === String(businessId)">✓</strong></button>
                    </form>
                    <div v-if="!businesses.length" class="business-menu-empty">No other businesses are available.</div>
                </div>
            </div>
            <div class="nav-label">MENU</div>
            <nav>
                <button v-for="item in nav" :key="item.label" :class="['nav-item', { selected: active === item.label }]" @click="navigate(item.label)">
                    {{ item.label }}
                    <span v-if="item.label === 'Transactions' && summary.transaction_count" class="nav-count">{{ summary.transaction_count }}</span>
                    <span v-if="item.label === 'Reconciliation' && summary.attention_count" class="nav-count">{{ summary.attention_count }}</span>
                </button>
            </nav>
            <div class="nav-label manage-label">MANAGE</div>
            <nav>
                <button class="nav-item" :class="{ selected: active === 'Payment channels' }" @click="navigate('Payment channels')">Payment channels</button>
                <button class="nav-item" :class="{ selected: active === 'Team members' }" @click="navigate('Team members')">Team members</button>
                <form class="sidebar-logout-form" method="post" action="/logout">
                    <input type="hidden" name="_token" :value="csrfToken">
                    <button class="nav-item sidebar-logout" type="submit">Logout</button>
                </form>
                <button class="nav-item" :class="{ selected: active === 'Notifications' }" @click="navigate('Notifications')">Notifications<span v-if="notificationCount" class="nav-count">{{ notificationCount }}</span></button>
                <button v-if="userRole === 'owner'" class="nav-item" :class="{ selected: active === 'Subscription & billing' }" @click="navigate('Subscription & billing')">Subscription & billing</button>
                <button v-if="['owner', 'manager'].includes(userRole)" class="nav-item" :class="{ selected: active === 'Settings' }" @click="navigate('Settings')">Settings</button>
            </nav>
            <div class="sidebar-bottom">
                <div class="help-card"><span class="help-icon">?</span><strong>Need a hand?</strong><p>Ask your workspace owner for help with access, or use the settings page to update business contact details.</p></div>
                <form class="profile-form" method="post" action="/logout">
                    <input type="hidden" name="_token" :value="csrfToken">
                    <button class="profile" type="submit"><span class="avatar profile-avatar">{{ initials(userName) }}</span><span class="profile-name">{{ userName }}<small>{{ userRole }}</small></span><span class="chevron">↪</span></button>
                </form>
            </div>
        </aside>

        <main class="main">
            <header class="topbar">
                <button class="mobile-menu-toggle" type="button" :aria-expanded="mobileMenuOpen" :aria-label="mobileMenuOpen ? 'Close navigation menu' : 'Open navigation menu'" @click="mobileMenuOpen = !mobileMenuOpen"><span></span><span></span><span></span></button>
                <div class="crumb"><span class="crumb-business">{{ businessName }}</span> <span>/</span> <strong>{{ active }}</strong></div>
                <label class="date-filter-control"><span>Period</span><select v-model="dateFilter" aria-label="Filter dashboard data by period"><option value="day">Day</option><option value="month">Month</option><option value="year">Year</option></select></label>
                <div class="top-actions"><div class="sync-status"><i></i> Workspace data</div><span class="top-divider"></span><span class="avatar top-avatar">{{ initials(userName) }}</span></div>
            </header>
            <div class="content">
                <template v-if="active === 'Settings'">
                    <section class="welcome-row channel-welcome"><div><div class="eyebrow">BUSINESS SETTINGS</div><h1>Settings</h1><p>Update the contact and regional details used across this workspace.</p></div><button class="outline-button" @click="navigate('Overview')">Back to overview</button></section>
                    <div v-if="settingsError" class="dashboard-error" role="alert"><span>{{ settingsError }}</span><button @click="loadSettings">Retry</button></div>
                    <div v-if="settingsSuccess" class="channel-success" role="status">{{ settingsSuccess }}</div>
                    <section v-if="settingsLoading" class="panel channel-list-state">Loading business settings…</section>
                    <form v-else class="panel business-settings-panel" @submit.prevent="saveSettings">
                        <div class="panel-heading"><div><h2>Business profile</h2><p>{{ businessName }} · Changes are recorded in the activity log.</p></div></div>
                        <div class="business-settings-grid">
                            <label>Contact phone<input v-model="settings.phone" type="tel" maxlength="20" placeholder="e.g. +254 700 000 000"></label>
                            <label>Business email<input v-model="settings.email" type="email" maxlength="255" placeholder="accounts@example.co.ke"></label>
                            <label>Display currency<select v-model="settings.currency" required><option v-for="item in availableCurrencies" :key="item.code" :value="item.code">{{ item.code }} · {{ item.name }}</option></select></label>
                            <label>Business timezone<select v-model="settings.timezone" required><option v-for="zone in timezoneOptions" :key="zone" :value="zone">{{ zone }}</option></select></label>
                        </div>
                        <p class="channel-form-note">Currency can only change before financial activity or an M-Pesa channel is configured. M-Pesa receipts are denominated in KES.</p>
                        <button class="submit-button" type="submit" :disabled="settingsSaving">{{ settingsSaving ? 'Saving…' : 'Save settings' }}</button>
                    </form>
                </template>
                <template v-else-if="active === 'Payment channels'">
                    <section class="welcome-row channel-welcome"><div><div class="eyebrow">BUSINESS SETTINGS</div><h1>Payment channels</h1><p>Manage the ways money reaches your business.</p></div><button class="outline-button" @click="navigate('Overview')">Back to overview</button></section>
                    <div v-if="channelError" class="dashboard-error" role="alert"><span>{{ channelError }}</span><button @click="loadPaymentChannels">Retry</button></div>
                    <div v-if="channelSuccess" class="channel-success" role="status">{{ channelSuccess }}</div>
                            <ModuleDataCharts title="Payment channel activity" description="Transactions from the selected period; all configured channels remain available to manage" :bars="channelTypeChart" :slices="channelStateChart" />
                    <section class="channel-management-grid">
                        <article class="panel channel-form-panel">
                            <div class="panel-heading"><div><h2>Add a payment channel</h2><p>Connect a Till, Paybill, bank, or cash drawer.</p></div></div>
                            <form class="channel-form" @submit.prevent="createPaymentChannel">
                                <label>Channel type<select v-model="channelForm.type" required><option value="mpesa_till">M-Pesa Till</option><option value="mpesa_paybill">M-Pesa Paybill</option><option value="bank">Bank transfer</option><option value="cash">Cash</option></select></label>
                                <label>Display name<input v-model="channelForm.name" maxlength="120" placeholder="e.g. Westlands Till" required></label>
                                <label v-if="channelForm.type !== 'cash'">{{ channelForm.type === 'mpesa_till' ? 'Till number' : channelForm.type === 'mpesa_paybill' ? 'Paybill number' : 'Account reference' }}<input v-model="channelForm.account_reference" maxlength="100" :required="channelForm.type.startsWith('mpesa_')" placeholder="Enter account reference"></label>
                                <p class="channel-form-note">After adding a Till or Paybill, TillSync registers its callback URLs with Safaricom. Confirmed M-Pesa payments then appear in your transaction cards automatically. Daraja credentials stay on the server.</p>
                                <button class="submit-button" type="submit" :disabled="channelSaving">{{ channelSaving ? 'Saving…' : 'Add channel' }}</button>
                            </form>
                        </article>
                        <article class="panel channel-list-panel">
                            <div class="panel-heading"><div><h2>Your channels</h2><p>Disable channels temporarily without losing history.</p></div><span class="channel-count">{{ paymentChannels.length }}</span></div>
                            <div v-if="channelsLoading" class="channel-list-state">Loading payment channels…</div>
                            <div v-else-if="!paymentChannels.length" class="channel-list-state">No channels yet. Add one to start organizing incoming payments.</div>
                            <div v-else class="channel-list">
                                <template v-for="channel in paymentChannels" :key="channel.id">
                                    <div class="channel-row">
                                        <span :class="['channel-type-icon', channel.type]">{{ channel.type.startsWith('mpesa_') ? 'M' : channel.type === 'cash' ? '$' : 'B' }}</span>
                                        <div class="channel-row-info"><strong>{{ channel.name }}</strong><small>{{ channelTypeLabels[channel.type] }}<template v-if="channel.account_reference"> · {{ channel.account_reference }}</template></small><small>{{ channel.financial_transactions_count }} transactions in selected period</small><small v-if="channel.type.startsWith('mpesa_')">Daraja: {{ callbackStatusLabel(channel.daraja_callback_status) }}<template v-if="channel.daraja_callback_error"> · {{ channel.daraja_callback_error }}</template></small></div>
                                        <button v-if="channel.type.startsWith('mpesa_') && ['owner', 'manager'].includes(userRole)" class="channel-callback-button" @click="showDarajaUrls(channel)">{{ selectedCallbackChannel === channel.id ? 'Hide URLs' : 'Callback URLs' }}</button>
                                        <button v-if="channel.type.startsWith('mpesa_') && ['owner', 'manager'].includes(userRole) && channel.daraja_callback_status !== 'registered'" class="channel-callback-button" :disabled="registeringCallbacks[channel.id]" @click="registerDarajaCallbacks(channel)">{{ registeringCallbacks[channel.id] ? 'Connecting…' : 'Retry setup' }}</button>
                                        <span :class="['channel-state', channel.is_active ? 'active' : 'inactive']"><i></i>{{ channel.is_active ? 'Active' : 'Disabled' }}</span>
                                        <button :class="['channel-toggle', { disable: channel.is_active }]" @click="togglePaymentChannel(channel)">{{ channel.is_active ? 'Disable' : 'Enable' }}</button>
                                    </div>
                                    <div v-if="selectedCallbackChannel === channel.id && callbackUrls[channel.id]" class="callback-url-box">
                                        <p>These signed C2B callbacks are submitted to Safaricom for this shortcode. Incoming payments appear after Safaricom confirms callback registration and sends a payment confirmation. Set APP_URL to your public HTTPS domain first, and keep the URLs private.</p>
                                        <label>Validation URL<div><input readonly :value="callbackUrls[channel.id].validation_url"><button @click="copyCallbackUrl(callbackUrls[channel.id].validation_url)">Copy</button></div></label>
                                        <label>Confirmation URL<div><input readonly :value="callbackUrls[channel.id].confirmation_url"><button @click="copyCallbackUrl(callbackUrls[channel.id].confirmation_url)">Copy</button></div></label>
                                    </div>
                                </template>
                            </div>
                        </article>
                    </section>
                    <footer>© {{ year }} TillSync <span>·</span> Made for Kenyan businesses</footer>
                </template>
                <SalesPage
                    v-else-if="active === 'Sales'"
                    :business-id="businessId"
                    :currency="currency"
                    :user-role="userRole"
                />
                <TransactionsPage
                    v-else-if="active === 'Transactions'"
                    :business-id="businessId"
                    :currency="currency"
                    :user-role="userRole"
                    @open-channels="navigate('Payment channels')"
                />
                <ReconciliationPage
                    v-else-if="active === 'Reconciliation'"
                    :business-id="businessId"
                    :currency="currency"
                />
                <ExpensesPage
                    v-else-if="active === 'Cash & expenses'"
                    :business-id="businessId"
                    :currency="currency"
                    :user-role="userRole"
                    @open-channels="navigate('Payment channels')"
                />
                <DailyClosingPage
                    v-else-if="active === 'Daily closing'"
                    :business-id="businessId"
                    :currency="currency"
                />
                <ReportsPage
                    v-else-if="active === 'Reports'"
                    :business-id="businessId"
                    :currency="currency"
                />
                <TeamMembersPage
                    v-else-if="active === 'Team members'"
                    :business-id="businessId"
                    :user-role="userRole"
                />
                <NotificationsPage
                    v-else-if="active === 'Notifications'"
                    :business-id="businessId"
                    @unread-count="notificationCount = $event"
                    @open-reconciliation="navigate('Reconciliation')"
                />
                <BillingPage
                    v-else-if="active === 'Subscription & billing'"
                    :business-id="businessId"
                    :business-name="businessName"
                />
                <template v-else>
                <section class="welcome-row">
                    <div><div class="eyebrow">{{ todayLabel }} <span class="sun">*</span></div><h1>Good morning, {{ userName.split(' ')[0] }} <span>*</span></h1><p>Here's what's happening with your business {{ rangeLabel }}.</p></div>
                </section>

                <div v-if="errorMessage" class="dashboard-error" role="alert"><span>{{ errorMessage }}</span><button @click="loadDashboard">Retry</button></div>

                <section class="metric-grid" :aria-busy="loading">
                    <article class="metric-card"><div class="metric-top"><span>Money received</span></div><div class="metric-value">{{ money(summary.received_total) }}</div><div class="metric-foot"><span>{{ rangeLabel }}</span><span>recorded payments</span></div></article>
                    <article class="metric-card"><div class="metric-top"><span>Transactions</span></div><div class="metric-value">{{ summary.transaction_count }}</div><div class="metric-foot"><span>{{ rangeLabel }}</span><span>payment records</span></div></article>
                    <article class="metric-card"><div class="metric-top"><span>Reconciled</span></div><div class="metric-value">{{ percent(summary.reconciliation_rate) }}</div><div class="reconcile-track"><span :style="{ width: `${summary.reconciliation_rate}%` }"></span></div><div class="metric-foot"><span>{{ summary.matched_count }} of {{ summary.transaction_count }} matched</span><span class="foot-right">{{ summary.attention_count }} to review</span></div></article>
                    <article class="metric-card"><div class="metric-top"><span>Cash collected</span></div><div class="metric-value">{{ money(summary.cash_total) }}</div><div class="metric-foot"><span>{{ summary.cash_count }} cash payments</span><span class="cash-pill">{{ rangeLabel }}</span></div></article>
                </section>

                <section class="middle-grid">
                    <article class="panel chart-panel">
                        <div class="panel-heading"><div><h2>Money in</h2><p>Payment activity for {{ rangeLabel }}</p></div><span class="small-select">{{ dateFilter }}</span></div>
                        <div class="chart-summary"><strong>{{ money(summary.received_total) }}</strong><span class="summary-vs">{{ rangeLabel }}</span></div>
                        <div class="chart-wrap"><div class="chart-y"><span>High</span><span>75%</span><span>50%</span><span>25%</span><span>0</span></div><div class="chart"><div class="grid-lines"><i></i><i></i><i></i><i></i><i></i></div><svg viewBox="0 0 700 175" preserveAspectRatio="none"><defs><linearGradient id="fill" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#15977c" stop-opacity=".16"/><stop offset="1" stop-color="#15977c" stop-opacity="0"/></linearGradient></defs><path class="chart-area" :d="chartArea"/><path class="chart-stroke" :d="chartPath"/></svg><div class="chart-x"><span v-for="(point, index) in chartLabels" :key="`${point.label}-${index}`">{{ point.label }}</span></div></div></div>
                    </article>

                    <article class="panel channels-panel">
                        <div class="panel-heading"><div><h2>Payment channels</h2><p>How customers paid {{ rangeLabel }}</p></div></div>
                        <div class="donut-area"><div class="donut" :style="{ background: donutBackground }"><div class="donut-hole"><strong>{{ summary.transaction_count }}</strong><span>payments</span></div></div><div class="channel-total"><strong>{{ money(summary.received_total) }}</strong><span>total received</span></div></div>
                        <div class="channel-legend"><div v-for="channel in channels" :key="`${channel.type}-${channel.name}`"><i :style="{ background: channelColor(channel.type) }"></i><span>{{ channel.name }}</span><strong>{{ money(channel.amount) }}</strong><small>{{ percent(channel.percentage) }}</small></div><p v-if="!channels.length" class="empty-channels">No payments recorded for this period.</p></div>
                    </article>
                </section>

                <section class="panel transactions-panel">
                    <div class="panel-heading transaction-heading"><div><h2>Recent transactions <span class="live-dot"></span></h2><p>Latest payments and reconciliation status</p></div><button class="text-link" @click="active = 'Transactions'">View transactions <span>→</span></button></div>
                    <div class="table-scroll"><table><thead><tr><th>CUSTOMER</th><th>TRANSACTION CODE</th><th>TIME</th><th>AMOUNT</th><th>STATUS</th><th></th></tr></thead><tbody>
                        <tr v-for="tx in transactions" :key="tx.id"><td><div class="customer"><span class="avatar avatar-1">{{ initials(tx.payer_name) }}</span><span><strong>{{ tx.payer_name }}</strong><small>{{ tx.channel_name }}</small></span></div></td><td class="code">{{ shortCode(tx.transaction_code) }}</td><td class="time-cell">{{ time(tx.occurred_at) }}</td><td class="amount-cell">{{ money(tx.amount) }}</td><td><span :class="['status', statusTone(tx.status)]"><i></i>{{ statusLabel(tx.status) }}</span></td><td><button class="row-more" aria-label="Transaction options">···</button></td></tr>
                        <tr v-if="!loading && !transactions.length"><td colspan="6" class="empty-state">No transactions in this period yet.</td></tr>
                    </tbody></table></div>
                    <div class="table-footer"><span>Showing <strong>{{ transactions.length }}</strong> recent transactions</span><span v-if="loading">Refreshing…</span></div>
                </section>
                <footer>© {{ year }} TillSync <span>·</span> Made for Kenyan businesses</footer>
                </template>
            </div>
        </main>
    </div>
</template>
