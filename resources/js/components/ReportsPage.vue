<script setup>
import axios from 'axios';
import { computed, inject, onMounted, ref, watch } from 'vue';

const props = defineProps({ businessId: { type: [Number, String], required: true }, currency: { type: String, required: true } });
const businessTimezone = inject('businessTimezone', 'UTC');
const period = ref('daily');
const todayForBusiness = () => new Intl.DateTimeFormat('en-CA', { timeZone: businessTimezone.value }).format(new Date());
const date = ref(todayForBusiness());
const maxDate = computed(todayForBusiness);
const report = ref({ range: {}, summary: {}, channels: [], trend: [] });
const loading = ref(false);
const errorMessage = ref('');
const summary = computed(() => report.value.summary || {});
const trend = computed(() => report.value.trend || []);
const channels = computed(() => report.value.channels || []);
const label = computed(() => ({ daily: 'Daily', weekly: 'Weekly', monthly: 'Monthly' }[period.value]));
const chartMaximum = computed(() => Math.max(1, ...trend.value.flatMap(point => [Number(point.sales), Number(point.payments), Number(point.expenses)])));
const channelTotal = computed(() => channels.value.reduce((sum, channel) => sum + Number(channel.amount), 0));
const channelPalette = ['#17856b', '#8d82c8', '#e0a64d', '#4d93b8', '#d27665', '#80a66a', '#bd76a1', '#82928b'];
const channelSlices = computed(() => channels.value.map((channel, index) => ({
    ...channel,
    color: channelPalette[index % channelPalette.length],
    percentage: channelTotal.value ? Number(channel.amount) / channelTotal.value * 100 : 0,
})));
const channelPie = computed(() => {
    if (!channelSlices.value.length || !channelTotal.value) return 'conic-gradient(#e9efec 0 100%)';
    let cursor = 0;
    const segments = channelSlices.value.map(channel => {
        const start = cursor;
        cursor += channel.percentage;
        return `${channel.color} ${start}% ${cursor}%`;
    });
    return `conic-gradient(${segments.join(', ')})`;
});
const money = value => new Intl.NumberFormat('en-KE', { style: 'currency', currency: props.currency, maximumFractionDigits: 0 }).format(Number(value || 0));
const barHeight = value => `${Number(value) > 0 ? Math.max(3, Number(value) / chartMaximum.value * 145) : 0}px`;
const rangeLabel = computed(() => {
    const from = report.value.range?.from;
    const to = report.value.range?.to;
    if (!from || !to) return date.value;
    if (from === to) {
        return new Intl.DateTimeFormat('en-KE', { dateStyle: 'long', timeZone: businessTimezone.value }).format(new Date(`${from}T12:00:00`));
    }
    return `${from} to ${to}`;
});

function csvCell(value) {
    let text = String(value ?? '');
    if (/^[\s]*[=+@-]/.test(text)) text = `'${text}`;
    return `"${text.replaceAll('"', '""')}"`;
}

function exportCsv() {
    const rows = [
        ['TillSync financial report'],
        ['Period', label.value],
        ['Date range', rangeLabel.value],
        ['Currency', props.currency],
        [],
        ['Summary', 'Value'],
        ['Sales total', Number(summary.value.sales_total || 0)],
        ['Sales count', Number(summary.value.sales_count || 0)],
        ['Payments total', Number(summary.value.payments_total || 0)],
        ['Payments count', Number(summary.value.payments_count || 0)],
        ['Expenses total', Number(summary.value.expenses_total || 0)],
        ['Expenses count', Number(summary.value.expenses_count || 0)],
        ['Net after expenses', Number(summary.value.net_after_expenses || 0)],
        ['Reconciliation rate (%)', Number(summary.value.reconciliation_rate || 0)],
        ['Payments needing attention', Number(summary.value.attention_count || 0)],
        [],
        ['Activity', 'Sales', 'Payments', 'Expenses'],
        ...trend.value.map(point => [point.label, Number(point.sales || 0), Number(point.payments || 0), Number(point.expenses || 0)]),
        [],
        ['Payment channel', 'Transaction count', 'Amount'],
        ...channels.value.map(channel => [channel.name, Number(channel.count || 0), Number(channel.amount || 0)]),
    ];
    const csv = `\uFEFF${rows.map(row => row.map(csvCell).join(',')).join('\r\n')}`;
    const blobUrl = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = blobUrl;
    link.download = `tillsync-${period.value}-report-${report.value.range?.from || date.value}.csv`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(blobUrl);
}

