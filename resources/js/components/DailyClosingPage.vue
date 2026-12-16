<script setup>
import axios from 'axios';
import { computed, inject, onMounted, ref, watch } from 'vue';
import ModuleDataCharts from './ModuleDataCharts.vue';

const props = defineProps({ businessId: { type: [Number, String], required: true }, currency: { type: String, required: true } });
const businessTimezone = inject('businessTimezone', 'UTC');
const dateFilter = inject('dateFilter', ref('day'));
const todayForBusiness = () => new Intl.DateTimeFormat('en-CA', { timeZone: businessTimezone.value }).format(new Date());
const date = ref(todayForBusiness());
const summary = ref({ sales_total: 0, sales_count: 0, payments_total: 0, payments_count: 0, unmatched_count: 0, expenses_total: 0, expenses_count: 0 });
const closing = ref(null);
const note = ref('');
const loading = ref(false);
const saving = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const today = computed(todayForBusiness);
const net = computed(() => Number(summary.value.payments_total) - Number(summary.value.expenses_total));
const closingBars = computed(() => [{ label: 'Sales', value: Number(summary.value.sales_total) }, { label: 'Payments', value: Number(summary.value.payments_total) }, { label: 'Expenses', value: Number(summary.value.expenses_total) }, { label: 'Net cash flow', value: Math.max(0, net.value) }]);
const closingSlices = computed(() => [{ label: 'Payments', value: Number(summary.value.payments_total) }, { label: 'Expenses', value: Number(summary.value.expenses_total) }].filter(item => item.value));
const money = amount => new Intl.NumberFormat('en-KE', { style: 'currency', currency: props.currency, maximumFractionDigits: 0 }).format(Number(amount || 0));
const closedAt = computed(() => closing.value ? new Intl.DateTimeFormat('en-KE', { dateStyle: 'medium', timeStyle: 'short', timeZone: businessTimezone.value }).format(new Date(closing.value.closed_at)) : '');

async function loadClosing() {
    loading.value = true;
    errorMessage.value = '';
    successMessage.value = '';
    try {
        const response = await axios.get(`/api/businesses/${encodeURIComponent(props.businessId)}/daily-closing`, { params: { date: date.value, range: dateFilter.value } });
        summary.value = response.data.data.summary;
        closing.value = response.data.data.closing;
        note.value = closing.value?.note || '';
    } catch (error) {
        errorMessage.value = error.response?.data?.message || 'Could not load the financial summary. Please try again.';
    } finally {
        loading.value = false;
    }
}

async function closeDay() {
    saving.value = true;
    errorMessage.value = '';
    successMessage.value = '';
    try {
        await axios.post(`/api/businesses/${encodeURIComponent(props.businessId)}/daily-closing`, { date: date.value, note: note.value.trim() || null });
        successMessage.value = 'Daily closing saved as an immutable snapshot.';
        await loadClosing();
    } catch (error) {
        errorMessage.value = error.response?.data?.message || 'Could not save this daily closing.';
        if (error.response?.status === 409) await loadClosing();
    } finally {
        saving.value = false;
    }
}

onMounted(loadClosing);
watch(date, loadClosing);
watch(dateFilter, loadClosing);
</script>

<template>
    <section class="module-page daily-closing-page">
        <header class="module-header"><div><div class="eyebrow">DAILY FINANCIAL CONTROL</div><h1>Daily closing</h1><p v-if="dateFilter === 'day'">Review activity for a business date and save a permanent snapshot.</p><p v-else>Showing the {{ dateFilter }} financial summary. Select Day to record a daily closing.</p></div><label v-if="dateFilter === 'day'" class="closing-date-label">Business date<input v-model="date" type="date" :max="today"></label></header>
        <div v-if="errorMessage" class="dashboard-error" role="alert"><span>{{ errorMessage }}</span><button @click="loadClosing">Retry</button></div>
        <div v-if="successMessage" class="channel-success" role="status">{{ successMessage }}</div>
        <div v-if="closing" class="closing-locked-banner"><strong>Day closed</strong><span>Snapshot saved {{ closedAt }}. This date is locked against another closing.</span></div>
        <div v-else class="closing-preview-banner"><strong>{{ loading ? 'Loading summary…' : dateFilter === 'day' ? 'Preview' : `${dateFilter} summary` }}</strong><span>{{ dateFilter === 'day' ? 'Values are calculated from records currently in TillSync and captured when you close the day.' : `Values include recorded activity in this ${dateFilter}. Daily snapshots are available in Day view.` }}</span></div>
        <ModuleDataCharts title="Closing totals" description="Financial activity for the selected business date" :bars="closingBars" :slices="closingSlices" :currency="currency" format="money" />
        <section class="closing-metric-grid">
            <article class="metric-card"><div class="metric-top"><span>Recorded sales</span><span class="metric-icon mint">S</span></div><div class="metric-value">{{ money(summary.sales_total) }}</div><div class="metric-foot"><span>{{ summary.sales_count }} records</span></div></article>
            <article class="metric-card"><div class="metric-top"><span>Payments received</span><span class="metric-icon mint">P</span></div><div class="metric-value">{{ money(summary.payments_total) }}</div><div class="metric-foot"><span>{{ summary.payments_count }} transactions</span><span>{{ summary.unmatched_count }} need review</span></div></article>
            <article class="metric-card"><div class="metric-top"><span>Expenses</span><span class="metric-icon peach">−</span></div><div class="metric-value">{{ money(summary.expenses_total) }}</div><div class="metric-foot"><span>{{ summary.expenses_count }} records</span></div></article>
            <article class="metric-card"><div class="metric-top"><span>Payments less expenses</span><span class="metric-icon mint">=</span></div><div class="metric-value">{{ money(net) }}</div><div class="metric-foot"><span>Based on recorded payments</span></div></article>
        </section>
        <section class="panel closing-action-panel">
            <div class="panel-heading"><div><h2>{{ closing ? 'Closing note' : 'Complete daily closing' }}</h2><p>A closing records an immutable summary of this date.</p></div></div>
            <label class="closing-note-label">Note <span class="optional-label">Optional</span><textarea v-model="note" maxlength="1000" :readonly="Boolean(closing)" placeholder="Add a handover note or explain a difference"></textarea></label>
            <p class="channel-form-note">M-Pesa callbacks or entries received after closing are not included in this saved snapshot.</p>
            <button v-if="!closing && dateFilter === 'day'" class="submit-button closing-submit" :disabled="saving || loading" @click="closeDay">{{ saving ? 'Saving…' : 'Close this day' }}</button>
        </section>
    </section>
</template>
