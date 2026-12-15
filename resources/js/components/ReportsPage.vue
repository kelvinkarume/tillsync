<script setup>
import axios from 'axios';
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps({ businessId: { type: [Number, String], required: true }, currency: { type: String, default: 'KES' } });
const period = ref('daily');
const date = ref(new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Nairobi' }).format(new Date()));
const maxDate = new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Nairobi' }).format(new Date());
const report = ref({ range: {}, summary: {}, channels: [], trend: [] });
const loading = ref(false);
const errorMessage = ref('');
const summary = computed(() => report.value.summary || {});
const trend = computed(() => report.value.trend || []);
const channels = computed(() => report.value.channels || []);
const label = computed(() => ({ daily: 'Daily', weekly: 'Weekly', monthly: 'Monthly' }[period.value]));
const money = value => new Intl.NumberFormat('en-KE', { style: 'currency', currency: props.currency, maximumFractionDigits: 0 }).format(Number(value || 0));
const rangeLabel = computed(() => report.value.range?.from === report.value.range?.to
    ? new Intl.DateTimeFormat('en-KE', { dateStyle: 'long', timeZone: 'Africa/Nairobi' }).format(new Date(`${report.value.range.from}T12:00:00`))
    : `${report.value.range?.from || ''} to ${report.value.range?.to || ''}`);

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
        <header class="module-header"><div><div class="eyebrow">BUSINESS PERFORMANCE</div><h1>Reports</h1><p>{{ label }} financial activity · {{ rangeLabel }}</p></div><div class="report-filters"><select v-model="period" class="period-select" aria-label="Report period"><option value="daily">Daily</option><option value="weekly">Weekly</option><option value="monthly">Monthly</option></select><input v-model="date" class="report-date" type="date" :max="maxDate" aria-label="Choose report date"></div></header>
        <div v-if="errorMessage" class="dashboard-error" role="alert"><span>{{ errorMessage }}</span><button @click="loadReport">Retry</button></div>
        <section class="report-metric-grid">
            <article class="metric-card"><div class="metric-top"><span>Sales recorded</span><span class="metric-icon mint">S</span></div><div class="metric-value">{{ money(summary.sales_total) }}</div><div class="metric-foot"><span>{{ summary.sales_count || 0 }} records</span></div></article>
            <article class="metric-card"><div class="metric-top"><span>Payments received</span><span class="metric-icon mint">P</span></div><div class="metric-value">{{ money(summary.payments_total) }}</div><div class="metric-foot"><span>{{ summary.payments_count || 0 }} transactions</span><span>{{ summary.attention_count || 0 }} need review</span></div></article>
            <article class="metric-card"><div class="metric-top"><span>Expenses</span><span class="metric-icon peach">−</span></div><div class="metric-value">{{ money(summary.expenses_total) }}</div><div class="metric-foot"><span>{{ summary.expenses_count || 0 }} records</span></div></article>
            <article class="metric-card"><div class="metric-top"><span>Payments less expenses</span><span class="metric-icon mint">=</span></div><div class="metric-value">{{ money(summary.net_after_expenses) }}</div><div class="metric-foot"><span>{{ Number(summary.reconciliation_rate || 0).toFixed(1) }}% matched</span></div></article>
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