async function loadReport() {
    loading.value = true;
    errorMessage.value = '';
    try {
        const response = await axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/reports`, { params: { period: period.value, date: date.value } });
        report.value = response.data.data;
    } catch (error) {
        errorMessage.value = error.response?.data?.message || 'Could not load this report. Please try again.';
    } finally {
        loading.value = false;
    }
}

onMounted(loadReport);
watch([period, date], loadReport);
</script>

<template>
    <section class="module-page reports-page">
        <header class="module-header"><div><div class="eyebrow">BUSINESS PERFORMANCE</div><h1>Reports</h1><p>{{ label }} financial activity · {{ rangeLabel }}</p></div><div class="report-filters"><select v-model="period" class="period-select" aria-label="Report period"><option value="daily">Daily</option><option value="weekly">Weekly</option><option value="monthly">Monthly</option></select><input v-model="date" class="report-date" type="date" :max="maxDate" aria-label="Choose report date"><button class="refresh-button report-export-button" :disabled="loading" @click="exportCsv">Export CSV</button></div></header>
        <div v-if="errorMessage" class="dashboard-error" role="alert"><span>{{ errorMessage }}</span><button @click="loadReport">Retry</button></div>
        <section class="report-metric-grid">
            <article class="metric-card"><div class="metric-top"><span>Sales recorded</span><span class="metric-icon mint">S</span></div><div class="metric-value">{{ money(summary.sales_total) }}</div><div class="metric-foot"><span>{{ summary.sales_count || 0 }} records</span></div></article>
            <article class="metric-card"><div class="metric-top"><span>Payments received</span><span class="metric-icon mint">P</span></div><div class="metric-value">{{ money(summary.payments_total) }}</div><div class="metric-foot"><span>{{ summary.payments_count || 0 }} transactions</span><span>{{ summary.attention_count || 0 }} need review</span></div></article>
            <article class="metric-card"><div class="metric-top"><span>Expenses</span><span class="metric-icon peach">−</span></div><div class="metric-value">{{ money(summary.expenses_total) }}</div><div class="metric-foot"><span>{{ summary.expenses_count || 0 }} records</span></div></article>
            <article class="metric-card"><div class="metric-top"><span>Payments less expenses</span><span class="metric-icon mint">=</span></div><div class="metric-value">{{ money(summary.net_after_expenses) }}</div><div class="metric-foot"><span>{{ Number(summary.reconciliation_rate || 0).toFixed(1) }}% matched</span></div></article>
        </section>
        <section class="report-charts-grid">
            <article class="panel report-bar-panel">
                <div class="panel-heading"><div><h2>Activity comparison</h2><p>{{ period === 'daily' ? 'Hourly totals' : 'Totals by day' }} for {{ currency }}</p></div></div>
                <div class="report-chart-legend"><span><i class="legend-sales"></i>Sales</span><span><i class="legend-payments"></i>Payments</span><span><i class="legend-expenses"></i>Expenses</span></div>
                <div v-if="trend.length" class="bar-chart-scroll"><div :class="['report-bar-chart', `bar-chart-${period}`]" role="img" :aria-label="`${label} bar chart comparing sales, payments, and expenses`">
                    <div v-for="point in trend" :key="point.label" class="report-bar-group" :title="`${point.label}: sales ${money(point.sales)}, payments ${money(point.payments)}, expenses ${money(point.expenses)}`">
                        <div class="report-bar-set"><span class="report-bar bar-sales" :style="{ height: barHeight(point.sales) }"></span><span class="report-bar bar-payments" :style="{ height: barHeight(point.payments) }"></span><span class="report-bar bar-expenses" :style="{ height: barHeight(point.expenses) }"></span></div>
                        <small>{{ point.label }}</small>
                    </div>
                </div></div><div v-else class="channel-list-state">No activity to chart in this period.</div>
            </article>
            <article class="panel report-pie-panel">
                <div class="panel-heading"><div><h2>Payments by channel</h2><p>Share of received payments</p></div></div>
                <div class="payment-pie-layout"><div class="payment-pie" :style="{ background: channelPie }" role="img" :aria-label="`Payment channel pie chart totaling ${money(channelTotal)}`"></div>
                    <div v-if="channelSlices.length" class="pie-legend"><div v-for="channel in channelSlices" :key="channel.name" class="pie-legend-row"><i :style="{ background: channel.color }"></i><span>{{ channel.name }}</span><strong>{{ channel.percentage.toFixed(1) }}%</strong></div></div>
                    <div v-else class="channel-list-state pie-empty">No payments recorded in this period.</div>
                </div>
                <div class="pie-total"><span>Total payments</span><strong>{{ money(channelTotal) }}</strong></div>
            </article>
        </section>
        <section class="report-detail-grid">
            <article class="panel report-trend-panel"><div class="panel-heading"><div><h2>{{ period === 'daily' ? 'Hourly activity' : 'Activity by day' }}</h2><p>Sales, incoming payments, and expenses in {{ currency }}</p></div><span v-if="loading" class="report-loading">Updating…</span></div>
                <div class="table-scroll"><table><thead><tr><th>{{ period === 'daily' ? 'HOUR' : 'DATE' }}</th><th>SALES</th><th>PAYMENTS</th><th>EXPENSES</th></tr></thead><tbody>
                    <tr v-for="point in trend" :key="point.label"><td>{{ point.label }}</td><td>{{ money(point.sales) }}</td><td>{{ money(point.payments) }}</td><td>{{ money(point.expenses) }}</td></tr>
                    <tr v-if="!loading && !trend.length"><td colspan="4" class="empty-state">No records in this period.</td></tr>
                </tbody></table></div>
            </article>
            <article class="panel report-channels-panel"><div class="panel-heading"><div><h2>Payments by channel</h2><p>Duplicate transactions excluded</p></div></div>
                <div v-if="channels.length" class="report-channel-list"><div v-for="channel in channels" :key="channel.name" class="report-channel-row"><span><strong>{{ channel.name }}</strong><small>{{ channel.count }} transactions</small></span><strong>{{ money(channel.amount) }}</strong></div></div>
                <div v-else class="channel-list-state">No payments recorded in this period.</div>
                <div class="report-match-rate"><span>Reconciliation rate</span><strong>{{ Number(summary.reconciliation_rate || 0).toFixed(1) }}%</strong></div>
            </article>
        </section>
        <p class="report-note">Reports use records currently in TillSync and business timezone settings. Duplicate payment records are excluded from payment totals.</p>
    </section>
</template>
