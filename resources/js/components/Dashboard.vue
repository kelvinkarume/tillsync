<script setup>
import axios from 'axios';
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps({
    businessId: { type: [Number, String], required: true },
    businessName: { type: String, required: true },
    userName: { type: String, required: true },
    userRole: { type: String, required: true },
    csrfToken: { type: String, required: true },
});

const active = ref('Overview');
const range = ref('Today');
const dashboard = ref(null);
const loading = ref(false);
const errorMessage = ref('');
const todayLabel = new Intl.DateTimeFormat('en-KE', {
    weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
}).format(new Date()).toUpperCase();
const year = new Date().getFullYear();
const period = computed(() => range.value === 'This week' ? 'week' : 'today');
const summary = computed(() => dashboard.value?.summary ?? {
    received_total: 0, transaction_count: 0, matched_count: 0,
    attention_count: 0, reconciliation_rate: 0, cash_total: 0, cash_count: 0,
});
const transactions = computed(() => dashboard.value?.recent_transactions ?? []);
const channels = computed(() => dashboard.value?.channels ?? []);
const activity = computed(() => dashboard.value?.activity ?? []);
const currency = computed(() => dashboard.value?.currency ?? 'KES');
const nav = [
    { label: 'Overview', icon: 'O' }, { label: 'Transactions', icon: '↔' },
    { label: 'Sales', icon: 'S' }, { label: 'Reconciliation', icon: '↳' },
    { label: 'Cash & expenses', icon: 'C' }, { label: 'Reports', icon: 'R' },
];

const money = value => new Intl.NumberFormat('en-KE', {
    style: 'currency', currency: currency.value, maximumFractionDigits: 0,
}).format(Number(value || 0));

const percent = value => `${Number(value || 0).toFixed(1)}%`;

const initials = name => String(name || 'Customer')
    .split(/\s+/).filter(Boolean).slice(0, 2).map(part => part[0]).join('').toUpperCase();

const shortCode = code => {
    if (!code) return 'Manual entry';
    return code.length > 7 ? `${code.slice(0, 4)}••••${code.slice(-2)}` : code;
};

const time = value => new Intl.DateTimeFormat('en-KE', {
    hour: 'numeric', minute: '2-digit', timeZone: 'Africa/Nairobi',
}).format(new Date(value));

const statusTone = status => ({ matched: 'green', unmatched: 'amber', review: 'blue', duplicate: 'red' }[status] || 'blue');
const statusLabel = status => ({ matched: 'Matched', unmatched: 'Unmatched', review: 'Review', duplicate: 'Duplicate' }[status] || status);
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
            params: { period: period.value },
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

onMounted(loadDashboard);
watch(period, loadDashboard);
</script>

