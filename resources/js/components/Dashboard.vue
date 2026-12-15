<script setup>
import { computed, ref } from 'vue';

defineProps({ businessName: { type: String, required: true }, userName: { type: String, required: true }, userRole: { type: String, required: true }, csrfToken: { type: String, required: true } });

const active = ref('Overview');
const range = ref('Today');
const todayLabel = new Intl.DateTimeFormat('en-KE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date()).toUpperCase();
const nav = [
    { label: 'Overview', icon: '▦' }, { label: 'Transactions', icon: '⇄', count: '12' },
    { label: 'Sales', icon: '◫' }, { label: 'Reconciliation', icon: '⤳' },
    { label: 'Cash & expenses', icon: '◷' }, { label: 'Reports', icon: '▤' },
];
const transactions = [
    { initials: 'JM', name: 'James Mwangi', detail: 'M-Pesa · Till 847291', code: 'SHK8••••2Q', time: '10:42 AM', amount: 4250, status: 'Matched', tone: 'green' },
    { initials: 'AW', name: 'Akinyi Wanjiku', detail: 'M-Pesa · Paybill 402100', code: 'SHK7••••9M', time: '10:38 AM', amount: 12800, status: 'Matched', tone: 'green' },
    { initials: 'PK', name: 'Peter Kamau', detail: 'M-Pesa · Till 847291', code: 'SHK6••••4R', time: '10:31 AM', amount: 1850, status: 'Unmatched', tone: 'amber' },
    { initials: 'FO', name: 'Faith Otieno', detail: 'M-Pesa · Till 847291', code: 'SHK5••••1A', time: '10:24 AM', amount: 6500, status: 'Matched', tone: 'green' },
    { initials: 'DK', name: 'David Kipchoge', detail: 'M-Pesa · Paybill 402100', code: 'SHK4••••7T', time: '10:16 AM', amount: 3200, status: 'Review', tone: 'blue' },
];
const total = computed(() => transactions.reduce((sum, tx) => sum + tx.amount, 0));
const money = value => new Intl.NumberFormat('en-KE').format(value);
</script>

<template>
    <div class="shell">
        <aside class="sidebar">
            <a class="brand" href="#"><span class="brand-mark">t</span><span>TillSync<span class="brand-dot">.</span><small>FINANCIAL CLARITY</small></span></a>
            <div class="workspace-label">WORKSPACE</div>
            <button class="business-switch"><span class="business-icon">{{ businessName.slice(0, 1).toUpperCase() }}</span><span class="business-name">{{ businessName }}<small>Business account</small></span><span class="chevron">⌄</span></button>
            <div class="nav-label">MENU</div>
            <nav><button v-for="item in nav" :key="item.label" :class="['nav-item', { selected: active === item.label }]" @click="active = item.label"><span class="nav-icon">{{ item.icon }}</span>{{ item.label }}<span v-if="item.count" class="nav-count">{{ item.count }}</span></button></nav>
            <div class="nav-label manage-label">MANAGE</div>
            <nav><button class="nav-item"><span class="nav-icon">▣</span>Payment channels</button><button class="nav-item"><span class="nav-icon">♙</span>Team members</button><button class="nav-item"><span class="nav-icon">⚙</span>Settings</button></nav>
            <div class="sidebar-bottom"><div class="help-card"><span class="help-icon">?</span><strong>Need a hand?</strong><p>Our team is here to help you get the most out of TillSync.</p><a href="#">Visit help centre <span>↗</span></a></div><form class="profile-form" method="post" action="/logout"><input type="hidden" name="_token" :value="csrfToken"><button class="profile" type="submit"><span class="avatar profile-avatar">{{ userName.split(' ').map(part => part[0]).slice(0, 2).join('').toUpperCase() }}</span><span class="profile-name">{{ userName }}<small>{{ userRole }}</small></span><span class="chevron">↪</span></button></form></div>
        </aside>

        <main class="main">
            <header class="topbar"><div class="crumb">{{ businessName }} <span>/</span> <strong>{{ active }}</strong></div><div class="top-actions"><div class="sync-status"><i></i> Live sync</div><button class="icon-button" aria-label="Notifications">♧<b></b></button><span class="top-divider"></span><span class="avatar top-avatar">{{ userName.split(' ').map(part => part[0]).slice(0, 2).join('').toUpperCase() }}</span></div></header>
            <div class="content">
                <section class="welcome-row"><div><div class="eyebrow">{{ todayLabel }} <span class="sun">☼</span></div><h1>Good morning, {{ userName.split(' ')[0] }} <span>✳</span></h1><p>Here's what's happening with your business today.</p></div><button class="outline-button" @click="range = range === 'Today' ? 'This week' : 'Today'"><span>▦</span> {{ range }} <span class="chevron">⌄</span></button></section>

                <section class="metric-grid">
                    <article class="metric-card"><div class="metric-top"><span>Money received</span><span class="metric-icon mint">↙</span></div><div class="metric-value">KES 284,650</div><div class="metric-foot"><span class="trend">↗ 12.8%</span><span>vs. yesterday</span><svg viewBox="0 0 96 30" class="sparkline mint-line"><path d="M1 25 C10 22 13 24 20 17 S31 21 39 13 49 17 57 10 67 16 76 6 85 10 95 2" /></svg></div></article>
                    <article class="metric-card"><div class="metric-top"><span>Transactions</span><span class="metric-icon lilac">⇄</span></div><div class="metric-value">148</div><div class="metric-foot"><span class="trend">↗ 8.2%</span><span>vs. yesterday</span><svg viewBox="0 0 96 30" class="sparkline lilac-line"><path d="M1 24 C9 17 13 20 21 16 S30 20 39 12 49 18 57 11 68 14 76 8 86 11 95 3" /></svg></div></article>
                    <article class="metric-card"><div class="metric-top"><span>Reconciled</span><span class="metric-icon green">✓</span></div><div class="metric-value">92.4<span class="percent">%</span></div><div class="reconcile-track"><span></span></div><div class="metric-foot"><span>137 of 148 transactions</span><span class="foot-right">11 to review</span></div></article>
                    <article class="metric-card"><div class="metric-top"><span>Cash collected</span><span class="metric-icon peach">◉</span></div><div class="metric-value">KES 32,400</div><div class="metric-foot"><span>12 cash sales recorded</span><span class="cash-pill">On track</span></div></article>
                </section>

                <section class="middle-grid"><article class="panel chart-panel"><div class="panel-heading"><div><h2>Money in</h2><p>Payment activity throughout the day</p></div><button class="small-select">Today <span>⌄</span></button></div><div class="chart-summary"><strong>KES 284,650</strong><span class="trend">↗ 12.8%</span><span class="summary-vs">compared to yesterday</span></div><div class="chart-wrap"><div class="chart-y"><span>80k</span><span>60k</span><span>40k</span><span>20k</span><span>0</span></div><div class="chart"><div class="grid-lines"><i></i><i></i><i></i><i></i><i></i></div><svg viewBox="0 0 700 175" preserveAspectRatio="none"><defs><linearGradient id="fill" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#15977c" stop-opacity=".16"/><stop offset="1" stop-color="#15977c" stop-opacity="0"/></linearGradient></defs><path class="chart-area" d="M0 143 C45 139 50 125 95 126 S145 108 190 116 244 84 286 96 335 60 380 76 424 86 475 54 526 58 568 35 630 54 700 16 L700 175 L0 175Z"/><path class="chart-stroke" d="M0 143 C45 139 50 125 95 126 S145 108 190 116 244 84 286 96 335 60 380 76 424 86 475 54 526 58 568 35 630 54 700 16"/><circle cx="475" cy="54" r="4"/></svg><div class="chart-x"><span>8 AM</span><span>10 AM</span><span>12 PM</span><span>2 PM</span><span>4 PM</span><span>6 PM</span><span>8 PM</span></div></div></div></article>
                    <article class="panel channels-panel"><div class="panel-heading"><div><h2>Payment channels</h2><p>How customers paid today</p></div><button class="more-button">···</button></div><div class="donut-area"><div class="donut"><div class="donut-hole"><strong>148</strong><span>payments</span></div></div><div class="channel-total"><strong>KES 284,650</strong><span>total received</span></div></div><div class="channel-legend"><div><i class="legend-mpesa"></i><span>M-Pesa</span><strong>KES 218,450</strong><small>76.7%</small></div><div><i class="legend-cash"></i><span>Cash</span><strong>KES 32,400</strong><small>11.4%</small></div><div><i class="legend-bank"></i><span>Bank transfer</span><strong>KES 33,800</strong><small>11.9%</small></div></div></article></section>

                <section class="panel transactions-panel"><div class="panel-heading transaction-heading"><div><h2>Recent transactions <span class="live-dot"></span></h2><p>Your latest payments and reconciliation status</p></div><button class="text-link" @click="active = 'Transactions'">View all transactions <span>→</span></button></div><div class="table-scroll"><table><thead><tr><th>CUSTOMER</th><th>TRANSACTION CODE</th><th>TIME</th><th>AMOUNT</th><th>STATUS</th><th></th></tr></thead><tbody><tr v-for="(tx, index) in transactions" :key="tx.code"><td><div class="customer"><span :class="['avatar', `avatar-${index + 1}`]">{{ tx.initials }}</span><span><strong>{{ tx.name }}</strong><small>{{ tx.detail }}</small></span></div></td><td class="code">{{ tx.code }}</td><td class="time-cell">{{ tx.time }}</td><td class="amount-cell">KES {{ money(tx.amount) }}</td><td><span :class="['status', tx.tone]"><i></i>{{ tx.status }}</span></td><td><button class="row-more">···</button></td></tr></tbody></table></div><div class="table-footer"><span>Showing <strong>5</strong> of <strong>148</strong> transactions</span><button class="pagination">←</button><button class="pagination current">1</button><button class="pagination">2</button><button class="pagination">3</button><span class="page-dots">…</span><button class="pagination">30</button><button class="pagination">→</button></div></section>
                <footer>© 2026 TillSync <span>·</span> Made for Kenyan businesses <span class="footer-right">Need help? <a href="#">Talk to our team</a></span></footer>
            </div>
        </main>
    </div>
</template>