<template>
    <div class="shell">
        <aside class="sidebar">
            <a class="brand" href="#"><span class="brand-mark">t</span><span>TillSync<span class="brand-dot">.</span><small>FINANCIAL CLARITY</small></span></a>
            <div class="workspace-label">WORKSPACE</div>
            <button class="business-switch"><span class="business-icon">{{ businessName.slice(0, 1).toUpperCase() }}</span><span class="business-name">{{ businessName }}<small>Business account</small></span><span class="chevron">v</span></button>
            <div class="nav-label">MENU</div>
            <nav>
                <button v-for="item in nav" :key="item.label" :class="['nav-item', { selected: active === item.label }]" @click="active = item.label">
                    <span class="nav-icon">{{ item.icon }}</span>{{ item.label }}
                    <span v-if="item.label === 'Transactions' && summary.transaction_count" class="nav-count">{{ summary.transaction_count }}</span>
                    <span v-if="item.label === 'Reconciliation' && summary.attention_count" class="nav-count">{{ summary.attention_count }}</span>
                </button>
            </nav>
            <div class="nav-label manage-label">MANAGE</div>
            <nav>
                <button class="nav-item"><span class="nav-icon">P</span>Payment channels</button>
                <button class="nav-item"><span class="nav-icon">T</span>Team members</button>
                <button class="nav-item"><span class="nav-icon">*</span>Settings</button>
            </nav>
            <div class="sidebar-bottom">
                <div class="help-card"><span class="help-icon">?</span><strong>Need a hand?</strong><p>Our team is here to help you get the most out of TillSync.</p><a href="#">Visit help centre <span>↗</span></a></div>
                <form class="profile-form" method="post" action="/logout">
                    <input type="hidden" name="_token" :value="csrfToken">
                    <button class="profile" type="submit"><span class="avatar profile-avatar">{{ initials(userName) }}</span><span class="profile-name">{{ userName }}<small>{{ userRole }}</small></span><span class="chevron">↪</span></button>
                </form>
            </div>
        </aside>

        <main class="main">
            <header class="topbar">
                <div class="crumb">{{ businessName }} <span>/</span> <strong>{{ active }}</strong></div>
                <div class="top-actions"><div class="sync-status"><i></i> Workspace data</div><span class="top-divider"></span><span class="avatar top-avatar">{{ initials(userName) }}</span></div>
            </header>
            <div class="content">
                <section class="welcome-row">
                    <div><div class="eyebrow">{{ todayLabel }} <span class="sun">*</span></div><h1>Good morning, {{ userName.split(' ')[0] }} <span>*</span></h1><p>Here's what's happening with your business today.</p></div>
                    <button class="outline-button" @click="range = range === 'Today' ? 'This week' : 'Today'"><span>#</span> {{ range }} <span class="chevron">v</span></button>
                </section>

                <div v-if="errorMessage" class="dashboard-error" role="alert"><span>{{ errorMessage }}</span><button @click="loadDashboard">Retry</button></div>

                <section class="metric-grid" :aria-busy="loading">
                    <article class="metric-card"><div class="metric-top"><span>Money received</span><span class="metric-icon mint">v</span></div><div class="metric-value">{{ money(summary.received_total) }}</div><div class="metric-foot"><span>{{ range === 'Today' ? 'Today' : 'This week' }}</span><span>recorded payments</span></div></article>
                    <article class="metric-card"><div class="metric-top"><span>Transactions</span><span class="metric-icon lilac">&harr;</span></div><div class="metric-value">{{ summary.transaction_count }}</div><div class="metric-foot"><span>{{ range === 'Today' ? 'Today' : 'This week' }}</span><span>payment records</span></div></article>
                    <article class="metric-card"><div class="metric-top"><span>Reconciled</span><span class="metric-icon green">&#10003;</span></div><div class="metric-value">{{ percent(summary.reconciliation_rate) }}</div><div class="reconcile-track"><span :style="{ width: `${summary.reconciliation_rate}%` }"></span></div><div class="metric-foot"><span>{{ summary.matched_count }} of {{ summary.transaction_count }} matched</span><span class="foot-right">{{ summary.attention_count }} to review</span></div></article>
                    <article class="metric-card"><div class="metric-top"><span>Cash collected</span><span class="metric-icon peach">$</span></div><div class="metric-value">{{ money(summary.cash_total) }}</div><div class="metric-foot"><span>{{ summary.cash_count }} cash payments</span><span class="cash-pill">{{ range }}</span></div></article>
                </section>

                <section class="middle-grid">
                    <article class="panel chart-panel">
                        <div class="panel-heading"><div><h2>Money in</h2><p>Payment activity {{ range === 'Today' ? 'throughout the day' : 'this week' }}</p></div><span class="small-select">{{ range }}</span></div>
                        <div class="chart-summary"><strong>{{ money(summary.received_total) }}</strong><span class="summary-vs">{{ range === 'Today' ? 'today' : 'this week' }}</span></div>
                        <div class="chart-wrap"><div class="chart-y"><span>High</span><span>75%</span><span>50%</span><span>25%</span><span>0</span></div><div class="chart"><div class="grid-lines"><i></i><i></i><i></i><i></i><i></i></div><svg viewBox="0 0 700 175" preserveAspectRatio="none"><defs><linearGradient id="fill" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#15977c" stop-opacity=".16"/><stop offset="1" stop-color="#15977c" stop-opacity="0"/></linearGradient></defs><path class="chart-area" :d="chartArea"/><path class="chart-stroke" :d="chartPath"/></svg><div class="chart-x"><span v-for="(point, index) in chartLabels" :key="`${point.label}-${index}`">{{ point.label }}</span></div></div></div>
                    </article>

                    <article class="panel channels-panel">
                        <div class="panel-heading"><div><h2>Payment channels</h2><p>How customers paid {{ range.toLowerCase() }}</p></div></div>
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
                <footer>© {{ year }} TillSync <span>·</span> Made for Kenyan businesses <span class="footer-right">Need help? <a href="#">Talk to our team</a></span></footer>
            </div>
        </main>
    </div>
</template>
